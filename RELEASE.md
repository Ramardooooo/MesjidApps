# 📋 RELEASE NOTES — Masjid Jami' Nurul Iman
**Sistem Informasi, Pembukuan Kas & Platform Donasi Digital Masjid**

## v1.4.1 — Security Audit Hardening, Path Traversal Fix & Transaction Atomicity *(2026-12-02)*

Pembaruan **v1.4.1** menyelesaikan seluruh temuan dari *Bug Audit v2*, dengan fokus pada penguatan keamanan aplikasi, integritas transaksi keuangan, validasi akses, dan perlindungan data.

### 1. Keamanan & Perlindungan Sesi (Security Hardening)
- **Proteksi Open Redirect (`auth/login.php`, `config/helpers.php`)**:
  - Menambahkan `is_safe_redirect()` untuk memblokir URL `//evil.com`, backslash, skema non-HTTP(S), serta host eksternal.
- **Anti Rate-Limit Spoofing (`config/helpers.php`)**:
  - Menghapus kepercayaan pada header `HTTP_X_FORWARDED_FOR` dan `HTTP_CLIENT_IP`, hanya menggunakan `HTTP_CF_CONNECTING_IP` (jika valid) atau `REMOTE_ADDR`.
- **Hardening Session Cookie (`config/helpers.php`)**:
  - Mengatur cookie sesi dengan `httponly => true`, `samesite => 'Lax'`, dan `secure` otomatis.
- **Security Headers & Anti-Clickjacking (`config/helpers.php`)**:
  - Menambahkan `X-Frame-Options: DENY`, `X-Content-Type-Options: nosniff`, `Referrer-Policy: strict-origin-when-cross-origin`, dan `Content-Security-Policy: frame-ancestors 'none';`.
- **Error Disclosure Prevention (`config/database.php`)**:
  - Menyembunyikan detail error PDO dari browser dan mencatatnya melalui `error_log()`.

### 2. Keamanan Data & Integritas Transaksi
- **Integritas Data (Atomicity)**:
  - Mengimplementasikan `beginTransaction()`, `commit()`, dan `rollBack()` pada modul Verifikasi Donasi (`admin/verifikasi-donasi.php`) dan Catat Transaksi (`admin/transaksi.php`) untuk memastikan saldo kas dan saldo program selalu konsisten.
- **Transaction Safety (`admin/transaksi.php`, `admin/verifikasi-donasi.php`)**:
  - Membungkus aksi tambah transaksi, hapus transaksi, verifikasi donasi, dan penolakan donasi menggunakan database transaction.
- **Double Verification Prevention**:
  - Menambahkan pemeriksaan status `pending` dan validasi `rowCount() === 1` untuk mencegah verifikasi donasi ganda serta perubahan saldo berulang.
- **Path Traversal Fix**:
  - Memperketat `hapus_file_upload()` dan `hapus_foto_lama()` pada `config/helpers.php`, `profil-saya.php`, dan `portal-controller.php`.
  - Menolak path traversal (`../`) dan null-byte serta memvalidasi `realpath()` agar penghapusan file hanya diperbolehkan di dalam direktori `uploads/`.
- **Harden File Upload**:
  - Menambahkan validasi dimensi gambar menggunakan `getimagesize()` dan re-encoding gambar melalui GD/Imagick untuk mencegah payload PHP tersembunyi.
- **Cryptographically Secure Filenames**:
  - Menghilangkan prefix berbasis `time()` dan menggantinya dengan `bin2hex(random_bytes(16))` untuk menghasilkan nama file upload yang sulit diprediksi.
- **Email Enumeration & Password Policy**:
  - Menyamakan pesan respons `forgot-password` dan menaikkan standar panjang kata sandi minimum menjadi 8 karakter.
- **Cleanup**:
  - Menghapus variabel `$_SESSION['otp_simulasi']` dan struktur `goto` pada `auth/verify-otp.php`.

### 3. Keamanan Pengelolaan Kata Sandi Profil Admin & Donatur
- **Verifikasi Kata Sandi Lama**:
  - Menambahkan input `password_lama`, `password_baru`, dan `password_confirm` pada halaman profil admin (`profil-saya.php`) serta modal edit profil donatur (`portal-donatur.php`, `portal-modal.php`).
  - Mewajibkan verifikasi kata sandi lama menggunakan `password_verify()` terhadap hash kata sandi yang tersimpan sebelum mengizinkan perubahan kata sandi.
- **Validasi Panjang Kata Sandi Baru**:
  - Menetapkan panjang kata sandi baru minimal 8 karakter dan maksimal 100 karakter.
  - Menambahkan atribut `maxlength="100"` pada input kata sandi serta `minlength="8"` pada input kata sandi baru di portal donatur.
- **Konfirmasi Kata Sandi Baru**:
  - Memastikan kata sandi baru harus sama dengan nilai `password_confirm` sebelum perubahan disimpan.
- **Pencegahan Penggunaan Ulang Kata Sandi**:
  - Menolak kata sandi baru yang sama dengan kata sandi lama.
- **Validasi Server-Side Konsisten**:
  - Menerapkan validasi yang sama pada profil admin maupun donatur agar keamanan tidak hanya bergantung pada validasi HTML/JavaScript di sisi browser.
- **Secure Profile Photo Cleanup (`portal-donatur.php`)**:
  - Menambahkan penggunaan `mb_substr()` dan validasi `realpath()` pada fungsi `hapus_foto_lama()` untuk memperketat pemrosesan path dan mencegah penghapusan file di luar direktori yang diizinkan.

### 4. Perbaikan Bug Admin & Input
- **Maxlength Validations**:
  - Menambahkan validasi `maxlength` di seluruh form admin sesuai schema database.
- **Role Enforcement**:
  - Menerapkan `cek_role()` secara konsisten pada setiap file admin yang sebelumnya belum memiliki perlindungan akses.
- **Strict RBAC (`admin/visitors.php`, `admin/dashboard.php`)**:
  - Mengganti `cek_login()` dengan `cek_role(['admin'])` pada `visitors.php`.
  - Membatasi akses `dashboard.php` menggunakan `cek_role(['admin', 'bendahara', 'content_admin'])`.

### 5. Mass Assignment Protection
- **Strict Column Whitelist (`admin/profil-admin.php`)**:
  - Menerapkan whitelist ketat terhadap kolom yang diperbolehkan untuk diperbarui pada tabel `profil_masjid`.
  - Membatasi perubahan `saldo_awal_kas` hanya untuk pengguna dengan role `admin` guna mencegah manipulasi data keuangan oleh role yang tidak berwenang.

### 6. Stored XSS Protection
- **HTML Sanitization (`config/helpers.php`, `admin/berita-admin.php`, `berita-detail.php`)**:
  - Menambahkan fungsi `sanitize_html()` untuk membersihkan konten HTML berita.
  - Menghapus tag berbahaya seperti `<script>`, `<style>`, `<iframe>`, `<svg>`, `<object>`, `<embed>`, dan `<form>`.
  - Memblokir atribut event handler `on*` serta skema URL berbahaya seperti `javascript:` dan `data:`.
  - Menerapkan sanitasi saat penyimpanan maupun rendering konten berita untuk mengurangi risiko Stored XSS.

### 7. SQL Query Security Audit
- **PDO Quote Cleanup**:
  - Melakukan audit seluruh file proyek dan memastikan tidak terdapat pemanggilan `$pdo->quote()`.
  - Hasil audit: **0 pemanggilan `$pdo->quote()`**.
  - Memastikan penggunaan prepared statements untuk penanganan query SQL yang menerima input dinamis.

### 8. Sistem Banner Multi-Halaman & Perbaikan Admin Banner
- **Fix Undefined Array Key `slug` (`admin/banner-admin.php`)**:
  - Menambahkan kolom `slug` pada query `$daftarProgram` serta fallback null-coalescing agar modal Tambah/Edit Banner tidak memunculkan PHP Warning.
- **Komponen Banner Dinamis (`layouts/banner_slot.php`)**:
  - Membuat `render_banner_slot(string $tipe)` untuk menampilkan banner aktif per lokasi halaman: `banner_program` di `home/program.php`, `banner_kegiatan` di `home/berita.php` & `home/kajian.php`, serta `banner_donasi` di `home/donasi-online.php` & `home/transparansi.php`.
- **Peningkatan UI Admin Banner (`admin/banner-admin.php`)**:
  - Menambahkan tab filter lokasi (`Semua`, `Beranda`, `Program`, `Berita & Kajian`, `Donasi`), badge **Lokasi Tampil** berwarna di tabel, label lokasi yang lebih jelas di modal, serta auto-select tipe banner sesuai halaman tujuan yang dipilih.
  - Merapikan tabel banner menjadi 5 kolom ringkas sejajar (`Banner & Urutan`, `Lokasi Tampil`, `Halaman Tujuan`, `Status`, `Aksi`) agar konsisten dengan tabel admin lainnya.

### 9. Konsistensi UI Tabel Admin & Validasi Urutan Unik
- **Standardisasi Tombol Aksi Tabel Admin**:
  - Menyeragamkan gaya tombol aksi (`p-2 rounded-lg` dengan `border` dan `gap-2`) di `berita-admin.php`, `pesan-admin.php`, `program-admin.php`, `rekening-admin.php`, `transaksi.php`, `users-admin.php`, dan `youtube-admin.php` mengikuti gaya `banner-admin.php`.
- **Pencegahan Duplikasi Urutan & Auto-Urutan (`admin/banner-admin.php`, `admin/rekening-admin.php`)**:
  - Mengisi otomatis nomor urutan berikutnya (`max(urutan) + 1`) saat membuka modal tambah data baru.
  - Menambahkan validasi duplikasi urutan baik di sisi client (peringatan & disable tombol simpan) maupun di sisi server sebelum `INSERT`/`UPDATE`.

---

**Fokus rilis v1.4.1:** Security Hardening, Transaction Atomicity, Stored XSS Protection, Strict RBAC, Mass Assignment Protection, Secure File Handling, Password Change Verification, dan Database Integrity.
## v1.4.0 — Clean URL Architecture, Receipt Token Security & Donatur Experience *(2026-11-22)*

Pembaruan besar versi **v1.4.0** menghadirkan arsitektur URL bersih (*Clean Slug URLs*), penguatan privasi data tanda terima donasi dengan token acak (*Anti-Enumeration*), penyempurnaan UI/UX modul kas di perangkat seluler, serta penambahan fitur interaktif pada Portal Donatur.

###  1. Arsitektur Clean Slug URL & SEO
- **Program Donasi**:
  - Halaman rincian program kini beralamat rapi: `/program/{slug}` (menggantikan `/program-detail?id=X`).
  - Halaman formulir donasi langsung spesifik program: `/donasi-online/{slug}` (menggantikan `/donasi-online?program_id=X`).
- **Warta & Artikel Berita**:
  - Halaman detail warta: `/berita/{slug}` (menggantikan `/berita-detail?id=X`).
- **Real-time Slug Update di Admin**:
  - Saat admin mengubah nama program di `admin/program-admin.php` atau judul berita di `admin/berita-admin.php`, nilai `slug` langsung di-regenerate secara realtime tanpa akhiran angka acak, lengkap dengan algoritma pencegahan tabrakan (*collision handling*).
- **Otomatisasi 301 Permanent Redirect**:
  - Tautan lama berbasis parameter `?id=X` tetap aman dan otomatis dialihkan secara permanen (*301 Redirect*) ke URL slug resminya.
- **Pembaruan Link Sosial**:
  - Tombol bagikan ke WhatsApp dan Facebook pada halaman rincian program dan berita secara otomatis menyertakan URL slug resmi.

### 2. Keamanan e-Kwitansi & Anti-Enumeration Token
- **32-Character Cryptographic Token**:
  - Tautan publik e-Kwitansi kini menggunakan parameter token unik 32 karakter heksadesimal (`/donatur/kwitansi?token=...`).
  - Mencegah upaya pihak ketiga mengintip dokumen tanda terima dan bukti transfer dengan menebak nomor urut transaksi (`DON-YYYYMM-XXXX`).
- **Akses Berlapis & Self-Healing**:
  - Akses menggunakan nomor donasi (`?no=`) dibatasi khusus untuk Admin/Bendahara yang login atau akun donatur pemilik sah transaksi tersebut. Akses di luar itu otomatis dialihkan ke halaman utama.
  - Skema *Auto-Healing*: jika transaksi lama belum memiliki token, sistem otomatis meng-generate dan menyimpan token saat kwitansi pertama kali diakses.

### 3. Penyempurnaan Tampilan HP di Modul Kas Admin
- **Penghapusan Popup "Pilih Aksi" Liar**:
  - Menghapus pemicu klik baris tabel (`onclick="showMobileActions(...)"`) di `admin/transaksi.php` yang sebelumnya sering muncul saat layar HP disentuh atau di-scroll.
  - Seluruh tombol aksi (Lihat Bukti Nota & Hapus Catatan Kas) tetap tersedia secara presisi di kolom aksi kanan.
- **Validasi Panjang Form Semua Admin**:
  - Semua input form admin dilengkapi atribut `maxlength` sesuai limit kolom DB (`VARCHAR(50)`–`VARCHAR(255)`).
  - **Live Character Counter**: Otomatis tampil `x/max` (contoh: `12/150`) di setiap input yang memiliki `maxlength`.
  - **Backend Truncation**: `mb_substr($input, 0, $limit)` sebelum INSERT/UPDATE — mencegah error `SQLSTATE[22001]: Data too long` meskipun client-side di-bypass.

### 4. Fitur Baru & Tampilan Bersih Portal Donatur
- **Lencana Donatur Islami**:
  - Lencana penghargaan donatur (*Muhsinin*, *Penyemai Kebaikan*, *Pejuang Infaq Istiqomah*, *Sahabat Utama Masjid*) disematkan secara elegan di samping nama profil.
- **Jejak Sebaran Amal Jariyah (Impact Tracker)**:
  - Kartu visualisasi persentase dan alokasi dana donatur yang telah verifikasi per program kebaikan masjid.
- **Mutiara Hadits Harian**:
  - Kutipan hadits shahih tematik seputar sedekah dan jariyah lengkap dengan teks Arab, terjemahan, dan perawinya yang berganti otomatis setiap hari.
- **Tab Filter & Instant Live Search**:
  - Tab penyaring cepat: *Semua*, *Sah & Diterima*, dan *Menunggu Verifikasi*.
  - Kotak pencarian realtime di riwayat donasi yang memfilter baris seketika tanpa *page reload*.
- **Pembersihan Header**:
  - Menghilangkan teks ucapan panjang di bar navigasi atas sehingga tampilan lebih lapang dan fokus pada konten esensial.

### 5. Proteksi Direktori Server
- Menambahkan aturan berkas `.htaccess` di dalam folder `donatur/includes/` untuk memblokir seluruh akses HTTP langsung ke berkas PHP parsial, namun tetap dapat di-include secara aman oleh server-side PHP (`Require all denied`).

### 6. Rate Limiting & Anti-Brute-Force
- **Autentikasi**: Login, Register, Forgot Password, Verifikasi OTP → **5x / 15 menit per IP + User**.
- **Verifikasi Donasi**: **5x / 10 menit per User**.
- **Pengajuan Donasi**: **5x / 24 jam per User** (mencegah spamming donasi palsu).
- **Kirim Pesan Kontak**: **3x / 15 menit per IP**.
- Implementasi via tabel `rate_limits` dengan tracking `attempts`, `last_attempt`, `locked_until`.

### Bug Fixes
- **laporan.php**: Fixed `$bulan = 0` (dari opsi `-- Pilih Bulan --` value kosong) yang menimbulkan `SQLSTATE[HY000]: General error: 1525 Incorrect DATE value: '2026-00-01'`. Sekarang divalidasi ke rentang 1–12, default ke bulan aktif.

---

# RELEASE NOTES — Masjid Jami' Nurul Iman
**Sistem Informasi, Pembukuan Kas & Platform Donasi Digital Masjid**

## v1.3.0 — Comprehensive Security Hardening & Bug Fixes *(2026-10-23)*

###  Peningkatan Keamanan & Perbaikan Utama
- Nominal input switched to text with automatic thousand‑separator formatting and max 999 999 999.99 validation.
- Target donasi input switched to text, max 99 999 999, auto‑format thousands.
- Saldo awal kas input switched to text, max 1 000 000 000, auto‑format thousands.
- Added validation for nominal transaction: reject ≤0 and > 999 999 999.99.
- Adjusted target donation upper bound to 99 999 999.
- Program‑detail donor query now left‑joins `users` to fetch avatar; displays avatar or initial placeholder.
- Transparansi page now paginated (5 items per page) with navigation UI.

- **Password‑reset token security** – token OTP yang dipakai untuk reset kata sandi kini disimpan dalam tabel `users` dengan hash SHA‑256 (`reset_token`), dan diverifikasi dengan `hash('sha256', $token)` sebelum mengubah password.
- **SQL‑i hardening** – seluruh query yang menerima input dinamis (filter laporan, transaksi, pencarian, export CSV/Excel, dll.) di‑ubah menjadi *prepared statements* dengan placeholder `?`.
- **Secure session management** – cookie sesi di‑set `HttpOnly`, `Secure` (jika HTTPS) dan `SameSite=Lax`. `session_regenerate_id(true)` dipanggil setelah login berhasil untuk mencegah *session fixation*.
- **HTTP security headers** – `.htaccess` kini mencakup:
  - `Strict-Transport-Security`
  - `X‑XSS‑Protection`
  - `X‑Content‑Type‑Options`
  - `X‑Frame‑Options`
  - `Referrer-Policy`
  - `Content‑Security‑Policy` (whitelist `cdn.tailwindcss.com`, `cdnjs.cloudflare.com`, `cdn.jsdelivr.net`, `fonts.googleapis.com`, `fonts.gstatic.com`)
- **Error sanitization & logging** – semua `catch (Exception $e)` kini menulis `$e->getMessage()` ke `error_log()` dan menampilkan pesan umum ke pengguna.
- **Input validation** – fungsi `validate_input()` kini mendukung tipe `phone` dengan regex `^08[0-9]{8,12}$`, email, integer, float, serta panjang karakter maksimum.
- **Pagination sanitization** – parameter `page` dibaca memakai `filter_input(INPUT_GET, 'page', FILTER_VALIDATE_INT, ['options'=>['default'=>1,'min_range'=>1]])` untuk mencegah manipulasi.
- **Misc** – penambahan hidden input `aksi` pada semua form admin, perbaikan UI/UX minor, komentar kode bersih.


---

### Pembaruan Aset Visual & Branding
- **Custom Favicon & Logo**: Mengganti ikon default/masjid SVG dengan file logo kustom dari `uploads/logo/logo.png` pada ikon browser (favicon), header publik, footer, dan sidebar admin.

---

### Pembaruan
- **Bottom Navbar Islami**: Navigasi khusus mobile dengan tema ornamen Islami, animasi interaktif, dan penyesuaian posisi floating WhatsApp.

---

### Peningkatan Navigasi
- **Bottom Navigation Mobile**: Menambahkan navigasi akses cepat (Home, Donasi, Artikel, Akun) yang menempel di bagian bawah layar khusus perangkat mobile (menyesuaikan dengan safe area notch).
- **UX Refinement**: Tombol WhatsApp floating kini otomatis menyesuaikan posisi (naik sedikit) jika Bottom Nav aktif agar tidak bertumpuk.

---

### Peningkatan UI & Mobile Experience
- **Islamic Header Mobile**: Menyesuaikan topbar mobile admin dengan tema ornamen Islami (`bg-cypress-900 pattern-arabesque-dark`) selaras dengan halaman publik.
- **Optimasi Tabel & Touch Action**: Memperlebar padding dan ukuran font tabel agar lebih nyaman dilihat di Android tanpa terlalu rapat.
- **Targeted Click Edit**: Membatasi trigger modal edit berita hanya pada kolom judul berita, sehingga tidak memicu pop-up di area baris kosong.

---

### Peningkatan Antarmuka & Perbaikan Mobile UI
- **Full Mobile Responsiveness**: Optimasi layout tabel admin di perangkat Android/mobile dengan kontainer `overflow-x-auto`, padding ringkas (`4px 2px`), dan ukuran font optimal (`9px`).
- **Direct Row Tap for Edit**: Integrasi interaksi klik baris tabel di modul admin (`berita-admin.php`, dll.) untuk langsung memicu modal edit secara instan.
- **Table Layout Optimization**: Tabel admin disesuaikan agar rapi dan mudah diakses tanpa harus repot menggeser layar secara horizontal.

---


---

## v1.2.0 — Security Hardening, Notification & Staff Directory Update *(2026-10-20)*
*(daftar lengkap ada di file sebelumnya)*

---

## v1.1.0 — Security & UX Update *(2026-09-21)*
*(daftar lengkap ada di file sebelumnya)*

---

## v1.0.0 — Rilis Perdana *(2026-09-04)*
*(daftar lengkap ada di file sebelumnya)*

---

## 🗺️ Roadmap Selanjutnya
- Integrasi payment gateway otomatis (Midtrans / Duitku / QRIS).
- API publik jadwal sholat otomatis.
- Export laporan ke PDF (Dompdf / TCPDF).
- Broadcast WhatsApp.
- Dark mode & multi‑bahasa.
- Unit & integration testing (PHPUnit).

---

## ⚙️ Persyaratan Sistem
- **PHP** >= 8.0 (ext: PDO‑MySQL, mbstring, json, openssl, cURL, **fileinfo**)
- **MySQL** >= 8.0 atau MariaDB >= 10.5
- **Apache** dengan `mod_rewrite`
- **SMTP** aktif untuk email
- **Cloudflare Turnstile** (site & secret key)

---

## 📄 Lisensi
MIT License © 2026 DKM Masjid Jami' Nurul Iman
