<?php
// hizli-tuket.php - Hızlı Stok Tüketimi (Barkod, Kamera veya İsimle Arama)
require 'db.php';
girisKontrol();
require 'header.php';
?>

<div class="max-w-2xl mx-auto pb-16 pt-4">

    <!-- BAŞLIK -->
    <div class="bg-white dark:bg-slate-800 rounded-2xl shadow-sm border border-slate-200 dark:border-slate-700 p-5 md:p-6 mb-6 transition-colors">
        <div class="flex items-center gap-3 mb-2">
            <div class="w-10 h-10 rounded-xl bg-red-100 dark:bg-red-900/30 text-red-600 dark:text-red-400 flex items-center justify-center font-bold">
                <svg xmlns="http://www.w3.org/2000/svg" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="3 6 5 6 21 6"></polyline><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path><line x1="10" y1="11" x2="10" y2="17"></line><line x1="14" y1="11" x2="14" y2="17"></line></svg>
            </div>
            <div>
                <h2 class="text-xl font-bold text-slate-800 dark:text-white">Hızlı Stok Tüketimi</h2>
                <p class="text-xs text-slate-500 dark:text-slate-400">Biten veya kullanılan ürünleri barkod okutarak veya isimle aratarak stoktan anında düşün.</p>
            </div>
        </div>
    </div>

    <!-- ARAMA PANELİ -->
    <div class="bg-white dark:bg-slate-800 rounded-2xl shadow-sm border border-slate-200 dark:border-slate-700 p-5 md:p-6 mb-6 space-y-5 transition-colors">
        
        <!-- 1. BARKOD İLE ARAMA (ÜRÜN EKLEDEKİ GİBİ) -->
        <div class="bg-indigo-50/70 dark:bg-indigo-950/30 p-4 rounded-xl border border-indigo-200/80 dark:border-indigo-800/60">
            <label class="block text-xs font-bold text-indigo-800 dark:text-indigo-300 mb-1.5 flex items-center justify-between">
                <span class="flex items-center gap-1.5">
                    🏷️ Barkod ile Arama
                </span>
                <span class="text-[11px] font-normal text-indigo-500 dark:text-indigo-400">Elle girin veya kamerayla okutun</span>
            </label>
            <div class="flex flex-col sm:flex-row gap-2">
                <div class="relative flex-1">
                    <input type="text" id="barcodeInput"
                        placeholder="Örn: 8690504... (yazıp Enter'a basın)"
                        class="w-full pl-9 pr-3 py-2.5 border rounded-lg focus:ring-2 focus:ring-indigo-500 outline-none text-sm dark:bg-slate-700 dark:border-slate-600 dark:text-white transition-colors font-mono">
                    <svg class="absolute left-3 top-3 text-slate-400 w-4 h-4" xmlns="http://www.w3.org/2000/svg" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M3 7V5a2 2 0 0 1 2-2h2M17 3h2a2 2 0 0 1 2 2v2M21 17v2a2 2 0 0 1-2 2h-2M7 21H5a2 2 0 0 1-2-2v-2"/><line x1="8" y1="12" x2="16" y2="12"/><line x1="12" y1="8" x2="12" y2="16"/></svg>
                </div>
                <div class="flex gap-2 shrink-0">
                    <button type="button" id="btnKameraToggle"
                        class="flex-1 sm:flex-none bg-indigo-600 hover:bg-indigo-700 text-white px-3.5 py-2.5 rounded-lg text-sm font-bold flex items-center justify-center gap-1.5 shadow-sm transition">
                        <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M23 19a2 2 0 0 1-2 2H3a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h4l2-3h6l2 3h4a2 2 0 0 1 2 2z"></path><circle cx="12" cy="13" r="4"></circle></svg>
                        <span id="kameraBtnMetin">Kamera</span>
                    </button>
                    <button type="button" id="btnBarkodSorgula"
                        class="flex-1 sm:flex-none bg-blue-600 hover:bg-blue-700 text-white px-4 py-2.5 rounded-lg text-sm font-bold flex items-center justify-center gap-1.5 shadow-sm transition">
                        <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/></svg>
                        <span>Sorgula</span>
                    </button>
                </div>
            </div>

            <!-- KAMERA KUTUSU (İSTEĞE BAĞLI AÇILIR) -->
            <div id="scannerContainer" class="hidden mt-3 rounded-xl overflow-hidden border-2 border-indigo-300 dark:border-indigo-700 bg-slate-900 relative">
                <div id="reader" style="width: 100%; min-height: 240px;"></div>
                <div class="p-2 bg-slate-800 text-center text-xs text-slate-300 flex justify-between items-center px-4">
                    <span>Barkodu kameraya yaklaştırın</span>
                    <button type="button" id="btnKameraKapat" class="text-red-400 hover:text-red-300 font-bold">Kapat ✕</button>
                </div>
            </div>
        </div>

        <!-- 2. ÜRÜN ADI VEYA MARKA İLE ARAMA -->
        <div>
            <label class="block text-xs font-bold text-slate-600 dark:text-slate-300 mb-1.5 flex items-center gap-1.5">
                <span>🔍 Ürün Adı veya Marka ile Arama</span>
                <span class="text-[11px] font-normal text-slate-400">(Barkodsuz ürünler için)</span>
            </label>
            <div class="flex gap-2">
                <div class="relative flex-1">
                    <input type="text" id="nameSearchInput"
                        placeholder="Örn: Çay, Mayonez, Kaşar, Sütaş, Bulgur..."
                        class="w-full pl-9 pr-3 py-2.5 border rounded-lg focus:ring-2 focus:ring-blue-500 outline-none text-sm dark:bg-slate-700 dark:border-slate-600 dark:text-white transition-colors">
                    <svg class="absolute left-3 top-3 text-slate-400 w-4 h-4" xmlns="http://www.w3.org/2000/svg" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/></svg>
                </div>
                <button type="button" id="btnIsimAra"
                    class="bg-slate-700 hover:bg-slate-800 text-white px-4 py-2.5 rounded-lg text-sm font-bold flex items-center justify-center gap-1.5 shadow-sm transition shrink-0">
                    <span>Ara</span>
                </button>
            </div>
        </div>

    </div>

    <!-- DURUM BİLDİRİMİ -->
    <div id="statusText" class="text-center text-sm font-semibold text-slate-500 dark:text-slate-400 mb-4 min-h-[20px]"></div>

    <!-- BULUNAN ÜRÜNLER LİSTESİ -->
    <div id="resultCard" class="hidden space-y-3">
        <div class="flex items-center justify-between pb-2 border-b dark:border-slate-700 px-1">
            <h3 class="font-bold text-base text-slate-800 dark:text-white flex items-center gap-2">
                <span>📦 Stoktaki Ürünler</span>
                <span id="urunAdetSayisi" class="text-xs font-normal bg-blue-100 text-blue-800 dark:bg-blue-900/40 dark:text-blue-300 px-2 py-0.5 rounded-full">0</span>
            </h3>
            <span class="text-xs text-slate-400">Önce açık paketler & SKT'si yakın olanlar</span>
        </div>
        
        <div id="productList" class="space-y-3">
            <!-- Dinamik doldurulacak -->
        </div>
    </div>

</div>

<script src="<?= varlik('assets/vendor/html5-qrcode.min.js') ?>"></script>
<script src="<?= varlik('assets/js/sayfalar/hizli-tuket.js') ?>"></script>
</body>
</html>
