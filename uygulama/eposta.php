<?php
// uygulama/eposta.php - SMTP ile e-posta gönderimi (cron raporları ve şifre sıfırlama)
require_once __DIR__ . '/../PHPMailer/Exception.php';
require_once __DIR__ . '/../PHPMailer/PHPMailer.php';
require_once __DIR__ . '/../PHPMailer/SMTP.php';

use PHPMailer\PHPMailer\PHPMailer;

function epostaAyarliMi() {
    return envDeger('SMTP_HOST') !== '' && envDeger('SMTP_USER') !== '' && envDeger('SMTP_PASS') !== '';
}

// .env ayarlarıyla hazır bir PHPMailer nesnesi verir; gönderim hatasında istisna yükselir
function epostaOlustur($alici, $konu, $html) {
    $mail = new PHPMailer(true);
    $mail->CharSet  = 'UTF-8';
    $mail->isSMTP();
    $mail->Host     = envDeger('SMTP_HOST');
    $mail->SMTPAuth = true;
    $mail->Username = envDeger('SMTP_USER');
    $mail->Password = envDeger('SMTP_PASS');
    $mail->Port     = (int)envDeger('SMTP_PORT', '587');
    $mail->Timeout  = 20;

    $guvenlik = strtolower(envDeger('SMTP_SECURE', 'tls'));
    if ($guvenlik === 'ssl') {
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
    } elseif ($guvenlik === 'tls') {
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
    } else {
        $mail->SMTPSecure  = '';
        $mail->SMTPAutoTLS = false;
    }

    $mail->setFrom(envDeger('MAIL_FROM_ADDRESS', envDeger('SMTP_USER')), envDeger('MAIL_FROM_NAME', 'StokTakip Bildirim'));
    $mail->addAddress($alici);
    $mail->isHTML(true);
    $mail->Subject = $konu;
    $mail->Body    = $html;
    return $mail;
}

// .env içindeki geçerli APP_URL. İstekteki Host başlığına ASLA güvenilmez (sahte bağlantı üretilebilir).
function uygulamaAdresi() {
    $url = rtrim(envDeger('APP_URL'), '/');
    return preg_match('~^https?://[^\s/]+~i', $url) ? $url : '';
}
