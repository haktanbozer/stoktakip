<?php
require 'db.php';
girisKontrol();
require_once __DIR__ . '/uygulama/rapor.php';

// CSP Nonce Kontrolü
$cspNonce =$cspNonce ?? '';

// Verileri Çek
$joinSQL = "LEFT JOIN cabinets c ON p.cabinet_id = c.id 
            LEFT JOIN rooms r ON c.room_id = r.id 
            LEFT JOIN locations l ON r.location_id = l.id";
$whereSQL = "WHERE 1=1";
$params = [];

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

$sql = "SELECT p.id, p.name, p.barcode, p.category, p.sub_category, p.product_type, p.quantity, p.unit, p.purchase_date, p.expiry_date, p.is_opened 
        FROM products p $joinSQL $whereSQL AND p.quantity > 0
        ORDER BY CASE WHEN p.expiry_date IS NULL THEN 1 ELSE 0 END ASC, p.expiry_date ASC";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$urunler =$stmt->fetchAll(PDO::FETCH_ASSOC);

// --- İSTATİSTİK HESAPLAMA ---
$toplamUrun = count($urunler);
$bugunTs = strtotime('today');
$bugun = $bugunTs;

$riskStats = ['expired' => 0, 'critical' => 0, 'warning' => 0, 'safe' => 0];
$yasStats  = ['new' => 0, 'stable' => 0, 'old' => 0];
list($toplamCesit, $catStats) = kategoriDagilimi($urunler);
$azalanStokSayisi = count(azalanStoklar($pdo));

foreach ($urunler as $u) {
    // Risk Analizi
    if (empty($u['expiry_date'])) {
        $riskStats['safe']++;
    } else {
        $skt = strtotime($u['expiry_date']);
        $kalanGun = (int)round(($skt - $bugunTs) / 86400);
        
        if ($kalanGun < 0) $riskStats['expired']++;
        elseif ($kalanGun <= 7) $riskStats['critical']++;
        elseif ($kalanGun <= 30) $riskStats['warning']++;
        else $riskStats['safe']++;
    }

    // Stok Yaşı
    if (!empty($u['purchase_date'])) {
        $alim = strtotime($u['purchase_date']);
        $stokGun = (int)round(abs($bugunTs - $alim) / 86400);
        if ($stokGun <= 30) $yasStats['new']++;
        elseif ($stokGun <= 90) $yasStats['stable']++;
        else $yasStats['old']++;
    }
}

require 'header.php';
?>

<div class="flex flex-col md:flex-row gap-6 items-start">
    <?php require 'sidebar.php'; ?>

    <div class="flex-1 w-full">
        <div class="flex justify-between items-center mb-6">
            <div>
                <h2 class="text-2xl font-bold text-slate-800 dark:text-white transition-colors">Envanter Raporu</h2>
                <p class="text-sm text-slate-500 dark:text-slate-400">
                    Konum: <?= htmlspecialchars($_SESSION['aktif_sehir_ad'] ?? 'Tüm Lokasyonlar') ?>
                </p>
            </div>
            <button type="button" id="btnPdf" class="bg-red-600 hover:bg-red-700 text-white px-6 py-3 rounded-lg transition flex items-center gap-2 shadow-lg shadow-red-500/30 font-bold text-sm">
                <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
                PDF İndir
            </button>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 gap-6" id="report-preview">
            
            <!-- 1. Risk Analizi -->
            <div class="bg-white dark:bg-slate-800 p-6 rounded-xl shadow border border-slate-200 dark:border-slate-700 transition-colors">
                <h3 class="font-bold text-lg text-slate-700 dark:text-white mb-4">1. Son Kullanma Tarihi Durumu</h3>
                <div class="flex h-4 rounded-full overflow-hidden mb-4 bg-slate-100 dark:bg-slate-700">
                    <?php if($toplamUrun > 0): ?>
                        <div style="width: <?= ($riskStats['expired']/$toplamUrun)*100 ?>%" class="bg-red-500" title="Süresi Geçmiş"></div>
                        <div style="width: <?= ($riskStats['critical']/$toplamUrun)*100 ?>%" class="bg-orange-500" title="Kritik (7 Gün)"></div>
                        <div style="width: <?= ($riskStats['warning']/$toplamUrun)*100 ?>%" class="bg-yellow-400" title="Yaklaşan (30 Gün)"></div>
                        <div style="width: <?= ($riskStats['safe']/$toplamUrun)*100 ?>%" class="bg-green-500" title="Güvenli"></div>
                    <?php endif; ?>
                </div>
                <div class="grid grid-cols-2 gap-2 text-sm text-slate-600 dark:text-slate-300">
                    <div class="flex items-center gap-2"><span class="w-3 h-3 rounded-full bg-red-500"></span> Geçmiş: <b><?= $riskStats['expired'] ?></b></div>
                    <div class="flex items-center gap-2"><span class="w-3 h-3 rounded-full bg-orange-500"></span> Kritik (≤7 Gün): <b><?= $riskStats['critical'] ?></b></div>
                    <div class="flex items-center gap-2"><span class="w-3 h-3 rounded-full bg-yellow-400"></span> Yaklaşan (≤30 Gün): <b><?= $riskStats['warning'] ?></b></div>
                    <div class="flex items-center gap-2"><span class="w-3 h-3 rounded-full bg-green-500"></span> Güvenli: <b><?= $riskStats['safe'] ?></b></div>
                </div>
            </div>

            <!-- 2. Stok Devir Hızı -->
            <div class="bg-white dark:bg-slate-800 p-6 rounded-xl shadow border border-slate-200 dark:border-slate-700 transition-colors">
                <h3 class="font-bold text-lg text-slate-700 dark:text-white mb-4">2. Bekleme Süresi (Stok Yaşı)</h3>
                <div class="flex h-4 rounded-full overflow-hidden mb-4 bg-slate-100 dark:bg-slate-700">
                    <?php if($toplamUrun > 0): ?>
                        <div style="width: <?= ($yasStats['new']/$toplamUrun)*100 ?>%" class="bg-blue-400" title="Yeni (0-30 Gün)"></div>
                        <div style="width: <?= ($yasStats['stable']/$toplamUrun)*100 ?>%" class="bg-purple-400" title="Orta (1-3 Ay)"></div>
                        <div style="width: <?= ($yasStats['old']/$toplamUrun)*100 ?>%" class="bg-slate-400" title="Eski (>3 Ay)"></div>
                    <?php endif; ?>
                </div>
                <div class="grid grid-cols-2 gap-2 text-sm text-slate-600 dark:text-slate-300">
                    <div class="flex items-center gap-2"><span class="w-3 h-3 rounded-full bg-blue-400"></span> Yeni (0-30 Gün): <b><?= $yasStats['new'] ?></b></div>
                    <div class="flex items-center gap-2"><span class="w-3 h-3 rounded-full bg-purple-400"></span> Orta (1-3 Ay): <b><?= $yasStats['stable'] ?></b></div>
                    <div class="flex items-center gap-2"><span class="w-3 h-3 rounded-full bg-slate-400"></span> Uzun Süreli (>3 Ay): <b><?= $yasStats['old'] ?></b></div>
                    <div class="flex items-center gap-2"><span class="w-3 h-3 rounded-full bg-rose-500"></span> Azalan/Biten: <b><?= $azalanStokSayisi ?></b></div>
                </div>
            </div>

            <!-- 3. Kategori ve Cins Dağılımı -->
            <div class="bg-white dark:bg-slate-800 p-6 rounded-xl shadow border border-slate-200 dark:border-slate-700 transition-colors">
                <div class="flex justify-between items-start gap-3 mb-4">
                    <div>
                        <h3 class="font-bold text-lg text-slate-700 dark:text-white">3. Kategori ve Cins Dağılımı</h3>
                        <p class="text-xs text-slate-400">Toplam <?= $toplamCesit ?> çeşit ürün. Kategoriye tıklayınca cinsleri açılır.</p>
                    </div>
                    <button type="button" id="btnTumunuAc" class="text-xs bg-slate-100 dark:bg-slate-700 hover:bg-indigo-50 dark:hover:bg-slate-600 text-indigo-600 dark:text-indigo-400 px-3 py-1.5 rounded-lg font-semibold transition border border-slate-200 dark:border-slate-600 whitespace-nowrap">Tümünü Aç</button>
                </div>
                <div id="kategoriListesi" class="max-h-96 overflow-y-auto divide-y divide-slate-100 dark:divide-slate-700 text-sm">
                    <?php foreach ($catStats as $cat => $k): ?>
                    <details class="group">
                        <summary class="flex items-center gap-2 p-2.5 cursor-pointer list-none hover:bg-slate-50 dark:hover:bg-slate-700/50">
                            <span class="text-slate-400 transition-transform group-open:rotate-90">›</span>
                            <span class="font-semibold text-slate-800 dark:text-white flex-1"><?= htmlspecialchars($cat) ?></span>
                            <span class="font-bold text-slate-700 dark:text-slate-200 whitespace-nowrap"><?= $k['cesit'] ?> çeşit</span>
                            <span class="text-slate-400 w-14 text-right">%<?= number_format($k['cesit'] / $toplamCesit * 100, 1) ?></span>
                        </summary>
                        <div class="ml-6 mb-2 pl-3 border-l-2 border-indigo-400 space-y-1">
                            <?php foreach ($k['subs'] as $cins => $c): ?>
                            <div class="flex justify-between gap-3 text-xs py-1 text-slate-600 dark:text-slate-300">
                                <b><?= htmlspecialchars($cins) ?></b>
                                <span class="text-right"><?= $c['cesit'] ?> çeşit · <b class="text-indigo-700 dark:text-indigo-300"><?= htmlspecialchars(miktarMetni($c['miktarlar'])) ?></b></span>
                            </div>
                            <?php endforeach; ?>
                        </div>
                    </details>
                    <?php endforeach; ?>
                    <?php if (!$catStats): ?><p class="p-2 text-slate-400">Stokta ürün yok.</p><?php endif; ?>
                </div>
            </div>

            <!-- 4. Acil Tüketilmesi Gerekenler -->
            <div class="bg-white dark:bg-slate-800 p-6 rounded-xl shadow border border-slate-200 dark:border-slate-700 transition-colors">
                <h3 class="font-bold text-lg text-red-600 dark:text-red-400 mb-4">4. Acil Tüketilmesi Gerekenler (≤30 Gün)</h3>
                <ul class="text-sm space-y-2 max-h-60 overflow-y-auto">
                    <?php 
                    $sayac = 0;
                    foreach($urunler as$u): 
                        if(empty($u['expiry_date'])) continue;
                        
                        $kalan = (int)round((strtotime($u['expiry_date']) - $bugunTs) / 86400);
                        if($kalan > 30) continue; 
                        $sayac++;
                    ?>
                    <li class="flex justify-between border-b dark:border-slate-700 pb-1 text-slate-700 dark:text-slate-300">
                        <span>
                            <b><?= htmlspecialchars($u['name']) ?></b>
                            <?php if(!empty($u['is_opened'])): ?>
                                <span class="text-[10px] bg-amber-100 text-amber-800 px-1 py-0.5 rounded font-bold">Açık</span>
                            <?php endif; ?>
                        </span>
                        <span class="<?= $kalan < 0 ? 'text-red-600 font-bold' : ($kalan <= 7 ? 'text-orange-500 font-bold' : 'text-yellow-600') ?>">
                            <?= $kalan < 0 ? abs($kalan) . ' Gün Geçti' : $kalan . ' Gün Kaldı' ?>
                        </span>
                    </li>
                    <?php endforeach; ?>
                    <?php if($sayac == 0): ?>
                        <li class="text-slate-400 dark:text-slate-500">Riskli ürün bulunmuyor.</li>
                    <?php endif; ?>
                </ul>
            </div>

        </div>
    </div>
</div>

<script nonce="<?= $cspNonce ?>">
const SAYFA = <?= jsVeri([
    'toplam' => (int)$toplamUrun,
    'risk' => $riskStats,
    'yas' => $yasStats,
    'toplamCesit' => $toplamCesit,
    'kategoriler' => (object)array_map(function($k) {
        return ['cesit' => $k['cesit'], 'subs' => (object)array_map(function($c) {
            return ['cesit' => $c['cesit'], 'kayit' => $c['kayit'], 'miktar' => miktarMetni($c['miktarlar'])];
        }, $k['subs'])];
    }, $catStats),
    'konum' => $_SESSION['aktif_sehir_ad'] ?? 'Tum Lokasyonlar',
]) ?>;
</script>
<script src="<?= varlik('assets/js/sayfalar/rapor.js') ?>"></script>
</body>
</html>