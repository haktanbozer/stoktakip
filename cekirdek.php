<?php
// cekirdek.php - Veritabanından bağımsız temel katman
// (.env, oturum, loglama, hata yakalama, güvenlik başlıkları, yardımcı fonksiyonlar)
// error.php de bunu kullanır; böylece veritabanı kapalıyken hata sayfası açılabilir.

if (defined('STOK_CEKIRDEK')) { return; }
define('STOK_CEKIRDEK', true);

// 1. .env DOSYASI
function yukleEnv($yol) {
    if (!is_readable($yol)) {
        return;
    }
    foreach (file($yol, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $satir) {
        $satir = trim($satir);
        if ($satir === '' || $satir[0] === '#' || strpos($satir, '=') === false) continue;

        list($isim, $deger) = explode('=', $satir, 2);
        $isim  = trim($isim);
        $deger = trim($deger);
        // Yalnızca değeri saran TEK bir tırnak çiftini kaldır (şifrenin içindeki tırnaklar korunur)
        $uzunluk = strlen($deger);
        if ($uzunluk >= 2 && ($deger[0] === '"' || $deger[0] === "'") && $deger[$uzunluk - 1] === $deger[0]) {
            $deger = substr($deger, 1, -1);
        }

        if (!array_key_exists($isim, $_SERVER) && !array_key_exists($isim, $_ENV)) {
            putenv("$isim=$deger");
            $_ENV[$isim]    = $deger;
            $_SERVER[$isim] = $deger;
        }
    }
}
yukleEnv(__DIR__ . '/.env');

function envDeger($isim, $varsayilan = '') {
    $deger = getenv($isim);
    if ($deger === false || $deger === '') {
        $deger = $_ENV[$isim] ?? ($_SERVER[$isim] ?? '');
    }
    return $deger === '' ? $varsayilan : $deger;
}

// .env içinde örnek değerler değil, gerçek veritabanı bilgileri var mı?
function veritabaniAyarliMi() {
    return envDeger('DB_HOST') !== ''
        && !in_array(envDeger('DB_NAME'), ['', 'dbname'], true)
        && !in_array(envDeger('DB_USER'), ['', 'dbuser'], true);
}

// PHP ve MySQL aynı saat dilimini kullanır (MySQL tarafı db.php'de ayarlanır)
if (!@date_default_timezone_set(envDeger('APP_TIMEZONE', 'Europe/Istanbul'))) {
    date_default_timezone_set('Europe/Istanbul');
}

// 2. LOGLAMA
function korumaliKlasor($yol) {
    if (!is_dir($yol)) {
        @mkdir($yol, 0750, true);
    }
    if (!file_exists($yol . '/.htaccess')) {
        @file_put_contents($yol . '/.htaccess',
            "<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n");
    }
}

function sistemLogla($mesaj, $seviye = 'ERROR') {
    $logDizini = __DIR__ . '/logs';
    korumaliKlasor($logDizini);
    // Satır sonları temizlenir: kullanıcı girdisiyle sahte log satırı üretilemez
    $mesaj = str_replace(["\r", "\n"], ' ', (string)$mesaj);
    error_log(sprintf("[%s] [%s] %s%s", date('Y-m-d H:i:s'), $seviye, $mesaj, PHP_EOL), 3, $logDizini . '/app_' . date('Y-m-d') . '.log');
}

// 3. HATA YAKALAYICILAR
// Hatalar ekrana değil loga yazılır; sunucu ayarı açık olsa bile kullanıcı teknik ayrıntı görmez
if (envDeger('APP_ENV') !== 'local') {
    ini_set('display_errors', '0');
}
set_error_handler(function($errno, $errstr, $errfile, $errline) {
    if (!(error_reporting() & $errno)) {
        return;
    }
    $seviye = 'ERROR';
    if ($errno === E_WARNING || $errno === E_USER_WARNING) $seviye = 'WARNING';
    if (in_array($errno, [E_NOTICE, E_USER_NOTICE, E_DEPRECATED, E_USER_DEPRECATED], true)) $seviye = 'INFO';

    sistemLogla("$errstr | Dosya: $errfile | Satır: $errline", $seviye);
    return false;
});

function hataSayfasinaGit() {
    if (PHP_SAPI !== 'cli' && !headers_sent() && basename($_SERVER['SCRIPT_NAME'] ?? '') !== 'error.php') {
        header("Location: error.php");
        exit;
    }
    echo "Sistemde teknik bir sorun oluştu.";
}

set_exception_handler(function($e) {
    sistemLogla("Yakalanmamış İstisna: " . $e->getMessage() . " | Dosya: " . $e->getFile() . " | Satır: " . $e->getLine(), 'CRITICAL');
    hataSayfasinaGit();
});

register_shutdown_function(function() {
    $error = error_get_last();
    if ($error !== NULL && in_array($error['type'], [E_ERROR, E_CORE_ERROR, E_COMPILE_ERROR, E_RECOVERABLE_ERROR])) {
        sistemLogla("Kritik Hata (Fatal): " . $error['message'] . " | Dosya: " . $error['file'] . " | Satır: " . $error['line'], 'FATAL');
        if (!headers_sent() && basename($_SERVER['SCRIPT_NAME'] ?? '') !== 'error.php') {
            header("Location: error.php");
        }
    }
});

// 4. OTURUM
$isSecure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || ($_SERVER['SERVER_PORT'] ?? 80) == 443;

if (PHP_SAPI === 'cli') {
    $_SESSION = [];
} elseif (session_status() === PHP_SESSION_NONE) {
    $session_folder = __DIR__ . '/sessions';
    korumaliKlasor($session_folder);
    session_save_path($session_folder);

    session_set_cookie_params([
        'lifetime' => 0,            // Tarayıcı kapanınca silinsin
        'path'     => '/',
        'domain'   => '',
        'secure'   => $isSecure,    // HTTPS varsa sadece güvenli kanaldan gönder
        'httponly' => true,         // JavaScript ile erişilemez
        'samesite' => 'Strict'      // CSRF koruması
    ]);
    ini_set('session.use_strict_mode', '1');  // Sunucunun üretmediği oturum kimliklerini reddet
    ini_set('session.gc_maxlifetime', '86400');
    ini_set('session.gc_probability', '1');
    ini_set('session.gc_divisor', '100');
    session_name('STOK_SESSID'); // Aynı alan adındaki diğer PHP uygulamalarıyla karışmasın
    session_start();
}

// CSRF token (1 saatte bir yenilenir)
if (empty($_SESSION['csrf_token']) || !isset($_SESSION['csrf_token_time']) || (time() - $_SESSION['csrf_token_time']) > 3600) {
    $_SESSION['csrf_token']      = bin2hex(random_bytes(32));
    $_SESSION['csrf_token_time'] = time();
}

function csrfGecerliMi($token) {
    return is_string($token) && !empty($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
}

function csrfKontrol($token) {
    if (!csrfGecerliMi($token)) {
        sistemLogla("CSRF Hatası (Token uyuşmazlığı veya zaman aşımı): IP: " . ($_SERVER['REMOTE_ADDR'] ?? 'Bilinmiyor'), 'SECURITY');
        http_response_code(403);
        die("Güvenlik Hatası: Oturumunuzun süresi dolmuş veya işlem doğrulanamadı. Lütfen sayfayı yenileyip tekrar deneyin.");
    }
}

function csrfAlaniniEkle() {
    return '<input type="hidden" name="csrf_token" value="' . htmlspecialchars($_SESSION['csrf_token']) . '">';
}

// 5. YARDIMCI FONKSİYONLAR
const STANDART_BIRIMLER = ['Adet', 'Paket', 'Kg', 'Litre'];

// Formdan gelen birimi dört standart birimden birine sabitler
function birimDogrula($birim) {
    $birim = is_string($birim) ? trim($birim) : '';
    return in_array($birim, STANDART_BIRIMLER, true) ? $birim : 'Adet';
}

// PHP değerini <script> içine güvenle basar
function jsVeri($deger) {
    return json_encode($deger, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE);
}

// Deneme sınırlarında kullanılan istemci anahtarı
function istemciAnahtari() {
    $ip  = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    $bin = @inet_pton($ip);
    // IPv6'da bir kullanıcı koca bir /64 bloğa sahiptir; blok tek istemci sayılır
    if ($bin !== false && strlen($bin) === 16) {
        return inet_ntop(substr($bin, 0, 8) . str_repeat("\0", 8));
    }
    return $ip;
}

// LIKE aramasında kullanıcı metnindeki % ve _ işaretlerini etkisizleştirir
function likeKacir($metin) {
    return '%' . addcslashes($metin, '%_\\') . '%';
}

// Statik dosya adresi: dosya değişince ?v= değişir, tarayıcı önbelleği eskimez
function varlik($yol) {
    return $yol . '?v=' . (@filemtime(__DIR__ . '/' . $yol) ?: '1');
}

// 6. GÜVENLİK BAŞLIKLARI
$cspNonce = bin2hex(random_bytes(16));

if (PHP_SAPI !== 'cli' && !headers_sent()) {
    header("X-Frame-Options: SAMEORIGIN");
    header("X-Content-Type-Options: nosniff");
    header("Referrer-Policy: strict-origin-when-cross-origin");
    if ($isSecure) {
        header("Strict-Transport-Security: max-age=31536000");
    }
    // Tüm kütüphaneler assets/ altından sunulur; dış betik kaynağına izin verilmez.
    header("Content-Security-Policy: " .
        "default-src 'self'; " .
        "base-uri 'self'; " .
        "object-src 'none'; " .
        "form-action 'self'; " .
        "frame-ancestors 'self'; " .
        "script-src 'self' 'nonce-{$cspNonce}'; " .
        "style-src 'self' 'unsafe-inline'; " .
        "img-src 'self' data: blob:; " .
        "media-src 'self' blob:; " .
        "worker-src 'self' blob:; " .
        "font-src 'self'; " .
        "connect-src 'self' https://world.openfoodfacts.org");
}
