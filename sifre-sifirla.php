<?php
// sifre-sifirla.php - E-postadaki bağlantıyla yeni şifre belirleme
require 'db.php';
require_once __DIR__ . '/uygulama/sifre-sifirlama.php';

// Adresteki anahtar başka sitelere Referer ile sızmasın, önbellekte kalmasın
header('Referrer-Policy: no-referrer');
header('Cache-Control: no-store');

$anahtar = $_POST['anahtar'] ?? $_GET['anahtar'] ?? '';
$gecerli = (bool)sifirlamaKullanicisi($pdo, $anahtar);
$hata    = '';

if ($gecerli && $_SERVER['REQUEST_METHOD'] === 'POST') {
    csrfKontrol($_POST['csrf_token'] ?? '');
    $yeni   = is_string($_POST['yeni_sifre'] ?? null) ? $_POST['yeni_sifre'] : '';
    $tekrar = $_POST['yeni_sifre_tekrar'] ?? '';
    if (strlen($yeni) < 8) {
        $hata = 'Yeni şifre en az 8 karakter olmalıdır.';
    } elseif ($yeni !== $tekrar) {
        $hata = 'Yeni şifreler birbiriyle uyuşmuyor!';
    } elseif (sifreyiSifirla($pdo, $anahtar, $yeni)) {
        unset($_SESSION['user_id']); // Bu tarayıcıda açık oturum varsa kapat
        header("Location: login.php?msg=sifre_yenilendi");
        exit;
    } else {
        $gecerli = false;
    }
}
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Yeni Şifre - StokTakip</title>
    <link rel="icon" type="image/png" href="icons/favicon.png">
    <script nonce="<?= $cspNonce ?>">
        if (localStorage.getItem('color-theme') === 'dark' || (!('color-theme' in localStorage) && window.matchMedia('(prefers-color-scheme: dark)').matches)) {
            document.documentElement.classList.add('dark');
        }
    </script>
    <link rel="stylesheet" href="<?= varlik('assets/css/app.css') ?>">
</head>
<body class="bg-slate-100 dark:bg-slate-900 flex items-center justify-center min-h-screen p-4">
    <div class="bg-white dark:bg-slate-800 p-8 rounded-2xl shadow-xl w-full max-w-md border border-slate-200 dark:border-slate-700">
        <h1 class="text-2xl font-bold text-slate-800 dark:text-white mb-2">Yeni Şifre Belirle</h1>
        <?php if (!$gecerli): ?>
            <p class="bg-red-50 dark:bg-red-900/30 text-red-700 dark:text-red-300 border border-red-200 dark:border-red-800 p-3 rounded-lg text-sm my-6">Bu bağlantı geçersiz, süresi dolmuş veya daha önce kullanılmış.</p>
            <a href="sifremi-unuttum.php" class="text-sm text-blue-600 dark:text-blue-400 hover:underline">Yeni bağlantı iste</a>
        <?php else: ?>
            <?php if ($hata): ?>
                <p class="bg-red-50 dark:bg-red-900/30 text-red-700 dark:text-red-300 border border-red-200 dark:border-red-800 p-3 rounded-lg text-sm my-4"><?= htmlspecialchars($hata) ?></p>
            <?php endif; ?>
            <form method="POST" action="sifre-sifirla.php" class="space-y-4 mt-6">
                <?= csrfAlaniniEkle() ?>
                <input type="hidden" name="anahtar" value="<?= htmlspecialchars($anahtar) ?>">
                <input type="password" name="yeni_sifre" required minlength="8" autocomplete="new-password" aria-label="Yeni şifre" placeholder="Yeni şifre (en az 8 karakter)" class="w-full p-2.5 border border-slate-300 dark:border-slate-600 rounded-lg focus:ring-2 focus:ring-blue-500 outline-none bg-white dark:bg-slate-700 text-slate-900 dark:text-white">
                <input type="password" name="yeni_sifre_tekrar" required minlength="8" autocomplete="new-password" aria-label="Yeni şifre tekrar" placeholder="Yeni şifre (tekrar)" class="w-full p-2.5 border border-slate-300 dark:border-slate-600 rounded-lg focus:ring-2 focus:ring-blue-500 outline-none bg-white dark:bg-slate-700 text-slate-900 dark:text-white">
                <button type="submit" class="w-full bg-blue-600 hover:bg-blue-700 text-white font-semibold py-3 rounded-lg transition">Şifreyi Kaydet</button>
            </form>
        <?php endif; ?>
    </div>
</body>
</html>
