<?php
require 'db.php';
girisKontrol();
include 'header.php';
?>

<div class="max-w-md mx-auto bg-white dark:bg-slate-800 rounded-xl shadow-sm border border-slate-200 dark:border-slate-700 p-4 md:p-6 mb-8 mt-4">
    <h2 class="text-xl font-black text-slate-800 dark:text-white mb-2 flex items-center gap-2">
        <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="text-red-500"><polyline points="3 6 5 6 21 6"></polyline><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path><line x1="10" y1="11" x2="10" y2="17"></line><line x1="14" y1="11" x2="14" y2="17"></line></svg>
        Hızlı Tüketim (Çöpe At)
    </h2>
    <p class="text-sm text-slate-500 dark:text-slate-400 mb-6">Biten veya çöpe atacağınız ürünün barkodunu okutarak stoktan anında düşün.</p>

    <div id="scannerContainer" class="rounded-xl overflow-hidden border-2 border-slate-200 dark:border-slate-700 mb-4 bg-slate-900">
        <div id="reader" style="width:100%; min-height: 250px;"></div>
    </div>
    <div id="statusText" class="text-center text-sm font-bold text-slate-600 dark:text-slate-400 mb-4">
        Kamera başlatılıyor...
    </div>

    <!-- Sonuç Kartı (Gizli) -->
    <div id="resultCard" class="hidden bg-slate-50 dark:bg-slate-900/50 p-4 rounded-xl border border-slate-200 dark:border-slate-700">
        <h3 class="font-bold text-lg text-slate-800 dark:text-white mb-3 border-b dark:border-slate-700 pb-2">Bulunan Ürünler</h3>
        <div id="productList" class="flex flex-col gap-3">
            <!-- JS ile doldurulacak -->
        </div>
        <button type="button" class="btn-tekrar-ac mt-4 w-full bg-slate-200 hover:bg-slate-300 dark:bg-slate-700 dark:hover:bg-slate-600 text-slate-700 dark:text-white px-4 py-2 rounded-lg text-sm font-bold transition">
            🔄 Başka Ürün Okut
        </button>
    </div>

</div>

<script src="<?= varlik('assets/vendor/html5-qrcode.min.js') ?>"></script>
<script src="<?= varlik('assets/js/sayfalar/hizli-tuket.js') ?>"></script>
</body>
</html>
