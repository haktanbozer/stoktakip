<?php
require 'db.php';
girisKontrol();

// CSP Nonce Kontrolü
$cspNonce =$cspNonce ?? '';

// --- VERİ HAZIRLIĞI ---
$joinSQL = "LEFT JOIN cabinets c ON p.cabinet_id = c.id 
            LEFT JOIN rooms r ON c.room_id = r.id 
            LEFT JOIN locations l ON r.location_id = l.id";
$whereSQL = "WHERE 1=1";
$params = [];

// Şehir Filtresi ve Yetki Kontrolü
if (($_SESSION['role'] ?? '') !== 'ADMIN') {
    if (!empty($_SESSION['aktif_sehir_id'])) {
        $whereSQL .= " AND l.city_id = ? AND l.city_id IN (SELECT city_id FROM user_city_assignments WHERE user_id = ?)";
        $params[] = $_SESSION['aktif_sehir_id'];
        $params[] = $_SESSION['user_id'];
    } else {
        $whereSQL .= " AND l.city_id IN (SELECT city_id FROM user_city_assignments WHERE user_id = ?)";
        $params[] = $_SESSION['user_id'];
    }
} elseif (!empty($_SESSION['aktif_sehir_id'])) {
    $whereSQL .= " AND l.city_id = ?";
    $params[] = $_SESSION['aktif_sehir_id'];
}

// 1. TÜM ÜRÜNLERİ ÇEK
$sql = "SELECT p.id, p.name, p.brand, p.category, p.quantity, p.unit,
               p.purchase_date, p.expiry_date, l.name as loc_name, r.name as room_name, c.name as cab_name 
        FROM products p $joinSQL $whereSQL AND p.quantity > 0
        ORDER BY CASE WHEN p.expiry_date IS NULL THEN 1 ELSE 0 END ASC, p.expiry_date ASC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$tumUrunler =$stmt->fetchAll(PDO::FETCH_ASSOC);

// 2. İSTATİSTİKLER
$toplamUrun       = count($tumUrunler);
$bugun            = strtotime('today');
$riskStats        = ['expired' => 0, 'critical' => 0, 'warning' => 0, 'safe' => 0];
$catStats         = [];
$yasGruplari      = ['0-30 Gün' => 0, '1-3 Ay' => 0, '3-6 Ay' => 0, '> 6 Ay' => 0];
$kritikSktSayisi  = 0;
$azalanStokSayisi = count(azalanStoklar($pdo));
$yaklasanlar      = [];

foreach ($tumUrunler as $urun) {
    $miktar  = (float)$urun['quantity'];

    // A. Risk Analizi (SKT)
    if (empty($urun['expiry_date'])) {$riskStats['safe']++;
    } else {
        $skt      = strtotime($urun['expiry_date']);$kalanGun = (int)round(($skt -$bugun) / 86400);

        if      ($kalanGun < 0)$riskStats['expired']++;
        elseif  ($kalanGun <= 7)$riskStats['critical']++;
        elseif  ($kalanGun <= 30)$riskStats['warning']++;
        else                      $riskStats['safe']++;

        if ($kalanGun <= 90) {$kritikSktSayisi++;
            $urun['kalan_gun'] =$kalanGun;
            $yaklasanlar[] =$urun;
        }
    }

    // B. Kategori Analizi
    $cat =$urun['category'] ?? 'Diğer';
    if (!isset($catStats[$cat])) $catStats[$cat] = 0;
    $catStats[$cat]++;

    // C. Stok Yaşı
    if (!empty($urun['purchase_date'])) {$alim     = strtotime($urun['purchase_date']);$gecenGun = (int)round(abs($bugun -$alim) / 86400);
        if      ($gecenGun <= 30)$yasGruplari['0-30 Gün']++;
        elseif  ($gecenGun <= 90)$yasGruplari['1-3 Ay']++;
        elseif  ($gecenGun <= 180)$yasGruplari['3-6 Ay']++;
        else                       $yasGruplari['> 6 Ay']++;
    }
}

// Yaklaşanları en acile göre sırala ve ilk 10'unu al
usort($yaklasanlar, fn($a,$b) => $a['kalan_gun'] <=>$b['kalan_gun']);
$yaklasanlar = array_slice($yaklasanlar, 0, 10);

// 3. ODA VE DOLAP VERİLERİ
$filterPart   = "";
$filterParams = [];

if (($_SESSION['role'] ?? '') !== 'ADMIN') {
    if (!empty($_SESSION['aktif_sehir_id'])) {
        $filterPart   = "AND l.city_id = ? AND l.city_id IN (SELECT city_id FROM user_city_assignments WHERE user_id = ?)";
        $filterParams = [$_SESSION['aktif_sehir_id'], $_SESSION['user_id']];
    } else {
        $filterPart   = "AND l.city_id IN (SELECT city_id FROM user_city_assignments WHERE user_id = ?)";
        $filterParams = [$_SESSION['user_id']];
    }
} elseif (!empty($_SESSION['aktif_sehir_id'])) {
    $filterPart   = "AND l.city_id = ?";
    $filterParams = [$_SESSION['aktif_sehir_id']];
}

$odaSQL = "SELECT r.name as oda_adi, COUNT(c.id) as dolap_sayisi 
           FROM rooms r 
           JOIN locations l ON r.location_id = l.id 
           LEFT JOIN cabinets c ON c.room_id = r.id 
           WHERE 1=1 $filterPart
           GROUP BY r.id 
           ORDER BY dolap_sayisi DESC";
$stmt = $pdo->prepare($odaSQL);
$stmt->execute($filterParams);
$odaVerileri =$stmt->fetchAll(PDO::FETCH_KEY_PAIR);

$dolapSQL = "SELECT c.name as dolap_adi, COUNT(p.id) as urun_sayisi 
             FROM cabinets c
             JOIN rooms r ON c.room_id = r.id
             JOIN locations l ON r.location_id = l.id
             LEFT JOIN products p ON p.cabinet_id = c.id AND p.quantity > 0
             WHERE 1=1 $filterPart
             GROUP BY c.id 
             ORDER BY urun_sayisi DESC 
             LIMIT 10";
$stmt = $pdo->prepare($dolapSQL);
$stmt->execute($filterParams);
$dolapVerileri =$stmt->fetchAll(PDO::FETCH_KEY_PAIR);

require 'header.php';
?>

<div class="mb-6">
    <h2 class="text-2xl font-bold text-slate-800 dark:text-white transition-colors">
        Genel Bakış
        <span class="text-sm font-normal text-slate-500 dark:text-slate-400 ml-2">
            (<?= htmlspecialchars($_SESSION['aktif_sehir_ad'] ?? 'Tüm Şehirler') ?>)
        </span>
    </h2>
</div>

<!-- ÜST KARTLAR (4 Sütun) -->
<div class="grid grid-cols-2 md:grid-cols-4 gap-4 mb-8">
    <!-- Toplam ürün -->
    <div class="bg-white dark:bg-slate-800 p-4 md:p-6 rounded-xl shadow-sm border border-slate-200 dark:border-slate-700 flex items-center gap-4 transition-colors">
        <div class="p-3 bg-blue-100 dark:bg-blue-900/30 text-blue-600 dark:text-blue-400 rounded-lg shrink-0">
            <svg xmlns="http://www.w3.org/2000/svg" class="w-6 h-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <path d="m7.5 4.27 9 5.15"/>
                <path d="M21 8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16Z"/>
                <path d="m3.3 7 8.7 5 8.7-5"/>
                <path d="M12 22v-9.99"/>
            </svg>
        </div>
        <div class="min-w-0">
            <p class="text-xs md:text-sm text-slate-500 dark:text-slate-400 truncate">Toplam Ürün</p>
            <h3 class="text-xl md:text-2xl font-bold text-slate-800 dark:text-white"><?= $toplamUrun ?></h3>
        </div>
    </div>

    <!-- Kritik SKT -->
    <div class="bg-white dark:bg-slate-800 p-4 md:p-6 rounded-xl shadow-sm border border-slate-200 dark:border-slate-700 flex items-center gap-4 transition-colors">
        <div class="p-3 bg-orange-100 dark:bg-orange-900/30 text-orange-600 dark:text-orange-400 rounded-lg shrink-0">
           <svg xmlns="http://www.w3.org/2000/svg" class="w-6 h-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
               <path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3Z"/>
               <path d="M12 9v4"/>
               <path d="M12 17h.01"/>
           </svg>
        </div>
        <div class="min-w-0">
            <p class="text-xs md:text-sm text-slate-500 dark:text-slate-400 truncate">Kritik SKT (<3 Ay)</p>
            <h3 class="text-xl md:text-2xl font-bold text-slate-800 dark:text-white"><?= $kritikSktSayisi ?></h3>
        </div>
    </div>

    <!-- Azalan / Biten Stok Kartı -->
    <div class="bg-white dark:bg-slate-800 p-4 md:p-6 rounded-xl shadow-sm border border-slate-200 dark:border-slate-700 flex items-center gap-4 transition-colors">
        <div class="p-3 bg-red-100 dark:bg-red-900/30 text-red-600 dark:text-red-400 rounded-lg shrink-0">
            <svg xmlns="http://www.w3.org/2000/svg" class="w-6 h-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <circle cx="9" cy="21" r="1"/>
                <circle cx="20" cy="21" r="1"/>
                <path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"/>
            </svg>
        </div>
        <div class="min-w-0">
            <p class="text-xs md:text-sm text-slate-500 dark:text-slate-400 truncate">Azalan / Biten</p>
            <h3 class="text-xl md:text-2xl font-bold text-slate-800 dark:text-white"><?= $azalanStokSayisi ?></h3>
        </div>
    </div>
    
    <!-- PDF Rapor Kartı -->
    <div id="pdfCard"
         class="bg-white dark:bg-slate-800 p-4 md:p-6 rounded-xl shadow-sm border border-slate-200 dark:border-slate-700 
                flex items-center gap-4 cursor-pointer hover:bg-slate-50 dark:hover:bg-slate-700 transition 
                group relative overflow-hidden text-slate-800 dark:text-white">
        
        <div class="p-3 bg-emerald-100 dark:bg-emerald-900/30 text-emerald-600 dark:text-emerald-400 rounded-lg shrink-0">
           <svg xmlns="http://www.w3.org/2000/svg" class="w-6 h-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
               <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/>
               <polyline points="7 10 12 15 17 10"/>
               <line x1="12" y1="15" x2="12" y2="3"/>
           </svg>
        </div>
        <div class="min-w-0">
            <p class="text-xs md:text-sm text-slate-500 dark:text-slate-400">Detaylı Rapor</p>
            <h3 class="text-lg md:text-xl font-bold">PDF İndir</h3>
        </div>
    </div>
</div>

<!-- GRAFİKLER 1. SATIR -->
<div class="grid grid-cols-1 md:grid-cols-2 gap-4 md:gap-6 mb-6">
    <div class="bg-white dark:bg-slate-800 p-4 md:p-5 rounded-xl shadow-sm border border-slate-200 dark:border-slate-700 transition-colors">
        <h4 class="font-bold text-slate-700 dark:text-slate-200 mb-3 md:mb-4 text-xs md:text-sm uppercase tracking-wider flex items-center gap-2">
            📊 Kategori Dağılımı
        </h4>
        <div class="h-56 md:h-60 relative"><canvas id="catChart"></canvas></div>
    </div>
    <div class="bg-white dark:bg-slate-800 p-4 md:p-5 rounded-xl shadow-sm border border-slate-200 dark:border-slate-700 transition-colors">
        <h4 class="font-bold text-slate-700 dark:text-slate-200 mb-3 md:mb-4 text-xs md:text-sm uppercase tracking-wider flex items-center gap-2">
            ⏳ Stok Yaş Analizi
        </h4>
        <div class="h-56 md:h-60 relative"><canvas id="ageChart"></canvas></div>
    </div>
</div>

<!-- GRAFİKLER 2. SATIR -->
<div class="grid grid-cols-1 md:grid-cols-2 gap-4 md:gap-6 mb-8">
    <div class="bg-white dark:bg-slate-800 p-4 md:p-5 rounded-xl shadow-sm border border-slate-200 dark:border-slate-700 transition-colors">
        <h4 class="font-bold text-slate-700 dark:text-slate-200 mb-3 md:mb-4 text-xs md:text-sm uppercase tracking-wider flex items-center gap-2">
            🏠 Odalardaki Dolap Sayısı
        </h4>
        <div class="h-56 md:h-60 relative"><canvas id="odaChart"></canvas></div>
    </div>
    <div class="bg-white dark:bg-slate-800 p-4 md:p-5 rounded-xl shadow-sm border border-slate-200 dark:border-slate-700 transition-colors">
        <h4 class="font-bold text-slate-700 dark:text-slate-200 mb-3 md:mb-4 text-xs md:text-sm uppercase tracking-wider flex items-center gap-2">
            📦 Dolap Doluluk Oranları (Top 10)
        </h4>
        <div class="h-56 md:h-60 relative"><canvas id="dolapChart"></canvas></div>
    </div>
</div>

<!-- YAKLAŞAN SKT TABLOSU -->
<div class="bg-white dark:bg-slate-800 rounded-xl shadow-sm border border-slate-200 dark:border-slate-700 overflow-hidden transition-colors">
    <div class="p-4 border-b border-slate-100 dark:border-slate-700 bg-slate-50 dark:bg-slate-700/50 flex justify-between items-center">
        <h3 class="font-semibold text-slate-700 dark:text-slate-200 text-sm md:text-base">
            ⚠️ Son Kullanma Tarihi En Yakın Ürünler (İlk 10)
        </h3>
        <a href="envanter.php" class="text-xs text-blue-600 dark:text-blue-400 font-bold hover:underline">Tümünü Gör →</a>
    </div>
    <div class="overflow-x-auto">
        <table class="w-full min-w-[600px] text-sm text-left text-slate-600 dark:text-slate-300">
            <thead class="text-xs text-slate-400 dark:text-slate-500 uppercase bg-slate-50 dark:bg-slate-700">
                <tr>
                    <th class="px-4 md:px-6 py-3">Ürün</th>
                    <th class="px-4 md:px-6 py-3">Kategori</th>
                    <th class="px-4 md:px-6 py-3">Mevcut Stok</th>
                    <th class="px-4 md:px-6 py-3">Tarih</th>
                    <th class="px-4 md:px-6 py-3">Kalan Süre</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100 dark:divide-slate-700">
                <?php if (empty($yaklasanlar)): ?>
                    <tr>
                        <td colspan="5" class="px-4 md:px-6 py-4 text-center text-slate-400 dark:text-slate-500">
                            Riskli (3 aydan az kalan) ürün yok.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach($yaklasanlar as $urun):$kalanGun     = $urun['kalan_gun'];$renk        = $kalanGun < 7 ? 'text-red-600 dark:text-red-400 font-bold' : 'text-orange-500 dark:text-orange-400 font-medium';$tarihGoster = date('d.m.Y', strtotime($urun['expiry_date']));$durumGoster = $kalanGun < 0 ? abs($kalanGun) . ' Gün Geçti' : $kalanGun . ' Gün Kaldı';
                    ?>
                    <tr class="hover:bg-slate-50 dark:hover:bg-slate-700/50 transition-colors">
                        <td class="px-4 md:px-6 py-4 font-medium text-slate-800 dark:text-slate-200">
                            <?= htmlspecialchars($urun['name']) ?>
                            <?php if(!empty($urun['is_opened'])): ?>
                                <span class="inline-block text-[10px] bg-amber-100 dark:bg-amber-900/50 text-amber-800 dark:text-amber-300 px-1.5 py-0.5 rounded font-bold ml-1">Açık</span>
                            <?php endif; ?>
                            <span class="text-xs text-slate-400 dark:text-slate-500 block">
                                <?= htmlspecialchars($urun['brand'] ?? '') ?>
                            </span>
                        </td>
                        <td class="px-4 md:px-6 py-4"><?= htmlspecialchars($urun['category']) ?></td>
                        <td class="px-4 md:px-6 py-4 font-bold"><?= (float)$urun['quantity'] . ' ' .$urun['unit'] ?></td>
                        <td class="px-4 md:px-6 py-4"><?= $tarihGoster ?></td>
                        <td class="px-4 md:px-6 py-4 <?= $renk ?>"><?= $durumGoster ?></td>
                    </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<script src="<?= varlik('assets/vendor/chart.umd.min.js') ?>"></script>

<script nonce="<?= $cspNonce ?>">
const SAYFA = <?= jsVeri([
    'kategoriler' => (object)$catStats,
    'yaslar' => $yasGruplari,
    'odalar' => (object)$odaVerileri,
    'dolaplar' => (object)$dolapVerileri,
    'toplam' => (int)$toplamUrun,
    'risk' => $riskStats,
    'konum' => $_SESSION['aktif_sehir_ad'] ?? 'Tüm Lokasyonlar',
]) ?>;
</script>
<script src="<?= varlik('assets/js/sayfalar/ozet.js') ?>"></script>
</body>
</html>