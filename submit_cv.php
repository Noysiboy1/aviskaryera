<?php

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require 'config.php';
require 'PHPMailer/src/Exception.php';
require 'PHPMailer/src/PHPMailer.php';
require 'PHPMailer/src/SMTP.php';

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
header('Content-Type: text/html; charset=utf-8');
date_default_timezone_set('Asia/Baku');

try {
    $conn = new mysqli($servername, $username, $password, $dbname);
    $conn->set_charset('utf8mb4');
    $conn->query("SET time_zone = '+04:00'");

    $get = function($name) {
        return isset($_POST[$name]) ? trim($_POST[$name]) : '';
    };
    $getlist = function($name) {
        return isset($_POST[$name]) && is_array($_POST[$name]) ? $_POST[$name] : [];
    };

    // Əsas sahələr
    $ad       = $get('ad');
    $soyad    = $get('soyad');
    $ata_adi  = $get('ata_adi');
    $gender   = $get('gender');
    $tev_in   = $get('birthdate');
    if ($tev_in === '') { $tev_in = $get('tevellud'); }
    $tevellud = (preg_match('/^\d{4}-\d{2}-\d{2}$/', $tev_in)) ? $tev_in : null;
    $email    = $get('email');
    $mobile   = $get('phone_mobile');

    $vetendasliq       = $get('citizenship');
    $dogum_yeri        = $get('birthplace');
    $qeydiyyat_unvani  = $get('reg_address');
    $yasayis_unvani    = $get('live_address');
    $aile_veziyyeti    = $get('family_status');
    $herbi_status      = $get('military_status');
    $apply_title       = $get('apply_title');
    $work_type         = $get('work_type');
    $salary_min        = $get('salary_min') !== '' ? (int)$get('salary_min') : null;
    $hobbies           = $get('hobbies');

    // Təhsil
    $edu_level   = $getlist('edu_level');
    $edu_name    = $getlist('edu_name');
    $edu_faculty = $getlist('edu_faculty');
    $edu_start   = $getlist('edu_start'); 
    $edu_end     = $getlist('edu_end');   

    // Dillər
    $lang_name  = $getlist('lang_name');
    $lang_read  = $getlist('lang_read');
    $lang_write = $getlist('lang_write');
    $lang_speak = $getlist('lang_speak');

    // Kompüter bilikləri
    $prog_name  = $getlist('prog_name');
    $prog_level = $getlist('prog_level');

    // İş təcrübəsi
    $job_company = $getlist('job_company');
    $job_start_m = $getlist('job_start_month');
    $job_start_y = $getlist('job_start_year');
    $job_end_m   = $getlist('job_end_month');
    $job_end_y   = $getlist('job_end_year');
    $job_title   = $getlist('job_title');
    $job_reason  = $getlist('job_reason');

    // Kurslar
    $course_name    = $getlist('course_name');
    $course_start_m = $getlist('course_start_month');
    $course_start_y = $getlist('course_start_year');
    $course_end_m   = $getlist('course_end_month');
    $course_end_y   = $getlist('course_end_year');

    // Foto
    $photo_filename = null;
    if (!empty($_FILES['photo']['name'])) {
        $allowed = ['jpg','jpeg','png','gif','webp'];
        $ext = strtolower(pathinfo($_FILES['photo']['name'], PATHINFO_EXTENSION));
        if (in_array($ext, $allowed)) {
            $uploadDir = __DIR__ . '/uploads';
            if (!is_dir($uploadDir)) { @mkdir($uploadDir, 0755, true); }
            $photo_filename = uniqid('cv_', true) . '.' . $ext;
            $dest = $uploadDir . '/' . $photo_filename;
            if (!move_uploaded_file($_FILES['photo']['tmp_name'], $dest)) {
                $photo_filename = null;
            }
        }
    }

    $token = bin2hex(random_bytes(16));
    $confirm_link = "https://aviskaryera.az/confirm.php?token=" . $token;

    // Mövcud təsdiqli CV-ni tap
    $find = $conn->prepare("
        SELECT id FROM cvlar
         WHERE is_confirmed=1
           AND (email=? OR (ad=? AND soyad=? AND ata_adi=? AND tevellud=?))
         ORDER BY id DESC
         LIMIT 1
    ");
    $find->bind_param("sssss", $email, $ad, $soyad, $ata_adi, $tevellud);
    $find->execute();
    $found = $find->get_result()->fetch_assoc();

    if ($found) {
        $cv_id = (int)$found['id'];
        $up = $conn->prepare("
            UPDATE cvlar SET
              ad=?, soyad=?, ata_adi=?, gender=?, vetendasliq=?, dogum_yeri=?, tevellud=?,
              qeydiyyat_unvani=?, yasayis_unvani=?, mobile=?, email=?,
              aile_veziyyeti=?, herbi_status=?, apply_title=?, work_type=?,
              salary_min=?, hobbies=?, photo=?,
              confirm_token=?, is_confirmed=0, confirm_sent_at=NOW()
            WHERE id=?
        ");
        $up->bind_param(
            "sssssssssssssssisssi",
            $ad, $soyad, $ata_adi, $gender, $vetendasliq, $dogum_yeri, $tevellud,
            $qeydiyyat_unvani, $yasayis_unvani, $mobile, $email,
            $aile_veziyyeti, $herbi_status, $apply_title, $work_type,
            $salary_min, $hobbies, $photo_filename,
            $token, $cv_id
        );
        $up->execute();

        // Köhnə pending-ləri sil
        $sel = $conn->prepare("
            SELECT id FROM cvlar
             WHERE is_confirmed=0 AND id<>?
               AND (email=? OR (ad=? AND soyad=? AND ata_adi=? AND tevellud=?))
        ");
        $sel->bind_param("isssss", $cv_id, $email, $ad, $soyad, $ata_adi, $tevellud);
        $sel->execute();
        $res = $sel->get_result();
        while ($r = $res->fetch_assoc()) {
            $pid = (int)$r['id'];
            $conn->query("DELETE FROM tehsiller WHERE cv_id={$pid}");
            $conn->query("DELETE FROM diller WHERE cv_id={$pid}");
            $conn->query("DELETE FROM komp_bilikleri WHERE cv_id={$pid}");
            $conn->query("DELETE FROM emek_fealiyyeti WHERE cv_id={$pid}");
            $conn->query("DELETE FROM kurslar WHERE cv_id={$pid}");
            $conn->query("DELETE FROM cvlar WHERE id={$pid}");
        }
    } else {
        // Yeni pending
        $ins = $conn->prepare("
            INSERT INTO cvlar
              (ad, soyad, ata_adi, gender, vetendasliq, dogum_yeri, tevellud,
               qeydiyyat_unvani, yasayis_unvani, mobile, email,
               aile_veziyyeti, herbi_status, apply_title, work_type,
               salary_min, hobbies, photo,
               confirm_token, is_confirmed, confirm_sent_at)
            VALUES
              (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?, 0, NOW())
        ");
        $ins->bind_param(
            "sssssssssssssssisss",
            $ad, $soyad, $ata_adi, $gender, $vetendasliq, $dogum_yeri, $tevellud,
            $qeydiyyat_unvani, $yasayis_unvani, $mobile, $email,
            $aile_veziyyeti, $herbi_status, $apply_title, $work_type,
            $salary_min, $hobbies, $photo_filename,
            $token
        );
        $ins->execute();
        $cv_id = $ins->insert_id;
    }

    // Təhsil
    $conn->query("DELETE FROM tehsiller WHERE cv_id={$cv_id}");
    $qEdu = $conn->prepare("
        INSERT INTO tehsiller
          (cv_id, edu_level, edu_name, edu_faculty, edu_start, edu_end)
        VALUES (?,?,?,?,?,?)
    ");
    for ($i=0; $i<count($edu_name); $i++) {
        $name = trim($edu_name[$i] ?? '');
        if ($name === '') continue;
        $lvl = $edu_level[$i] ?? null;
        $fac = $edu_faculty[$i] ?? null;
        $syRaw = trim((string)($edu_start[$i] ?? ''));
        $eyRaw = trim((string)($edu_end[$i] ?? ''));
        $startYear = ($syRaw !== '' && ctype_digit($syRaw)) ? (int)$syRaw : null;
        $endYear   = ($eyRaw !== '' && ctype_digit($eyRaw)) ? (int)$eyRaw : null;
        $qEdu->bind_param("isssii", $cv_id, $lvl, $name, $fac, $startYear, $endYear);
        $qEdu->execute();
    }

    // Dillər
    $conn->query("DELETE FROM diller WHERE cv_id={$cv_id}");
    $qLang = $conn->prepare("
        INSERT INTO diller (cv_id, lang, read_level, write_level, speak_level)
        VALUES (?,?,?,?,?)
    ");
    for ($i=0; $i<count($lang_name); $i++) {
        $ln = trim($lang_name[$i] ?? '');
        if ($ln === '') continue;
        $r = $lang_read[$i] ?? null;
        $w = $lang_write[$i] ?? null;
        $s = $lang_speak[$i] ?? null;
        $qLang->bind_param("issss", $cv_id, $ln, $r, $w, $s);
        $qLang->execute();
    }

    // Kompüter bilikləri
    $conn->query("DELETE FROM komp_bilikleri WHERE cv_id={$cv_id}");
    $qProg = $conn->prepare("
        INSERT INTO komp_bilikleri (cv_id, prog_name, prog_level)
        VALUES (?,?,?)
    ");
    for ($i=0; $i<count($prog_name); $i++) {
        $pn = trim($prog_name[$i] ?? '');
        if ($pn === '') continue;
        $pl = $prog_level[$i] ?? null;
        $qProg->bind_param("iss", $cv_id, $pn, $pl);
        $qProg->execute();
    }

    // İş təcrübəsi
    $conn->query("DELETE FROM emek_fealiyyeti WHERE cv_id={$cv_id}");
    $qJob = $conn->prepare("
        INSERT INTO emek_fealiyyeti
          (cv_id, job_company, job_start_month, job_start_year, job_end_month, job_end_year, job_title, job_reason)
        VALUES (?,?,?,?,?,?,?,?)
    ");
    for ($i=0; $i<count($job_company); $i++) {
        $comp = trim($job_company[$i] ?? '');
        $tit  = trim($job_title[$i] ?? '');
        if ($comp === '' && $tit === '') continue;
        $jsm = (int)($job_start_m[$i] ?? 0);
        $jsy = (int)($job_start_y[$i] ?? 0);
        $jem = (int)($job_end_m[$i] ?? 0);
        $jey = (int)($job_end_y[$i] ?? 0);
        $rea = ($job_reason[$i] ?? null);
        $qJob->bind_param("isiiiiss", $cv_id, $comp, $jsm, $jsy, $jem, $jey, $tit, $rea);
        $qJob->execute();
    }

    // Kurslar
    $conn->query("DELETE FROM kurslar WHERE cv_id={$cv_id}");
    $qCourse = $conn->prepare("
        INSERT INTO kurslar
          (cv_id, course_name, course_start_month, course_start_year, course_end_month, course_end_year)
        VALUES (?,?,?,?,?,?)
    ");
    for ($i=0; $i<count($course_name); $i++) {
        $cn = trim($course_name[$i] ?? '');
        if ($cn === '') continue;
        $csm = (int)($course_start_m[$i] ?? 0);
        $csy = (int)($course_start_y[$i] ?? 0);
        $cem = (int)($course_end_m[$i] ?? 0);
        $cey = (int)($course_end_y[$i] ?? 0);
        $qCourse->bind_param("isiiii", $cv_id, $cn, $csm, $csy, $cem, $cey);
        $qCourse->execute();
    }

    // Mail
    $mail = new PHPMailer(true);
    $mail->isSMTP();
    $mail->Host       = $mail_host;
    $mail->SMTPAuth   = true;
    $mail->Username   = $mail_user;
    $mail->Password   = $mail_pass;
    $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
    $mail->Port       = $mail_port;

    // SPAM ÖNLEMEK İÇİN GEREKLİ AYARLAR BURADA BAŞLIYOR
    $mail->setFrom($mail_user, 'Avis Karyera Şöbəsi'); // Kurumsal Görünüm
    $mail->Sender = $mail_user; // SPF Kaydı için ZORUNLU
    $mail->addReplyTo('info@aviskaryera.az', 'Avis IK'); // Yanıtla adresi
    $mail->addAddress($email);

    $mail->isHTML(true);
    $mail->CharSet  = 'UTF-8';
    $mail->Encoding = 'base64'; // Karakter bozulmasını engeller
    $mail->Subject = "Avis - CV Təsdiqləmə Linki"; 
    
    // Logo adresi
    $logoUrl = "https://aviskaryera.az/avis%20tibbi%20market%20ai.png"; 

    $mail->Body = "
    <!DOCTYPE html>
    <html>
    <head>
    <style>
        body { font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; background-color: #f4f4f4; margin: 0; padding: 0; }
        .email-container { max-width: 600px; margin: 20px auto; background-color: #ffffff; border-radius: 10px; overflow: hidden; box-shadow: 0 4px 15px rgba(0,0,0,0.05); }
        .header { background-color: #ffffff; padding: 20px; text-align: center; border-bottom: 2px solid #f0f0f0; }
        .header img { max-height: 50px; }
        .content { padding: 40px 30px; color: #333333; line-height: 1.6; }
        .greeting { font-size: 20px; font-weight: bold; color: #d9042b; margin-bottom: 20px; }
        .btn-wrapper { text-align: center; margin: 30px 0; }
        .btn-confirm { background-color: #d9042b; color: #ffffff !important; padding: 14px 30px; text-decoration: none; border-radius: 50px; font-weight: bold; font-size: 16px; display: inline-block; box-shadow: 0 4px 10px rgba(217, 4, 43, 0.3); }
        .btn-confirm:hover { background-color: #b00322; }
        .footer { background-color: #f9f9f9; padding: 20px; text-align: center; font-size: 12px; color: #888; border-top: 1px solid #eeeeee; }
        .link-fallback { font-size: 12px; color: #999; margin-top: 20px; word-break: break-all; }
    </style>
    </head>
    <body>
        <div class='email-container'>
            <div class='header'>
                <img src='".$logoUrl."' alt='Avis Karyera' style='border:0; display:block; margin:0 auto;'>
            </div>
            
            <div class='content'>
                <div class='greeting'>Salam, ".htmlspecialchars($ad.' '.$soyad, ENT_QUOTES, 'UTF-8')."</div>
                
                <p>Avis şirkətinə iş müraciəti etdiyiniz üçün təşəkkür edirik.</p>
                <p>Müraciətinizin tamamlanması və İnsan Resursları şöbəsinə yönləndirilməsi üçün e-poçt ünvanınızı təsdiqləməyiniz lazımdır.</p>
                <p>Zəhmət olmasa, aşağıdakı düyməyə klikləyin:</p>
                
                <div class='btn-wrapper'>
                    <a href='".$confirm_link."' class='btn-confirm'>CV-ni Təsdiqlə</a>
                </div>
                
                <p style='margin-top: 30px; font-size: 14px; color: #666;'>
                    <em>Əgər bu müraciəti siz etməmisinizsə, bu e-poçtu sadəcə silə bilərsiniz.</em>
                </p>

                <div class='link-fallback'>
                    Düymə işləmirsə, bu linki brauzerə yapışdırın:<br>
                    <a href='".$confirm_link."' style='color: #d9042b;'>".$confirm_link."</a>
                </div>
            </div>
            
            <div class='footer'>
                &copy; ".date('Y')." Avis Tibbi Market. Bütün hüquqlar qorunur.<br>
                Bu mesaj avtomatik göndərilmişdir, xahiş edirik cavab yazmayın.
            </div>
        </div>
    </body>
    </html>
    ";
    
    $mail->AltBody = "Salam $ad $soyad, CV-nizi təsdiqləmək üçün linkə daxil olun: $confirm_link";

    $mail->send();

    header("Location: tesekkurler");
    exit;
    
} catch (Throwable $e) {
    http_response_code(500);
    echo "Xəta: " . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8');
}
?>