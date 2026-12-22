<?php
require 'db.php';
girisKontrol();
require_once __DIR__ . '/uygulama/envanter.php';

// --- 1. SİLME İŞLEMİ ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['sil_urun_id'])) {
    csrfKontrol($_POST['csrf_token'] ?? '');
    
    $silId   = $_POST['sil_urun_id'];
    $isAdmin = ($_SESSION['role'] ?? '') === 'ADMIN';
    
    if ($isAdmin) {
        // Admin: Herhangi bir ürünü silebilir
        $stmt = $pdo->prepare("DELETE FROM products WHERE id = ?");
        $stmt->execute([$silId]);
    } else {
        // Normal kullanıcı: Yalnızca yetkili olduğu şehirdeki ürünleri silebilir (IDOR koruması)
        $stmt = $pdo->prepare("DELETE p FROM products p
            JOIN cabinets cab ON p.cabinet_id = cab.id
            JOIN rooms r ON cab.room_id = r.id
            JOIN locations l ON r.location_id = l.id
            JOIN user_city_assignments uca ON l.city_id = uca.city_id AND uca.user_id = ?
            WHERE p.id = ?");
        $stmt->execute([$_SESSION['user_id'], $silId]);
        
        if ($stmt->rowCount() === 0) {
            sistemLogla("IDOR Girişimi - Yetkisiz ürün silme: user={$_SESSION['user_id']}, product=$silId", 'SECURITY');
        }
    }
    
    header("Location: envanter.php?silindi=1");
    exit;
}

// --- 2. FİLTRELER ---
$isAdmin   = ($_SESSION['role'] ?? '') === 'ADMIN';
$userId    = $_SESSION['user_id'] ?? '';
$cityParam = $_SESSION['aktif_sehir_id'] ?? null;

// Adres çubuğundan dizi gelirse (?q[]=x) yok say
foreach (['q', 'cat', 'sub_cat', 'filter_location_id', 'filter_room_id', 'filter_cabinet_id', 'tukenen'] as $anahtar) {
    if (isset($_GET[$anahtar]) && !is_string($_GET[$anahtar])) unset($_GET[$anahtar]);
}

// --- 3. SAYFALI VERİ İSTEKLERİ ---
if (isset($_GET['veri'])) {
    envanterVeriYaniti($pdo, $_GET, $isAdmin, $userId, $cityParam);
}

// --- 4. SEÇENEKLER ---
$kategoriler = $pdo->query("SELECT DISTINCT category FROM products WHERE category IS NOT NULL AND category != '' ORDER BY category ASC")->fetchAll(PDO::FETCH_COLUMN);

// Alt Kategori Filtre Seçenekleri
$seciliKategori = $_GET['cat'] ?? '';
$seciliAltKategori = $_GET['sub_cat'] ?? '';
$altKategoriler = [];

if (!empty($seciliKategori)) {
    $stmtAlt = $pdo->prepare("SELECT DISTINCT name FROM product_types WHERE category = ? ORDER BY name ASC");
    $stmtAlt->execute([$seciliKategori]);
    $altKategoriler = $stmtAlt->fetchAll(PDO::FETCH_COLUMN);
    if (empty($altKategoriler)) {
        $stmtAlt2 = $pdo->prepare("SELECT DISTINCT sub_category FROM products WHERE category = ? AND sub_category IS NOT NULL AND sub_category != '' ORDER BY sub_category ASC");
        $stmtAlt2->execute([$seciliKategori]);
        $altKategoriler = $stmtAlt2->fetchAll(PDO::FETCH_COLUMN);
    }
} else {
    $altKategoriler = $pdo->query("SELECT DISTINCT sub_category FROM products WHERE sub_category IS NOT NULL AND sub_category != '' ORDER BY sub_category ASC")->fetchAll(PDO::FETCH_COLUMN);
}

// Transfer Modal Verileri & Şehir İzolasyonu
if (!$isAdmin) {
    $stmtSehir = $pdo->prepare("SELECT c.id, c.name FROM cities c JOIN user_city_assignments uca ON c.id = uca.city_id WHERE uca.user_id = ? ORDER BY c.name ASC");
    $stmtSehir->execute([$userId]);
    $sehirler_tr = $stmtSehir->fetchAll(PDO::FETCH_ASSOC);

    if (!empty($cityParam)) {
        $stmtL = $pdo->prepare("SELECT l.id, l.name, l.city_id FROM locations l WHERE l.city_id = ? AND l.city_id IN (SELECT city_id FROM user_city_assignments WHERE user_id = ?) ORDER BY l.name ASC");
        $stmtL->execute([$cityParam, $userId]);
        $mekanlar_tr = $stmtL->fetchAll(PDO::FETCH_ASSOC);

        $stmtR = $pdo->prepare("SELECT r.id, r.name, r.location_id FROM rooms r JOIN locations l ON r.location_id = l.id WHERE l.city_id = ? AND l.city_id IN (SELECT city_id FROM user_city_assignments WHERE user_id = ?) ORDER BY r.name ASC");
        $stmtR->execute([$cityParam, $userId]);
        $odalar_tr = $stmtR->fetchAll(PDO::FETCH_ASSOC);

        $stmtC = $pdo->prepare("SELECT c.id, c.name, c.room_id FROM cabinets c JOIN rooms r ON c.room_id = r.id JOIN locations l ON r.location_id = l.id WHERE l.city_id = ? AND l.city_id IN (SELECT city_id FROM user_city_assignments WHERE user_id = ?) ORDER BY c.name ASC");
        $stmtC->execute([$cityParam, $userId]);
        $dolaplar_tr = $stmtC->fetchAll(PDO::FETCH_ASSOC);

    } else {
        $stmtL = $pdo->prepare("SELECT l.id, l.name, l.city_id FROM locations l WHERE l.city_id IN (SELECT city_id FROM user_city_assignments WHERE user_id = ?) ORDER BY l.name ASC");
        $stmtL->execute([$userId]);
        $mekanlar_tr = $stmtL->fetchAll(PDO::FETCH_ASSOC);

        $stmtR = $pdo->prepare("SELECT r.id, r.name, r.location_id FROM rooms r JOIN locations l ON r.location_id = l.id WHERE l.city_id IN (SELECT city_id FROM user_city_assignments WHERE user_id = ?) ORDER BY r.name ASC");
        $stmtR->execute([$userId]);
        $odalar_tr = $stmtR->fetchAll(PDO::FETCH_ASSOC);

        $stmtC = $pdo->prepare("SELECT c.id, c.name, c.room_id FROM cabinets c JOIN rooms r ON c.room_id = r.id JOIN locations l ON r.location_id = l.id WHERE l.city_id IN (SELECT city_id FROM user_city_assignments WHERE user_id = ?) ORDER BY c.name ASC");
        $stmtC->execute([$userId]);
        $dolaplar_tr = $stmtC->fetchAll(PDO::FETCH_ASSOC);

    }
} else {
    // Admin
    $sehirler_tr = $pdo->query("SELECT id, name FROM cities ORDER BY name ASC")->fetchAll(PDO::FETCH_ASSOC);

    if (!empty($cityParam)) {
        $stmtL = $pdo->prepare("SELECT l.id, l.name, l.city_id FROM locations l LEFT JOIN cities c ON l.city_id = c.id WHERE l.city_id = ? ORDER BY l.name ASC");
        $stmtL->execute([$cityParam]);
        $mekanlar_tr = $stmtL->fetchAll(PDO::FETCH_ASSOC);

        $stmtR = $pdo->prepare("SELECT r.id, r.name, r.location_id FROM rooms r JOIN locations l ON r.location_id = l.id WHERE l.city_id = ? ORDER BY r.name ASC");
        $stmtR->execute([$cityParam]);
        $odalar_tr = $stmtR->fetchAll(PDO::FETCH_ASSOC);

        $stmtC = $pdo->prepare("SELECT c.id, c.name, c.room_id FROM cabinets c JOIN rooms r ON c.room_id = r.id JOIN locations l ON r.location_id = l.id WHERE l.city_id = ? ORDER BY c.name ASC");
        $stmtC->execute([$cityParam]);
        $dolaplar_tr = $stmtC->fetchAll(PDO::FETCH_ASSOC);

    } else {
        $mekanlar_tr = $pdo->query("SELECT l.id, l.name, l.city_id FROM locations l LEFT JOIN cities c ON l.city_id = c.id ORDER BY l.name ASC")->fetchAll(PDO::FETCH_ASSOC);
        $odalar_tr   = $pdo->query("SELECT r.id, r.name, r.location_id FROM rooms r JOIN locations l ON r.location_id = l.id ORDER BY r.name ASC")->fetchAll(PDO::FETCH_ASSOC);
        $dolaplar_tr = $pdo->query("SELECT c.id, c.name, c.room_id FROM cabinets c JOIN rooms r ON c.room_id = r.id JOIN locations l ON r.location_id = l.id ORDER BY c.name ASC")->fetchAll(PDO::FETCH_ASSOC);

    }
}
// Biten ürünler listede görünmez; ayrı görünümden incelenir veya silinir
list($sehirKosulu, $sehirParams) = gorunenSehirKosulu();
$stmtBiten = $pdo->prepare("SELECT COUNT(*) FROM products p JOIN cabinets c ON p.cabinet_id = c.id JOIN rooms r ON c.room_id = r.id
    JOIN locations l ON r.location_id = l.id WHERE p.quantity <= 0 AND $sehirKosulu");
$stmtBiten->execute($sehirParams);
$bitenSayisi = (int)$stmtBiten->fetchColumn();
$bitenGorunumu = !empty($_GET['tukenen']);

$sayfaDataTables = true;
require 'header.php';

?>

<div class="flex flex-col md:flex-row justify-between items-center mb-6 gap-4">
    <h2 class="text-2xl font-bold text-slate-800 dark:text-white transition-colors flex items-center gap-2">
        <?= $bitenGorunumu ? 'Tükenen Ürünler' : 'Stok Envanteri' ?>
        <?php if(isset($_SESSION['aktif_sehir_ad'])): ?>
            <span class="text-xs bg-blue-100 text-blue-800 px-2 py-1 rounded-full dark:bg-blue-900 dark:text-blue-300 font-normal">
                <?= htmlspecialchars($_SESSION['aktif_sehir_ad']) ?>
            </span>
        <?php endif; ?>
    </h2>
    <div class="flex items-center gap-2 flex-wrap justify-end">
        <button type="button" id="btnCinsOzetiAc" class="bg-indigo-50 hover:bg-indigo-100 text-indigo-700 dark:bg-indigo-900/30 dark:text-indigo-300 dark:hover:bg-indigo-900/50 px-3 py-2 rounded-lg transition items-center gap-2 flex text-sm font-bold border border-indigo-200 dark:border-indigo-800 shadow-sm" title="Evdeki Tüm Ürün Cinslerinin Toplam Stok Durumu">
            <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20.59 13.41l-7.17 7.17a2 2 0 0 1-2.83 0L2 12V2h10l8.59 8.59a2 2 0 0 1 0 2.82z"/><line x1="7" y1="7" x2="7.01" y2="7"/></svg>
            <span>🏷️ Cins Özeti</span>
        </button>
        <?php if ($bitenGorunumu): ?>
            <a href="envanter.php" class="bg-slate-800 text-white px-3 py-2 rounded-lg text-sm font-bold">← Envantere Dön</a>
        <?php elseif ($bitenSayisi > 0): ?>
            <a href="envanter.php?tukenen=1" class="bg-slate-100 hover:bg-slate-200 text-slate-700 dark:bg-slate-700 dark:text-slate-200 dark:hover:bg-slate-600 px-3 py-2 rounded-lg transition text-sm font-bold border border-slate-200 dark:border-slate-600 shadow-sm" title="Biten ürünler: artık almayacaklarınızı buradan silebilirsiniz">Tükenenler (<?= $bitenSayisi ?>)</a>
        <?php endif; ?>
        <a href="excel-export.php" class="bg-slate-100 hover:bg-slate-200 text-slate-700 dark:bg-slate-700 dark:text-slate-200 dark:hover:bg-slate-600 px-3 py-2 rounded-lg transition items-center gap-2 flex text-sm font-bold border border-slate-200 dark:border-slate-600 shadow-sm" title="Envanteri İndir (CSV)">
            <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
            <span class="hidden md:inline">İndir</span>
        </a>
        <a href="excel-import.php" class="bg-slate-100 hover:bg-slate-200 text-slate-700 dark:bg-slate-700 dark:text-slate-200 dark:hover:bg-slate-600 px-3 py-2 rounded-lg transition items-center gap-2 flex text-sm font-bold border border-slate-200 dark:border-slate-600 shadow-sm" title="Excel'den Yükle">
            <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="17 8 12 3 7 8"/><line x1="12" y1="3" x2="12" y2="15"/></svg>
            <span class="hidden md:inline">Yükle</span>
        </a>
        <a href="urun-ekle.php" class="hidden md:flex bg-blue-600 text-white px-4 py-2 rounded-lg hover:bg-blue-700 transition items-center gap-2 shadow-lg shadow-blue-500/30 text-sm font-bold">
            + Yeni Ürün
        </a>
        <a href="toplu-ekle.php" class="hidden md:flex bg-green-600 text-white px-4 py-2 rounded-lg hover:bg-green-700 transition items-center gap-2 shadow-lg shadow-green-500/30 text-sm font-bold">
            <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
            Toplu Ekle
        </a>
    </div>
</div>

<div class="bg-white dark:bg-slate-800 rounded-xl shadow-sm border border-slate-200 dark:border-slate-700 mb-6 transition-colors overflow-hidden">
    <details class="group">
        <summary class="flex justify-between items-center p-4 cursor-pointer bg-slate-50 dark:bg-slate-700/50">
            <span class="font-bold text-slate-700 dark:text-slate-300 flex items-center gap-2">
                <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polygon points="22 3 2 3 10 12.46 10 19 14 21 14 12.46 22 3"/></svg>
                Arama ve Filtreleme
            </span>
            <span class="transition group-open:rotate-180">
                <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="6 9 12 15 18 9"/></svg>
            </span>
        </summary>
        
        <div class="p-5 border-t border-slate-200 dark:border-slate-700">
            <form method="GET" class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 lg:grid-cols-6 gap-4">
                <div class="sm:col-span-2 md:col-span-3 lg:col-span-6 relative">
                    <input type="text" name="q" value="<?= htmlspecialchars($_GET['q'] ?? '') ?>" placeholder="Ürün adı veya marka ara..." class="w-full pl-10 p-3 border rounded-lg focus:ring-2 focus:ring-blue-500 text-sm dark:bg-slate-900 dark:border-slate-600 dark:text-white transition-colors">
                    <svg class="absolute left-3 top-3.5 text-slate-400 w-5 h-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                </div>

                <div>
                    <label class="block text-xs font-bold text-slate-500 dark:text-slate-400 mb-1">Kategori</label>
                    <select name="cat" id="filter_cat" class="w-full p-2.5 border rounded-lg text-sm dark:bg-slate-700 dark:border-slate-600 dark:text-white">
                        <option value="">Tümü</option>
                        <?php foreach($kategoriler as $k): ?>
                            <option value="<?= htmlspecialchars($k) ?>" <?= ($seciliKategori == $k) ? 'selected' : '' ?>><?= htmlspecialchars($k) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div>
                    <label class="block text-xs font-bold text-slate-500 dark:text-slate-400 mb-1">Alt Kategori (Cins)</label>
                    <select name="sub_cat" id="filter_sub_cat" class="w-full p-2.5 border rounded-lg text-sm dark:bg-slate-700 dark:border-slate-600 dark:text-white">
                        <option value="">Tümü</option>
                        <?php foreach($altKategoriler as $ak): ?>
                            <option value="<?= htmlspecialchars($ak) ?>" <?= ($seciliAltKategori == $ak) ? 'selected' : '' ?>><?= htmlspecialchars($ak) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div>
                    <label class="block text-xs font-bold text-slate-500 dark:text-slate-400 mb-1">Mekan</label>
                    <select name="filter_location_id" id="filter_location" class="w-full p-2.5 border rounded-lg text-sm dark:bg-slate-700 dark:border-slate-600 dark:text-white">
                        <option value="">Tümü</option>
                        <?php foreach($mekanlar_tr as $m): ?>
                            <option value="<?= htmlspecialchars($m['id']) ?>" <?= (isset($_GET['filter_location_id']) && $_GET['filter_location_id'] == $m['id']) ? 'selected' : '' ?>><?= htmlspecialchars($m['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div>
                    <label class="block text-xs font-bold text-slate-500 dark:text-slate-400 mb-1">Oda</label>
                    <select name="filter_room_id" id="filter_room" class="w-full p-2.5 border rounded-lg text-sm dark:bg-slate-700 dark:border-slate-600 dark:text-white">
                        <option value="">Tümü</option>
                        <?php 
                        $cur_loc = $_GET['filter_location_id'] ?? null;
                        $filt_rooms = $cur_loc ? array_filter($odalar_tr, fn($r)=>$r['location_id']==$cur_loc) : $odalar_tr;
                        foreach($filt_rooms as $o): ?>
                            <option value="<?= htmlspecialchars($o['id']) ?>" <?= (isset($_GET['filter_room_id']) && $_GET['filter_room_id'] == $o['id']) ? 'selected' : '' ?>><?= htmlspecialchars($o['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div>
                    <label class="block text-xs font-bold text-slate-500 dark:text-slate-400 mb-1">Dolap</label>
                    <select name="filter_cabinet_id" id="filter_cabinet" class="w-full p-2.5 border rounded-lg text-sm dark:bg-slate-700 dark:border-slate-600 dark:text-white">
                        <option value="">Tümü</option>
                        <?php 
                        $cur_room = $_GET['filter_room_id'] ?? null;
                        $filt_cabs = $cur_room ? array_filter($dolaplar_tr, fn($c)=>$c['room_id']==$cur_room) : $dolaplar_tr;
                        foreach($filt_cabs as $c): ?>
                            <option value="<?= htmlspecialchars($c['id']) ?>" <?= (isset($_GET['filter_cabinet_id']) && $_GET['filter_cabinet_id'] == $c['id']) ? 'selected' : '' ?>><?= htmlspecialchars($c['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="flex items-end">
                    <button type="submit" class="bg-slate-800 dark:bg-slate-600 text-white px-6 py-2.5 rounded-lg hover:bg-slate-700 dark:hover:bg-slate-500 text-sm font-bold w-full transition shadow-md">
                        Sonuçları Getir
                    </button>
                </div>
            </form>
        </div>
    </details>
</div>

<div class="hidden md:block bg-white dark:bg-slate-800 rounded-xl shadow-sm border border-slate-200 dark:border-slate-700 transition-colors p-2">
    <table id="urunTablosu" class="w-full text-sm text-left text-slate-600 dark:text-slate-300">
        <thead class="text-xs text-slate-400 dark:text-slate-500 uppercase bg-slate-50 dark:bg-slate-700/50">
            <tr>
                <th class="px-4 py-3">Durum</th>
                <th class="px-4 py-3">Ürün</th>
                <th class="px-4 py-3">Konum</th>
                <th class="px-4 py-3">Miktar</th>
                <th class="px-4 py-3">SKT</th>
                <th class="px-4 py-3 text-right">İşlem</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-slate-100 dark:divide-slate-700">
        </tbody>
    </table>
</div>

<div class="md:hidden space-y-4">
    <div id="mobilListe" class="space-y-4"></div>
    <button type="button" id="btnDahaFazla" class="hidden w-full py-3 bg-slate-100 dark:bg-slate-700 text-slate-700 dark:text-slate-200 rounded-xl font-bold text-sm">Daha Fazla Göster</button>
    <div id="mobilBos" class="hidden text-center p-8 text-slate-400 dark:text-slate-500">
        <div class="text-4xl mb-2">📦</div>
        Ürün bulunamadı.
    </div>
</div>

<div id="transferModal" class="hidden fixed inset-0 z-50 overflow-y-auto bg-black bg-opacity-75 backdrop-blur-sm transition-opacity duration-300">
    <div class="flex items-center justify-center min-h-screen p-4">
        <div class="bg-white dark:bg-slate-800 rounded-xl shadow-2xl w-full max-w-md transform transition-all border border-slate-200 dark:border-slate-700">
            <div class="p-6">
                <h3 class="text-xl font-bold text-blue-600 dark:text-blue-400 mb-4 border-b dark:border-slate-700 pb-2 flex items-center gap-2">
                    <span>⇄</span> <span id="modalProductName">Ürün Transferi</span>
                </h3>
                <form id="transferForm" class="space-y-4">
                    <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                    <input type="hidden" id="modalProductId" name="id">

                    <div class="bg-slate-50 dark:bg-slate-700/50 p-3 rounded text-sm text-slate-700 dark:text-slate-300 flex items-center gap-2">
                        <span class="text-lg">📍</span>
                        <span id="currentLocationText" class="font-medium"></span>
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-slate-500 dark:text-slate-400 mb-1">Transfer Miktarı (<span id="maxQtyText"></span>)</label>
                        <input type="number" id="transferAmount" name="amount" step="0.01" required min="0.01" class="w-full p-3 border rounded-lg dark:bg-slate-700 dark:border-slate-600 dark:text-white font-bold text-lg">
                    </div>

                    <div class="grid grid-cols-2 gap-3">
                        <div><label class="text-[10px] uppercase font-bold text-slate-400">Hedef Şehir</label><select id="targetCity" class="w-full p-2 border rounded dark:bg-slate-700 dark:border-slate-600 dark:text-white text-sm"></select></div>
                        <div><label class="text-[10px] uppercase font-bold text-slate-400">Hedef Mekan</label><select id="targetLocation" class="w-full p-2 border rounded dark:bg-slate-700 dark:border-slate-600 dark:text-white text-sm"></select></div>
                        <div><label class="text-[10px] uppercase font-bold text-slate-400">Hedef Oda</label><select id="targetRoom" class="w-full p-2 border rounded dark:bg-slate-700 dark:border-slate-600 dark:text-white text-sm"></select></div>
                        <div><label class="text-[10px] uppercase font-bold text-slate-400">Hedef Dolap</label><select id="targetCabinet" class="w-full p-2 border rounded dark:bg-slate-700 dark:border-slate-600 dark:text-white text-sm"></select></div>
                    </div>

                    <div id="targetShelfContainer" class="mt-2 hidden">
                        <label class="block text-xs font-bold text-green-600 dark:text-green-400 mb-1">Raf/Bölüm</label>
                        <select id="targetShelf" class="w-full p-2 border-2 rounded border-green-200 dark:border-green-800 bg-green-50 dark:bg-green-900/20 text-green-800 dark:text-green-300"></select>
                    </div>

                    <div class="flex justify-end gap-3 pt-4">
                        <button type="button" id="btnTransferCancel" class="px-4 py-2.5 text-sm rounded-lg hover:bg-slate-100 dark:hover:bg-slate-700 text-slate-600 dark:text-slate-300 transition font-medium">İptal</button>
                        <button type="button" id="btnTransferSubmit" class="px-6 py-2.5 text-sm rounded-lg bg-blue-600 hover:bg-blue-700 text-white font-bold shadow-lg shadow-blue-500/30 transition">Onayla</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<!-- ── CİNS BAZLI STOK ÖZETİ MODALI ───────────────────────────────────── -->
<div id="cinsOzetModal" class="hidden fixed inset-0 z-50 overflow-y-auto bg-black bg-opacity-75 backdrop-blur-sm transition-opacity duration-300">
    <div class="flex items-center justify-center min-h-screen p-4">
        <div class="bg-white dark:bg-slate-800 rounded-xl shadow-2xl w-full max-w-2xl transform transition-all border border-slate-200 dark:border-slate-700">
            <div class="p-6">
                <div class="flex justify-between items-center mb-4 pb-3 border-b dark:border-slate-700">
                    <h3 class="text-xl font-bold text-slate-800 dark:text-white flex items-center gap-2">
                        🏷️ Ürün Cinsi Stok Durumu (Ev Geneli)
                    </h3>
                    <button type="button" id="btnCinsModalKapat" class="text-slate-400 hover:text-slate-600 dark:hover:text-slate-200 text-2xl font-bold">&times;</button>
                </div>

                <p class="text-xs text-slate-500 dark:text-slate-400 mb-4">
                    Farklı marka ve dolaplardaki aynı cins ürünler (örn: Basmati Pirinç, Taze Kaşar) burada ev geneli olarak toplanır.
                </p>

                <div id="cinsOzetIcerik" class="text-center py-8 text-slate-400">Yükleniyor...</div>

                <div class="mt-4 pt-3 border-t dark:border-slate-700 flex justify-between items-center text-xs">
                    <span class="text-slate-400">Yeni ürün eklerken ürün tipleri otomatik listelenir.</span>
                    <button type="button" class="cins-modal-kapat px-4 py-2 bg-slate-100 dark:bg-slate-700 text-slate-700 dark:text-slate-200 rounded font-medium hover:bg-slate-200">
                        Kapat
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>

<script nonce="<?= $cspNonce ?>">
const SAYFA = <?= jsVeri([
    'sehirler' => $sehirler_tr,
    'mekanlar' => $mekanlar_tr,
    'odalar' => $odalar_tr,
    'dolaplar' => $dolaplar_tr,
    'tabloDili' => varlik('assets/vendor/datatables/tr.json'),
]) ?>;
</script>
<script src="<?= varlik('assets/js/sayfalar/envanter.js') ?>"></script>
</body>
</html>