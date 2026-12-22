<?php
// uygulama/barkod.php - Kalıcı barkod hafızası
// Ürün bitse veya silinse de barkodun bilgileri barcode_catalog tablosunda kalır.

const BARKOD_ALANLARI = ['name', 'brand', 'category', 'sub_category', 'product_type', 'product_type_id', 'unit', 'min_quantity'];

// $urun: products sütun adlarıyla ürün bilgisi. Barkodu yoksa bir şey yapmaz.
function barkodKaydet($pdo, array $urun) {
    if (empty($urun['barcode'])) return;
    static $sorgu = null;
    if ($sorgu === null) {
        $guncelle = implode(', ', array_map(function($a) { return "$a = VALUES($a)"; }, BARKOD_ALANLARI));
        $sorgu = $pdo->prepare("INSERT INTO barcode_catalog (barcode, " . implode(', ', BARKOD_ALANLARI) . ")
            VALUES (?" . str_repeat(', ?', count(BARKOD_ALANLARI)) . ") ON DUPLICATE KEY UPDATE $guncelle");
    }
    try {
        $sorgu->execute([
            $urun['barcode'], $urun['name'], ($urun['brand'] ?? '') ?: null, $urun['category'], $urun['sub_category'] ?? '',
            ($urun['product_type'] ?? '') ?: null, $urun['product_type_id'] ?? null, $urun['unit'], $urun['min_quantity'] ?? 1,
        ]);
    } catch (PDOException $e) {
        // Barkod hafızası yardımcı bir özelliktir; ürün kaydını engellemez
        sistemLogla("Barkod hafızası yazılamadı: " . $e->getMessage(), 'WARNING');
    }
}

// Barkodun bilinen bilgileri: önce kayıtlı ürünlerden, yoksa kalıcı hafızadan; bilinmiyorsa null
function barkodBilgisi($pdo, $barkod) {
    if ($barkod === '') return null;
    $alanlar = implode(', ', BARKOD_ALANLARI);
    foreach (["products WHERE barcode = ? ORDER BY (quantity > 0) DESC, created_at DESC", "barcode_catalog WHERE barcode = ?"] as $kaynak) {
        $stmt = $pdo->prepare("SELECT $alanlar FROM $kaynak LIMIT 1");
        $stmt->execute([$barkod]);
        $bilgi = $stmt->fetch();
        if ($bilgi) return $bilgi;
    }
    return null;
}
