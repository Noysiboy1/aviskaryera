<?php
// confirm.php
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;
use Dompdf\Dompdf;
use Dompdf\Options;

require 'config.php';

// Dosya yollarını otomatik bulma (Hata önleyici)
if (file_exists(__DIR__.'/PHPMailer/src/Exception.php')) {
    require __DIR__.'/PHPMailer/src/Exception.php';
    require __DIR__.'/PHPMailer/src/PHPMailer.php';
    require __DIR__.'/PHPMailer/src/SMTP.php';
} else {
    require __DIR__.'/phpmailer/src/Exception.php';
    require __DIR__.'/phpmailer/src/PHPMailer.php';
    require __DIR__.'/phpmailer/src/SMTP.php';
}

if (file_exists(__DIR__.'/vendor/autoload.php')) {
    require __DIR__.'/vendor/autoload.php';
} else {
    require __DIR__.'/vendor/dompdf/dompdf/autoload.inc.php';
}

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
header('Content-Type: text/html; charset=utf-8');
date_default_timezone_set('Asia/Baku');

function h($s){ return htmlspecialchars($s ?? '', ENT_QUOTES, 'UTF-8'); }
function mime_from_ext($ext) {
    $map = ['jpg'=>'image/jpeg','jpeg'=>'image/jpeg','png'=>'image/png','gif'=>'image/gif','webp'=>'image/webp'];
    $e = strtolower($ext ?? '');
    return $map[$e] ?? 'application/octet-stream';
}

try {
    $conn = new mysqli($servername, $username, $password, $dbname);
    $conn->set_charset('utf8mb4');
    $conn->query("SET time_zone = '+04:00'");

    if (empty($_GET['token'])) {
        http_response_code(400);
        exit("Token tapılmadı.");
    }
    $token = $_GET['token'];

    // Token kontrolü
    $sel = $conn->prepare("SELECT id, ad, soyad, ata_adi, tevellud, email FROM cvlar WHERE confirm_token=? AND is_confirmed=0 LIMIT 1");
    $sel->bind_param("s", $token);
    $sel->execute();
    $row = $sel->get_result()->fetch_assoc();

    if (!$row) {
        // Link geçersizse
        echo "<h2 style='font-family:sans-serif;text-align:center;margin-top:50px'>Bu link artıq istifadə olunub və ya etibarsızdır.</h2>";
        exit;
    }

    $cv_id    = (int)$row['id'];
    $email    = $row['email'];
    $ad       = $row['ad'];
    $soyad    = $row['soyad'];
    $ata_adi  = $row['ata_adi'];
    $tevellud = $row['tevellud'];

    // Onaylama işlemi
    $upd = $conn->prepare("UPDATE cvlar SET is_confirmed=1, confirm_token=NULL, confirmed_at=NOW() WHERE id=? AND is_confirmed=0");
    $upd->bind_param("i", $cv_id);
    $upd->execute();

    if ($upd->affected_rows === 1) {
        // Temizlik
        $cleanup = $conn->prepare("
            DELETE FROM cvlar
             WHERE is_confirmed=0
               AND id<>?
               AND (email = ? OR (ad=? AND soyad=? AND ata_adi=? AND tevellud=?))
        ");
        $cleanup->bind_param("isssss", $cv_id, $email, $ad, $soyad, $ata_adi, $tevellud);
        $cleanup->execute();

        // Verileri çek
        $cvStmt = $conn->prepare("SELECT * FROM cvlar WHERE id=? LIMIT 1");
        $cvStmt->bind_param("i", $cv_id);
        $cvStmt->execute();
        $cv = $cvStmt->get_result()->fetch_assoc();

        $fetch = function($sql) use ($conn, $cv_id) {
            $st = $conn->prepare($sql);
            $st->bind_param("i", $cv_id);
            $st->execute();
            return $st->get_result()->fetch_all(MYSQLI_ASSOC);
        };
        $edus    = $fetch("SELECT edu_level, edu_name, edu_faculty, edu_start, edu_end FROM tehsiller WHERE cv_id=? ORDER BY id ASC");
        $langs   = $fetch("SELECT lang, read_level, write_level, speak_level FROM diller WHERE cv_id=? ORDER BY id ASC");
        $progs   = $fetch("SELECT prog_name, prog_level FROM komp_bilikleri WHERE cv_id=? ORDER BY id ASC");
        $jobs    = $fetch("SELECT job_company, job_start_month, job_start_year, job_end_month, job_end_year, job_title, job_reason FROM emek_fealiyyeti WHERE cv_id=? ORDER BY id ASC");
        $courses = $fetch("SELECT course_name, course_start_month, course_start_year, course_end_month, course_end_year FROM kurslar WHERE cv_id=? ORDER BY id ASC");

        $photoData = null;
        if (!empty($cv['photo'])) {
            $pp = __DIR__ . '/uploads/' . $cv['photo'];
            if (is_file($pp)) {
                $ext = pathinfo($pp, PATHINFO_EXTENSION);
                $photoData = 'data:' . mime_from_ext($ext) . ';base64,' . base64_encode(file_get_contents($pp));
            }
        }

        // --- PDF HTML BAŞLANGIÇ ---
        $html = "<!doctype html><html><head><meta charset='utf-8'><style>
            body { font-family: DejaVu Sans, Arial, sans-serif; font-size: 12px; color:#111; }
            h1 { font-size:18px; margin:0 0 6px; }
            h2 { font-size:14px; margin:14px 0 6px; border-bottom:1px solid #ccc; padding-bottom:4px; }
            table { width:100%; border-collapse: collapse; margin-top:4px; }
            th,td { border:1px solid #e1e1e1; padding:6px; text-align:left; }
            th { background:#f5f5f5; }
            .grid { display: table; width:100%; }
            .col { display: table-cell; vertical-align: top; }
            .photo { width:140px; text-align:right; }
            .photo img { max-width:130px; max-height:160px; object-fit: cover; border:1px solid #ddd; padding:2px; border-radius:4px; }
            .info { width:100%; border:1px solid #e1e1e1; border-collapse: collapse; margin-top:6px; }
            .info td { padding:6px 8px; border:1px solid #e1e1e1; }
            .label { width:28%; font-weight: bold; background:#f9f9f9; }
        </style></head><body>";

        $g = strtolower(trim($cv['gender'] ?? ''));
        $isFemale = ($g === 'qadin' || $g === 'qadın' || strpos($g, 'qad') === 0);
        $suffix = $isFemale ? ' qızı' : ' oğlu';
        $fullnameRaw = trim($cv['ad'].' '.$cv['soyad'].' '.$cv['ata_adi'].$suffix);
        $fullname = h($fullnameRaw);
        $html .= "<div class='grid'><div class='col'><h1>CV - {$fullname}</h1>";
        $confirmTs = !empty($cv['confirmed_at']) ? strtotime($cv['confirmed_at']) : null;
        $confirmedAt = $confirmTs ? date('d.m.Y H:i', $confirmTs) : '';
        if ($confirmedAt) {
            $html .= "<div style='font-size:11px;color:#555;margin:2px 0 6px;'>Təsdiq tarixi: {$confirmedAt}</div>";
        }
        $html .= "</div>";
        if ($photoData) {
            $html .= "<div class='col photo'><img src='{$photoData}' alt='Photo'></div>";
        }
        $html .= "</div>";

        $dobTs = !empty($cv['tevellud']) ? strtotime($cv['tevellud']) : null;
        $dobFmt = $dobTs ? date('d.m.Y', $dobTs) : h($cv['tevellud']);

        $html .= "<table class='info'>
            <tr><td class='label'>Cinsiyyət</td><td>".h($cv['gender'])."</td><td class='label'>Vətəndaşlıq</td><td>".h($cv['vetendasliq'])."</td></tr>
            <tr><td class='label'>Doğum tarixi</td><td>".$dobFmt."</td><td class='label'>Doğum yeri</td><td>".h($cv['dogum_yeri'])."</td></tr>
            <tr><td class='label'>Ailə vəziyyəti</td><td>".h($cv['aile_veziyyeti'])."</td><td class='label'>Hərbi status</td><td>".h($cv['herbi_status'])."</td></tr>
            <tr><td class='label'>Telefon</td><td>".h($cv['mobile'])."</td><td class='label'>Email</td><td>".h($cv['email'])."</td></tr>
            <tr><td class='label'>Qeydiyyat ünvanı</td><td>".h($cv['qeydiyyat_unvani'])."</td><td class='label'>Yaşayış ünvanı</td><td>".h($cv['yasayis_unvani'])."</td></tr>
            <tr><td class='label'>Hobbilər</td><td>".h($cv['hobbies'])."</td><td class='label'>Müraciət</td><td>".h($cv['apply_title'])."</td></tr>
            <tr><td class='label'>İş növü</td><td>".h($cv['work_type'])."</td><td class='label'>Minimum maaş</td><td>".($cv['salary_min'] !== null ? h($cv['salary_min']) : '-')."</td></tr>
        </table>";

        $makeTable = function($title, $headers, $rows, $mapper) {
            if (empty($rows)) return '';
            $out = "<h2>{$title}</h2><table><tr>";
            foreach ($headers as $h) { $out .= "<th>".h($h)."</th>"; }
            $out .= "</tr>";
            foreach ($rows as $r) { $out .= $mapper($r); }
            $out .= "</table>";
            return $out;
        };

        $html .= $makeTable('Təhsil', ['Səviyyə','Müəssisə','Fakültə','Başlama (il)','Bitmə (il)'], $edus, function($r){
            $s = !empty($r['edu_start']) ? h($r['edu_start']) : '—';
            $e = !empty($r['edu_end']) ? h($r['edu_end']) : '—';
            return "<tr><td>".h($r['edu_level'])."</td><td>".h($r['edu_name'])."</td><td>".h($r['edu_faculty'])."</td><td>{$s}</td><td>{$e}</td></tr>";
        });
        $html .= $makeTable('Dillər', ['Dil','Oxuma','Yazma','Danışma'], $langs, function($r){
            return "<tr><td>".h($r['lang'])."</td><td>".h($r['read_level'])."</td><td>".h($r['write_level'])."</td><td>".h($r['speak_level'])."</td></tr>";
        });
        $html .= $makeTable('Kompüter bilikləri', ['Proqram','Səviyyə'], $progs, function($r){
             return "<tr><td>".h($r['prog_name'])."</td><td>".h($r['prog_level'])."</td></tr>";
        });
        $html .= $makeTable('Əmək fəaliyyəti', ['Şirkət','Başlama','Bitmə','Vəzifə','Səbəb'], $jobs, function($r){
            $start = (!empty($r['job_start_month']) ? h($r['job_start_month']) : '—')."/".(!empty($r['job_start_year']) ? h($r['job_start_year']) : '—');
            $end    = (!empty($r['job_end_month']) ? h($r['job_end_month']) : '—')."/".(!empty($r['job_end_year']) ? h($r['job_end_year']) : '—');
            return "<tr><td>".h($r['job_company'])."</td><td>{$start}</td><td>{$end}</td><td>".h($r['job_title'])."</td><td>".h($r['job_reason'])."</td></tr>";
        });
        $html .= $makeTable('Kurslar', ['Kurs','Başlama','Bitmə'], $courses, function($r){
            $start = (!empty($r['course_start_month']) ? h($r['course_start_month']) : '—')."/".(!empty($r['course_start_year']) ? h($r['course_start_year']) : '—');
            $end    = (!empty($r['course_end_month']) ? h($r['course_end_month']) : '—')."/".(!empty($r['course_end_year']) ? h($r['course_end_year']) : '—');
             return "<tr><td>".h($r['course_name'])."</td><td>{$start}</td><td>{$end}</td></tr>";
        });
        $html .= "</body></html>";
        // --- PDF HTML SON ---

        // PDF Oluştur
        $opts = new Options();
        $opts->set('isRemoteEnabled', true);
        $dompdf = new Dompdf($opts);
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->setPaper('A4', 'portrait');
        $dompdf->render();
        $pdfString = $dompdf->output();

        // --- ADMIN MAILI GÖNDERME ---
        $adminList = (isset($admin_emails) && is_array($admin_emails)) ? $admin_emails : [];
        
        if (!empty($adminList)) {
            try {
                $mail = new PHPMailer(true);
                $mail->SMTPDebug = 0;
                $mail->isSMTP();
                $mail->Host       = $mail_host;
                $mail->SMTPAuth   = true;
                $mail->Username   = $mail_user;
                $mail->Password   = $mail_pass;
                $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
                $mail->Port       = $mail_port;

                // --- İSİM DEĞİŞİKLİĞİ BURADA YAPILDI (Mərkəzi -> Şöbəsi) ---
                $mail->setFrom($mail_user, 'Avis Karyera Şöbəsi');
                
                foreach ($adminList as $a) {
                    if ($a) { $mail->addAddress($a); }
                }
                
                $mail->addStringAttachment($pdfString, "CV_{$cv_id}.pdf");
                $mail->isHTML(true);
                $mail->CharSet  = 'UTF-8';
                
                // --- YENİ ADMİN MAİL TASARIMI ---
                $mail->Subject  = "CV Təsdiq: " . h($cv['ad'] . ' ' . $cv['soyad']) . " - " . h($cv['apply_title']);
                $mail->Body = "
                <div style='font-family: Arial, sans-serif; max-width: 600px; margin: 0 auto; border: 1px solid #e0e0e0; border-radius: 8px; overflow: hidden;'>
                    <div style='background-color: #d9042b; color: #ffffff; padding: 20px; text-align: center;'>
                        <h2 style='margin: 0; font-size: 20px;'>Yeni CV Təsdiqləndi</h2>
                    </div>
                    <div style='padding: 20px; background-color: #f9f9f9;'>
                        <p style='color: #333; font-size: 14px;'>Sistemdə yeni bir namizəd e-poçt ünvanını təsdiqlədi. CV faylı (PDF) bu mesaja əlavə olunmuşdur.</p>
                        <table style='width: 100%; border-collapse: collapse; margin-top: 15px; background: white; border: 1px solid #ddd;'>
                            <tr>
                                <td style='padding: 10px; border-bottom: 1px solid #eee; font-weight: bold; width: 120px; color: #555;'>Namizəd:</td>
                                <td style='padding: 10px; border-bottom: 1px solid #eee; color: #333;'>".h($cv['ad'].' '.$cv['soyad'])."</td>
                            </tr>
                            <tr>
                                <td style='padding: 10px; border-bottom: 1px solid #eee; font-weight: bold; color: #555;'>Vəzifə:</td>
                                <td style='padding: 10px; border-bottom: 1px solid #eee; color: #333;'>".h($cv['apply_title'])."</td>
                            </tr>
                            <tr>
                                <td style='padding: 10px; border-bottom: 1px solid #eee; font-weight: bold; color: #555;'>Telefon:</td>
                                <td style='padding: 10px; border-bottom: 1px solid #eee; color: #333;'>".h($cv['mobile'])."</td>
                            </tr>
                            <tr>
                                <td style='padding: 10px; border-bottom: 1px solid #eee; font-weight: bold; color: #555;'>Email:</td>
                                <td style='padding: 10px; border-bottom: 1px solid #eee; color: #333;'>".h($cv['email'])."</td>
                            </tr>
                             <tr>
                                <td style='padding: 10px; font-weight: bold; color: #555;'>Tarix:</td>
                                <td style='padding: 10px; color: #333;'>".date("d.m.Y H:i")."</td>
                            </tr>
                        </table>
                        <p style='margin-top: 20px; font-size: 12px; color: #888; text-align: center;'>© ".date("Y")." Avis İnsan Resursları Sistemi</p>
                    </div>
                </div>";

                $mail->send();
                
            } catch (Exception $e) {
                // Hata oluşursa ekrana bas
                echo "<div style='background:red;color:white;padding:20px;margin:20px;'><h3>MAIL XƏTASI!</h3>" . $mail->ErrorInfo . "</div>";
            }
        }

        // --- KULLANICI İÇİN ONAY SAYFASI (YEŞİL TİK) ---
        ?>
        <!DOCTYPE html>
        <html lang="az">
        <head>
            <meta charset="UTF-8">
            <meta name="viewport" content="width=device-width, initial-scale=1.0">
            <title>CV Təsdiqləndi | Avis</title>
            <link rel="preconnect" href="https://fonts.googleapis.com">
            <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;600;700&display=swap" rel="stylesheet">
            <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
            <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
            <style>
                :root { --primary-color: #d9042b; --secondary-color: #b00322; --success-color: #198754; --bg-color: #f8f9fa; }
                body { font-family: 'Inter', sans-serif; background-color: var(--bg-color); display: flex; align-items: center; justify-content: center; min-height: 100vh; margin: 0; }
                .confirm-card { background: #ffffff; border-radius: 20px; box-shadow: 0 10px 40px rgba(0,0,0,0.06); padding: 50px 40px; text-align: center; max-width: 500px; width: 90%; border: 1px solid #eee; animation: slideUp 0.6s ease-out; }
                @keyframes slideUp { from { transform: translateY(30px); opacity: 0; } to { transform: translateY(0); opacity: 1; } }
                .icon-wrapper { width: 100px; height: 100px; background-color: #e8f5e9; border-radius: 50%; display: flex; align-items: center; justify-content: center; margin: 0 auto 30px auto; position: relative; }
                .icon-wrapper i { color: var(--success-color); font-size: 3.5rem; animation: scaleIn 0.5s cubic-bezier(0.175, 0.885, 0.32, 1.275) 0.3s both; }
                @keyframes scaleIn { from { transform: scale(0); opacity: 0; } to { transform: scale(1); opacity: 1; } }
                h1 { color: #2c3e50; font-weight: 700; margin-bottom: 15px; font-size: 1.8rem; }
                p { color: #666; line-height: 1.6; margin-bottom: 30px; font-size: 1.05rem; }
                .btn-home { background-color: var(--primary-color); color: white; padding: 15px 40px; border-radius: 50px; text-decoration: none; font-weight: 600; transition: all 0.3s; display: inline-block; box-shadow: 0 4px 15px rgba(217, 4, 43, 0.2); }
                .btn-home:hover { background-color: var(--secondary-color); transform: translateY(-2px); box-shadow: 0 6px 20px rgba(217, 4, 43, 0.3); color: white; }
                .footer-text { margin-top: 30px; font-size: 0.85rem; color: #999; }
            </style>
        </head>
        <body>
            <div class="confirm-card">
                <div class="icon-wrapper"><i class="bi bi-check-lg"></i></div>
                <h1>CV Uğurla Təsdiqləndi!</h1>
                <p>
                    Hörmətli <strong><?php echo h($ad . ' ' . $soyad); ?></strong>, təşəkkür edirik.<br>
                    Müraciətiniz sistemdə aktivləşdirildi və İnsan Resursları şöbəsinə yönləndirildi.
                </p>
                <a href="https://aviskaryera.az" class="btn-home">Ana Səhifəyə Qayıt</a>
                <div class="footer-text">&copy; <?php echo date("Y"); ?> Avis Tibbi Market</div>
            </div>
        </body>
        </html>
        <?php

    } else {
        echo "<h2 style='text-align:center;margin-top:50px'>Bu link artıq istifadə olunub.</h2>";
    }

} catch (Throwable $e) {
    http_response_code(500);
    echo "<div style='background:red;color:white;padding:20px;'><h1>XƏTA:</h1>" . $e->getMessage() . "</div>";
}
?>