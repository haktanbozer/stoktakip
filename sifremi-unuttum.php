<?php
// sifremi-unuttum.php - Şifre sıfırlama bağlantısı isteme
require 'db.php';
require_once __DIR__ . '/uygulama/sifre-sifirlama.php';

if (isset($_SESSION['user_id'])) {
    header("Location: profil.php");
    exit;
}

$acik = sifreSifirlamaAcikMi();

if ($acik && $_SERVER['REQUEST_METHOD'] === 'POST') {
    csrfKontrol($_POST['csrf_token'] ?? '');
    $girilen = is_string($_POST['hesap'] ?? null) ? mb_substr(trim($_POST['hesap']), 0, 150, 'UTF-8') : '';
    $istek   = $girilen !== '' ? sifirlamaIstegiOlustur($pdo, $girilen, istemciAnahtari()) : null;

    // Yanıt her durumda aynıdır ve e-postadan ÖNCE tamamlanır; süreden de hesap varlığı anlaşılmaz.
    header("Location: sifremi-unuttum.php?gonderildi=1");
    session_write_close();
    if (function_exists('fastcgi_finish_request')) {
        fastcgi_finish_request();
    } elseif (function_exists('litespeed_finish_request')) {
        litespeed_finish_request();
    } else {
        // Diğer sunucular (mod_php): içerik uzunluğu bildirilen yanıt hemen iletilir
        ignore_user_abort(true);
        header('Connection: close');
        header('Content-Encoding: none');
        header('Content-Length: 0');
        while (ob_get_level() > 0) { ob_end_flush(); }
        flush();
    }
    if ($istek) {
        sifirlamaEpostasiGonder($istek[0], $istek[1]);
    }
    exit;
}
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Şifremi Unuttum - StokTakip</title>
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
        <h1 class="text-2xl font-bold text-slate-800 dark:text-white mb-2">Şifremi Unuttum</h1>
        <?php if (!$acik): ?>
            <p class="text-sm text-slate-600 dark:text-slate-300 mb-6">Bu sistemde e-posta ayarı yapılmamış. Şifrenizin yenilenmesi için yöneticinize başvurun.</p>
        <?php elseif (isset($_GET['gonderildi'])): ?>
            <p class="bg-green-50 dark:bg-green-900/30 text-green-800 dark:text-green-200 border border-green-200 dark:border-green-800 p-3 rounded-lg text-sm mb-6">
                Bu bilgilerle bir hesap varsa sıfırlama bağlantısı e-posta adresine gönderildi. Bağlantı <?= SIFIRLAMA_DAKIKA ?> dakika geçerli. Gelmediyse istenmeyen klasörüne bakın.
            </p>
        <?php else: ?>
            <p class="text-sm text-slate-500 dark:text-slate-400 mb-6">Kullanıcı adınızı veya e-posta adresinizi yazın, size yeni şifre bağlantısı gönderelim.</p>
            <form method="POST" class="space-y-5 mb-6">
                <?= csrfAlaniniEkle() ?>
                <input type="text" name="hesap" required maxlength="150" autocomplete="username" aria-label="Kullanıcı adı veya e-posta" placeholder="Kullanıcı adı veya e-posta" class="w-full p-2.5 border border-slate-300 dark:border-slate-600 rounded-lg focus:ring-2 focus:ring-blue-500 outline-none bg-white dark:bg-slate-700 text-slate-900 dark:text-white">
                <button type="submit" class="w-full bg-blue-600 hover:bg-blue-700 text-white font-semibold py-3 rounded-lg transition">Bağlantı Gönder</button>
            </form>
        <?php endif; ?>
        <a href="login.php" class="text-sm text-blue-600 dark:text-blue-400 hover:underline">← Giriş sayfasına dön</a>
    </div>
</body>
</html>
