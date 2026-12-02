<?php
function generate_otp(string $email, string $purpose): string {
    global $pdo;
    $email   = trim($email);
    $purpose = trim($purpose);
    
    // Hasilkan OTP 6 digit
    $otp     = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    // Hash OTP untuk disimpan di DB
    $hashed  = hash('sha256', $otp);

    // Hapus data lama agar satu email+purpose hanya punya satu data (tidak menumpuk)
    $pdo->prepare("DELETE FROM otp_codes WHERE email = ? AND purpose = ?")->execute([$email, $purpose]);
    
    // Masukkan data baru dengan waktu server DB (konsisten timezone)
    $pdo->prepare("INSERT INTO otp_codes (email, otp_code, purpose, expires_at, used) VALUES (?, ?, ?, DATE_ADD(NOW(), INTERVAL 10 MINUTE), 0)")
        ->execute([$email, $hashed, $purpose]);

    return $otp;
}

function verify_otp(string $email, string $otp, string $purpose): bool {
    global $pdo;
    $email  = trim($email);
    $otp    = trim($otp);
    $purpose= trim($purpose);
    
    // Hash input OTP untuk dibandingkan dengan hash di database
    $hashedInput = hash('sha256', $otp);

    // Atomic UPDATE untuk mencegah race-condition reuse
    $stmt = $pdo->prepare(
        "UPDATE otp_codes
         SET used = 1
         WHERE email = ? AND otp_code = ? AND purpose = ? AND used = 0 AND expires_at > NOW()
         LIMIT 1"
    );
    $stmt->execute([$email, $hashedInput, $purpose]);

    return $stmt->rowCount() === 1;
}

function send_otp_email(string $email, string $nama, string $otp, string $purpose): void {
    require_once __DIR__ . '/../vendor/autoload.php';
    require_once __DIR__ . '/../config/mail.php';

    $label    = $purpose === 'register' ? 'Aktivasi Akun' : 'Reset Kata Sandi';
    $keterangan = $purpose === 'register' ? 'Berikut adalah kode verifikasi untuk aktivasi akun baru Anda di portal masjid.' : 'Berikut adalah kode verifikasi untuk mereset kata sandi akun Anda.';
    $tahun = date('Y');
    
    $konten = require __DIR__ . '/email-template.php';
    $htmlBody = $konten['html'];
    $textBody = $konten['text'];

    $mail = new \PHPMailer\PHPMailer\PHPMailer(true);
    try {
        $mail->isSMTP();
        $mail->Host         = MAIL_HOST;
        $mail->SMTPAuth     = true;
        $mail->Username     = MAIL_USERNAME;
        $mail->Password     = MAIL_PASSWORD;
        $mail->SMTPSecure   = MAIL_SECURE;
        $mail->Port         = MAIL_PORT;
        $mail->CharSet      = 'UTF-8';
        $mail->SMTPDebug    = 0;

        $mail->setFrom(MAIL_FROM, MAIL_FROM_NAME);
        $mail->addAddress($email, $nama);
        $mail->isHTML(true);
        $mail->Subject = "[OTP] {$label} — Kode Verifikasi Portal Masjid";
        $mail->Body    = $htmlBody;
        $mail->AltBody = $textBody;

        $mail->send();
    } catch (\PHPMailer\PHPMailer\Exception $e) {
        error_log('[OTP Mail Error] ' . $mail->ErrorInfo);
        throw new \RuntimeException('Gagal mengirim email OTP: ' . $mail->ErrorInfo);
    }
}
