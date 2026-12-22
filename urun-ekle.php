<?php
require 'db.php';
girisKontrol();

require_once __DIR__ . '/uygulama/konum.php';
require_once __DIR__ . '/uygulama/urun.php';

$sehirler = kullaniciSehirleri($pdo);
$kategoriler =$pdo->query("SELECT * FROM categories ORDER BY name ASC")->fetchAll();
$aktifSehirId = $_POST['city_id'] ?? ($_SESSION['aktif_sehir_id'] ?? '');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrfKontrol($_POST['csrf_token'] ?? '');
    
    try {
        $urun = urunFormundanOku($pdo, $_POST);
        if ($urun['cabinet_id'] === '') {
            throw new Exception("Lütfen geçerli bir dolap seçin.");
        }
        if ($urun['name'] === '' || $urun['category'] === '') {
            throw new Exception("Ürün adı ve kategori zorunludur.");
        }
        $dolapAdi = erisilebilirDolapAdi($pdo, $urun['cabinet_id'], 'ürün ekleme');
        if ($dolapAdi === null) {
            throw new Exception("Bu dolaba ürün ekleme yetkiniz bulunmamaktadır.");
        }

        $sonuc = urunEkle($pdo, $urun);
        if ($sonuc['birlesti']) {
            auditLog('GÜNCELLEME', "{$urun['name']} ({$urun['quantity']} {$urun['unit']}) mevcut stoğa eklendi. Toplam: {$sonuc['toplam']} {$urun['unit']}. Dolap: $dolapAdi");
        } else {
            auditLog('EKLEME', "{$urun['name']} ({$urun['quantity']} {$urun['unit']}) sisteme eklendi. Dolap: $dolapAdi");
        }

        if (isset($_POST['devam'])) {
            $_SESSION['son_eklenen'] = "{$urun['name']} ($dolapAdi" . ($sonuc['birlesti'] ? ", mevcut stok {$sonuc['toplam']} {$urun['unit']} oldu" : '') . ")";
            header("Location: urun-ekle.php");
            exit;
        }
        header("Location: envanter.php?durum=" . ($sonuc['birlesti'] ? 'birlestirildi' : 'eklendi'));
        exit;
    } catch (PDOException $e) {
        sistemLogla("Ürün Ekleme PDO Hatası: " . $e->getMessage(), 'ERROR');
        $error = "Ürün kaydedilirken bir veritabanı hatası oluştu. Lütfen tekrar deneyin.";
    } catch (Exception $e) {
        $error = $e->getMessage();
    }
}

require 'header.php';
?>

<div class="max-w-4xl mx-auto bg-white dark:bg-slate-800 p-8 rounded-xl shadow-sm border border-slate-200 dark:border-slate-700 transition-colors">
    <h2 class="text-2xl font-bold text-slate-800 dark:text-white mb-6">Akıllı Ürün Ekleme</h2>
    
    <?php if(!empty($_SESSION['son_eklenen'])): ?>
        <div id="sonEklenen" class="bg-green-100 dark:bg-green-900/40 text-green-800 dark:text-green-200 p-3 rounded mb-4 border border-green-200 dark:border-green-800 text-sm font-medium">
            ✅ <b><?= htmlspecialchars($_SESSION['son_eklenen']) ?></b> eklendi. Sıradaki ürünü girebilirsiniz.
        </div>
        <?php unset($_SESSION['son_eklenen']); ?>
    <?php endif; ?>

    <?php if(isset($error)): ?>
        <div class="bg-red-100 dark:bg-red-900/50 text-red-700 dark:text-red-300 p-3 rounded mb-4 border border-red-200 dark:border-red-800">
            <?= htmlspecialchars($error) ?>
        </div>
    <?php endif; ?>

    <form method="POST" class="space-y-6" id="kayitFormu">
        <?php echo csrfAlaniniEkle(); ?>
        
        <!-- ── BARKOD EKLEME ────────────────────────────────────────────── -->
        <div class="bg-indigo-50 dark:bg-indigo-900/20 p-4 rounded-lg border border-indigo-200 dark:border-indigo-800">
            <label class="block text-sm font-bold text-indigo-700 dark:text-indigo-400 mb-1 flex items-center gap-2">
                🏷️ Barkod <span class="text-xs font-normal text-indigo-500">(varsa önce bunu okutun, bilgiler kendiliğinden dolar)</span>
            </label>
            <div class="flex flex-col sm:flex-row gap-2">
                <input type="text" name="barcode" id="barcodeInput"
                    placeholder="Örn: 8690504... (yazıp Enter'a veya Sorgula'ya basın)"
                    value="<?= htmlspecialchars($_POST['barcode'] ?? '') ?>"
                    class="flex-1 min-w-0 p-2.5 border rounded-lg focus:ring-2 focus:ring-indigo-500 outline-none dark:bg-slate-700 dark:border-slate-600 dark:text-white transition-colors text-sm">
                
                <div class="flex gap-2 shrink-0">
                    <button type="button" id="btnBarkodAc" title="Kamera ile Barkod Tara"
                        class="flex-1 sm:flex-none bg-indigo-600 hover:bg-indigo-700 active:bg-indigo-800 text-white px-3.5 py-2.5 rounded-lg transition flex items-center justify-center gap-1.5 text-sm font-bold shadow-sm whitespace-nowrap">
                        <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 7V5a2 2 0 0 1 2-2h2M17 3h2a2 2 0 0 1 2 2v2M21 17v2a2 2 0 0 1-2 2h-2M7 21H5a2 2 0 0 1-2-2v-2"/><line x1="8" y1="12" x2="16" y2="12"/><line x1="12" y1="8" x2="12" y2="16"/></svg>
                        <span>Kamera</span>
                    </button>
                    <button type="button" id="btnBarkodSorgula" title="Barkodu Sorgula"
                        class="flex-1 sm:flex-none bg-blue-600 hover:bg-blue-700 active:bg-blue-800 text-white px-3.5 py-2.5 rounded-lg transition flex items-center justify-center gap-1.5 text-sm font-bold shadow-sm whitespace-nowrap">
                        <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/></svg>
                        <span>Sorgula</span>
                    </button>
                </div>
            </div>
            <p id="barkodDurumu" class="text-xs mt-1.5 hidden"></p>
        </div>

        <div id="konumKarti" class="bg-slate-50 dark:bg-slate-700/30 p-4 rounded-lg border border-slate-200 dark:border-slate-600 transition-all duration-200">
            <div class="flex items-center justify-between mb-3">
                <h3 class="font-bold text-blue-600 dark:text-blue-400 flex items-center gap-2">📍 Konum Bilgisi</h3>
                <span id="konumZorunlu" class="text-[11px] font-semibold px-2 py-0.5 rounded-full bg-rose-100 dark:bg-rose-900/30 text-rose-600 dark:text-rose-400 border border-rose-200 dark:border-rose-800">
                    * Tüm adımlar zorunludur
                </span>
            </div>
            <!-- Son kullanılan dolap hatırlandığında seçim kutuları yerine bu özet görünür -->
            <div id="konumOzeti" class="hidden flex items-center justify-between gap-3">
                <span id="konumOzetiMetin" class="text-sm font-semibold text-slate-700 dark:text-slate-200"></span>
                <button type="button" id="btnKonumDegistir" class="text-sm font-bold text-blue-600 dark:text-blue-400 underline whitespace-nowrap">Değiştir</button>
            </div>
            <div id="konumSecimi" class="grid grid-cols-1 md:grid-cols-2 gap-4">
                
                <div>
                    <label class="block text-xs font-bold text-slate-500 dark:text-slate-400 mb-1">
                        Şehir <span class="text-rose-500 font-bold">*</span>
                    </label>
                    <select name="city_id" id="city" class="w-full p-2 border rounded bg-white dark:bg-slate-700 dark:border-slate-600 dark:text-white transition-colors">
                        <option value="">Seçiniz...</option>
                        <?php foreach($sehirler as $s): ?>
                            <option value="<?= $s['id'] ?>" <?= ($aktifSehirId == $s['id']) ? 'selected' : '' ?>>
                                <?= htmlspecialchars($s['name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div>
                    <label class="block text-xs font-bold text-slate-500 dark:text-slate-400 mb-1">
                        Mekan (Ev/Depo) <span class="text-rose-500 font-bold">*</span>
                    </label>
                    <select name="location_id" id="location" class="w-full p-2 border rounded bg-slate-100 dark:bg-slate-900 dark:border-slate-700 dark:text-slate-400 transition-colors" disabled>
                        <option value="">Önce Şehir Seçin</option>
                    </select>
                </div>

                <div>
                    <label class="block text-xs font-bold text-slate-500 dark:text-slate-400 mb-1">
                        Oda <span class="text-rose-500 font-bold">*</span>
                    </label>
                    <select name="room_id" id="room" class="w-full p-2 border rounded bg-slate-100 dark:bg-slate-900 dark:border-slate-700 dark:text-slate-400 transition-colors" disabled>
                        <option value="">Önce Mekan Seçin</option>
                    </select>
                </div>

                <div>
                    <label class="block text-xs font-bold text-slate-500 dark:text-slate-400 mb-1">
                        Dolap <span class="text-rose-500 font-bold">*</span>
                    </label>
                    <select name="cabinet_id" id="cabinet" class="w-full p-2 border rounded bg-slate-100 dark:bg-slate-900 dark:border-slate-700 dark:text-slate-400 transition-colors" disabled>
                        <option value="">Önce Oda Seçin</option>
                    </select>
                </div>
            </div>

            <div id="shelf_container" class="mt-4 hidden animate-pulse">
                <label class="block text-xs font-bold text-green-600 dark:text-green-400 mb-1" id="shelf_label">Raf/Bölüm Seçimi</label>
                <select name="shelf_location" id="shelf_location" class="w-full p-2 border-2 border-green-200 dark:border-green-800 rounded bg-green-50 dark:bg-green-900/20 text-green-800 dark:text-green-300 transition-colors"></select>
            </div>
        </div>

        <!-- ── ADIM 1: KATEGORİ & ALT KATEGORİ ─────────────────────────── -->
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            <div>
                <label class="block text-sm font-medium text-slate-700 dark:text-slate-300 mb-1">Kategori</label>
                <select name="category" id="category" required
                    class="w-full p-2 border rounded bg-white dark:bg-slate-700 dark:border-slate-600 dark:text-white transition-colors">
                    <option value="">Seçiniz...</option>
                    <?php foreach($kategoriler as $kat): ?>
                        <option value="<?= htmlspecialchars($kat['name']) ?>" <?= (($_POST['category'] ?? '') === $kat['name']) ? 'selected' : '' ?>><?= htmlspecialchars($kat['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label class="block text-sm font-medium text-slate-700 dark:text-slate-300 mb-1">Alt Kategori</label>
                <select name="sub_category" id="sub_category"
                    class="w-full p-2 border rounded bg-slate-50 dark:bg-slate-900 dark:border-slate-700 dark:text-slate-400 transition-colors" disabled>
                    <option value="">Önce Kategori Seçin</option>
                </select>
                <div id="altKatKritikBadge" class="hidden mt-2 p-2 bg-amber-50 dark:bg-amber-900/20 border border-amber-200 dark:border-amber-800 rounded text-xs flex items-center justify-between text-amber-800 dark:text-amber-300 font-semibold">
                    <span>🔔 Bu alt kategori için kritik stok eşiği: <strong id="altKatEsikMiktar">1</strong> <span id="altKatEsikBirim">Adet</span></span>
                </div>
                <input type="hidden" name="product_type" id="productTypeHidden" value="<?= htmlspecialchars($_POST['product_type'] ?? '') ?>">
                <input type="hidden" name="product_type_id" id="productTypeId" value="<?= htmlspecialchars($_POST['product_type_id'] ?? '') ?>">
                <input type="hidden" name="min_quantity" id="minQuantityInput" value="<?= htmlspecialchars($_POST['min_quantity'] ?? '1.00') ?>">
            </div>
        </div>

        <!-- ── ADIM 2: MARKA & ÜRÜN ADI ─────────────────────────────────── -->
        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
            <div>
                <label class="block text-sm font-medium text-slate-700 dark:text-slate-300 mb-1">Marka <span class="text-slate-400 font-normal text-xs">(opsiyonel)</span></label>
                <div class="flex gap-2">
                    <input type="text" name="brand" id="marka"
                        placeholder="Örn: Sütaş, Duru, Tat..."
                        value="<?= htmlspecialchars($_POST['brand'] ?? '') ?>"
                        class="flex-1 min-w-0 p-2 border rounded focus:ring-2 focus:ring-blue-500 outline-none dark:bg-slate-700 dark:border-slate-600 dark:text-white transition-colors">
                    <button type="button" data-marka-acik="marka"
                        class="text-xs bg-slate-100 hover:bg-slate-200 dark:bg-slate-700 dark:hover:bg-slate-600 text-slate-600 dark:text-slate-300 px-2 py-1 rounded border dark:border-slate-600 transition whitespace-nowrap">
                        Açık
                    </button>
                </div>
            </div>
            <div class="md:col-span-2">
                <label class="block text-sm font-medium text-slate-700 dark:text-slate-300 mb-1">Ürün Adı</label>
                <input type="text" name="name" id="urunAdi" required
                    placeholder="Örn: Taze Kaşar 400g, Basmati Pirinç 1kg..."
                    value="<?= htmlspecialchars($_POST['name'] ?? '') ?>"
                    class="w-full p-2 border rounded focus:ring-2 focus:ring-blue-500 outline-none dark:bg-slate-700 dark:border-slate-600 dark:text-white transition-colors">
            </div>
        </div>

        <!-- ── ADIM 4: MİKTAR, BİRİM, KRİTİK EŞİK ──────────────────────── -->
        <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
            <div>
                <label class="block text-sm font-medium text-slate-700 dark:text-slate-300 mb-1">Miktar</label>
                <input type="number" step="0.01" name="quantity" required
                    value="<?= htmlspecialchars($_POST['quantity'] ?? '1') ?>"
                    class="w-full p-2 border rounded focus:ring-2 focus:ring-blue-500 outline-none dark:bg-slate-700 dark:border-slate-600 dark:text-white transition-colors">
            </div>
            <div>
                <label class="block text-sm font-medium text-slate-700 dark:text-slate-300 mb-1">Birim</label>
                <select name="unit" id="birimSelect"
                    class="w-full p-2 border rounded bg-white dark:bg-slate-700 dark:border-slate-600 dark:text-white transition-colors">
                    <?php foreach(['Adet', 'Paket', 'Kg', 'Litre'] as $b): ?>
                        <option value="<?= $b ?>" <?= (($_POST['unit'] ?? '') === $b) ? 'selected' : '' ?>><?= $b ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div>
                <label class="block text-sm font-medium text-slate-700 dark:text-slate-300 mb-1">Alım Tarihi</label>
                <input type="date" name="purchase_date" value="<?= htmlspecialchars($_POST['purchase_date'] ?? date('Y-m-d')) ?>"
                    class="w-full p-2 border rounded text-slate-600 dark:text-slate-300 dark:bg-slate-700 dark:border-slate-600 transition-colors">
            </div>
        </div>

        <!-- ── ADIM 5: SKT & PAKET DURUMU ────────────────────────────────── -->
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4 bg-slate-50 dark:bg-slate-700/30 p-4 rounded-lg border border-slate-200 dark:border-slate-600">
            <div>
                <label class="block text-sm font-medium text-slate-700 dark:text-slate-300 mb-1">Son Kullanma Tarihi</label>
                <input type="date" name="expiry_date" id="expiry_date"
                    value="<?= htmlspecialchars($_POST['expiry_date'] ?? '') ?>"
                    class="w-full p-2 border rounded border-red-200 bg-red-50 text-red-800 dark:bg-red-900/20 dark:border-red-800 dark:text-red-300 focus:ring-2 focus:ring-red-500 outline-none transition disabled:opacity-50 disabled:bg-slate-100 dark:disabled:bg-slate-900 disabled:border-slate-200 dark:disabled:border-slate-700 disabled:text-slate-400 dark:disabled:text-slate-500">
                <label class="flex items-center gap-2 mt-2 cursor-pointer">
                    <input type="checkbox" id="no_skt" class="w-4 h-4 text-blue-600 dark:bg-slate-700 dark:border-slate-600 rounded">
                    <span class="text-xs text-slate-500 dark:text-slate-400 font-bold">SKT Yok / Süresiz Ürün</span>
                </label>
            </div>
            <div>
                <label class="block text-sm font-medium text-slate-700 dark:text-slate-300 mb-1">Paket Durumu</label>
                <label class="flex items-center gap-2 mt-2 cursor-pointer">
                    <input type="checkbox" name="is_opened" id="is_opened" value="1" <?= (!empty($_POST['is_opened'])) ? 'checked' : '' ?> class="w-4 h-4 text-amber-600 dark:bg-slate-700 dark:border-slate-600">
                    <span class="text-xs text-amber-600 dark:text-amber-400 font-bold">⚠️ Paket Açıldı Olarak Başlat</span>
                </label>
                <div id="opened_date_container" class="mt-2 <?= (!empty($_POST['is_opened'])) ? '' : 'hidden' ?>">
                    <label class="block text-xs font-bold text-slate-500 dark:text-slate-400 mb-1">Açıldığı Tarih</label>
                    <input type="date" name="opened_at" id="opened_at" value="<?= htmlspecialchars($_POST['opened_at'] ?? date('Y-m-d')) ?>"
                        class="w-full p-2 border rounded dark:bg-slate-700 dark:border-slate-600 dark:text-white">
                </div>
            </div>
        </div>



        <div class="pt-4">
            <div class="flex flex-col sm:flex-row gap-3">
                <button type="submit" class="flex-1 bg-blue-600 hover:bg-blue-700 text-white py-3 rounded-lg font-bold text-lg shadow-lg shadow-blue-500/30 transition-colors">
                    Kaydet
                </button>
                <button type="submit" name="devam" value="1" class="flex-1 bg-green-600 hover:bg-green-700 text-white py-3 rounded-lg font-bold text-lg shadow-lg shadow-green-500/30 transition-colors">
                    Kaydet ve Yeni Ekle
                </button>
            </div>
        </div>

    </form>
</div>




<!-- Barkod Okuyucu Kütüphanesi -->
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

<script src="<?= varlik('assets/vendor/html5-qrcode.min.js') ?>"></script>
<script nonce="<?= $cspNonce ?>">
const SAYFA = <?= jsVeri([
    'konum' => ['location' => (string)($_POST['location_id'] ?? ''), 'room' => (string)($_POST['room_id'] ?? ''), 'cabinet' => (string)($_POST['cabinet_id'] ?? '')],
    'kullanici' => $_SESSION['user_id'],
    'aktifSehir' => (string)($_SESSION['aktif_sehir_id'] ?? ''),
]) ?>;
</script>
<script src="<?= varlik('assets/js/sayfalar/urun-ekle.js') ?>"></script>

</body>
</html>