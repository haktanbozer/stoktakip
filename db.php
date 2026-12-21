<?php
// db.php - Veritabanı bağlantısı, kimlik doğrulama ve bildirimler
require_once __DIR__ . '/cekirdek.php';

const SEMA_SURUMU           = 4;    // migrations.php ile birlikte artırılır
const BILDIRIM_YENILEME_SN  = 600;  // Stok değişmese de bildirimler en geç bu aralıkta tazelenir

// 1. KURULUM KONTROLÜ
$kilitDosyasi  = __DIR__ . '/installed.lock';
$kilitVarMi    = file_exists($kilitDosyasi);
$kurulumVarMi  = file_exists(__DIR__ . '/install.php');

if (!veritabaniAyarliMi()) {
    if (PHP_SAPI !== 'cli' && !$kilitVarMi && $kurulumVarMi) {
        header("Location: install.php");
        exit;
    }
    die("Veritabanı yapılandırma hatası. .env dosyası eksik veya hatalı.");
}

// 2. VERİTABANI BAĞLANTISI
try {
    $pdo = new PDO(
        "mysql:host=" . envDeger('DB_HOST') . ";dbname=" . envDeger('DB_NAME') . ";charset=utf8mb4",
        envDeger('DB_USER'),
        envDeger('DB_PASS'),
        [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
            // PHP ile aynı saat dilimi: kilit süreleri ve "bugün" hesapları tutarlı olur
            PDO::MYSQL_ATTR_INIT_COMMAND => "SET time_zone = '" . date('P') . "'",
        ]
    );

    // Kilit dosyası yoksa: kurulu bir sistemde kilidi geri oluştur, değilse sihirbaza yönlendir
    if (!$kilitVarMi) {
        $kuruluMu = false;
        try {
            $kuruluMu = (bool)$pdo->query("SELECT 1 FROM users LIMIT 1")->fetchColumn();
        } catch (PDOException $e) { /* tablo yok: kurulum yapılmamış */ }

        if ($kuruluMu) {
            @file_put_contents($kilitDosyasi, "Kilit yeniden oluşturuldu: " . date('Y-m-d H:i:s'));
        } elseif (PHP_SAPI !== 'cli' && $kurulumVarMi) {
            header("Location: install.php");
            exit;
        } else {
            die("Sistem henüz kurulmamış.");
        }
    }

    // Tek sorguyla şema sürümü ve son bildirim güncelleme zamanı
    $appMeta = [];
    try {
        $appMeta = $pdo->query("SELECT anahtar, deger FROM app_meta")->fetchAll(PDO::FETCH_KEY_PAIR);
    } catch (PDOException $e) { /* tablo yok: ilk migration oluşturacak */ }

    if ((int)($appMeta['sema_surumu'] ?? 0) < SEMA_SURUMU) {
        require_once __DIR__ . '/migrations.php';
        migrasyonlariCalistir($pdo);
        $appMeta = $pdo->query("SELECT anahtar, deger FROM app_meta")->fetchAll(PDO::FETCH_KEY_PAIR);
    }
} catch (PDOException $e) {
    sistemLogla("Veritabanı Bağlantı Hatası: " . $e->getMessage(), 'CRITICAL');
    hataSayfasinaGit();
    exit;
}

// 3. DENETİM KAYDI
function auditLog($islem, $detay) {
    global $pdo;
    if (!isset($_SESSION['user_id'])) return;

    try {
        $stmt = $pdo->prepare("INSERT INTO audit_logs (user_id, username, action, details, ip_address) VALUES (?, ?, ?, ?, ?)");
        $stmt->execute([
            $_SESSION['user_id'],
            $_SESSION['username'] ?? 'Bilinmiyor',
            $islem,
            $detay,
            $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'
        ]);
    } catch (Exception $e) {
        sistemLogla("Audit Log Yazma Hatası: " . $e->getMessage(), 'WARNING');
    }
}

// 4. KİMLİK DOĞRULAMA
// Şifre değişince diğer cihazlardaki oturumları düşürmek için kullanılan parmak izi
function sifreParmakIzi($sifreHash) {
    return substr(hash('sha256', (string)$sifreHash), 0, 32);
}

function oturumuDusur($mesaj) {
    $_SESSION = [];
    session_destroy();
    header("Location: login.php?msg=" . $mesaj);
    exit;
}

// Rol, kullanıcı adı, şifre ve şehir yetkisi her istekte veritabanından doğrulanır.
// Veritabanı hatasında istisna yükselir ve erişim verilmez.
function girisKontrol() {
    global $pdo;
    if (!isset($_SESSION['user_id'])) {
        header("Location: login.php");
        exit;
    }

    $stmt = $pdo->prepare("SELECT u.username, u.role, u.password,
            EXISTS(SELECT 1 FROM user_city_assignments a WHERE a.user_id = u.id AND a.city_id = ?) AS sehir_yetkisi,
            (SELECT ci.name FROM cities ci WHERE ci.id = ?) AS sehir_adi
        FROM users u WHERE u.id = ?");
    $aktifSehir = $_SESSION['aktif_sehir_id'] ?? '';
    $stmt->execute([$aktifSehir, $aktifSehir, $_SESSION['user_id']]);
    $kullanici = $stmt->fetch();

    if (!$kullanici) {
        oturumuDusur('deleted');
    }

    $parmakIzi = sifreParmakIzi($kullanici['password']);
    if (isset($_SESSION['sifre_izi']) && !hash_equals($_SESSION['sifre_izi'], $parmakIzi)) {
        oturumuDusur('sifre_degisti');
    }

    $_SESSION['sifre_izi'] = $parmakIzi;
    $_SESSION['username']  = $kullanici['username'];
    $_SESSION['role']      = $kullanici['role'];

    // Şehir silinmişse veya yetki kaldırılmışsa aktif konumu bırak; adı değişmişse güncelle
    if ($aktifSehir !== '') {
        if ($kullanici['sehir_adi'] === null || ($kullanici['role'] !== 'ADMIN' && !$kullanici['sehir_yetkisi'])) {
            unset($_SESSION['aktif_sehir_id'], $_SESSION['aktif_sehir_ad']);
        } else {
            $_SESSION['aktif_sehir_ad'] = $kullanici['sehir_adi'];
        }
    }
}

// 5. STOK DURUMU VE BİLDİRİMLER
// "Stok azaldı" kararının TEK kaynağı. Bildirimler, ana sayfa, rapor, cins özeti,
// kategoriler ve e-posta bu sorguyu kullanır; böylece her ekran aynı sonucu gösterir.
//  - Aynı cinsten paketler şehir bazında toplanır (cinsi olmayan ürün tek başına değerlendirilir).
//  - Stok, eşiğin ALTINA inince azalmış sayılır. Eşik 0 ise o cins için uyarı verilmez.
// $kosul: l (locations) ve p (products) takma adlarını kullanabilen ek WHERE koşulu.
function stokGruplariSQL($kosul = '1=1') {
    return "SELECT COALESCE(pt.id, CONCAT('urun:', p.id)) AS grup,
            l.city_id,
            MAX(ci.name) AS sehir,
            MIN(p.id) AS ornek_urun_id,
            MAX(COALESCE(pt.name, p.name)) AS ad,
            MAX(COALESCE(pt.default_unit, p.unit)) AS birim,
            MAX(COALESCE(pt.min_threshold, p.min_quantity)) AS esik,
            SUM(p.quantity) AS toplam,
            COUNT(*) AS paket
        FROM products p
        JOIN cabinets c ON p.cabinet_id = c.id
        JOIN rooms r ON c.room_id = r.id
        JOIN locations l ON r.location_id = l.id
        JOIN cities ci ON l.city_id = ci.id
        LEFT JOIN product_types pt ON p.product_type_id = pt.id
        WHERE $kosul
        GROUP BY COALESCE(pt.id, CONCAT('urun:', p.id)), l.city_id";
}

function azalanStoklarSQL($kosul = '1=1') {
    return stokGruplariSQL($kosul) . " HAVING toplam < esik";
}

// Oturumdaki kullanıcının gördüğü konumlara göre koşul: [SQL, parametreler]
function gorunenSehirKosulu() {
    $kosul  = '1=1';
    $params = [];
    if (($_SESSION['role'] ?? '') !== 'ADMIN') {
        $kosul .= " AND l.city_id IN (SELECT city_id FROM user_city_assignments WHERE user_id = ?)";
        $params[] = $_SESSION['user_id'];
    }
    if (!empty($_SESSION['aktif_sehir_id'])) {
        $kosul .= " AND l.city_id = ?";
        $params[] = $_SESSION['aktif_sehir_id'];
    }
    return [$kosul, $params];
}

// Görünen konumlardaki azalan stoklar
function azalanStoklar($pdo) {
    list($kosul, $params) = gorunenSehirKosulu();
    $stmt = $pdo->prepare(azalanStoklarSQL($kosul) . " ORDER BY toplam ASC, ad ASC");
    $stmt->execute($params);
    return $stmt->fetchAll();
}

// azalanStoklar() sonucunu "cins id => azaldığı şehirler" haline getirir
function azalanSehirler($azalanlar) {
    $sonuc = [];
    foreach ($azalanlar as $a) {
        $sonuc[$a['grup']] = isset($sonuc[$a['grup']]) ? $sonuc[$a['grup']] . ', ' . $a['sehir'] : $a['sehir'];
    }
    return $sonuc;
}

// Ürün sayısından bağımsız, sabit sayıda toplu sorgu çalıştırır.
//  tur = 'skt'  : tek bir ürünün son kullanma tarihi (biten paketler için uyarı verilmez)
//  tur = 'stok' : bir cinsin bir şehirdeki toplam stoğu (grup + city_id ile tanınır)
function bildirimleriGuncelle($pdo) {
    global $bildirimlerTazelendi;

    $sktKritik  = "(p.quantity > 0 AND p.expiry_date IS NOT NULL AND p.expiry_date <= DATE_ADD(CURRENT_DATE, INTERVAL 7 DAY))";
    $sktOncelik = "CASE WHEN DATEDIFF(p.expiry_date, CURRENT_DATE) <= 3 THEN 'critical' ELSE 'high' END";
    $azalan     = "(" . azalanStoklarSQL() . ")";
    $stokOncelik = "CASE WHEN g.toplam <= 0 THEN 'critical' ELSE 'high' END";

    // a. Okunalı 7 gün olmuş bildirimleri sil (durum sürüyorsa yeniden hatırlatılır)
    $pdo->exec("DELETE FROM notifications WHERE is_read = 1 AND timestamp < DATE_SUB(NOW(), INTERVAL 7 DAY)");

    // b. Nedeni ortadan kalkan bildirimleri sil
    $pdo->exec("DELETE n FROM notifications n JOIN products p ON n.product_id = p.id WHERE n.tur = 'skt' AND NOT $sktKritik");
    $pdo->exec("DELETE n FROM notifications n LEFT JOIN $azalan g ON g.grup = n.grup AND g.city_id = n.city_id
        WHERE n.tur = 'stok' AND g.grup IS NULL");

    // c. Okunmamış bildirimleri güncelle
    $pdo->exec("UPDATE notifications n JOIN products p ON n.product_id = p.id
        SET n.days_remaining = DATEDIFF(p.expiry_date, CURRENT_DATE), n.severity = $sktOncelik, n.product_name = p.name
        WHERE n.tur = 'skt' AND n.is_read = 0");
    $pdo->exec("UPDATE notifications n JOIN $azalan g ON g.grup = n.grup AND g.city_id = n.city_id
        SET n.product_id = g.ornek_urun_id, n.product_name = g.ad, n.severity = IF(n.is_read = 0, $stokOncelik, n.severity)
        WHERE n.tur = 'stok'");

    // d. Yeni bildirimler. Okundu işaretlenen bildirim, önceliği yükselmedikçe hemen geri gelmez.
    $pdo->exec("INSERT INTO notifications (id, tur, product_id, product_name, days_remaining, severity, timestamp)
        SELECT UUID(), 'skt', p.id, p.name, DATEDIFF(p.expiry_date, CURRENT_DATE), $sktOncelik, NOW()
        FROM products p
        WHERE $sktKritik AND NOT EXISTS (
            SELECT 1 FROM notifications n
            WHERE n.tur = 'skt' AND n.product_id = p.id AND (n.is_read = 0 OR n.severity = 'critical' OR n.severity = $sktOncelik)
        )");
    $pdo->exec("INSERT INTO notifications (id, tur, grup, city_id, product_id, product_name, severity, timestamp)
        SELECT UUID(), 'stok', g.grup, g.city_id, g.ornek_urun_id, g.ad, $stokOncelik, NOW()
        FROM $azalan g
        WHERE NOT EXISTS (
            SELECT 1 FROM notifications n
            WHERE n.tur = 'stok' AND n.grup = g.grup AND n.city_id = g.city_id
              AND (n.is_read = 0 OR n.severity = 'critical' OR n.severity = $stokOncelik)
        )");

    $bildirimlerTazelendi = true;
}

// Sayfa başlığı çizilirken çağrılır: stok değiştiyse veya süre dolduysa bildirimleri tazeler
function bildirimleriGerekirseGuncelle($pdo) {
    global $appMeta, $bildirimlerTazelendi;
    if (!empty($bildirimlerTazelendi)) return;

    $son = (string)($appMeta['bildirim_son'] ?? '0');
    $degisiklikOlduMu = ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST';
    if (!$degisiklikOlduMu && time() - (int)$son < BILDIRIM_YENILEME_SN) return;

    try {
        // Aynı anda gelen isteklerden yalnızca biri güncellemeyi üstlenir
        $stmt = $pdo->prepare("UPDATE app_meta SET deger = ? WHERE anahtar = 'bildirim_son' AND deger = ?");
        $stmt->execute([(string)time(), $son]);
        if ($stmt->rowCount() === 1 || $degisiklikOlduMu) {
            bildirimleriGuncelle($pdo);
        }
    } catch (Exception $e) {
        sistemLogla("Bildirim Güncelleme Hatası: " . $e->getMessage(), 'WARNING');
    }
}

// Veri değiştiren her POST isteğinden sonra, bir sonraki sayfada bildirimler tazelensin
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_SESSION['user_id'])) {
    register_shutdown_function(function() use ($pdo) {
        global $bildirimlerTazelendi;
        if (!empty($bildirimlerTazelendi)) return;
        try {
            if ($pdo->inTransaction()) { $pdo->rollBack(); }
            $pdo->exec("UPDATE app_meta SET deger = '0' WHERE anahtar = 'bildirim_son'");
        } catch (Exception $e) { /* bir sonraki zamanlı güncelleme yakalar */ }
    });
}
