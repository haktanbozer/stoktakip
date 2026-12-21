<?php
// db.php - Veritabanı bağlantısı, kimlik doğrulama ve bildirimler
require_once __DIR__ . '/cekirdek.php';

const SEMA_SURUMU           = 1;    // migrations.php ile birlikte artırılır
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
            EXISTS(SELECT 1 FROM user_city_assignments a WHERE a.user_id = u.id AND a.city_id = ?) AS sehir_yetkisi
        FROM users u WHERE u.id = ?");
    $stmt->execute([$_SESSION['aktif_sehir_id'] ?? '', $_SESSION['user_id']]);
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

    // Şehir yetkisi kaldırılmışsa aktif konumu bırak
    if ($kullanici['role'] !== 'ADMIN' && isset($_SESSION['aktif_sehir_id']) && !$kullanici['sehir_yetkisi']) {
        unset($_SESSION['aktif_sehir_id'], $_SESSION['aktif_sehir_ad']);
    }
}

// 5. BİLDİRİMLER (SKT & Kritik Stok)
// Ürün sayısından bağımsız, sabit sayıda toplu sorgu çalıştırır.
function bildirimleriGuncelle($pdo) {
    global $bildirimlerTazelendi;

    $kritik = "((p.expiry_date IS NOT NULL AND p.expiry_date <= DATE_ADD(CURRENT_DATE, INTERVAL 7 DAY)) OR p.quantity <= p.min_quantity)";
    $oncelik = "CASE WHEN p.quantity <= p.min_quantity OR DATEDIFF(p.expiry_date, CURRENT_DATE) <= 3 THEN 'critical' ELSE 'high' END";

    // a. Okunalı 7 gün olmuş bildirimleri sil (ürün hâlâ kritikse yeniden hatırlatılır)
    $pdo->exec("DELETE FROM notifications WHERE is_read = 1 AND timestamp < DATE_SUB(NOW(), INTERVAL 7 DAY)");

    // b. Stoğu yenilenmiş / artık kritik olmayan ürünlerin bildirimlerini sil
    $pdo->exec("DELETE n FROM notifications n JOIN products p ON n.product_id = p.id WHERE NOT $kritik");

    // c. Okunmamış bildirimlerin kalan gün ve önceliğini güncelle
    $pdo->exec("UPDATE notifications n JOIN products p ON n.product_id = p.id
        SET n.days_remaining = DATEDIFF(p.expiry_date, CURRENT_DATE), n.severity = $oncelik, n.product_name = p.name
        WHERE n.is_read = 0 AND $kritik");

    // d. Yeni bildirimler. Okundu işaretlenen bildirim, önceliği yükselmedikçe hemen geri gelmez.
    $pdo->exec("INSERT INTO notifications (id, product_id, product_name, days_remaining, severity, timestamp)
        SELECT UUID(), p.id, p.name, DATEDIFF(p.expiry_date, CURRENT_DATE), $oncelik, NOW()
        FROM products p
        WHERE $kritik AND NOT EXISTS (
            SELECT 1 FROM notifications n
            WHERE n.product_id = p.id AND (n.is_read = 0 OR n.severity = 'critical' OR n.severity = $oncelik)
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
