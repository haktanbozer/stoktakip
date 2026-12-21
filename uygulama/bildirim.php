<?php
// uygulama/bildirim.php - SKT ve azalan stok bildirimleri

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
