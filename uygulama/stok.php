<?php
// uygulama/stok.php - Azalan stok hesabı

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
