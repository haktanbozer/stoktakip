<?php
// uygulama/urun.php - Ürün, ürün tipi (cins) ve kategori kayıtları.
require_once __DIR__ . '/barkod.php';

// Kategori bağı category_id ile kurulur; category sütunu adın kopyasıdır ve ad değişince güncellenir.

// Tanımlı kategorinin id'si; tanımlı değilse null
function kategoriId($pdo, $ad) {
    static $onbellek = [];
    if (!is_string($ad) || $ad === '') return null;
    if (!array_key_exists($ad, $onbellek)) {
        $stmt = $pdo->prepare("SELECT id FROM categories WHERE name = ? ORDER BY id LIMIT 1");
        $stmt->execute([$ad]);
        $onbellek[$ad] = $stmt->fetchColumn() ?: null;
    }
    return $onbellek[$ad];
}

// category_id'si boş kayıtları adlarına göre kategorilere bağlar.
// Eski sürümlerdeki "A & B" / "A ve B" yazım farkları da eşleşir.
function kategorileriBagla($pdo) {
    foreach (['products', 'product_types'] as $tablo) {
        $pdo->exec("UPDATE $tablo t JOIN categories c ON c.name = t.category SET t.category_id = c.id WHERE t.category_id IS NULL");
        $pdo->exec("UPDATE $tablo t JOIN categories c ON REPLACE(c.name, ' & ', ' ve ') = REPLACE(t.category, ' & ', ' ve ')
            SET t.category_id = c.id WHERE t.category_id IS NULL AND t.category != ''");
        // IGNORE: aynı ad + kategori + alt kategoride ikinci bir tip varsa adı olduğu gibi kalır
        $pdo->exec("UPDATE IGNORE $tablo t JOIN categories c ON t.category_id = c.id SET t.category = c.name WHERE t.category != c.name");
    }
}

// Kategori adı değişince adın kopyalarını günceller
function kategoriAdiniYay($pdo, $id, $eskiAd, $yeniAd) {
    foreach (['products', 'product_types'] as $tablo) {
        $pdo->prepare("UPDATE $tablo SET category = ? WHERE category_id = ?")->execute([$yeniAd, $id]);
    }
    $pdo->prepare("UPDATE barcode_catalog SET category = ? WHERE category = ?")->execute([$yeniAd, $eskiAd]);
}

function birimTahmini($altKategori) {
    if (preg_match('/(Makarna|Bisküvi|Cips|Çikolata|Gofret|Kraker|Tablet|Mendil|Bez|Poşet|Streç|Folyo|Kağıt|Pil|Bant|Yufka|Lavaş)/iu', $altKategori)) return 'Paket';
    if (preg_match('/(Et|Kıyma|Kuşbaşı|Biftek|Tavuk|Hindi|Somon|Levrek|Çipura|Kalamar|Karides|Sucuk|Sosis|Salam|Pastırma|Kavurma|Füme|Peynir|Kaşar|Pirinç|Bulgur|Mercimek|Nohut|Fasulye|Un|Şeker|Tuz|Patates|Soğan|Meyve|Sebze)/iu', $altKategori)) return 'Kg';
    if (preg_match('/(Damacana|Teneke Yağ|Ayçiçek Yağı|Zeytinyağı|Mısır Özü Yağı)/iu', $altKategori)) return 'Litre';
    return 'Adet';
}

const TIP_ALANLARI = "id, name, default_unit, min_threshold";

function urunTipiOlustur($pdo, $ad, $kategori, $altKategori, $birim, $esik = 1.0) {
    $tip = ['id' => 'pt_' . uniqid(), 'name' => $ad, 'default_unit' => birimDogrula($birim), 'min_threshold' => max(0, (float)$esik)];
    $pdo->prepare("INSERT INTO product_types (id, name, category, category_id, sub_category, default_unit, min_threshold) VALUES (?, ?, ?, ?, ?, ?, ?)")
        ->execute([$tip['id'], $ad, $kategori, kategoriId($pdo, $kategori), $altKategori, $tip['default_unit'], $tip['min_threshold']]);
    return $tip;
}

// Kategorinin içindeki ürün tipi; yoksa null
function urunTipiBul($pdo, $kategori, $altKategori) {
    $stmt = $pdo->prepare("SELECT " . TIP_ALANLARI . " FROM product_types
        WHERE (category_id = ? OR category = ?) AND (name = ? OR sub_category = ?) ORDER BY (name = ?) DESC LIMIT 1");
    $stmt->execute([kategoriId($pdo, $kategori), $kategori, $altKategori, $altKategori, $altKategori]);
    return $stmt->fetch() ?: null;
}

// Hangi kategoride olursa olsun bu ada sahip ürün tipi; yoksa null
function urunTipiAdlaBul($pdo, $ad, $yalnizSahipsiz = false) {
    $stmt = $pdo->prepare("SELECT " . TIP_ALANLARI . " FROM product_types
        WHERE (name = ? OR sub_category = ?)" . ($yalnizSahipsiz ? " AND category_id IS NULL" : "") . " ORDER BY (name = ?) DESC LIMIT 1");
    $stmt->execute([$ad, $ad, $ad]);
    return $stmt->fetch() ?: null;
}

// Kategori + alt kategorinin ürün tipi. Kategori tanımlıysa ve tip yoksa oluşturulur.
// Aynı ad başka kategoride varsa o tip TAŞINMAZ ("Süt" hem İçecek hem Süt Ürünleri altında olabilir).
function urunTipiGetir($pdo, $kategori, $altKategori, $birim = null) {
    if ($altKategori === '') return null;
    $tip = urunTipiBul($pdo, $kategori, $altKategori);
    if ($tip) return $tip;

    $katId = kategoriId($pdo, $kategori);
    if ($katId === null) return urunTipiAdlaBul($pdo, $altKategori);

    $tip = urunTipiAdlaBul($pdo, $altKategori, true);
    if ($tip) {
        $pdo->prepare("UPDATE product_types SET category = ?, category_id = ? WHERE id = ?")->execute([$kategori, $katId, $tip['id']]);
        return $tip;
    }
    return urunTipiOlustur($pdo, $altKategori, $kategori, $altKategori, $birim ?? birimTahmini($altKategori));
}

// Ürün ekleme ve düzenleme formlarının ortak alanları (sütun => değer)
function urunFormundanOku($pdo, $post) {
    $metin = function($alan) use ($post) { return is_string($post[$alan] ?? null) ? trim($post[$alan]) : ''; };

    $kategori = $metin('category');
    $altKat   = $metin('sub_category');
    $acik     = isset($post['is_opened']);
    // Eşik cinsten gelir; yalnızca cinsi olmayan üründe formdaki değer geçerlidir
    $tip      = urunTipiGetir($pdo, $kategori, $altKat, birimDogrula($metin('unit')));

    return [
        'name'            => $metin('name'),
        'barcode'         => $metin('barcode') ?: null,
        'brand'           => isset($post['brand']) ? $metin('brand') : null,
        'product_type'    => $altKat,
        'product_type_id' => $tip['id'] ?? null,
        'category'        => $kategori,
        'category_id'     => kategoriId($pdo, $kategori),
        'sub_category'    => $altKat,
        'quantity'        => max(0, (float)str_replace(',', '.', $metin('quantity'))),
        'min_quantity'    => $tip ? (float)$tip['min_threshold'] : max(0, (float)($post['min_quantity'] ?? 1)),
        'unit'            => birimDogrula($metin('unit')),
        'cabinet_id'      => $metin('cabinet_id'),
        'shelf_location'  => isset($post['shelf_location']) ? $metin('shelf_location') : null,
        'purchase_date'   => $metin('purchase_date') ?: date('Y-m-d'),
        'expiry_date'     => $metin('expiry_date') ?: null,
        'is_opened'       => $acik ? 1 : 0,
        'opened_at'       => $acik ? ($metin('opened_at') ?: date('Y-m-d')) : null,
    ];
}

// Yeni ürün kaydı açar ve id'sini verir. $alanlar yalnızca kod içinde yazılmış sütun adlarını içermelidir.
function urunOlustur($pdo, array $alanlar) {
    static $sorgular = []; // Toplu eklemede aynı hazır sorgu yeniden kullanılır
    $alanlar += ['added_by_user_id' => $_SESSION['user_id'], 'category_id' => kategoriId($pdo, $alanlar['category'])];
    $alanlar = ['id' => uniqid('prod_')] + $alanlar;
    $sutunlar = implode(', ', array_keys($alanlar));
    if (!isset($sorgular[$sutunlar])) {
        $sorgular[$sutunlar] = $pdo->prepare("INSERT INTO products ($sutunlar) VALUES (" . implode(', ', array_fill(0, count($alanlar), '?')) . ")");
    }
    $sorgular[$sutunlar]->execute(array_values($alanlar));
    barkodKaydet($pdo, $alanlar);
    return $alanlar['id'];
}

function urunGuncelle($pdo, $id, array $alanlar) {
    $pdo->prepare("UPDATE products SET " . implode(', ', array_map(function($s) { return "$s = ?"; }, array_keys($alanlar))) . " WHERE id = ?")
        ->execute(array_merge(array_values($alanlar), [$id]));
    barkodKaydet($pdo, $alanlar);
}

// Aynı ürün mü? Barkod eşleşmesi yeterlidir; barkodlardan biri yoksa ad + marka + kategori aynı olmalıdır.
function ayniUrunKosulu(array $u) {
    $barkod = $u['barcode'] ?? null;
    $sql    = "(p.name = ? AND COALESCE(p.brand, '') = ? AND p.category = ?";
    $params = [$u['name'], (string)($u['brand'] ?? ''), $u['category']];
    if ($barkod === null) return ["$sql)", $params];
    return ["(p.barcode = ? OR ($sql AND p.barcode IS NULL)))", array_merge([$barkod], $params)];
}

// Ürün ekler. Aynı dolapta aynı ürün, aynı SKT ve birimle kapalı olarak varsa yeni satır açmaz, miktarı artırır.
// Aynı şehirde bitmiş (miktarı 0) kaydı varsa o kayıt yeniden kullanılır; "tükendi" uyarısı da böylece kapanır.
// Dönüş: ['id' => ..., 'birlesti' => bool, 'toplam' => son miktar]
function urunEkle($pdo, array $u) {
    list($ayni, $params) = ayniUrunKosulu($u);
    $raf = (string)($u['shelf_location'] ?? '');

    if (empty($u['is_opened'])) { // Açık paketler ayrı izlenir
        $stmt = $pdo->prepare("SELECT p.id, p.quantity FROM products p
            WHERE $ayni AND p.cabinet_id = ? AND p.unit = ? AND p.is_opened = 0 AND p.quantity > 0 AND p.expiry_date <=> ?
              AND (? = '' OR COALESCE(p.shelf_location, '') IN ('', ?))
            ORDER BY p.created_at LIMIT 1");
        $stmt->execute(array_merge($params, [$u['cabinet_id'], $u['unit'], $u['expiry_date'], $raf, $raf]));
        $mevcut = $stmt->fetch();
        if ($mevcut) {
            $pdo->prepare("UPDATE products SET quantity = quantity + ?, purchase_date = GREATEST(purchase_date, ?),
                    shelf_location = COALESCE(NULLIF(shelf_location, ''), ?), barcode = COALESCE(barcode, ?) WHERE id = ?")
                ->execute([$u['quantity'], $u['purchase_date'], $raf ?: null, $u['barcode'] ?? null, $mevcut['id']]);
            barkodKaydet($pdo, $u);
            return ['id' => $mevcut['id'], 'birlesti' => true, 'toplam' => (float)$mevcut['quantity'] + $u['quantity']];
        }
    }

    $stmt = $pdo->prepare("SELECT p.id FROM products p
        JOIN cabinets c ON p.cabinet_id = c.id JOIN rooms r ON c.room_id = r.id JOIN locations l ON r.location_id = l.id
        WHERE $ayni AND p.quantity <= 0 AND l.city_id = (SELECT l2.city_id FROM cabinets c2
            JOIN rooms r2 ON c2.room_id = r2.id JOIN locations l2 ON r2.location_id = l2.id WHERE c2.id = ?)
        ORDER BY (p.cabinet_id = ?) DESC, p.created_at LIMIT 1");
    $stmt->execute(array_merge($params, [$u['cabinet_id'], $u['cabinet_id']]));
    $id = $stmt->fetchColumn();
    if ($id) {
        urunGuncelle($pdo, $id, $u + ['category_id' => kategoriId($pdo, $u['category']), 'shelf_location' => null, 'is_opened' => 0, 'opened_at' => null]);
    } else {
        $id = urunOlustur($pdo, $u);
    }
    return ['id' => $id, 'birlesti' => false, 'toplam' => (float)$u['quantity']];
}
