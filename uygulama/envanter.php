<?php
// uygulama/envanter.php - Envanter listesinin sorguları ve satır görünümleri
// (envanter.php bunları hem sayfada hem ?veri= isteklerinde kullanır)

// Konum yetkisi ve sayfa filtrelerine göre [FROM ... WHERE ... , parametreler]
function envanterFiltresi($istek, $isAdmin, $userId, $cityParam) {
    $fromSQL = "FROM products p
            LEFT JOIN cabinets c ON p.cabinet_id = c.id
            LEFT JOIN rooms r ON c.room_id = r.id
            LEFT JOIN locations l ON r.location_id = l.id
            WHERE p.quantity " . (empty($istek['tukenen']) ? '> 0' : '<= 0'); // Biten ürünler yalnızca "Tükenenler" görünümünde
    $params = [];

    if (!$isAdmin) {
        $fromSQL .= " AND l.city_id IN (SELECT city_id FROM user_city_assignments WHERE user_id = ?)";
        $params[] = $userId;
    }
    if (!empty($cityParam)) {
        $fromSQL .= " AND l.city_id = ?";
        $params[] = $cityParam;
    }

    if (!empty($istek['q'])) {
        $fromSQL .= " AND (p.name LIKE ? OR p.brand LIKE ? OR p.product_type LIKE ?)";
        $term = likeKacir($istek['q']);
        array_push($params, $term, $term, $term);
    }
    if (!empty($istek['cat'])) { $fromSQL .= " AND p.category = ?"; $params[] = $istek['cat']; }
    if (!empty($istek['sub_cat'])) {
        $fromSQL .= " AND (p.sub_category = ? OR p.product_type = ?)";
        array_push($params, $istek['sub_cat'], $istek['sub_cat']);
    }
    if (!empty($istek['filter_location_id'])) { $fromSQL .= " AND l.id = ?"; $params[] = $istek['filter_location_id']; }
    if (!empty($istek['filter_room_id']))     { $fromSQL .= " AND r.id = ?"; $params[] = $istek['filter_room_id']; }
    if (!empty($istek['filter_cabinet_id']))  { $fromSQL .= " AND c.id = ?"; $params[] = $istek['filter_cabinet_id']; }

    return [$fromSQL, $params];
}

// Sayfalı veri isteklerini JSON olarak yanıtlar ve çıkar.
// Sayfa ürünleri HTML içine gömmez; masaüstü tablosu ve mobil kartlar parça parça buradan ister.
function envanterVeriYaniti($pdo, $istek, $isAdmin, $userId, $cityParam) {
    list($fromSQL, $params) = envanterFiltresi($istek, $isAdmin, $userId, $cityParam);

    session_write_close();
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');

    $kolonlar = "p.id, p.name, p.brand, p.category, p.sub_category, p.product_type, p.quantity, p.unit, p.expiry_date, p.cabinet_id,
        l.name AS loc_name, r.name AS room_name, c.name AS cab_name, l.city_id, r.location_id, c.room_id";
    // Tarihi olanlar (en acil en üstte), sonra süresizler
    $sktSirasi = "(p.expiry_date IS NULL) ASC, p.expiry_date ASC, p.id ASC";

    $say = function($sql, $degerler) use ($pdo) {
        $stmt = $pdo->prepare("SELECT COUNT(*) $sql");
        $stmt->execute($degerler);
        return (int)$stmt->fetchColumn();
    };
    $getir = function($sql, $degerler, $sirala, $adet, $atla) use ($pdo, $kolonlar) {
        $stmt = $pdo->prepare("SELECT $kolonlar $sql ORDER BY $sirala LIMIT " . (int)$adet . " OFFSET " . (int)$atla);
        $stmt->execute($degerler);
        return $stmt->fetchAll();
    };

    if ($istek['veri'] === 'kart') {
        $adet   = 20;
        $atla   = max(0, (int)($istek['atla'] ?? 0));
        $satirlar = $getir($fromSQL, $params, $sktSirasi, $adet + 1, $atla); // +1: devamı var mı?
        $devam  = count($satirlar) > $adet;
        echo json_encode([
            'html'  => implode('', array_map('mobilKart', array_slice($satirlar, 0, $adet))),
            'devam' => $devam,
            'atla'  => $atla + $adet
        ], JSON_INVALID_UTF8_SUBSTITUTE);
        exit;
    }

    if ($istek['veri'] === 'cins') {
        // Sayfadaki filtrelerden bağımsız: yetkili / aktif konumdaki tüm stok
        $kosul = [];
        $cinsParams = [];
        if (!$isAdmin) {
            $kosul[] = "l.city_id IN (SELECT city_id FROM user_city_assignments WHERE user_id = ?)";
            $cinsParams[] = $userId;
        }
        if (!empty($cityParam)) {
            $kosul[] = "l.city_id = ?";
            $cinsParams[] = $cityParam;
        }
        $stmt = $pdo->prepare("SELECT pt.id, pt.name, pt.category, pt.sub_category, pt.default_unit, pt.min_threshold,
                COALESCE(s.toplam_stok, 0) AS toplam_stok, COALESCE(s.paket_sayisi, 0) AS paket_sayisi, COALESCE(s.kayit_sayisi, 0) AS kayit_sayisi
            FROM product_types pt
            LEFT JOIN (
                SELECT prod.product_type_id, SUM(prod.quantity) AS toplam_stok, COUNT(*) AS kayit_sayisi, COUNT(CASE WHEN prod.quantity > 0 THEN 1 END) AS paket_sayisi
                FROM products prod
                JOIN cabinets c ON prod.cabinet_id = c.id
                JOIN rooms r ON c.room_id = r.id
                JOIN locations l ON r.location_id = l.id
                " . ($kosul ? 'WHERE ' . implode(' AND ', $kosul) : '') . "
                GROUP BY prod.product_type_id
            ) s ON s.product_type_id = pt.id
            ORDER BY pt.category ASC, pt.name ASC");
        $stmt->execute($cinsParams);
        echo json_encode(['html' => cinsOzetiHtml($stmt->fetchAll(), azalanSehirler(azalanStoklar($pdo)))], JSON_INVALID_UTF8_SUBSTITUTE);
        exit;
    }

    // DataTables sunucu taraflı protokolü
    $toplam = $say($fromSQL, $params);
    $filtreli = $toplam;

    $arama = $istek['search']['value'] ?? '';
    $arama = is_string($arama) ? trim(mb_substr($arama, 0, 100, 'UTF-8')) : '';
    if ($arama !== '') {
        // Tabloda görünen her şeyde arar (ad, marka, kategori, konum, miktar, tarih, durum)
        $aranan = "CONCAT_WS(' ', p.name, p.brand, p.category, p.sub_category, p.product_type, l.name, r.name, c.name,
            CONCAT(TRIM(TRAILING '.' FROM TRIM(TRAILING '0' FROM p.quantity)), ' ', p.unit),
            DATE_FORMAT(p.expiry_date, '%d.%m.%Y'),
            CASE WHEN p.expiry_date IS NULL THEN 'Süresiz SKT Yok'
                 WHEN p.expiry_date < CURRENT_DATE THEN 'Geçmiş'
                 WHEN p.expiry_date <= DATE_ADD(CURRENT_DATE, INTERVAL 7 DAY) THEN 'Kritik'
                 WHEN p.expiry_date <= DATE_ADD(CURRENT_DATE, INTERVAL 30 DAY) THEN 'Yakın'
                 ELSE 'Güvenli' END)";
        foreach (array_slice(preg_split('/\s+/u', $arama), 0, 6) as $kelime) {
            $fromSQL .= " AND $aranan LIKE ?";
            $params[] = likeKacir($kelime);
        }
        $filtreli = $say($fromSQL, $params);
    }

    $yon = ($istek['order'][0]['dir'] ?? 'asc') === 'desc' ? 'DESC' : 'ASC';
    $siralamalar = [
        1 => "p.name $yon",
        2 => "l.name $yon, r.name $yon, c.name $yon",
        3 => "p.quantity $yon",
    ];
    $sktYonlu  = "(p.expiry_date IS NULL) $yon, p.expiry_date $yon"; // Durum ve SKT sütunları
    $sirala    = ($siralamalar[(int)($istek['order'][0]['column'] ?? 4)] ?? $sktYonlu) . ", p.id ASC";
    $adet      = min(100, max(1, (int)($istek['length'] ?? 25)));

    echo json_encode([
        'draw'            => (int)($istek['draw'] ?? 0),
        'recordsTotal'    => $toplam,
        'recordsFiltered' => $filtreli,
        'data'            => array_map('tabloSatiri', $getir($fromSQL, $params, $sirala, $adet, max(0, (int)($istek['start'] ?? 0))))
    ], JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

function hesaplaDurum($urun) {
    if ((float)$urun['quantity'] <= 0) {
        return [
            'risk' => 'tukendi',
            'badge' => '<span class="bg-slate-200 text-slate-700 dark:bg-slate-700 dark:text-slate-300 px-2 py-0.5 rounded text-[10px] font-bold uppercase">Tükendi</span>',
            'tarih' => '<span class="text-slate-400 text-xs italic">Stokta yok</span>',
            'tarih_kisa' => 'Stokta yok'
        ];
    }
    if (empty($urun['expiry_date'])) {
        return [
            'risk' => 'safe',
            'badge' => '<span class="bg-gray-100 text-gray-600 dark:bg-gray-700 dark:text-gray-300 px-2 py-0.5 rounded text-[10px] font-bold uppercase">Süresiz</span>',
            'tarih' => '<span class="text-slate-400 text-xs italic">SKT Yok</span>',
            'tarih_kisa' => 'Süresiz'
        ];
    }
    
    $bugun = strtotime('today');$skt = strtotime($urun['expiry_date']);$fark = (int)round(($skt -$bugun) / 86400);
    $tarihYazi = date('d.m.Y',$skt);
    
    if ($fark < 0) {$badge = '<span class="bg-red-100 text-red-700 dark:bg-red-900/50 dark:text-red-300 px-2 py-0.5 rounded text-[10px] font-bold uppercase">Geçmiş</span>';
        $kisa = "<span class='text-red-600 font-bold'>$tarihYazi (" . abs($fark) . " gün geçti)</span>";
        $risk = 'expired';
    } elseif ($fark <= 7) {$badge = '<span class="bg-orange-100 text-orange-700 dark:bg-orange-900/50 dark:text-orange-300 px-2 py-0.5 rounded text-[10px] font-bold uppercase">Kritik</span>';
        $kisa = "<span class='text-orange-600 font-bold'>$tarihYazi ($fark gün kaldı)</span>";
        $risk = 'critical';
    } elseif ($fark <= 30) {$badge = '<span class="bg-yellow-100 text-yellow-700 dark:bg-yellow-900/50 dark:text-yellow-300 px-2 py-0.5 rounded text-[10px] font-bold uppercase">Yakın</span>';
        $kisa = "<span class='text-yellow-600 font-medium'>$tarihYazi ($fark gün)</span>";
        $risk = 'warning';
    } else {
        $badge = '<span class="bg-green-100 text-green-700 dark:bg-green-900/50 dark:text-green-300 px-2 py-0.5 rounded text-[10px] font-bold uppercase">Güvenli</span>';
        $kisa = "<span class='text-slate-600 dark:text-slate-400'>$tarihYazi</span>";
        $risk = 'safe';
    }
    
    return ['risk'=>$risk, 'badge'=>$badge, 'tarih'=>$kisa, 'tarih_kisa'=>$kisa];
}

// Transfer penceresinin ihtiyaç duyduğu alanlar (data-json özniteliği)
function transferVerisi($urun) {
    $alanlar = array_intersect_key($urun, array_flip(['id', 'quantity', 'unit', 'name', 'city_id', 'location_id', 'room_id', 'cabinet_id']));
    return htmlspecialchars(json_encode($alanlar, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE), ENT_QUOTES, 'UTF-8');
}

// Masaüstü tablosunun bir satırı (6 hücre)
function tabloSatiri($urun) {
    $durumHtml    = hesaplaDurum($urun);
    $id           = htmlspecialchars($urun['id']);
    $transferVeri = transferVerisi($urun);
    $hucreler     = [];
    ob_start(); ?><?= $durumHtml['badge'] ?><?php $hucreler[] = trim(ob_get_clean());
    ob_start(); ?><div class="font-bold text-slate-800 dark:text-slate-200"><?= htmlspecialchars($urun['name']) ?></div>
                    <div class="text-xs text-slate-400"><?= htmlspecialchars($urun['brand'] ?? '') ?></div>
                    <div class="flex items-center gap-1.5 flex-wrap mt-1">
                        <span class="text-[10px] text-blue-500 dark:text-blue-400">
                            <?= htmlspecialchars($urun['category']) ?><?= !empty($urun['sub_category']) ? ' &rsaquo; ' . htmlspecialchars($urun['sub_category']) : '' ?>
                        </span>
                        <?php if(!empty($urun['product_type']) && $urun['product_type'] !== $urun['sub_category']): ?>
                            <span class="inline-flex items-center text-[10px] font-semibold bg-indigo-50 dark:bg-indigo-950/50 text-indigo-700 dark:text-indigo-300 border border-indigo-200 dark:border-indigo-800 px-1.5 py-0.5 rounded">
                                🏷️ <?= htmlspecialchars($urun['product_type']) ?>
                            </span>
                        <?php endif; ?>
                    </div><?php $hucreler[] = trim(ob_get_clean());
    ob_start(); ?><div class="font-medium text-slate-700 dark:text-slate-300"><?= htmlspecialchars($urun['loc_name'] ?? '') ?> &rsaquo; <?= htmlspecialchars($urun['room_name'] ?? '') ?></div>
                    <div class="text-slate-500"><?= htmlspecialchars($urun['cab_name'] ?? '') ?></div><?php $hucreler[] = trim(ob_get_clean());
    ob_start(); ?><div class="flex items-center gap-2">
                        <button type="button" class="btn-tuket w-6 h-6 rounded bg-red-100 text-red-600 hover:bg-red-500 hover:text-white flex items-center justify-center font-bold" data-id="<?= $id ?>">-</button>
                        <span id="qty_desk_<?= $id ?>" class="font-bold"><?= (float)$urun['quantity'] . ' ' . htmlspecialchars($urun['unit']) ?></span>
                        <button type="button" class="btn-transfer w-6 h-6 rounded bg-blue-100 text-blue-600 hover:bg-blue-500 hover:text-white flex items-center justify-center font-bold" data-json="<?= $transferVeri ?>">⇄</button>
                    </div><?php $hucreler[] = trim(ob_get_clean());
    ob_start(); ?><?= $durumHtml['tarih'] ?><?php $hucreler[] = trim(ob_get_clean());
    ob_start(); ?><a href="urun-duzenle.php?id=<?= $id ?>" class="text-blue-600 hover:underline text-xs mr-2 font-bold">DÜZENLE</a>
                    <form method="POST" class="inline delete-form">
                        <?php echo csrfAlaniniEkle(); ?>
                        <input type="hidden" name="sil_urun_id" value="<?= $id ?>">
                        <button class="text-red-500 hover:underline text-xs font-bold">SİL</button>
                    </form><?php $hucreler[] = trim(ob_get_clean());
    return $hucreler;
}

// Mobil görünümün bir kartı
function mobilKart($urun) {
    $durumHtml    = hesaplaDurum($urun);
    $id           = htmlspecialchars($urun['id']);
    $transferVeri = transferVerisi($urun);
    $cardBorder   = 'border-l-4 ' . ([
        'expired' => 'border-l-red-500', 'critical' => 'border-l-orange-500', 'warning' => 'border-l-yellow-500', 'tukendi' => 'border-l-slate-400',
    ][$durumHtml['risk']] ?? 'border-l-green-500');
    ob_start(); ?>
        <div class="bg-white dark:bg-slate-800 rounded-xl shadow-sm border border-slate-200 dark:border-slate-700 p-4 relative <?= $cardBorder ?>">
            
            <div class="flex justify-between items-start mb-2">
                <div>
                    <h3 class="font-bold text-slate-800 dark:text-white text-lg leading-tight">
                        <?= htmlspecialchars($urun['name']) ?>
                    </h3>
                    <?php if(!empty($urun['brand'])): ?>
                        <p class="text-xs text-slate-500 dark:text-slate-400 font-medium"><?= htmlspecialchars($urun['brand']) ?></p>
                    <?php endif; ?>
                </div>
                <div class="text-right">
                    <span id="qty_mob_<?= $id ?>" class="block font-bold text-lg text-slate-700 dark:text-slate-200">
                        <?= (float)$urun['quantity'] ?> <span class="text-xs font-normal"><?= htmlspecialchars($urun['unit']) ?></span>
                    </span>
                </div>
            </div>

            <div class="flex flex-wrap gap-2 text-xs mb-4">
                <span class="bg-slate-100 dark:bg-slate-700 text-slate-600 dark:text-slate-300 px-2 py-1 rounded flex items-center gap-1">
                    🏠 <?= htmlspecialchars($urun['room_name'] ?? '') ?> &rsaquo; <?= htmlspecialchars($urun['cab_name'] ?? '') ?>
                </span>
                <span class="bg-blue-50 dark:bg-blue-900/30 text-blue-600 dark:text-blue-300 px-2 py-1 rounded">
                    <?= htmlspecialchars($urun['category']) ?><?= !empty($urun['sub_category']) ? ' &rsaquo; ' . htmlspecialchars($urun['sub_category']) : '' ?>
                </span>
                <?php if(!empty($urun['product_type']) && $urun['product_type'] !== $urun['sub_category']): ?>
                    <span class="bg-indigo-50 dark:bg-indigo-900/40 text-indigo-700 dark:text-indigo-300 border border-indigo-200 dark:border-indigo-800 px-2 py-1 rounded font-medium">
                        🏷️ <?= htmlspecialchars($urun['product_type']) ?>
                    </span>
                <?php endif; ?>
                <?= $durumHtml['badge'] ?>
            </div>

            <div class="flex items-center justify-between border-t border-slate-100 dark:border-slate-700 pt-3 mt-2">
                <div class="text-xs text-slate-500 dark:text-slate-400">
                    <span class="block text-[10px] uppercase tracking-wide opacity-70">Son Kullanma</span>
                    <?= $durumHtml['tarih_kisa'] ?>
                </div>

                <div class="flex gap-1">
                    <button type="button" class="btn-tuket h-9 w-9 flex items-center justify-center rounded-lg bg-red-50 text-red-600 dark:bg-red-900/20 dark:text-red-400 hover:bg-red-100 border border-red-200 dark:border-red-800 transition" data-id="<?= $id ?>">
                        <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M5 12h14"/></svg>
                    </button>
                    
                    <button type="button" class="btn-transfer h-9 w-9 flex items-center justify-center rounded-lg bg-blue-50 text-blue-600 dark:bg-blue-900/20 dark:text-blue-400 hover:bg-blue-100 border border-blue-200 dark:border-blue-800 transition" 
                            data-json="<?= $transferVeri ?>">
                        <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M17 4v16M3 8h10M3 16h10m4-8 4 4-4 4"/></svg>
                    </button>

                    <a href="urun-duzenle.php?id=<?= $id ?>" class="h-9 w-9 flex items-center justify-center rounded-lg bg-orange-50 text-orange-600 dark:bg-orange-900/20 dark:text-orange-400 hover:bg-orange-100 border border-orange-200 dark:border-orange-800 transition">
                        <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M17 3a2.828 2.828 0 1 1 4 4L7.5 20.5 2 22l1.5-5.5L17 3z"/></svg>
                    </a>

                    <form method="POST" class="delete-form inline">
                        <?php echo csrfAlaniniEkle(); ?>
                        <input type="hidden" name="sil_urun_id" value="<?= $id ?>">
                        <button type="submit" class="h-9 w-9 flex items-center justify-center rounded-lg bg-slate-100 text-slate-600 dark:bg-slate-700 dark:text-slate-400 hover:bg-slate-200 border border-slate-200 dark:border-slate-600 transition">
                            <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="3 6 5 6 21 6"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/><line x1="10" y1="11" x2="10" y2="17"/><line x1="14" y1="11" x2="14" y2="17"/></svg>
                        </button>
                    </form>
                </div>
            </div>
        </div>
<?php
    return ob_get_clean();
}

// "Cins Özeti" penceresinin içeriği (pencere açılınca istenir)
function cinsOzetiHtml($cinsOzetleri, $azalanlar) {
    ob_start(); ?>
                <?php if(empty($cinsOzetleri)): ?>
                    <div class="text-center py-8 text-slate-400">
                        Henüz tanımlanmış ürün cinsi bulunmuyor. Ürün eklerken "Ürün Tipi" seçerek oluşturabilirsiniz.
                    </div>
                <?php else: ?>
                    <div class="overflow-x-auto max-h-96 overflow-y-auto">
                        <table class="w-full text-left text-sm">
                            <thead class="bg-slate-50 dark:bg-slate-700/50 text-xs font-bold uppercase text-slate-500 dark:text-slate-400 sticky top-0">
                                <tr>
                                    <th class="p-3">Cins Adı</th>
                                    <th class="p-3">Kategori</th>
                                    <th class="p-3 text-center">Toplam Stok</th>
                                    <th class="p-3 text-center">Eşik</th>
                                    <th class="p-3 text-center">Durum</th>
                                    <th class="p-3 text-right">İşlem</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100 dark:divide-slate-700">
                                <?php foreach($cinsOzetleri as $co): 
                                    $toplam = (float)$co['toplam_stok'];
                                    $esik   = (float)$co['min_threshold'];
                                    $durum = !$co['kayit_sayisi']
                                        ? '<span class="text-[10px] text-slate-400">Kayıt yok</span>'
                                        : (($toplam <= 0) 
                                        ? '<span class="px-2 py-0.5 rounded text-[10px] font-bold bg-red-100 text-red-700 dark:bg-red-900/50 dark:text-red-300">TÜKENDİ</span>' 
                                        : (isset($azalanlar[$co['id']]) 
                                            ? '<span class="px-2 py-0.5 rounded text-[10px] font-bold bg-amber-100 text-amber-700 dark:bg-amber-900/50 dark:text-amber-300" title="' . htmlspecialchars($azalanlar[$co['id']]) . '">AZALDI</span>' 
                                            : '<span class="px-2 py-0.5 rounded text-[10px] font-bold bg-green-100 text-green-700 dark:bg-green-900/50 dark:text-green-300">YETERLİ</span>'));
                                ?>
                                    <tr class="hover:bg-slate-50 dark:hover:bg-slate-700/30">
                                        <td class="p-3 font-bold text-slate-800 dark:text-slate-200">
                                            <?= htmlspecialchars($co['name']) ?>
                                            <span class="block text-[11px] font-normal text-slate-400"><?= $co['paket_sayisi'] ?> paket</span>
                                        </td>
                                        <td class="p-3 text-xs text-slate-500">
                                            <?= htmlspecialchars($co['category']) ?>
                                            <?php if($co['sub_category']): ?>
                                                <span class="text-slate-400">&rsaquo; <?= htmlspecialchars($co['sub_category']) ?></span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="p-3 text-center font-bold text-slate-700 dark:text-slate-200">
                                            <?= $toplam ?> <?= htmlspecialchars($co['default_unit']) ?>
                                        </td>
                                        <td class="p-3 text-center text-xs text-slate-400">
                                            Min: <?= $esik ?> <?= htmlspecialchars($co['default_unit']) ?>
                                        </td>
                                        <td class="p-3 text-center">
                                            <?= $durum ?>
                                        </td>
                                        <td class="p-3 text-right">
                                            <a href="envanter.php?q=<?= urlencode($co['name']) ?>" class="text-xs text-blue-600 dark:text-blue-400 font-bold hover:underline">
                                                Filtrele →
                                            </a>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
<?php
    return ob_get_clean();
}
