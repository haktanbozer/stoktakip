<?php
// uygulama/sifre-sifirlama.php - "Şifremi unuttum" iş kuralları
require_once __DIR__ . '/eposta.php';

const SIFIRLAMA_DAKIKA       = 30; // Bağlantının geçerlilik süresi
const SIFIRLAMA_HESAP_LIMITI = 3;  // Bir hesaba saatte en çok bu kadar e-posta
const SIFIRLAMA_IP_LIMITI    = 10; // Bir IP'den saatte en çok bu kadar istek

// Özellik için SMTP ve geçerli APP_URL gerekir
function sifreSifirlamaAcikMi() {
    return epostaAyarliMi() && uygulamaAdresi() !== '';
}

// Hesap varsa ve limit aşılmadıysa [kullanıcı, anahtar] verir, yoksa null.
// Çağıran taraf sonucu ekrana YANSITMAZ; hesabın var olup olmadığı anlaşılmamalıdır.
function sifirlamaIstegiOlustur($pdo, $girilen, $ip) {
    $pdo->exec("DELETE FROM password_resets WHERE created_at < DATE_SUB(NOW(), INTERVAL 1 DAY)");

    $stmt = $pdo->prepare("SELECT COUNT(*) FROM password_resets WHERE ip_address = ? AND created_at > DATE_SUB(NOW(), INTERVAL 1 HOUR)");
    $stmt->execute([$ip]);
    if ($stmt->fetchColumn() >= SIFIRLAMA_IP_LIMITI) {
        sistemLogla("Şifre sıfırlama IP limiti aşıldı: $ip", 'SECURITY');
        return null;
    }

    $stmt = $pdo->prepare("SELECT id, username, email FROM users WHERE username = ? OR email = ? ORDER BY (username = ?) DESC LIMIT 1");
    $stmt->execute([$girilen, $girilen, $girilen]);
    $kullanici = $stmt->fetch() ?: null;

    if ($kullanici) {
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM password_resets WHERE user_id = ? AND created_at > DATE_SUB(NOW(), INTERVAL 1 HOUR)");
        $stmt->execute([$kullanici['id']]);
        if ($stmt->fetchColumn() >= SIFIRLAMA_HESAP_LIMITI || !filter_var($kullanici['email'], FILTER_VALIDATE_EMAIL)) {
            $kullanici = null;
        }
    }

    // Hesap bulunmasa da kayıt açılır (IP limiti için). Veritabanında anahtarın yalnızca özeti durur.
    $anahtar = bin2hex(random_bytes(32));
    $pdo->prepare("INSERT INTO password_resets (token_hash, user_id, ip_address, expires_at) VALUES (?, ?, ?, DATE_ADD(NOW(), INTERVAL " . SIFIRLAMA_DAKIKA . " MINUTE))")
        ->execute([hash('sha256', $anahtar), $kullanici['id'] ?? null, $ip]);

    return $kullanici ? [$kullanici, $anahtar] : null;
}

function sifirlamaEpostasiGonder($kullanici, $anahtar) {
    $baglanti = htmlspecialchars(uygulamaAdresi() . '/sifre-sifirla.php?anahtar=' . $anahtar);
    $html = "<html><body style='font-family:Segoe UI,Roboto,sans-serif;background:#f8fafc;padding:20px;color:#1e293b;line-height:1.5'>
        <div style='max-width:520px;margin:0 auto;background:#fff;border:1px solid #e2e8f0;border-radius:12px;padding:24px'>
            <h2 style='margin-top:0'>Şifre sıfırlama</h2>
            <p>Merhaba <b>" . htmlspecialchars($kullanici['username']) . "</b>, StokTakip şifrenizi yenilemek için düğmeye basın. Bağlantı " . SIFIRLAMA_DAKIKA . " dakika geçerlidir ve bir kez kullanılabilir.</p>
            <p style='text-align:center;margin:28px 0'><a href='$baglanti' style='background:#2563eb;color:#fff;text-decoration:none;padding:12px 24px;border-radius:8px;font-weight:bold'>Yeni şifre belirle</a></p>
            <p style='font-size:12px;color:#64748b'>Bu isteği siz yapmadıysanız bu e-postayı yok sayın; şifreniz değişmez.</p>
        </div></body></html>";
    try {
        epostaOlustur($kullanici['email'], 'StokTakip şifre sıfırlama', $html)->send();
    } catch (Exception $e) {
        sistemLogla("Şifre sıfırlama e-postası gönderilemedi: " . $e->getMessage(), 'ERROR');
    }
}

// Geçerli anahtarın kullanıcısını verir. $kilitle: şifre değişirken aynı anahtarın iki kez kullanılmasını önler.
function sifirlamaKullanicisi($pdo, $anahtar, $kilitle = false) {
    if (!is_string($anahtar) || !preg_match('/^[0-9a-f]{64}$/', $anahtar)) return null;
    $stmt = $pdo->prepare("SELECT u.id, u.username FROM password_resets s JOIN users u ON s.user_id = u.id
        WHERE s.token_hash = ? AND s.used_at IS NULL AND s.expires_at > NOW()" . ($kilitle ? ' FOR UPDATE' : ''));
    $stmt->execute([hash('sha256', $anahtar)]);
    return $stmt->fetch() ?: null;
}

function sifreyiSifirla($pdo, $anahtar, $yeniSifre) {
    $pdo->beginTransaction();
    $kullanici = sifirlamaKullanicisi($pdo, $anahtar, true);
    if (!$kullanici) {
        $pdo->rollBack();
        return false;
    }
    // Şifre özeti değişince tüm açık oturumlar ve "beni hatırla" anahtarı geçersiz olur
    $pdo->prepare("UPDATE users SET password = ?, remember_token = NULL, remember_token_expires = NULL WHERE id = ?")
        ->execute([password_hash($yeniSifre, PASSWORD_DEFAULT), $kullanici['id']]);
    // Kullanıcının bekleyen diğer bağlantıları da iptal
    $pdo->prepare("UPDATE password_resets SET used_at = NOW() WHERE user_id = ? AND used_at IS NULL")->execute([$kullanici['id']]);
    $pdo->prepare("DELETE FROM login_attempts WHERE username = ?")->execute([$kullanici['username']]);
    $pdo->prepare("INSERT INTO audit_logs (user_id, username, action, details, ip_address) VALUES (?, ?, 'PROFİL', 'Şifre, e-posta bağlantısıyla sıfırlandı.', ?)")
        ->execute([$kullanici['id'], $kullanici['username'], $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0']);
    $pdo->commit();
    return true;
}
