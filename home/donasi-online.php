<?php
// donasi-online.php - Formulir Donasi Online (Metode QRIS & Transfer Bank)
require_once __DIR__ . '/../config/database.php';
mulai_session();

$profil = get_profil_masjid();
$pageTitle = 'Formulir Infaq & Donasi Online · ' . $profil['nama_masjid'];
$activeNav = 'program';

// Cloudflare Turnstile Script
echo '<script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script>';

// --- Slug-based URL: /donasi-online/nama-slug ---
// Ambil slug dari path URL jika ada (e.g. /donasi-online/renovasi-masjid)
$_slugFromUrl = '';
$_requestUri  = $_SERVER['REQUEST_URI'] ?? '';
if (preg_match('#/donasi-online/([a-z0-9\-]+)#i', $_requestUri, $_m)) {
    $_slugFromUrl = $_m[1];
}

$programs = $pdo->query("SELECT id, slug, nama_program, target_donasi, dana_terkumpul FROM program_donasi WHERE status = 'aktif' ORDER BY is_featured DESC, id DESC")->fetchAll();
$rekeningList = $pdo->query("SELECT * FROM rekening_donasi WHERE is_active = 1 ORDER BY urutan ASC")->fetchAll();

// Resolve program yang dipilih: prioritas slug URL > GET program_id (backward compat)
$selectedProgramId = 0;
if ($_slugFromUrl !== '') {
    foreach ($programs as $_p) {
        if ($_p['slug'] === $_slugFromUrl) {
            $selectedProgramId = (int)$_p['id'];
            break;
        }
    }
    // Slug tidak ditemukan / program tidak aktif → redirect ke daftar program
    if ($selectedProgramId === 0) {
        header('Location: ' . base_url() . '/program');
        exit;
    }
} elseif (!empty($_GET['program_id'])) {
    $selectedProgramId = (int)$_GET['program_id'];
}

$user = $_SESSION['user'] ?? null;

// Wajib login untuk donasi online
if (!$user) {
    // Simpan URL slug-based sebagai redirect target
    $_redirectTarget = $_slugFromUrl !== ''
        ? base_url() . '/donasi-online/' . $_slugFromUrl
        : base_url() . '/donasi-online' . ($selectedProgramId ? '?program_id=' . $selectedProgramId : '');
    header('Location: ' . base_url() . '/auth/login?redirect=' . urlencode($_redirectTarget));
    exit;
}
$pesan = '';
$tipe = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $turnstileToken = $_POST['cf-turnstile-response'] ?? '';

    // 1. Verifikasi Cloudflare Turnstile
    if (!verify_turnstile($turnstileToken, 'donasi')) {
        $pesan = 'Verifikasi keamanan Cloudflare Turnstile gagal atau kedaluwarsa. Silakan centang ulang captcha.';
        $tipe  = 'error';
    } else {
        // 2. Proteksi Rate Limit Donasi (Maks 5 pengajuan per 1 hari / 1440 menit per IP/User)
        $rateKey = 'donasi_' . ($user['id'] ?? 0);
        $rate = rate_limit($rateKey, 5, 1440);

        if (!$rate['allowed']) {
            $jam = floor($rate['wait_seconds'] / 3600);
            $menit = ceil(($rate['wait_seconds'] % 3600) / 60);
            $pesan = "Maksimal 5x pengajuan donasi dalam 1 hari. Silakan tunggu {$jam} jam {$menit} menit sebelum mencoba kembali.";
            $tipe  = 'error';
        } else {
            $program_id   = (int)($_POST['program_id'] ?? 0);
            $nominalRaw   = $_POST['nominal'] ?? '0';
            $nominal      = (float)str_replace(['Rp', '.', ' ', ','], '', $nominalRaw);
            $is_anonim    = isset($_POST['is_anonim']) ? 1 : 0;
            $nama_donatur = mb_substr(trim($_POST['nama_donatur'] ?? ''), 0, 100);
            $no_wa        = mb_substr(trim($_POST['no_wa'] ?? ''), 0, 25);
            $email        = mb_substr(trim($_POST['email'] ?? ''), 0, 100);
            $metode       = $_POST['metode_pembayaran'] ?? 'qris';
            $bank_tujuan  = mb_substr(trim($_POST['bank_tujuan'] ?? 'QRIS Standar'), 0, 100);
            $doa_donatur  = mb_substr(trim($_POST['doa_donatur'] ?? ''), 0, 1000);
            
            if ($is_anonim) {
                $nama_donatur = 'Hamba Allah';
            }

            if ($program_id <= 0) {
                $pesan = 'Silakan pilih program tujuan donasi.';
                $tipe = 'error';
            } elseif (!(function() use ($pdo, $program_id) { $s = $pdo->prepare("SELECT id FROM program_donasi WHERE id = ? AND status = 'aktif' LIMIT 1"); $s->execute([$program_id]); return (bool)$s->fetch(); })()) {
                $pesan = 'Program donasi tidak ditemukan atau sudah tidak aktif.';
                $tipe = 'error';
            } elseif ($nominal < 10000) {
                $pesan = 'Nominal donasi minimal Rp 10.000.';
                $tipe = 'error';
            } elseif ($nominal > 100000000) {
                $pesan = 'Nominal donasi maksimal Rp 100.000.000 per transaksi.';
                $tipe = 'error';
            } elseif (empty($nama_donatur)) {
                $pesan = 'Nama donatur wajib diisi (atau centang Hamba Allah).';
                $tipe = 'error';
            } elseif (empty($no_wa)) {
                $pesan = 'Nomor WhatsApp aktif wajib diisi untuk konfirmasi penerimaan.';
                $tipe = 'error';
            } else {
        // Validasi upload bukti transfer & MIME type
        $buktiPath = null;
        if (!isset($_FILES['bukti_pembayaran']) || $_FILES['bukti_pembayaran']['error'] !== UPLOAD_ERR_OK) {
            $pesan = 'Wajib mengunggah bukti transfer / screenshot pembayaran untuk verifikasi bendahara.';
            $tipe = 'error';
        } elseif ($_FILES['bukti_pembayaran']['size'] > 3 * 1024 * 1024) {
            $pesan = 'Ukuran berkas bukti pembayaran terlalu besar (Maksimal 3MB).';
            $tipe = 'error';
        } else {
            $tmpName = $_FILES['bukti_pembayaran']['tmp_name'];
            $finfo   = finfo_open(FILEINFO_MIME_TYPE);
            $mime    = finfo_file($finfo, $tmpName);
            finfo_close($finfo);

            $ext = strtolower(pathinfo($_FILES['bukti_pembayaran']['name'], PATHINFO_EXTENSION));

            if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp'])
                || !in_array($ext, ['jpg', 'jpeg', 'png', 'webp'])) {
                $pesan = 'Format berkas bukti tidak valid. Hanya menerima file gambar JPG, PNG, atau WEBP asli.';
                $tipe  = 'error';
            } else {
                $buktiPath = upload_berkas('bukti_pembayaran', 'bukti');
            }
        }

        if (empty($pesan)) {
            // Generate No Donasi Unik: DON-YYYYMM-XXXX
            $blnThn  = date('Ym');
            $stmtLastDon = $pdo->prepare("SELECT no_donasi FROM donasi_online WHERE no_donasi LIKE CONCAT('DON-', ?, '-%') ORDER BY id DESC LIMIT 1"); $stmtLastDon->execute([$blnThn]); $lastTrx = $stmtLastDon->fetch();
            $nextNum = $lastTrx ? str_pad((int)substr($lastTrx['no_donasi'], -4) + 1, 4, '0', STR_PAD_LEFT) : '0001';
            $noDonasi = "DON-$blnThn-$nextNum";

            // Token acak 32-char untuk URL kwitansi (tidak bisa ditebak)
            $kwitansiToken = bin2hex(random_bytes(16));

            $userId = ($user && isset($user['id'])) ? $user['id'] : null;

            $stmt = $pdo->prepare("INSERT INTO donasi_online (
                no_donasi, kwitansi_token, user_id, nama_donatur, is_anonim, email, no_wa, program_id,
                nominal, metode_pembayaran, bank_tujuan, bukti_pembayaran, doa_donatur, status, tanggal_donasi
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending', CURDATE())");

            $stmt->execute([
                $noDonasi, $kwitansiToken, $userId, $nama_donatur, $is_anonim, $email, $no_wa, $program_id,
                $nominal, $metode, $bank_tujuan, $buktiPath, $doa_donatur
            ]);

            if ($userId) {
                $stmtNotif = $pdo->prepare("INSERT INTO notifikasi (user_id, judul, pesan, tipe, link) VALUES (?, ?, ?, 'donasi', ?)");
                $stmtNotif->execute([
                    $userId,
                    'Donasi Baru Tercatat #' . $noDonasi,
                    'Donasi Anda sebesar ' . format_rupiah($nominal) . ' berhasil diajukan dan sedang menunggu verifikasi bendahara.',
                    '/donatur/kwitansi?token=' . $kwitansiToken
                ]);
            }

            header('Location: ' . base_url() . '/donatur/kwitansi?token=' . $kwitansiToken . '&baru=1');
            exit;
        }
    }
}
}
}

require_once __DIR__ . '/../layouts/public_header.php';
?>

<!-- Header Banner -->
<div class="bg-cypress-950 text-white py-12 relative pattern-arabesque-dark border-b border-antique-500/30">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 text-center space-y-2 relative z-10">
<h1 class="text-3xl sm:text-4xl font-extrabold tracking-tight font-classic text-white">
            Formulir Infaq &amp; Donasi Online
        </h1>
        <p class="text-stone-300 text-xs sm:text-sm max-w-lg mx-auto">
            Salurkan kebaikan dengan aman melalui metode QRIS Standar Nasional atau Transfer Rekening Resmi.
        </p>
    </div>
</div>

<div class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8 py-12 space-y-8">
    <?php require_once __DIR__ . '/../layouts/banner_slot.php'; render_banner_slot('banner_donasi'); ?>
    
    <?php if ($pesan): ?>
        <div class="mb-6 p-4 rounded-2xl <?= $tipe === 'error' ? 'bg-red-50 text-red-800 border border-red-200' : 'bg-emerald-50 text-emerald-800 border border-emerald-200' ?> text-xs font-medium flex items-center gap-3">
            <i class="fa-solid fa-circle-exclamation text-base"></i>
            <span><?= e($pesan) ?></span>
        </div>
    <?php endif; ?>

    <form method="POST" action="<?= base_url() ?>/donasi-online" enctype="multipart/form-data" class="bg-white rounded-3xl p-6 sm:p-10 border border-antique-300/50 shadow-xl space-y-8">
        
        <!-- Bagian 1: Pilih Program & Nominal -->
        <div class="space-y-4">
            <h3 class="text-base sm:text-lg font-bold text-warm-900 font-classic border-b border-antique-200 pb-2 flex items-center gap-2">
                <span class="w-6 h-6 rounded-full bg-cypress-900 text-antique-300 text-xs flex items-center justify-center font-sans font-bold">1</span>
                <span>Pilih Program &amp; Nominal Donasi</span>
            </h3>

            <!-- Pilih Program -->
            <div>
                <label class="block text-xs font-bold text-warm-800 mb-1.5">Program Tujuan Donasi <span class="text-red-500">*</span></label>
                <select name="program_id" required class="w-full px-4 py-3 rounded-xl bg-warm-50 border border-antique-300 text-xs sm:text-sm font-semibold text-warm-900 focus:ring-2 focus:ring-antique-500 focus:outline-none">
                    <option value="">-- Pilih Salah Satu Program --</option>
                    <?php foreach ($programs as $p): ?>
                        <option value="<?= $p['id'] ?>" <?= ($selectedProgramId === $p['id']) ? 'selected' : '' ?>>
                            <?= e($p['nama_program']) ?> (Target: <?= format_rupiah($p['target_donasi']) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <!-- Tombol Preset Nominal Cepat -->
            <div>
                <label class="block text-xs font-bold text-warm-800 mb-2">Pilih Nominal Cepat (Rp)</label>
                <div class="grid grid-cols-2 sm:grid-cols-3 gap-2.5">
                    <?php foreach ([20000, 50000, 100000, 250000, 500000, 1000000] as $preset): ?>
                        <button type="button" onclick="setNominal(<?= $preset ?>)" class="preset-btn py-2.5 px-3 rounded-xl border border-antique-300 hover:border-antique-500 bg-warm-50 hover:bg-antique-50 text-xs font-bold text-warm-900 transition text-center">
                            <?= format_rupiah($preset) ?>
                        </button>
                    <?php endforeach; ?>
                </div>
            </div>

            <!-- Input Nominal Manual (Real-Time Auto Dots Formatter) -->
            <div>
                <label class="block text-xs font-bold text-warm-800 mb-1.5">Atau Masukkan Nominal Kustom (Rp) <span class="text-red-500">*</span></label>
                <div class="relative">
                    <span class="absolute left-4 top-3 text-sm font-bold text-warm-800">Rp</span>
                    <input type="text" 
                           inputmode="numeric" 
                           id="nominalInput" 
                           name="nominal" maxlength="15"
                           required 
                           oninput="formatRupiahRealtime(this)"
                           placeholder="Contoh: 100.000" 
                           class="w-full pl-12 pr-4 py-3 rounded-xl bg-warm-50 border border-antique-300 text-sm sm:text-base font-bold text-cypress-900 focus:ring-2 focus:ring-antique-500 focus:outline-none font-mono">
                </div>
                <span class="text-[11px] text-warm-800/60 block mt-1">Minimal Rp 10.000 - Mak   simal Rp 100.000.000</span>
            </div>
        </div>

        <!-- Bagian 2: Metode Pembayaran (QRIS & Transfer Bank) -->
        <div class="space-y-4">
            <h3 class="text-base sm:text-lg font-bold text-warm-900 font-classic border-b border-antique-200 pb-2 flex items-center gap-2">
                <span class="w-6 h-6 rounded-full bg-cypress-900 text-antique-300 text-xs flex items-center justify-center font-sans font-bold">2</span>
                <span>Pilih Cara Pembayaran</span>
            </h3>

            <!-- Switch Radio Metode -->
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                
                <!-- Opsi 1: QRIS -->
                <label class="relative flex flex-col p-4 rounded-2xl border-2 cursor-pointer transition has-[:checked]:border-antique-500 has-[:checked]:bg-antique-50/40 border-stone-200">
                    <div class="flex items-center justify-between">
                        <div class="flex items-center gap-2.5">
                            <input type="radio" name="metode_pembayaran" value="qris" checked onchange="toggleMetode('qris')" class="accent-cypress-700 w-4 h-4">
                            <span class="font-bold text-sm text-warm-900">QRIS (Semua Pembayaran)</span>
                        </div>
                        <span class="text-[10px] font-bold uppercase px-2 py-0.5 rounded bg-emerald-100 text-emerald-800">Instan</span>
                    </div>
                    <span class="text-xs text-warm-800/60 mt-1 pl-6">Scan via BCA, BSI, GoPay, OVO, ShopeePay, Dana, dll.</span>
                </label>

                <!-- Opsi 2: Transfer Bank -->
                <label class="relative flex flex-col p-4 rounded-2xl border-2 cursor-pointer transition has-[:checked]:border-antique-500 has-[:checked]:bg-antique-50/40 border-stone-200">
                    <div class="flex items-center justify-between">
                        <div class="flex items-center gap-2.5">
                            <input type="radio" name="metode_pembayaran" value="transfer" onchange="toggleMetode('transfer')" class="accent-cypress-700 w-4 h-4">
                            <span class="font-bold text-sm text-warm-900">Transfer Rekening Bank</span>
                        </div>
                        <span class="text-[10px] font-bold uppercase px-2 py-0.5 rounded bg-blue-100 text-blue-800">ATM/Mobile</span>
                    </div>
                    <span class="text-xs text-warm-800/60 mt-1 pl-6">Transfer ke BSI, Muamalat, BRI, atau BCA resmi masjid.</span>
                </label>

            </div>

            <!-- Kontainer Tampilan QRIS -->
            <div id="qrisContainer" class="p-6 rounded-2xl bg-cypress-950 text-white pattern-arabesque-dark border border-antique-500/40 flex flex-col items-center text-center space-y-4">
                <div class="space-y-1">
                    <span class="text-[10px] uppercase font-bold text-antique-300 tracking-wider">QRIS Standar Nasional</span>
                    <h4 class="font-classic font-bold text-base text-white"><?= strtoupper(e($profil['nama_masjid'])) ?></h4>
                    <p class="text-xs text-stone-300">NMID: ID1020030040050</p>
                </div>

                <!-- Box QR Code Mockup Cantik & Terbaca -->
                <div class="bg-white p-4 rounded-2xl shadow-xl flex flex-col items-center border-4 border-antique-500">
                    <img src="https://api.qrserver.com/v1/create-qr-code/?size=220x220&data=<?= urlencode('https://masjidnuruliman.id/donasi?n=' . $profil['nama_masjid']) ?>" alt="QRIS Masjid Nurul Iman" class="w-48 h-48 sm:w-56 sm:h-56 object-contain rounded-lg" draggable="false">
                    <span class="text-sm font-bold text-warm-900 mt-3">Scan dengan aplikasi bank / e-wallet apa saja</span>
                </div>

                <div class="text-xs text-stone-300 space-y-1 max-w-sm">
                    <p>1. Buka aplikasi m-Banking atau E-Wallet Anda.</p>
                    <p>2. Pilih menu <strong>Scan QR / Bayar</strong> lalu arahkan kamera ke QR di atas.</p>
                    <p>3. Masukkan nominal donasi dan selesaikan transaksi.</p>
                </div>
            </div>

            <!-- Kontainer Pilihan Rekening Bank (Tampil jika transfer dipilih) -->
            <div id="transferContainer" class="hidden space-y-3">
                <label class="block text-xs font-bold text-warm-800">Pilih Rekening Tujuan Transfer</label>
                <div class="space-y-2.5">
                    <?php foreach ($rekeningList as $idx => $rek): ?>
                        <div class="p-3.5 rounded-xl border border-antique-300 bg-warm-50 flex items-center justify-between">
                            <div>
                                <div class="flex items-center gap-2">
                                    <span class="font-bold text-xs text-warm-900"><?= e($rek['nama_bank']) ?></span>
                                    <span class="text-[9px] bg-antique-200 text-antique-900 px-1.5 py-0.5 rounded"><?= e($rek['kategori_donasi']) ?></span>
                                </div>
                                <span class="font-mono text-sm font-bold text-cypress-700 tracking-wider block mt-0.5"><?= e($rek['nomor_rekening']) ?></span>
                                <span class="text-[11px] text-warm-800/60 block">a.n <?= e($rek['atas_nama']) ?></span>
                            </div>
                            <button type="button" id="copyBtn-<?= $idx ?>" onclick="copyToClipboard('<?= e($rek['nomor_rekening']) ?>', <?= $idx ?>);" class="px-3 py-1.5 rounded-lg bg-cypress-800 text-white text-xs font-semibold hover:bg-cypress-900 transition">
                                <i class="fa-regular fa-copy mr-1"></i> Salin
                            </button>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>

        <!-- Bagian 3: Data Donatur & Bukti -->
        <div class="space-y-4">
            <h3 class="text-base sm:text-lg font-bold text-warm-900 font-classic border-b border-antique-200 pb-2 flex items-center gap-2">
                <span class="w-6 h-6 rounded-full bg-cypress-900 text-antique-300 text-xs flex items-center justify-center font-sans font-bold">3</span>
                <span>Identitas Donatur &amp; Bukti Pembayaran</span>
            </h3>

            <div class="space-y-3">
                <!-- Checkbox Anonim -->
                <label class="flex items-center gap-2.5 text-xs font-semibold text-warm-900 cursor-pointer">
                    <input type="checkbox" id="anonimCheckbox" name="is_anonim" onchange="toggleAnonim(this.checked)" class="accent-cypress-700 w-4 h-4 rounded">
                    <span>Sembunyikan nama saya (Tampilkan sebagai "Hamba Allah")</span>
                </label>

                <!-- Nama Lengkap -->
                <div id="namaContainer">
                    <label class="block text-xs font-bold text-warm-800 mb-1">Nama Lengkap Donatur <span class="text-red-500">*</span></label>
                    <input type="text" id="namaDonatur" name="nama_donatur" maxlength="100" value="<?= e($user['nama'] ?? '') ?>" placeholder="Masukkan nama Anda..." class="w-full px-4 py-2.5 rounded-xl bg-warm-50 border border-antique-300 text-xs sm:text-sm text-warm-900 focus:ring-2 focus:ring-antique-500 focus:outline-none">
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-bold text-warm-800 mb-1">Nomor WhatsApp (Aktif) <span class="text-red-500">*</span></label>
                        <input type="text" name="no_wa" maxlength="25" value="<?= e($user['no_hp'] ?? '') ?>" <?= !empty($user['no_hp']) ? 'readonly class="w-full px-4 py-2.5 rounded-xl bg-gray-100 border border-gray-300 text-xs sm:text-sm text-gray-500 cursor-not-allowed"' : 'required placeholder="Contoh: 081234567890" class="w-full px-4 py-2.5 rounded-xl bg-warm-50 border border-antique-300 text-xs sm:text-sm text-warm-900 focus:ring-2 focus:ring-antique-500 focus:outline-none"' ?>>
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-warm-800 mb-1">Alamat Email (Opsional)</label>
                        <input type="email" name="email" maxlength="100" value="<?= e($user['email'] ?? '') ?>" <?= !empty($user['email']) ? 'readonly class="w-full px-4 py-2.5 rounded-xl bg-gray-100 border border-gray-300 text-xs sm:text-sm text-gray-500 cursor-not-allowed"' : 'placeholder="nama@email.com" class="w-full px-4 py-2.5 rounded-xl bg-warm-50 border border-antique-300 text-xs sm:text-sm text-warm-900 focus:ring-2 focus:ring-antique-500 focus:outline-none"' ?>>
                    </div>
                </div>

                <!-- Doa / Harapan -->
                <div>
                    <label class="block text-xs font-bold text-warm-800 mb-1">Doa / Harapan / Pesan Kebaikan (Opsional)</label>
                    <textarea name="doa_donatur" rows="2" maxlength="1000" placeholder="Tuliskan doa kebaikan atau hajat yang ingin didoakan oleh para jamaah..." class="w-full px-4 py-2.5 rounded-xl bg-warm-50 border border-antique-300 text-xs sm:text-sm text-warm-900 focus:ring-2 focus:ring-antique-500 focus:outline-none"></textarea>
                </div>

                <!-- Upload Bukti Transfer -->
                <div>
                    <label class="block text-xs font-bold text-warm-800 mb-1">Upload Bukti Transfer / Screenshot Pembayaran</label>
                    <input type="file" name="bukti_pembayaran" accept="image/jpeg,image/png,image/webp" required class="w-full px-4 py-2 rounded-xl bg-warm-50 border border-antique-300 text-xs text-warm-900 file:mr-4 file:py-2 file:px-4 file:rounded-xl file:border-0 file:text-xs file:font-semibold file:bg-cypress-800 file:text-white hover:file:bg-cypress-900">
                    <span class="text-[11px] text-warm-800/60 block mt-1"><i class="fa-solid fa-shield-halved text-emerald-500 mr-1"></i>Format yang diterima: JPG, PNG, WEBP · Maksimal 3MB · Wajib diisi untuk proses verifikasi.</span>
                </div>

                <!-- Turnstile Widget (Premium Design) -->
                <div class="my-4 p-4 rounded-3xl bg-cypress-950/5 border border-antique-500/20 shadow-sm flex flex-col items-center gap-2">
                    <span class="text-[10px] font-bold uppercase tracking-widest text-warm-900/60">Silahkan Captcha Dulu</span>
                    <div class="cf-turnstile" data-sitekey="<?= TURNSTILE_SITE_KEY ?>" data-action="donasi" data-theme="light"></div>
                </div>
            </div>
        </div>

        <!-- Tombol Submit Donasi -->
        <div class="pt-4 border-t border-antique-200">
            <button type="submit" class="w-full py-4 px-6 rounded-2xl bg-gradient-to-r from-antique-500 via-antique-600 to-antique-500 hover:brightness-105 text-cypress-950 font-bold text-sm tracking-wide shadow-xl shadow-antique-500/20 transition-luxury flex items-center justify-center gap-2">
                <i class="fa-solid fa-paper-plane"></i>
                <span>Konfirmasi Infaq &amp; Dapatkan e-Kwitansi Resmi</span>
            </button>
            <p class="text-center text-[11px] text-warm-800/60 mt-2">
                Dengan mengklik tombol di atas, Anda telah berniat tulus menginfaqkan rezeki di jalan Allah SWT.
            </p>
        </div>

    </form>

</div>

<script>
// ─── Format Rupiah Realtime (Auto Titik Ribuan) dengan Max Limit ───────────────────────────────
function formatRupiahRealtime(el) {
    // Hapus semua karakter non-digit
    let raw = el.value.replace(/\D/g, '');
    let num = parseInt(raw, 10) || 0;
    
    // Enforce max limit Rp 100.000.000
    const MAX_NOMINAL = 100000000;
    if (num > MAX_NOMINAL) {
        num = MAX_NOMINAL;
    }
    
    // Format ulang pakai titik ribuan (id-ID locale)
    el.value = num > 0 ? new Intl.NumberFormat('id-ID').format(num) : '';
}

// Tombol preset nominal — langsung format dengan titik ribuan
function setNominal(val) {
    const input = document.getElementById('nominalInput');
    if (input) {
        input.value = new Intl.NumberFormat('id-ID').format(val);
        // Highlight preset yang dipilih
        document.querySelectorAll('.preset-btn').forEach(btn => btn.classList.remove('ring-2','ring-antique-500','bg-antique-100'));
        event.currentTarget && event.currentTarget.classList.add('ring-2','ring-antique-500','bg-antique-100');
    }
}

function toggleMetode(metode) {
    const qrisBox = document.getElementById('qrisContainer');
    const transferBox = document.getElementById('transferContainer');
    if (metode === 'qris') {
        qrisBox.classList.remove('hidden');
        transferBox.classList.add('hidden');
    } else {
        qrisBox.classList.add('hidden');
        transferBox.classList.remove('hidden');
    }
}

function toggleAnonim(checked) {
    const namaInput = document.getElementById('namaDonatur');
    if (checked) {
        namaInput.value = 'Hamba Allah';
        namaInput.disabled = true;
    } else {
        namaInput.value = '';
        namaInput.disabled = false;
    }
}

// Function untuk copy dengan button state change
function copyToClipboard(text, index) {
    navigator.clipboard.writeText(text).then(() => {
        const btn = document.getElementById(`copyBtn-${index}`);
        if (btn) {
            // Ganti text & icon
            btn.innerHTML = '<i class="fa-solid fa-check mr-1"></i> Tercopy!';
            btn.classList.add('bg-emerald-600', 'hover:bg-emerald-700');
            btn.classList.remove('bg-cypress-800', 'hover:bg-cypress-900');
            
            // Kembali ke semula setelah 2 detik
            setTimeout(() => {
                btn.innerHTML = '<i class="fa-regular fa-copy mr-1"></i> Salin';
                btn.classList.remove('bg-emerald-600', 'hover:bg-emerald-700');
                btn.classList.add('bg-cypress-800', 'hover:bg-cypress-900');
            }, 2000);
        }
    });
}
</script>

<?php require_once __DIR__ . '/../layouts/public_footer.php'; ?>
