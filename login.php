<?php
require 'db.php';

// 1. Zaten oturum açıksa yönlendir
if (isset($_SESSION['user_id'])) {
    header("Location: sehir-sec.php");
    exit;
}

// "Beni hatırla" çerezini yazar / siler
function hatirlaCereziYaz($deger, $bitis) {
    global $isSecure;
    setcookie('remember_user', $deger, [
        'expires'  => $bitis,
        'path'     => '/',
        'domain'   => '',
        'secure'   => $isSecure,
        'httponly' => true,
        'samesite' => 'Strict'
    ]);
}

function hatirlaAnahtariOlustur($pdo, $kullaniciId) {
    $token = bin2hex(random_bytes(32));
    $pdo->prepare("UPDATE users SET remember_token = ?, remember_token_expires = DATE_ADD(NOW(), INTERVAL 30 DAY) WHERE id = ?")
        ->execute([hash('sha256', $token), $kullaniciId]);
    hatirlaCereziYaz($token, time() + 30 * 24 * 3600);
}

function oturumAc($kullanici) {
    session_regenerate_id(true);
    $_SESSION['user_id']   = $kullanici['id'];
    $_SESSION['username']  = $kullanici['username'];
    $_SESSION['role']      = $kullanici['role'];
    $_SESSION['sifre_izi'] = sifreParmakIzi($kullanici['password']);
}

// 2. "BENİ HATIRLA" ÇEREZİNİ KONTROL ET VE OTOMATİK GİRİŞ YAP
if (isset($_COOKIE['remember_user']) && is_string($_COOKIE['remember_user'])) {
    $stmtRem = $pdo->prepare("SELECT id, username, role, password FROM users WHERE remember_token = ? AND remember_token_expires > NOW()");
    $stmtRem->execute([hash('sha256', $_COOKIE['remember_user'])]);
    $remUser = $stmtRem->fetch();

    if ($remUser) {
        // Token rotation: eski anahtar geçersiz olur, yenisi üretilir
        hatirlaAnahtariOlustur($pdo, $remUser['id']);
        oturumAc($remUser);
        auditLog('LOGIN_COOKIE', "Beni hatırla çereziyle otomatik giriş: {$remUser['username']}");
        header("Location: sehir-sec.php");
        exit;
    }
    // Geçersiz veya süresi dolmuş çerezi temizle
    hatirlaCereziYaz('', time() - 3600);
}

$error = '';
$infoMsg = '';

// URL Mesajları
if (isset($_GET['msg'])) {
    if ($_GET['msg'] === 'cikis_yapildi') {
        $infoMsg = "Oturumunuz başarıyla kapatıldı.";
    } elseif ($_GET['msg'] === 'deleted') {
        $error = "Hesabınız sistemde bulunamadı veya silinmiş.";
    } elseif ($_GET['msg'] === 'sifre_degisti') {
        $infoMsg = "Şifreniz değiştirildiği için yeniden giriş yapmanız gerekiyor.";
    }
}

// --- GİRİŞ DENEMESİ SINIRI ---
// Kilit, IP + kullanıcı adı çiftine uygulanır: yabancı biri yanlış şifre deneyerek hesabın
// asıl sahibini kilitleyemez. Tek IP'den çok sayıda farklı hesap denemesi ayrıca engellenir.
// Tüm süreler MySQL saatiyle hesaplanır.
const GIRIS_LIMITI    = 3;   // IP + kullanıcı adı başına
const GIRIS_IP_LIMITI = 20;  // Tek IP'nin toplam denemesi
const KILIT_DAKIKA    = 30;

function istemciAnahtari() {
    $ip  = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    $bin = @inet_pton($ip);
    // IPv6'da bir kullanıcı koca bir /64 bloğa sahiptir; blok tek istemci sayılır
    if ($bin !== false && strlen($bin) === 16) {
        return inet_ntop(substr($bin, 0, 8) . str_repeat("\0", 8));
    }
    return $ip;
}

function kalanKilitDakikasi($pdo, $ip, $kullanici) {
    $stmt = $pdo->prepare("SELECT TIMESTAMPDIFF(SECOND, NOW(), locked_until) FROM login_attempts WHERE ip_address = ? AND username = ? AND locked_until > NOW()");
    $stmt->execute([$ip, $kullanici]);
    $saniye = $stmt->fetchColumn();
    if ($saniye !== false) {
        return max(1, (int)ceil($saniye / 60));
    }
    $stmt = $pdo->prepare("SELECT COALESCE(SUM(attempts), 0) FROM login_attempts WHERE ip_address = ? AND last_attempt > DATE_SUB(NOW(), INTERVAL " . KILIT_DAKIKA . " MINUTE)");
    $stmt->execute([$ip]);
    return $stmt->fetchColumn() >= GIRIS_IP_LIMITI ? KILIT_DAKIKA : 0;
}

$kilitDakika = 0;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrfKontrol($_POST['csrf_token'] ?? '');

    $username    = is_string($_POST['username'] ?? null) ? mb_substr(trim($_POST['username']), 0, 100, 'UTF-8') : '';
    $password    = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
    $remember_me = isset($_POST['remember_me']);
    $ip_address  = istemciAnahtari();

    $kilitDakika = kalanKilitDakikasi($pdo, $ip_address, $username);

    if ($kilitDakika > 0) {
        $error = "⛔ Çok fazla başarısız deneme! Girişiniz kilitlendi. {$kilitDakika} dakika bekleyin.";
    } else {
        // Deneme, şifre kontrolünden ÖNCE sayılır; paralel isteklerle limit aşılamaz
        $pdo->prepare("INSERT INTO login_attempts (ip_address, username, attempts, last_attempt) VALUES (?, ?, 1, NOW())
            ON DUPLICATE KEY UPDATE
                attempts     = IF(locked_until IS NOT NULL OR last_attempt IS NULL OR last_attempt < DATE_SUB(NOW(), INTERVAL " . KILIT_DAKIKA . " MINUTE), 1, attempts + 1),
                locked_until = NULL,
                last_attempt = NOW()")->execute([$ip_address, $username]);
        $stmt = $pdo->prepare("SELECT attempts FROM login_attempts WHERE ip_address = ? AND username = ?");
        $stmt->execute([$ip_address, $username]);
        $deneme = (int)$stmt->fetchColumn();

        $user = false;
        if ($deneme <= GIRIS_LIMITI) {
            $stmt = $pdo->prepare("SELECT id, username, password, role FROM users WHERE username = ?");
            $stmt->execute([$username]);
            $user = $stmt->fetch();
            // Kullanıcı yoksa da aynı süre harcanır; kullanıcı adları süreden anlaşılamaz
            $hash = $user ? $user['password'] : '$2y$10$lzo0olFGunEF1i03h3jr7umxZlOm/5Eo/7m5oE8n2UcFgB8U4wf7G';
            if (!password_verify($password, $hash)) {
                $user = false;
            }
        }

        if ($user) {
            // --- BAŞARILI GİRİŞ ---
            $pdo->prepare("DELETE FROM login_attempts WHERE (ip_address = ? AND username = ?) OR last_attempt < DATE_SUB(NOW(), INTERVAL 1 DAY)")
                ->execute([$ip_address, $username]);

            if (password_needs_rehash($user['password'], PASSWORD_DEFAULT)) {
                $user['password'] = password_hash($password, PASSWORD_DEFAULT);
                $pdo->prepare("UPDATE users SET password = ? WHERE id = ?")->execute([$user['password'], $user['id']]);
            }

            oturumAc($user);
            auditLog('LOGIN', "Giriş başarılı: {$user['username']}");

            if ($remember_me) {
                hatirlaAnahtariOlustur($pdo, $user['id']);
            }

            header("Location: sehir-sec.php");
            exit;
        }

        // --- BAŞARISIZ GİRİŞ ---
        if ($deneme >= GIRIS_LIMITI) {
            $pdo->prepare("UPDATE login_attempts SET locked_until = DATE_ADD(NOW(), INTERVAL " . KILIT_DAKIKA . " MINUTE) WHERE ip_address = ? AND username = ?")
                ->execute([$ip_address, $username]);
            $kilitDakika = KILIT_DAKIKA;
            $error = "⛔ " . GIRIS_LIMITI . " kez hatalı giriş yapıldı! Girişiniz " . KILIT_DAKIKA . " dakika kilitlendi.";
            sistemLogla("Brute Force Şüphesi: {$username} ({$ip_address})", 'SECURITY');
        } else {
            $error = "Hatalı kullanıcı adı veya şifre! (Kalan deneme hakkı: " . (GIRIS_LIMITI - $deneme) . ")";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="tr" class="light">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Giriş Yap - StokTakip</title>
    <link rel="manifest" href="manifest.json">
    <link rel="icon" type="image/png" href="icons/favicon.png">
    <link rel="icon" type="image/png" sizes="192x192" href="icons/icon-192x192.png">
    <link rel="apple-touch-icon" href="icons/icon-192x192.png">
    <meta name="theme-color" content="#4f46e5">
    <link rel="stylesheet" href="<?= varlik('assets/css/app.css') ?>">
    <script nonce="<?= $cspNonce ?>">
        if (localStorage.getItem('color-theme') === 'dark' || (!('color-theme' in localStorage) && window.matchMedia('(prefers-color-scheme: dark)').matches)) {
            document.documentElement.classList.add('dark');
        } else {
            document.documentElement.classList.remove('dark');
        }
    </script>
    <style> body { transition: background-color 0.3s, color 0.3s; } </style>
</head>
<body class="bg-slate-100 dark:bg-slate-900 flex items-center justify-center min-h-screen relative p-4 transition-colors">

    <button id="theme-toggle" type="button" class="absolute top-4 right-4 text-gray-500 dark:text-gray-400 hover:bg-gray-200 dark:hover:bg-gray-700 focus:outline-none focus:ring-2 focus:ring-gray-200 dark:focus:ring-gray-700 rounded-lg text-sm p-2.5 transition">
        <svg id="theme-toggle-light-icon" class="hidden w-5 h-5" fill="currentColor" viewBox="0 0 20 20"><path d="M10 2a1 1 0 011 1v1a1 1 0 11-2 0V3a1 1 0 011-1zm4 8a4 4 0 11-8 0 4 4 0 018 0zm-.464 4.95l.707.707a1 1 0 001.414-1.414l-.707-.707a1 1 0 00-1.414 1.414zm2.12-10.607a1 1 0 010 1.414l-.706.707a1 1 0 11-1.414-1.414l.707-.707a1 1 0 011.414 0zM17 11a1 1 0 100-2h-1a1 1 0 100 2h1zm-7 4a1 1 0 011 1v1a1 1 0 11-2 0v-1a1 1 0 011-1zM5.05 6.464A1 1 0 106.465 5.05l-.708-.707a1 1 0 00-1.414 1.414l.707.707zm1.414 8.486l-.707.707a1 1 0 01-1.414-1.414l.707-.707a1 1 0 011.414 1.414zM4 11a1 1 0 100-2H3a1 1 0 000 2h1z" fill-rule="evenodd" clip-rule="evenodd"></path></svg>
        <svg id="theme-toggle-dark-icon" class="hidden w-5 h-5" fill="currentColor" viewBox="0 0 20 20"><path d="M17.293 13.293A8 8 0 016.707 2.707a8.001 8.001 0 1010.586 10.586z"></path></svg>
    </button>

    <div class="bg-white dark:bg-slate-800 p-8 rounded-2xl shadow-xl w-full max-w-md border border-slate-200 dark:border-slate-700 transition-colors">
        <div class="text-center mb-8">
            <h1 class="text-3xl font-bold text-blue-600 dark:text-blue-400 transition-colors">StokTakip</h1>
            <p class="text-slate-400 dark:text-slate-500 mt-2 text-sm">Ev & Kiler Envanter Yönetimi</p>
        </div>

        <?php if(!empty($infoMsg)): ?>
            <div class="bg-blue-50 dark:bg-blue-900/30 text-blue-700 dark:text-blue-300 p-3 rounded-lg mb-6 text-center text-sm border border-blue-200 dark:border-blue-800">
                <?= htmlspecialchars($infoMsg) ?>
            </div>
        <?php endif; ?>
        
        <?php if(!empty($error)): ?>
            <div class="bg-red-50 dark:bg-red-900/30 text-red-700 dark:text-red-300 p-3.5 rounded-lg mb-6 text-center text-sm border border-red-200 dark:border-red-800 font-medium">
                <?= htmlspecialchars($error) ?>
            </div>
        <?php endif; ?>

        <?php if($kilitDakika === 0): ?>
        <form method="POST" class="space-y-5">
            <?php echo csrfAlaniniEkle(); ?>
            <div>
                <label class="block text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider mb-1.5">Kullanıcı Adı</label>
                <input type="text" name="username" required autocomplete="username" class="w-full p-2.5 border border-slate-300 dark:border-slate-600 rounded-lg focus:ring-2 focus:ring-blue-500 outline-none bg-white dark:bg-slate-700 text-slate-900 dark:text-white transition-colors">
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider mb-1.5">Şifre</label>
                <input type="password" name="password" required autocomplete="current-password" class="w-full p-2.5 border border-slate-300 dark:border-slate-600 rounded-lg focus:ring-2 focus:ring-blue-500 outline-none bg-white dark:bg-slate-700 text-slate-900 dark:text-white transition-colors">
            </div>
            <div class="flex items-center justify-between">
                <label for="remember_me" class="flex items-center cursor-pointer">
                    <input id="remember_me" name="remember_me" type="checkbox" class="h-4 w-4 text-blue-600 dark:bg-slate-700 dark:border-slate-600 focus:ring-blue-500 border-gray-300 rounded">
                    <span class="ml-2 block text-sm text-slate-600 dark:text-slate-300">Beni Hatırla (30 Gün)</span>
                </label>
            </div>
            <button type="submit" class="w-full bg-blue-600 hover:bg-blue-700 text-white font-semibold py-3 rounded-lg transition shadow-lg shadow-blue-500/30">
                Giriş Yap
            </button>
        </form>
        <?php else: ?>
            <div class="text-center py-4">
                <p class="text-slate-500 dark:text-slate-400 text-sm">Giriş denemeleri geçici olarak askıya alındı.</p>
                <a href="login.php" class="inline-block mt-4 bg-slate-200 dark:bg-slate-700 text-slate-700 dark:text-slate-200 px-4 py-2 rounded text-sm hover:bg-slate-300 dark:hover:bg-slate-600 transition">
                    Durumu Kontrol Et
                </a>
            </div>
        <?php endif; ?>
    </div>

    <script nonce="<?= $cspNonce ?>">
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
    </script>
</body>
</html>