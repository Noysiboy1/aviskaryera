<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require 'PHPMailer/src/Exception.php';
require 'PHPMailer/src/PHPMailer.php';
require 'PHPMailer/src/SMTP.php';

$mail = new PHPMailer(true);

try {
    $mail->isSMTP();
    $mail->Host       = 'smtp.hostinger.com';
    $mail->SMTPAuth   = true;
    $mail->Username   = 'info@aviskaryera.az';   // <-- domen mail ünvanı
    $mail->Password   = 'X|dW0>ZX>0j';           // <-- buraya mail şifrən
    $mail->SMTPSecure = 'tls';
    $mail->Port       = 587;

    $mail->setFrom('info@aviskaryera.az', 'Test Mail');
    $mail->addAddress('maymedavis2015@gmail.com', 'Test User'); // hədəf ünvan (məs: öz Gmail ünvanın)

    $mail->Subject = 'SMTP Test - aviskaryera.az';
    $mail->Body    = 'Bu test məktubudur. Əgər görürsünüzsə, SMTP işləyir.';

    $mail->send();
    echo "✅ Test mail göndərildi!";
} catch (Exception $e) {
    echo "❌ Mail göndərilə bilmədi. Xəta: {$mail->ErrorInfo}";
}
