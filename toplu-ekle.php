<?php
// toplu-ekle.php - Marketten Dönünce Hızlı Toplu Ürün Ekleme (Modernize Edilmiş)
require 'db.php';
girisKontrol();
require_once __DIR__ . '/uygulama/konum.php';
require_once __DIR__ . '/uygulama/urun.php';

if (!isset($cspNonce)) { $cspNonce = ''; }

if (!function_exists('turkceSirala')) {
    function turkceSirala(&$array) {
        $harfler = ['ç'=>'c', 'ğ'=>'g', 'ı'=>'i', 'i'=>'ia', 'ö'=>'o', 'ş'=>'s', 'ü'=>'u', 'Ç'=>'C', 'Ğ'=>'G', 'İ'=>'I', 'Ö'=>'O', 'Ş'=>'S', 'Ü'=>'U'];
        usort($array, function($a, $b) use ($harfler) {
            $aTr = strtr($a, $harfler);
            $bTr = strtr($b, $harfler);
            return strcasecmp($aTr, $bTr);
        });
    }
}

$sehirler = kullaniciSehirleri($pdo);
$kategoriler = $pdo->query("SELECT * FROM categories ORDER BY name ASC")->fetchAll(PDO::FETCH_ASSOC);
$aktifSehirId = $_SESSION['aktif_sehir_id'] ?? '';

// Kategori -> Alt kategoriler eşleme tablosu (JavaScript için hızlı önbellek)
$katHaritasi = [];
foreach ($kategoriler as $kat) {
    $subs = [];
    if (!empty($kat['sub_categories'])) {
        $subs = array_filter(array_map('trim', explode(',', $kat['sub_categories'])));
        turkceSirala($subs);
    }
    $katHaritasi[$kat['name']] = array_values($subs);
}

// Ürün tipleri (Cinsler) haritası (Birim ve kritik eşik bilgileri)
$stmtTipler = $pdo->query("SELECT id, name, category, default_unit, min_threshold FROM product_types");
$mevcutTipler = $stmtTipler->fetchAll(PDO::FETCH_ASSOC);

$tipHaritasi = [];
foreach ($mevcutTipler as $mt) {
    $tipHaritasi[$mt['name']] = [
        'id'            => $mt['id'],
        'category'      => $mt['category'],
        'default_unit'  => $mt['default_unit'],
        'min_threshold' => (float)$mt['min_threshold']
    ];
}

$sonuc = ['basarili' => 0, 'hatali' => 0, 'hatalar' => []];
$islemYapildi = false;

// --- POST: TOPLU KAYIT ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['toplu_kaydet'])) {
    csrfKontrol($_POST['csrf_token'] ?? '');

    $urunler       = $_POST['urunler']       ?? [];
    $cabinet_ids   = $_POST['cabinet_id']    ?? [];
    $kategoris     = $_POST['category']      ?? [];
    $alt_kategoris = $_POST['sub_category']  ?? [];
    $miktarlar     = $_POST['quantity']      ?? [];
    $birimler      = $_POST['unit']          ?? [];
    $sktler        = $_POST['expiry_date']   ?? [];
    $markalar      = $_POST['brand']         ?? [];
    $barkodlar     = $_POST['barcode']       ?? [];
    $suresizler    = $_POST['is_suresiz']     ?? [];
    
    // Global alım tarihi (tüm toplu eklenenlere uygulanır)
    $genel_alim = !empty($_POST['g_purchase_date']) ? $_POST['g_purchase_date'] : date('Y-m-d');
    $varsayilanDolap = $_POST['g_cab'] ?? '';

    $count = count($urunler);

    // Tüm satırlar tek transaction içinde
    $pdo->beginTransaction();

    for ($i = 0; $i < $count; $i++) {
        $ad = trim($urunler[$i] ?? '');
        if ($ad === '') continue; // Boş satırları atla

        $cabId   = !empty($cabinet_ids[$i]) ? $cabinet_ids[$i] : $varsayilanDolap;
        $kat     = trim($kategoris[$i] ?? 'Gıda');
        $altKat  = trim($alt_kategoris[$i] ?? '');
        $miktar  = (float)($miktarlar[$i] ?? 1);
        if ($miktar <= 0) $miktar = 1.0;
        $birim   = birimDogrula($birimler[$i] ?? 'Adet');

        // SKT kontrolü: is_suresiz seçilmişse veya tarih boşsa NULL
        $isSuresiz = !empty($suresizler[$i]) && $suresizler[$i] === '1';
        $skt     = (!$isSuresiz && !empty($sktler[$i])) ? $sktler[$i] : null;

        $marka   = trim($markalar[$i] ?? '');
        $barkod  = trim($barkodlar[$i] ?? '');

        if (empty($cabId)) {
            $sonuc['hatali']++;
            $sonuc['hatalar'][] = "$ad — Dolap seçilmedi.";
            continue;
        }

        if (erisilebilirDolapAdi($pdo, $cabId, 'toplu ekleme') === null) {
            $sonuc['hatali']++;
            $sonuc['hatalar'][] = "$ad — Bu dolaba ekleme yetkiniz yok.";
            continue;
        }

        try {
            $tip = urunTipiGetir($pdo, $kat, $altKat, $birim); // Cins = Alt Kategori
            $kayit = urunEkle($pdo, [
                'name' => $ad, 'barcode' => $barkod ?: null, 'brand' => $marka ?: null,
                'product_type' => $altKat ?: null, 'product_type_id' => $tip['id'] ?? null,
                'category' => $kat, 'sub_category' => $altKat,
                'quantity' => $miktar, 'min_quantity' => $tip['min_threshold'] ?? 1, 'unit' => $birim,
                'cabinet_id' => $cabId, 'purchase_date' => $genel_alim, 'expiry_date' => $skt,
            ]);

            auditLog($kayit['birlesti'] ? 'GÜNCELLEME' : 'EKLEME', "$ad ($miktar $birim) toplu ekleme ile " . ($kayit['birlesti'] ? "mevcut stoğa eklendi. Toplam: {$kayit['toplam']} $birim." : "sisteme eklendi."));
            $sonuc['basarili']++;
        } catch (PDOException $e) {
            $sonuc['hatali']++;
            sistemLogla("Toplu Ekleme Hatası ($ad): " . $e->getMessage(), 'ERROR');
            $sonuc['hatalar'][] = "$ad — Kaydedilirken bir veritabanı hatası oluştu.";
        }
    }

    $pdo->commit();
    $islemYapildi = true;
}

require 'header.php';
?>

<div class="max-w-7xl mx-auto pb-16">

    <!-- ÜST BAŞLIK -->
    <div class="flex flex-col md:flex-row justify-between items-start md:items-center mb-6 gap-3">
        <div>
            <h2 class="text-2xl font-bold text-slate-800 dark:text-white flex items-center gap-2">
                📋 Toplu Ürün Ekleme
            </h2>
            <p class="text-sm text-slate-500 dark:text-slate-400 mt-1">Market veya pazar alışverişinden dönünce birden fazla ürünü tek seferde kilerinize ekleyin.</p>
        </div>
        <div class="flex items-center gap-3">
            <a href="urun-ekle.php" class="text-sm bg-slate-100 hover:bg-slate-200 dark:bg-slate-700 dark:hover:bg-slate-600 text-slate-700 dark:text-slate-200 px-4 py-2 rounded-lg font-bold flex items-center gap-1.5 transition">
                ← Tekli Ürün Ekle
            </a>
            <a href="envanter.php" class="text-sm bg-blue-50 hover:bg-blue-100 dark:bg-blue-900/30 text-blue-600 dark:text-blue-400 border border-blue-200 dark:border-blue-800 px-4 py-2 rounded-lg font-bold flex items-center gap-1.5 transition">
                📦 Envantere Git
            </a>
        </div>
    </div>

    <!-- İŞLEM SONUÇ BİLDİRİMİ -->
    <?php if ($islemYapildi): ?>
        <div class="mb-6 p-4 rounded-xl border <?= $sonuc['hatali'] === 0 ? 'bg-green-50 border-green-200 dark:bg-green-900/20 dark:border-green-800' : 'bg-amber-50 border-amber-200 dark:bg-amber-900/20 dark:border-amber-800' ?>">
            <p class="font-bold text-base <?= $sonuc['hatali'] === 0 ? 'text-green-700 dark:text-green-300' : 'text-amber-700 dark:text-amber-300' ?>">
                ✅ <?= $sonuc['basarili'] ?> ürün başarıyla eklendi.
                <?= $sonuc['hatali'] > 0 ? '⚠️ ' . $sonuc['hatali'] . ' ürün eklenemedi.' : '' ?>
            </p>
            <?php if (!empty($sonuc['hatalar'])): ?>
                <ul class="mt-2 text-xs text-red-600 dark:text-red-400 space-y-1">
                    <?php foreach ($sonuc['hatalar'] as $h): ?>
                        <li>• <?= htmlspecialchars($h) ?></li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <!-- 📍 VARSAYILAN KONUM VE ORTAK AYARLAR -->
    <div class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl p-5 mb-5 shadow-sm">
        <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center pb-3 mb-4 border-b border-slate-100 dark:border-slate-700 gap-2">
            <h3 class="text-sm font-bold text-blue-600 dark:text-blue-400 flex items-center gap-2">
                📍 Varsayılan Konum ve Alım Tarihi
                <span class="text-xs font-normal text-slate-400">(Her satırda bağımsız değiştirilebilir)</span>
            </h3>
            <span id="aktifDolapDurumu" class="text-xs px-2.5 py-1 rounded bg-slate-100 dark:bg-slate-700 text-slate-600 dark:text-slate-300 font-semibold">
                Dolap Seçilmedi
            </span>
        </div>

        <div class="grid grid-cols-2 md:grid-cols-5 gap-3">
            <div>
                <label class="text-xs font-bold text-slate-500 dark:text-slate-400 block mb-1">Şehir</label>
                <select id="g_city" class="w-full p-2 border rounded-lg text-sm bg-white dark:bg-slate-700 dark:border-slate-600 dark:text-white transition focus:ring-2 focus:ring-blue-500 outline-none">
                    <option value="">Seçiniz...</option>
                    <?php foreach ($sehirler as $s): ?>
                        <option value="<?= $s['id'] ?>" <?= ($aktifSehirId == $s['id']) ? 'selected' : '' ?>><?= htmlspecialchars($s['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label class="text-xs font-bold text-slate-500 dark:text-slate-400 block mb-1">Mekan</label>
                <select id="g_loc" class="w-full p-2 border rounded-lg text-sm bg-slate-50 dark:bg-slate-700/50 dark:border-slate-600 dark:text-white transition focus:ring-2 focus:ring-blue-500 outline-none" disabled>
                    <option value="">Önce şehir</option>
                </select>
            </div>
            <div>
                <label class="text-xs font-bold text-slate-500 dark:text-slate-400 block mb-1">Oda</label>
                <select id="g_room" class="w-full p-2 border rounded-lg text-sm bg-slate-50 dark:bg-slate-700/50 dark:border-slate-600 dark:text-white transition focus:ring-2 focus:ring-blue-500 outline-none" disabled>
                    <option value="">Önce mekan</option>
                </select>
            </div>
            <div>
                <label class="text-xs font-bold text-slate-500 dark:text-slate-400 block mb-1">Dolap</label>
                <select id="g_cab" class="w-full p-2 border rounded-lg text-sm bg-slate-50 dark:bg-slate-700/50 dark:border-slate-600 dark:text-white transition focus:ring-2 focus:ring-blue-500 outline-none" disabled>
                    <option value="">Önce oda</option>
                </select>
            </div>
            <div class="col-span-2 md:col-span-1">
                <label class="text-xs font-bold text-slate-500 dark:text-slate-400 block mb-1">Toplu Alım Tarihi</label>
                <input type="date" form="topluForm" name="g_purchase_date" value="<?= date('Y-m-d') ?>" class="w-full p-2 border rounded-lg text-sm bg-white dark:bg-slate-700 dark:border-slate-600 dark:text-white transition focus:ring-2 focus:ring-blue-500 outline-none">
            </div>
        </div>

        <div class="flex flex-col sm:flex-row items-stretch sm:items-center justify-between gap-3 mt-4 pt-3 border-t border-slate-100 dark:border-slate-700/60">
            <button type="button" id="btnHepsineUygula"
                class="w-full sm:w-auto bg-blue-600 hover:bg-blue-700 text-white px-4 py-2.5 rounded-lg text-xs font-bold transition flex items-center justify-center gap-1.5 shadow-sm">
                ↓ Seçilen Dolabı Tüm Satırlara Uygula
            </button>

            <!-- Hızlı Satır İşlemleri -->
            <div class="flex items-center gap-1.5 flex-wrap justify-between sm:justify-end">
                <span class="text-xs text-slate-400 font-bold hidden sm:inline">Hızlı Satır:</span>
                <button type="button" data-satir-ekle="1" class="px-2.5 py-1.5 bg-slate-100 dark:bg-slate-700 hover:bg-slate-200 dark:hover:bg-slate-600 text-slate-700 dark:text-slate-200 text-xs font-bold rounded-md transition">+1 Satır</button>
                <button type="button" data-satir-ekle="5" class="px-2.5 py-1.5 bg-slate-100 dark:bg-slate-700 hover:bg-slate-200 dark:hover:bg-slate-600 text-slate-700 dark:text-slate-200 text-xs font-bold rounded-md transition">+5 Satır</button>
                <button type="button" data-satir-ekle="10" class="px-2.5 py-1.5 bg-slate-100 dark:bg-slate-700 hover:bg-slate-200 dark:hover:bg-slate-600 text-slate-700 dark:text-slate-200 text-xs font-bold rounded-md transition">+10 Satır</button>
                <button type="button" id="btnBoslariSil" class="px-2.5 py-1.5 text-rose-500 hover:bg-rose-50 dark:hover:bg-rose-900/20 text-xs font-bold rounded-md transition" title="İsmi boş olan satırları sil">🧹 Boşları Sil</button>
            </div>
        </div>
    </div>

    <!-- ── FORM VE TABLO ── -->
    <form method="POST" id="topluForm">
        <?php echo csrfAlaniniEkle(); ?>
        <input type="hidden" name="toplu_kaydet" value="1">

        <div class="bg-white dark:bg-slate-800 rounded-xl shadow-sm border border-slate-200 dark:border-slate-700 overflow-hidden">
            <!-- Mobil Kaydırma İpucu -->
            <div class="sm:hidden px-3 py-2 flex items-center justify-between text-[11px] text-slate-500 dark:text-slate-400 font-medium border-b border-slate-100 dark:border-slate-700/60 bg-slate-50/70 dark:bg-slate-700/30">
                <span class="flex items-center gap-1.5">👉 <strong>İpucu:</strong> Tabloyu sağa kaydırarak tüm alanları doldurabilirsiniz</span>
                <span class="text-xs text-slate-400">⇄</span>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs min-w-[1080px]">
                    <thead class="bg-slate-50 dark:bg-slate-700/60 text-[11px] font-bold uppercase text-slate-500 dark:text-slate-400 border-b dark:border-slate-700">
                        <tr>
                            <th class="p-3 w-10 text-center">#</th>
                            <th class="p-3 w-48">Kategori & Cins</th>
                            <th class="p-3 w-52">Barkod</th>
                            <th class="p-3 w-36">Marka</th>
                            <th class="p-3 min-w-[190px]">Ürün Adı</th>
                            <th class="p-3 w-32">Miktar / Birim</th>
                            <th class="p-3 w-44">Son Kullanma (SKT)</th>
                            <th class="p-3 w-44">Hedef Dolap</th>
                            <th class="p-3 w-10 text-center">Sil</th>
                        </tr>
                    </thead>
                    <tbody id="satirListesi" class="divide-y divide-slate-100 dark:divide-slate-700/60 text-slate-700 dark:text-slate-200">
                        <!-- JS ile satırlar dinamik basılacak -->
                    </tbody>
                </table>
            </div>
        </div>

        <div class="flex flex-col sm:flex-row gap-4 mt-6 items-center justify-between">
            <div class="flex items-center gap-2">
                <button type="button" id="btnSatirEkle"
                    class="flex items-center gap-2 bg-slate-100 dark:bg-slate-700 hover:bg-slate-200 dark:hover:bg-slate-600 text-slate-700 dark:text-slate-200 px-5 py-2.5 rounded-lg font-bold text-sm transition">
                    <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
                    Yeni Satır Ekle
                </button>
                <span id="toplamSatirSayisi" class="text-xs text-slate-400 font-bold ml-2">1 satır</span>
            </div>

            <button type="submit" id="btnKaydet"
                class="w-full sm:w-auto bg-green-600 hover:bg-green-700 text-white px-10 py-3 rounded-xl font-bold text-sm transition shadow-lg shadow-green-600/30 flex items-center justify-center gap-2">
                <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="20 6 9 17 4 12"/></svg>
                Tümünü Kaydet ve Bitir
            </button>
        </div>
    </form>
</div>

<!-- ── BARKOD KAMERA MODAL ── -->
<div id="barkodModal" class="hidden fixed inset-0 z-50 flex items-center justify-center bg-slate-900/80 backdrop-blur-sm p-4">
    <div class="bg-white dark:bg-slate-800 w-full max-w-md rounded-2xl shadow-2xl overflow-hidden border border-slate-200 dark:border-slate-700">
        <div class="p-4 border-b border-slate-100 dark:border-slate-700 flex justify-between items-center bg-slate-50 dark:bg-slate-800/50">
            <h3 class="font-bold text-slate-800 dark:text-white flex items-center gap-2">
                <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 7V5a2 2 0 0 1 2-2h2M17 3h2a2 2 0 0 1 2 2v2M21 17v2a2 2 0 0 1-2 2h-2M7 21H5a2 2 0 0 1-2-2v-2"/><line x1="8" y1="12" x2="16" y2="12"/><line x1="12" y1="8" x2="12" y2="16"/></svg>
                Barkod Tarayıcı
            </h3>
            <button type="button" id="btnBarkodKapat" class="text-slate-400 hover:text-red-500 transition-colors p-1">
                <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
            </button>
        </div>
        <div class="p-6 flex flex-col items-center">
            <div id="barkodReader" class="w-full max-w-[300px] min-h-[250px] bg-black rounded-xl overflow-hidden relative shadow-inner"></div>
            <p id="barkodSonucMetni" class="mt-4 text-sm font-bold text-slate-600 dark:text-slate-300 text-center"></p>
        </div>
    </div>
</div>

<script nonce="<?= $cspNonce ?>">
const SAYFA = <?= jsVeri([
    'kategoriler' => $katHaritasi,
    'tipler' => $tipHaritasi,
]) ?>;
</script>
<script src="<?= varlik('assets/js/sayfalar/toplu-ekle.js') ?>"></script>

<script src="<?= varlik('assets/vendor/html5-qrcode.min.js') ?>"></script>
</body>
</html>
