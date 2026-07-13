# Aviskaryera CV Toplama Sistemi

Bu proje, iş başvurusunda bulunan adayların özgeçmiş (CV) bilgilerini güvenli bir şekilde toplayan, doğrulayan ve yöneten web tabanlı bir sistemdir.

## 🌟 Özellikler

*   **CV Yükleme:** Adayların kolayca CV'lerini sisteme yükleyebilmelerini sağlar.
*   **OTP ve E-posta Doğrulaması:** Başvuru sürecinde güvenliği artırmak ve geçerli iletişim bilgileri almak için e-posta üzerinden Tek Kullanımlık Şifre (OTP) doğrulaması yapar.
*   **Veritabanı Entegrasyonu:** Yüklenen bilgiler MySQL veritabanında güvenli bir şekilde saklanır.
*   **Otomatik Bildirimler:** Başvurular tamamlandığında yöneticilere ve İK departmanına (belirlenen e-posta adreslerine) otomatik bildirim gönderilir.

## 🛠️ Kullanılan Teknolojiler

*   **Backend:** PHP
*   **Veritabanı:** MySQL
*   **E-posta Gönderimi:** PHPMailer (SMTP üzerinden)
*   **Frontend:** HTML, CSS (Bootstrap/Custom)

## 🚀 Kurulum ve Çalıştırma

Projenin kendi sunucunuzda (veya lokal ortamınızda) çalışabilmesi için aşağıdaki adımları izleyin:

1.  Bu depoyu bilgisayarınıza indirin (clone).
2.  `config.example.php` dosyasının adını `config.php` olarak değiştirin.
3.  `config.php` dosyasının içine kendi veritabanı bilgilerinizi ve e-posta (SMTP) ayarlarınızı girin.
4.  Proje dosyalarını PHP destekleyen bir sunucuya (Apache, Nginx vb.) veya XAMPP/MAMP gibi lokal bir ortama taşıyın.
5.  Projenizi tarayıcıdan çalıştırın!

> **Uyarı:** Güvenliğiniz için `config.php` dosyanızı ve `uploads/` klasörünüzü asla halka açık bir şekilde paylaşmayın. Bu projede ilgili dosyalar güvenlik amacıyla `.gitignore` ile korunmaktadır.
