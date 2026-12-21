<?php
// header.php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// CSP Nonce Kontrolü
if (!isset($cspNonce)) {
    $cspNonce = ''; 
}
?>
<!DOCTYPE html>
<html lang="tr" class="light">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Stok Takip Sistemi</title>
    
    <!-- PWA / Mobil Uygulama Destek Etiketleri -->
    <link rel="manifest" href="/stok-takip/manifest.json">
    <meta name="csrf-token" content="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '') ?>">
    <meta name="theme-color" content="#4f46e5">
    <link rel="icon" type="image/png" href="icons/favicon.png">
    <link rel="icon" type="image/png" sizes="192x192" href="icons/icon-192x192.png">
    <link rel="apple-touch-icon" href="icons/icon-192x192.png">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title" content="Stok Takip">
    <meta name="mobile-web-app-capable" content="yes">
    <!-- Open Graph (paylaşım önizlemesi için) -->
    <meta property="og:title" content="Stok Takip">
    <meta property="og:description" content="Ev stok ve son kullanma tarihi yönetimi">
    <meta property="og:type" content="website">

    <!-- Kütüphaneler (yerel) -->
    <script src="<?= varlik('assets/vendor/jquery.min.js') ?>"></script>
    <?php if (!empty($sayfaDataTables)): ?>
    <link rel="stylesheet" href="<?= varlik('assets/vendor/datatables/jquery.dataTables.min.css') ?>">
    <script src="<?= varlik('assets/vendor/datatables/jquery.dataTables.min.js') ?>"></script>
    <?php endif; ?>
    <script src="<?= varlik('assets/vendor/sweetalert2.all.min.js') ?>"></script>
    <script src="<?= varlik('assets/js/app.js') ?>"></script>

    <script nonce="<?= $cspNonce ?>">
        if (localStorage.getItem('color-theme') === 'dark' || (!('color-theme' in localStorage) && window.matchMedia('(prefers-color-scheme: dark)').matches)) {
            document.documentElement.classList.add('dark');
        } else {
            document.documentElement.classList.remove('dark');
        }
    </script>

    <style>
        body { transition: background-color 0.3s, color 0.3s; }
        
        /* Dark Mode Scrollbar */
        .dark ::-webkit-scrollbar { width: 8px; }
        .dark ::-webkit-scrollbar-track { background: #0f172a; }
        .dark ::-webkit-scrollbar-thumb { background: #334155; border-radius: 4px; }
        .dark ::-webkit-scrollbar-thumb:hover { background: #475569; }
        
        .dark input, .dark select, .dark textarea {
            background-color: #1e293b !important;
            color: #e2e8f0 !important;
            border-color: #334155 !important;
        }
        .dark tr:hover { background-color: #1e293b !important; }

        /* DataTables Dark Mod Düzeltmeleri */
        .dataTables_wrapper .dataTables_length select {
            background-color: #fff;
            padding-right: 2rem;
            border-radius: 0.25rem;
        }
        .dark .dataTables_wrapper .dataTables_length select {
            background-color: #1e293b;
            color: #fff;
            border-color: #334155;
        }
        .dark .dataTables_wrapper .dataTables_filter input {
            background-color: #1e293b;
            color: #fff;
            border-color: #334155;
            border-radius: 0.25rem;
            padding: 0.25rem;
        }
        .dark .dataTables_info, .dark .dataTables_paginate {
            color: #cbd5e1 !important;
        }
        .dataTables_wrapper { padding: 10px; }
    </style>
    <link rel="stylesheet" href="<?= varlik('assets/css/app.css') ?>">
</head>
<body class="bg-slate-50 text-slate-800 dark:bg-slate-900 dark:text-slate-300 min-h-screen font-sans pb-20 md:pb-0">

<?php
// ── MENÜ ── Masaüstü üst menüsü ve mobil "Menü" aynı listeyi kullanır
$menuSayfa = basename($_SERVER['SCRIPT_NAME']);
$menuAdmin = ($_SESSION['role'] ?? '') === 'ADMIN';
$menuler = [
    'Ekle' => [
        ['urun-ekle.php', '➕', 'Ürün Ekle'],
        ['toplu-ekle.php', '📋', 'Toplu Ekle'],
        ['excel-import.php', '⬆️', "Excel'den Yükle"],
    ],
    'Diğer' => [
        ['odalar.php', '🚪', 'Odalar'],
        ['tuketim-analizi.php', '⏳', 'Tüketim Analizi'],
        ['rapor.php', '📄', 'Envanter Raporu'],
        ['sef.php', '✨', 'AI Şef'],
    ],
];
if ($menuAdmin) {
    $menuler['Yönetim'] = [
        ['admin.php', '👥', 'Kullanıcılar'],
        ['kategoriler.php', '🏷️', 'Kategoriler & Eşikler'],
        ['mekan-yonetimi.php', '🏠', 'Mekan & Dolaplar'],
        ['dolap-tipleri.php', '⚙️', 'Dolap Tipleri'],
        ['bildirim-ayarlari.php', '🔔', 'Bildirim Ayarları'],
        ['bildirim-gecmisi.php', '📨', 'E-posta Geçmişi'],
        ['islem-gecmisi.php', '📋', 'İşlem Geçmişi'],
        ['log-goruntule.php', '🩺', 'Sistem Logları'],
    ];
}

function menuOgeleri($ogeler, $aktif) {
    foreach ($ogeler as $o) {
        $renk = $o[0] === $aktif ? 'bg-blue-50 dark:bg-blue-900/30 text-blue-700 dark:text-blue-300 font-bold' : 'text-slate-700 dark:text-slate-200 hover:bg-slate-100 dark:hover:bg-slate-700';
        echo '<a href="' . $o[0] . '" class="flex items-center gap-3 px-3 py-2.5 rounded-lg text-sm transition ' . $renk . '"><span>' . $o[1] . '</span>' . htmlspecialchars($o[2]) . '</a>';
    }
}
?>
<nav class="bg-slate-900 text-white px-4 py-3 shadow-lg sticky top-0 z-50 border-b border-slate-800" aria-label="Ana menü">
    <div class="container mx-auto flex justify-between items-center gap-3">

        <!-- Sol: logo ve konum -->
        <div class="flex items-center gap-3 min-w-0">
            <a href="index.php" class="text-xl font-bold text-blue-400 hover:text-blue-300 transition whitespace-nowrap" title="Ana sayfa">
                📦 <span class="md:hidden lg:inline">StokTakip</span>
            </a>
            <?php if(isset($_SESSION['aktif_sehir_ad'])): ?>
                <a href="sehir-sec.php?degistir=1" class="bg-slate-800 text-xs px-3 py-1.5 rounded-full hover:bg-slate-700 transition border border-slate-700 truncate max-w-[9rem]" title="Konum Değiştir">
                    📍 <?= htmlspecialchars($_SESSION['aktif_sehir_ad']) ?>
                </a>
            <?php endif; ?>
        </div>

        <!-- Orta: masaüstü menüsü -->
        <div class="hidden md:flex items-center gap-1 text-sm">
            <?php foreach ([['index.php', 'Özet'], ['envanter.php', 'Envanter']] as $l): ?>
                <a href="<?= $l[0] ?>" class="px-3 py-2 rounded-lg transition whitespace-nowrap <?= $menuSayfa === $l[0] ? 'bg-slate-800 text-blue-300 font-bold' : 'hover:bg-slate-800' ?>"><?= $l[1] ?></a>
            <?php endforeach; ?>
            <a href="hizli-tuket.php" class="px-3 py-2 rounded-lg transition whitespace-nowrap font-bold text-red-400 <?= $menuSayfa === 'hizli-tuket.php' ? 'bg-slate-800' : 'hover:bg-slate-800' ?>">Hızlı Tüket</a>
            <?php foreach ($menuler as $baslik => $ogeler):
                $menuId = 'menu-' . substr(md5($baslik), 0, 6);
                $aktifMi = in_array($menuSayfa, array_column($ogeler, 0), true);
            ?>
                <div class="relative">
                    <button type="button" data-menu="<?= $menuId ?>" aria-expanded="false" aria-controls="<?= $menuId ?>"
                        class="px-3 py-2 rounded-lg transition whitespace-nowrap <?= $baslik === 'Ekle' ? 'font-bold text-green-400' : '' ?> <?= $aktifMi ? 'bg-slate-800 font-bold' : 'hover:bg-slate-800' ?>">
                        <?= $baslik === 'Ekle' ? '+ ' : '' ?><?= $baslik ?> <span class="text-[10px] opacity-60">▼</span>
                    </button>
                    <div id="<?= $menuId ?>" class="hidden absolute right-0 top-full mt-2 w-60 p-2 bg-white dark:bg-slate-800 rounded-xl shadow-2xl border border-slate-200 dark:border-slate-700 z-50">
                        <?php menuOgeleri($ogeler, $menuSayfa); ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>

        <!-- Sağ: bildirim, tema, hesap -->
        <div class="flex items-center gap-1 shrink-0">
            <?php 
            try {
                global $pdo; 
                if($pdo) {
                    bildirimleriGerekirseGuncelle($pdo);
                    list($sehirKosulu, $params) = gorunenSehirKosulu();

                    // Stok uyarılarının güncel toplamı (cins + şehir bazında)
                    $azalanIndeksi = [];
                    foreach (azalanStoklar($pdo) as $a) {
                        $azalanIndeksi[$a['grup'] . '|' . $a['city_id']] = $a;
                    }

                    // Öncelik: 1) süresi dolan  2) bugün dolan  3) tükenen  4) SKT'si yaklaşan  5) azalan
                    $sql = "SELECT n.id, n.tur, n.grup, n.city_id, n.product_name,
                                   p.expiry_date, p.quantity, p.unit,
                                   c.name as dolap_adi,
                                   r.name as oda_adi,
                                   l.name as mekan_adi
                            FROM notifications n
                            INNER JOIN products p ON n.product_id = p.id
                            JOIN cabinets c ON p.cabinet_id = c.id
                            JOIN rooms r ON c.room_id = r.id
                            JOIN locations l ON r.location_id = l.id
                            WHERE n.is_read = 0 AND $sehirKosulu
                            ORDER BY
                                CASE
                                    WHEN n.tur = 'skt' AND p.expiry_date < CURRENT_DATE THEN 1
                                    WHEN n.tur = 'skt' AND p.expiry_date = CURRENT_DATE THEN 2
                                    WHEN n.tur = 'stok' AND n.severity = 'critical' THEN 3
                                    WHEN n.tur = 'skt' THEN 4
                                    ELSE 5
                                END ASC,
                                CASE WHEN n.tur = 'skt' THEN p.expiry_date END ASC,
                                n.timestamp DESC
                            LIMIT 15";

                    $stmt = $pdo->prepare($sql);
                    $stmt->execute($params);
                    $bildirimler = $stmt->fetchAll(PDO::FETCH_ASSOC);
                    $bildirimSayisi = count($bildirimler);
                } else { $bildirimSayisi = 0; $bildirimler = []; }
            } catch(Exception $e) { $bildirimSayisi = 0; $bildirimler = []; }
            ?>

            <!-- BİLDİRİM DROPDOWN -->
            <div class="relative">
                <button type="button" id="notifDropdownBtn" class="relative p-2 text-slate-300 hover:text-white transition focus:outline-none" title="Bildirimler">
                    <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9"/><path d="M10.3 21a1.94 1.94 0 0 0 3.4 0"/></svg>
                    <?php if($bildirimSayisi > 0): ?>
                        <span class="absolute top-0 right-0 bg-red-500 text-white text-[10px] font-bold px-1.5 py-0.5 rounded-full animate-pulse"><?= $bildirimSayisi ?></span>
                    <?php endif; ?>
                </button>

                <div id="notifDropdownMenu" class="fixed inset-x-2 top-16 md:absolute md:inset-x-auto md:right-0 md:top-full md:mt-2 md:w-96 bg-white dark:bg-slate-800 rounded-xl shadow-2xl border border-slate-200 dark:border-slate-700 hidden z-50 overflow-hidden">
                    <div class="bg-slate-50 dark:bg-slate-900 p-3 border-b dark:border-slate-700 text-xs font-bold text-slate-500 dark:text-slate-400 uppercase flex justify-between items-center">
                        <div class="flex items-center gap-2">
                            <span>Bildirimler</span>
                            <?php if($bildirimSayisi > 0): ?>
                                <span class="text-[10px] bg-red-100 text-red-700 dark:bg-red-900/40 dark:text-red-300 px-1.5 py-0.5 rounded font-bold"><?= $bildirimSayisi ?> Uyarı</span>
                            <?php endif; ?>
                        </div>
                        <?php if($bildirimSayisi > 0): ?>
                        <form method="POST" action="bildirim-oku.php" class="m-0">
                            <?= csrfAlaniniEkle() ?>
                            <input type="hidden" name="hepsini_oku" value="1">
                            <button type="submit" class="text-[11px] font-semibold lowercase text-blue-600 dark:text-blue-400 hover:underline cursor-pointer bg-transparent border-0 p-0" title="Tüm bildirimleri okundu olarak işaretle">tümünü temizle</button>
                        </form>
                        <?php endif; ?>
                    </div>
                    <div class="max-h-80 overflow-y-auto">
                        <?php if($bildirimSayisi == 0): ?>
                            <div class="p-5 text-center text-slate-400 dark:text-slate-500 text-sm">Bu konumda yeni bildirim yok 🎉</div>
                        <?php else: ?>
                            <?php foreach($bildirimler as $notif): 
                                $stokUyarisi = $notif['tur'] === 'stok';
                                if ($stokUyarisi) {
                                    $azalan = $azalanIndeksi[$notif['grup'] . '|' . $notif['city_id']] ?? null;
                                    $toplam = (float)($azalan['toplam'] ?? 0);
                                    $birim  = htmlspecialchars($azalan['birim'] ?? $notif['unit']);
                                } else {
                                    $fark = (int)(new DateTime('today'))->diff(new DateTime($notif['expiry_date']))->format('%r%a');
                                }
                            ?>
                            <div class="p-3 border-b dark:border-slate-700 hover:bg-slate-50 dark:hover:bg-slate-700/60 transition relative group/item text-slate-800 dark:text-slate-200">
                                <p class="text-sm font-bold truncate pr-6"><?= htmlspecialchars($notif['product_name']) ?></p>
                                
                                <p class="text-[10px] text-slate-500 dark:text-slate-400 mt-0.5 mb-1.5 flex items-center gap-1">
                                    <svg xmlns="http://www.w3.org/2000/svg" width="10" height="10" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 10c0 6-8 12-8 12s-8-6-8-12a8 8 0 0 1 16 0Z"/><circle cx="12" cy="10" r="3"/></svg>
                                    <?php if ($stokUyarisi): ?>
                                        <?= htmlspecialchars($azalan['sehir'] ?? $notif['mekan_adi']) ?> &middot; tüm dolapların toplamı
                                    <?php else: ?>
                                        <?= htmlspecialchars($notif['mekan_adi']) ?> &rsaquo;
                                        <?= htmlspecialchars($notif['oda_adi']) ?> &rsaquo;
                                        <?= htmlspecialchars($notif['dolap_adi']) ?>
                                    <?php endif; ?>
                                </p>

                                <div class="text-xs font-semibold flex items-center gap-1.5 flex-wrap">
                                    <?php if ($stokUyarisi && $toplam <= 0): ?>
                                        <span class="text-red-600 dark:text-red-400 font-bold">🔴 Stok Tükendi</span>
                                    <?php elseif ($stokUyarisi): ?>
                                        <span class="text-amber-600 dark:text-amber-400 font-bold">
                                            ⚠️ Stok Azaldı (<?= $toplam ?> <?= $birim ?> kaldı, eşik <?= (float)($azalan['esik'] ?? 0) ?>)
                                        </span>
                                    <?php elseif ($fark < 0): ?>
                                        <span class="text-red-600 dark:text-red-400 font-bold">⚠️ Süresi Geçti (<?= abs($fark) ?> gün önce)</span>
                                    <?php elseif ($fark === 0): ?>
                                        <span class="text-red-600 dark:text-red-400 font-bold animate-pulse">⚠️ Son Kullanma Tarihi Bugün!</span>
                                    <?php else: ?>
                                        <span class="text-orange-500 font-bold">⏳ <?= $fark ?> gün kaldı</span>
                                    <?php endif; ?>
                                </div>
                                
                                <form method="POST" action="bildirim-oku.php" style="display:inline;margin:0">
                                    <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?? '' ?>">
                                    <input type="hidden" name="id" value="<?= htmlspecialchars($notif['id']) ?>">
                                    <button type="submit" class="absolute right-2 top-3 text-xs bg-slate-200 dark:bg-slate-600 hover:bg-blue-600 hover:text-white px-2 py-1 rounded transition" title="Okundu Olarak İşaretle">✓</button>
                                </form>
                            </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            <!-- Tema Butonu -->
            <button id="theme-toggle" type="button" class="text-gray-400 hover:bg-gray-700 hover:text-white focus:outline-none focus:ring-2 focus:ring-gray-600 rounded-lg text-sm p-2 transition">
                <svg id="theme-toggle-light-icon" class="hidden w-5 h-5" fill="currentColor" viewBox="0 0 20 20"><path d="M10 2a1 1 0 011 1v1a1 1 0 11-2 0V3a1 1 0 011-1zm4 8a4 4 0 11-8 0 4 4 0 018 0zm-.464 4.95l.707.707a1 1 0 001.414-1.414l-.707-.707a1 1 0 00-1.414 1.414zm2.12-10.607a1 1 0 010 1.414l-.706.707a1 1 0 11-1.414-1.414l.707-.707a1 1 0 011.414 0zM17 11a1 1 0 100-2h-1a1 1 0 100 2h1zm-7 4a1 1 0 011 1v1a1 1 0 11-2 0v-1a1 1 0 011-1zM5.05 6.464A1 1 0 106.465 5.05l-.708-.707a1 1 0 00-1.414 1.414l.707.707zm1.414 8.486l-.707.707a1 1 0 01-1.414-1.414l.707-.707a1 1 0 011.414 1.414zM4 11a1 1 0 100-2H3a1 1 0 000 2h1z" fill-rule="evenodd" clip-rule="evenodd"></path></svg>
                <svg id="theme-toggle-dark-icon" class="hidden w-5 h-5" fill="currentColor" viewBox="0 0 20 20"><path d="M17.293 13.293A8 8 0 016.707 2.707a8.001 8.001 0 1010.586 10.586z"></path></svg>
            </button>
            
            <div class="relative hidden md:block">
                <button type="button" data-menu="menu-hesap" aria-expanded="false" aria-controls="menu-hesap" class="px-3 py-2 rounded-lg hover:bg-slate-800 transition text-sm flex items-center gap-1" title="Hesap">
                    👤 <span class="truncate max-w-[8rem]"><?= htmlspecialchars($_SESSION['username'] ?? '') ?></span> <span class="text-[10px] opacity-60">▼</span>
                </button>
                <div id="menu-hesap" class="hidden absolute right-0 top-full mt-2 w-56 p-2 bg-white dark:bg-slate-800 rounded-xl shadow-2xl border border-slate-200 dark:border-slate-700 z-50">
                    <?php menuOgeleri([['profil.php', '👤', 'Profil & Şifre'], ['sehir-sec.php?degistir=1', '📍', 'Konum Değiştir']], $menuSayfa); ?>
                    <button type="button" class="pwa-install-btn hidden w-full text-left px-3 py-2.5 rounded-lg text-sm text-slate-700 dark:text-slate-200 hover:bg-slate-100 dark:hover:bg-slate-700">📱 Uygulamayı Yükle</button>
                    <a href="cikis.php" class="flex items-center gap-3 px-3 py-2.5 rounded-lg text-sm font-bold text-red-600 dark:text-red-400 hover:bg-red-50 dark:hover:bg-red-900/20"><span>🔓</span>Çıkış</a>
                </div>
            </div>
        </div>
    </div>
</nav>

<!-- ── MOBİL: ALT ÇUBUK VE MENÜ ── -->
<div id="mobil-menu" class="hidden md:hidden fixed inset-0 z-50 bg-black/60" data-menu-kapat>
    <div class="absolute inset-x-0 bottom-0 max-h-[85vh] overflow-y-auto bg-white dark:bg-slate-800 rounded-t-2xl p-4 pb-8">
        <div class="flex justify-between items-center mb-3">
            <span class="font-bold text-slate-800 dark:text-white">👤 <?= htmlspecialchars($_SESSION['username'] ?? '') ?></span>
            <button type="button" data-menu-kapat class="w-10 h-10 text-2xl text-slate-500 dark:text-slate-300" aria-label="Menüyü kapat">&times;</button>
        </div>
        <?php foreach ($menuler as $baslik => $ogeler): ?>
            <h2 class="text-xs font-bold uppercase text-slate-400 mt-3 mb-1 px-3"><?= $baslik ?></h2>
            <div class="grid grid-cols-2 gap-1"><?php menuOgeleri($ogeler, $menuSayfa); ?></div>
        <?php endforeach; ?>
        <h2 class="text-xs font-bold uppercase text-slate-400 mt-3 mb-1 px-3">Hesap</h2>
        <div class="grid grid-cols-2 gap-1">
            <?php menuOgeleri([['profil.php', '👤', 'Profil & Şifre'], ['sehir-sec.php?degistir=1', '📍', 'Konum Değiştir']], $menuSayfa); ?>
            <a href="cikis.php" class="flex items-center gap-3 px-3 py-2.5 rounded-lg text-sm font-bold text-red-600 dark:text-red-400"><span>🔓</span>Çıkış</a>
            <button type="button" class="pwa-install-btn hidden text-left px-3 py-2.5 rounded-lg text-sm text-slate-700 dark:text-slate-200">📱 Uygulamayı Yükle</button>
        </div>
    </div>
</div>

<nav class="md:hidden fixed bottom-0 inset-x-0 z-40 bg-white dark:bg-slate-800 border-t border-slate-200 dark:border-slate-700 grid grid-cols-5 text-[11px] text-center" aria-label="Alt menü">
    <?php foreach ([['index.php', '📊', 'Özet'], ['envanter.php', '📦', 'Envanter'], ['urun-ekle.php', '➕', 'Ekle'], ['hizli-tuket.php', '🗑️', 'Tüket']] as $l): ?>
        <a href="<?= $l[0] ?>" class="py-2 <?= $menuSayfa === $l[0] ? 'text-blue-600 dark:text-blue-400 font-bold bg-blue-50 dark:bg-blue-900/20' : 'text-slate-600 dark:text-slate-300' ?>">
            <span class="block text-lg leading-6"><?= $l[1] ?></span><?= $l[2] ?>
        </a>
    <?php endforeach; ?>
    <button type="button" data-menu="mobil-menu" aria-expanded="false" aria-controls="mobil-menu" class="py-2 text-slate-600 dark:text-slate-300">
        <span class="block text-lg leading-6">☰</span>Menü
    </button>
</nav>

<div class="container mx-auto p-4 md:p-6">

<script nonce="<?= $cspNonce ?>">
    // Tema Değiştirme
    var themeToggleDarkIcon = document.getElementById('theme-toggle-dark-icon');
    var themeToggleLightIcon = document.getElementById('theme-toggle-light-icon');

    if (document.documentElement.classList.contains('dark')) {
        themeToggleLightIcon.classList.remove('hidden');
    } else {
        themeToggleDarkIcon.classList.remove('hidden');
    }

    var themeToggleBtn = document.getElementById('theme-toggle');
    themeToggleBtn.addEventListener('click', function() {
        themeToggleDarkIcon.classList.toggle('hidden');
        themeToggleLightIcon.classList.toggle('hidden');

        if (localStorage.getItem('color-theme')) {
            if (localStorage.getItem('color-theme') === 'light') {
                document.documentElement.classList.add('dark');
                localStorage.setItem('color-theme', 'dark');
            } else {
                document.documentElement.classList.remove('dark');
                localStorage.setItem('color-theme', 'light');
            }
        } else {
            if (document.documentElement.classList.contains('dark')) {
                document.documentElement.classList.remove('dark');
                localStorage.setItem('color-theme', 'light');
            } else {
                document.documentElement.classList.add('dark');
                localStorage.setItem('color-theme', 'dark');
            }
        }
    });

    // Mobil ve Masaüstü Uyumlu Bildirim Menüsü Açma/Kapatma
    const notifBtn = document.getElementById('notifDropdownBtn');
    const notifMenu = document.getElementById('notifDropdownMenu');

    if (notifBtn && notifMenu) {
        notifBtn.addEventListener('click', function(e) {
            e.stopPropagation();
            menuleriKapat();
            notifMenu.classList.toggle('hidden');
        });

        document.addEventListener('click', function(e) {
            if (!notifMenu.contains(e.target) && !notifBtn.contains(e.target)) {
                notifMenu.classList.add('hidden');
            }
        });
    }

    // PWA Service Worker Kaydı
    if ('serviceWorker' in navigator) {
        window.addEventListener('load', () => {
            navigator.serviceWorker.register('/stok-takip/sw.js', { scope: '/stok-takip/' })
                .then(reg => {
                    reg.addEventListener('updatefound', () => {
                        const newSW = reg.installing;
                        newSW.addEventListener('statechange', () => {
                            if (newSW.state === 'installed' && navigator.serviceWorker.controller) {
                                console.log('[SW] Yeni sürüm mevcut, sayfayı yenileyin.');
                            }
                        });
                    });
                })
                .catch(err => console.warn('[SW] Kayıt hatası:', err));
        });
    }

    // PWA kurulum düğmeleri (masaüstü hesap menüsü ve mobil menü)
    let deferredPrompt = null;
    const installBtns = document.querySelectorAll('.pwa-install-btn');
    const kurulumDugmesi = goster => installBtns.forEach(b => b.classList.toggle('hidden', !goster));

    window.addEventListener('beforeinstallprompt', e => {
        e.preventDefault();
        deferredPrompt = e;
        kurulumDugmesi(true);
    });
    installBtns.forEach(btn => btn.addEventListener('click', async () => {
        if (!deferredPrompt) return;
        deferredPrompt.prompt();
        const { outcome } = await deferredPrompt.userChoice;
        if (outcome === 'accepted') kurulumDugmesi(false);
        deferredPrompt = null;
    }));
    window.addEventListener('appinstalled', () => {
        kurulumDugmesi(false);
        deferredPrompt = null;
    });
</script>