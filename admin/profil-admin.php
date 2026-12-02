<?php
// profil-admin.php - Pengaturan Profil Masjid & Struktur DKM (Scope 4.a & 7)
require_once __DIR__ . '/../config/database.php';
cek_role(['admin', 'content_admin']);

$profil = get_profil_masjid();
$user   = $_SESSION['user'];
$pesan  = '';
$tipe   = '';

if (isset($_GET['msg']) && $_GET['msg'] === 'deleted') {
    $pesan = 'Pengurus berhasil dihapus.';
    $tipe  = 'success';
}

// 1. UPDATE PROFIL MASJID
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['aksi']) && $_POST['aksi'] === 'update_profil') {
    $nama   = mb_substr(trim($_POST['nama_masjid'] ?? ''), 0, 150);
    $sebut  = mb_substr(trim($_POST['sebutan'] ?? ''), 0, 100);
    $slogan = mb_substr(trim($_POST['slogan'] ?? ''), 0, 255);
    $sejarah= trim($_POST['sejarah'] ?? '');
    $visi   = trim($_POST['visi'] ?? '');
    $misi   = trim($_POST['misi'] ?? '');
    $alamat = trim($_POST['alamat'] ?? '');
    $kota   = mb_substr(trim($_POST['kota'] ?? ''), 0, 100);
    $maps   = trim($_POST['google_maps_embed'] ?? '');
    $wa     = mb_substr(trim($_POST['whatsapp'] ?? ''), 0, 25);
    $email  = mb_substr(trim($_POST['email'] ?? ''), 0, 100);
    $ig     = mb_substr(trim($_POST['instagram'] ?? ''), 0, 100);
    $yt     = mb_substr(trim($_POST['youtube'] ?? ''), 0, 100);
    $fb     = mb_substr(trim($_POST['facebook'] ?? ''), 0, 100);
    $tt     = mb_substr(trim($_POST['tiktok'] ?? ''), 0, 255);
    $tw     = mb_substr(trim($_POST['twitter'] ?? ''), 0, 255);
    $tg     = mb_substr(trim($_POST['telegram'] ?? ''), 0, 255);
    $saldo  = (float)str_replace(['Rp', '.', ' ', ','], '', $_POST['saldo_awal_kas'] ?? '0');

    // Cek column mana saja yang ada di database (MySQL) & terapkan whitelist ketat
    $cols = $pdo->query("SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_NAME = 'profil_masjid' AND TABLE_SCHEMA = DATABASE()")->fetchAll();
    $colNames = array_column($cols, 'COLUMN_NAME');

    $allowedUpdates = [
        'nama_masjid'       => $nama,
        'sebutan'           => $sebut,
        'slogan'            => $slogan,
        'sejarah'           => $sejarah,
        'visi'              => $visi,
        'misi'              => $misi,
        'alamat'            => $alamat,
        'kota'              => $kota,
        'google_maps_embed' => $maps,
        'whatsapp'          => $wa,
        'email'             => $email,
        'instagram'         => $ig,
        'youtube'           => $yt,
        'facebook'          => $fb,
        'tiktok'            => $tt,
        'twitter'           => $tw,
        'telegram'          => $tg,
    ];
    // Hanya role admin yang diizinkan mengubah saldo_awal_kas
    if (($user['role'] ?? '') === 'admin') {
        $allowedUpdates['saldo_awal_kas'] = $saldo;
    }

    $setClause = [];
    $values    = [];
    foreach ($allowedUpdates as $col => $val) {
        if (in_array($col, $colNames, true)) {
            $setClause[] = "`{$col}` = ?";
            $values[]    = $val;
        }
    }

    if (!empty($setClause)) {
        $updateSql = "UPDATE profil_masjid SET " . implode(', ', $setClause) . " WHERE id = 1";
        $stmt = $pdo->prepare($updateSql);
        $stmt->execute($values);
    }

    $pesan = "Profil masjid berhasil diperbarui!";
    $tipe  = 'success';
    $profil = get_profil_masjid(); // Refresh data
}

// 2. TAMBAH PENGURUS DKM (pilih User manual)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['aksi']) && $_POST['aksi'] === 'tambah_pengurus') {
    $userId  = (int)($_POST['user_id'] ?? 0);
    $jabatan = mb_substr(trim($_POST['jabatan'] ?? ''), 0, 100);
    $bidang  = mb_substr(trim($_POST['bidang'] ?? ''), 0, 100);
    $noHp    = mb_substr(trim($_POST['no_hp'] ?? ''), 0, 25);
    $urutan  = (int)($_POST['urutan'] ?? 1);
    if ($userId > 0 && !empty($jabatan)) {
        $u = $pdo->prepare("SELECT nama_lengkap FROM users WHERE id = ? AND status = 'aktif'");
        $u->execute([$userId]);
        $rowU = $u->fetch();
        if ($rowU) {
            $namaPengurus = $rowU['nama_lengkap'];
            $hasCol = $pdo->query("SHOW COLUMNS FROM pengurus_masjid LIKE 'user_id'")->fetch();
            if ($hasCol) {
                $stmt = $pdo->prepare("INSERT INTO pengurus_masjid (nama, jabatan, bidang, no_hp, urutan, user_id) VALUES (?, ?, ?, ?, ?, ?)");
                $stmt->execute([$namaPengurus, $jabatan, $bidang, $noHp, $urutan, $userId]);
            } else {
                $stmt = $pdo->prepare("INSERT INTO pengurus_masjid (nama, jabatan, bidang, no_hp, urutan) VALUES (?, ?, ?, ?, ?)");
                $stmt->execute([$namaPengurus, $jabatan, $bidang, $noHp, $urutan]);
            }
            $pesan = "Pengurus DKM '{$namaPengurus}' berhasil ditambahkan!";
            $tipe  = 'success';
        } else {
            $pesan = "User tidak ditemukan / tidak aktif!";
            $tipe  = 'error';
        }
    } else {
        $pesan = "Pilih user dan isi jabatan!";
        $tipe  = 'error';
    }
}

// 3. HAPUS PENGURUS DKM
if (isset($_GET['hapus_pengurus'])) {
    $idHapus = (int)$_GET['hapus_pengurus'];
    $pdo->prepare("DELETE FROM pengurus_masjid WHERE id = ?")->execute([$idHapus]);
    header('Location: profil-admin?msg=deleted');
    exit;
}

$pag = paginate_data($pdo, "SELECT * FROM pengurus_masjid ORDER BY urutan ASC, id ASC", [], 10);
$pengurusList = $pag['items'];
$daftarUsers = $pdo->query("SELECT id, nama_lengkap, role FROM users WHERE status = 'aktif' AND role IN ('admin','bendahara','content_admin') ORDER BY nama_lengkap ASC")->fetchAll();

$pageTitle    = 'Pengaturan Profil Masjid & DKM · ' . $profil['nama_masjid'];
$activeMenu   = 'profil-admin';
$pageSubtitle = 'Konfigurasi Profil, Sejarah, Visi Misi & Pengurus';

require_once __DIR__ . '/../layouts/header.php';
require_once __DIR__ . '/../layouts/sidebar.php';
?>

<div class="space-y-8">
    <div>
        <h2 class="text-2xl sm:text-3xl font-bold text-warm-900 font-classic">
            Pengaturan Profil Masjid &amp; DKM
        </h2>
        <p class="text-xs sm:text-sm text-warm-800/70 mt-1">
            Sesuaikan identitas resmi masjid, sejarah, visi misi, kontak, serta susunan kepengurusan DKM.
        </p>
    </div>

    <?php if ($pesan): ?>
        <div class="p-4 rounded-2xl <?= $tipe === 'success' ? 'bg-emerald-50 text-emerald-800 border border-emerald-200' : 'bg-red-50 text-red-800 border border-red-200' ?> text-xs font-semibold flex items-center gap-2">
            <i class="fa-solid <?= $tipe === 'success' ? 'fa-circle-check text-emerald-600' : 'fa-circle-exclamation text-red-600' ?>"></i>
            <span><?= e($pesan) ?></span>
        </div>
    <?php endif; ?>

    <!-- Formulir Profil Masjid -->
    <form method="POST" action="" class="bg-white rounded-3xl p-6 sm:p-10 border border-antique-300/50 shadow-sm space-y-6 text-xs">
        <input type="hidden" name="aksi" value="update_profil">

        <h3 class="font-classic text-base font-bold text-warm-900 border-b border-antique-200 pb-3">
            Identitas &amp; Sambutan Masjid
        </h3>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div>
                <label class="block font-bold text-warm-800 mb-1">Nama Resmi Masjid <span class="text-red-500">*</span></label>
                <input type="text" name="nama_masjid" value="<?= e($profil['nama_masjid']) ?>" maxlength="150" required class="w-full px-3 py-2 rounded-xl bg-warm-50 border border-antique-300 font-semibold focus:outline-none">
            </div>
            <div>
                <label class="block font-bold text-warm-800 mb-1">Sebutan / Tagline Pendek</label>
                <input type="text" name="sebutan" maxlength="100" value="<?= e($profil['sebutan']) ?>" class="w-full px-3 py-2 rounded-xl bg-warm-50 border border-antique-300 focus:outline-none">
            </div>
        </div>

        <div>
            <label class="block font-bold text-warm-800 mb-1">Slogan Masjid</label>
            <input type="text" name="slogan" maxlength="255" value="<?= e($profil['slogan']) ?>" class="w-full px-3 py-2 rounded-xl bg-warm-50 border border-antique-300 focus:outline-none">
        </div>

        <div>
            <label class="block font-bold text-warm-800 mb-1">Sejarah Singkat Pendirian Masjid</label>
            <textarea name="sejarah" rows="4" maxlength="5000" class="w-full px-3 py-2 rounded-xl bg-warm-50 border border-antique-300 focus:outline-none"><?= e($profil['sejarah']) ?></textarea>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div>
                <label class="block font-bold text-warm-800 mb-1">Visi Masjid</label>
                <textarea name="visi" rows="3" maxlength="5000" class="w-full px-3 py-2 rounded-xl bg-warm-50 border border-antique-300 focus:outline-none"><?= e($profil['visi']) ?></textarea>
            </div>
            <div>
                <label class="block font-bold text-warm-800 mb-1">Misi Masjid</label>
                <textarea name="misi" rows="3" maxlength="5000" class="w-full px-3 py-2 rounded-xl bg-warm-50 border border-antique-300 focus:outline-none"><?= e($profil['misi']) ?></textarea>
            </div>
        </div>

        <h3 class="font-classic text-base font-bold text-warm-900 border-b border-antique-200 pb-3 pt-4">
            Kontak, Alamat &amp; Saldo Awal Pembukuan
        </h3>

        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
            <div class="sm:col-span-2">
                <label class="block font-bold text-warm-800 mb-1">Alamat Lengkap Masjid</label>
                <input type="text" name="alamat" maxlength="255" value="<?= e($profil['alamat']) ?>" class="w-full px-3 py-2 rounded-xl bg-warm-50 border border-antique-300 focus:outline-none">
            </div>
            <div>
                <label class="block font-bold text-warm-800 mb-1">Kota / Kabupaten</label>
                <input type="text" name="kota" maxlength="100" value="<?= e($profil['kota']) ?>" class="w-full px-3 py-2 rounded-xl bg-warm-50 border border-antique-300 focus:outline-none">
            </div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
            <div>
                <label class="block font-bold text-warm-800 mb-1">Nomor WhatsApp Layanan</label>
                <input type="text" name="whatsapp" maxlength="25" value="<?= e($profil['whatsapp']) ?>" class="w-full px-3 py-2 rounded-xl bg-warm-50 border border-antique-300 focus:outline-none">
            </div>
            <div>
                <label class="block font-bold text-warm-800 mb-1">Email Resmi</label>
                <input type="email" name="email" maxlength="100" value="<?= e($profil['email']) ?>" class="w-full px-3 py-2 rounded-xl bg-warm-50 border border-antique-300 focus:outline-none">
            </div>
            <div>
                <label class="block font-bold text-warm-800 mb-1">Saldo Awal Kas Master (Rp)</label>
                <input type="text" name="saldo_awal_kas" maxlength="18" value="<?= number_format((float)$profil['saldo_awal_kas'], 0, ',', '.') ?>" max="1000000000" class="w-full px-3 py-2 rounded-xl bg-warm-50 border border-antique-300 font-bold focus:outline-none" oninput="this.value=this.value.replace(/\D/g,'').replace(/\B(?=(\d{3})+(?!\d))/g,'.')">
            </div>
        </div>

        <div>
            <label class="block font-bold text-warm-800 mb-1">URL Google Maps Embed</label>
            <input type="text" name="google_maps_embed" maxlength="2000" value="<?= e($profil['google_maps_embed']) ?>" class="w-full px-3 py-2 rounded-xl bg-warm-50 border border-antique-300 font-mono text-[11px] focus:outline-none">
        </div>

        <h3 class="font-classic text-base font-bold text-warm-900 border-b border-antique-200 pb-3 pt-4">
            Media Sosial
        </h3>

        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
            <div>
                <label class="block font-bold text-warm-800 mb-1">Instagram <i class="fa-brands fa-instagram text-pink-500"></i></label>
                <input type="text" name="instagram" maxlength="100" value="<?= e($profil['instagram'] ?? '') ?>" placeholder="username" class="w-full px-3 py-2 rounded-xl bg-warm-50 border border-antique-300 focus:outline-none">
            </div>
            <div>
                <label class="block font-bold text-warm-800 mb-1">YouTube <i class="fa-brands fa-youtube text-red-600"></i></label>
                <input type="text" name="youtube" maxlength="100" value="<?= e($profil['youtube'] ?? '') ?>" placeholder="@channelname" class="w-full px-3 py-2 rounded-xl bg-warm-50 border border-antique-300 focus:outline-none">
            </div>
            <div>
                <label class="block font-bold text-warm-800 mb-1">Facebook <i class="fa-brands fa-facebook text-blue-600"></i></label>
                <input type="text" name="facebook" maxlength="100" value="<?= e($profil['facebook'] ?? '') ?>" placeholder="username" class="w-full px-3 py-2 rounded-xl bg-warm-50 border border-antique-300 focus:outline-none">
            </div>
            <div>
                <label class="block font-bold text-warm-800 mb-1">TikTok <i class="fa-brands fa-tiktok text-black"></i></label>
                <input type="text" name="tiktok" maxlength="255" value="<?= e($profil['tiktok'] ?? '') ?>" placeholder="@username" class="w-full px-3 py-2 rounded-xl bg-warm-50 border border-antique-300 focus:outline-none">
            </div>
            <div>
                <label class="block font-bold text-warm-800 mb-1">Twitter/X <i class="fa-brands fa-x-twitter text-black"></i></label>
                <input type="text" name="twitter" maxlength="255" value="<?= e($profil['twitter'] ?? '') ?>" placeholder="username" class="w-full px-3 py-2 rounded-xl bg-warm-50 border border-antique-300 focus:outline-none">
            </div>
            <div>
                <label class="block font-bold text-warm-800 mb-1">Telegram <i class="fa-brands fa-telegram text-blue-500"></i></label>
                <input type="text" name="telegram" maxlength="255" value="<?= e($profil['telegram'] ?? '') ?>" placeholder="username" class="w-full px-3 py-2 rounded-xl bg-warm-50 border border-antique-300 focus:outline-none">
            </div>
        </div>

        <div class="pt-4 border-t border-antique-200 flex justify-end">
            <button type="submit" class="px-6 py-2.5 rounded-xl bg-cypress-700 hover:bg-cypress-800 text-white font-bold text-xs shadow-xs transition">
                Simpan Perubahan Profil
            </button>
        </div>
    </form>

    <!-- Manajemen Susunan Pengurus DKM -->
    <div class="bg-white rounded-3xl p-6 sm:p-10 border border-antique-300/50 shadow-sm space-y-6">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 border-b border-antique-200 pb-4">
            <div>
                <h3 class="font-classic text-base font-bold text-warm-900">
                    Susunan Pengurus DKM Masjid
                </h3>
                <p class="text-xs text-warm-800/60 mt-0.5">Daftar asatidz dan pengurus DKM yang ditampilkan pada halaman profil.</p>
            </div>
            <span class="text-xs text-warm-800/60 font-semibold"><?= number_format($pag['total']) ?> Pengurus</span>

            <!-- Form Tambah Pengurus: Pilih User -->
            <form method="POST" action="" class="flex flex-wrap items-center gap-2 text-xs">
                <input type="hidden" name="aksi" value="tambah_pengurus">
                <select name="user_id" required class="px-3 py-1.5 rounded-xl bg-warm-50 border border-antique-300">
                    <option value="">-- Pilih User --</option>
                    <?php foreach ($daftarUsers as $du): ?>
                        <option value="<?= $du['id'] ?>"><?= e($du['nama_lengkap']) ?> (<?= e($du['role']) ?>)</option>
                    <?php endforeach; ?>
                </select>
                <input type="text" name="jabatan" maxlength="100" required placeholder="Jabatan (Ketua DKM)..." class="px-3 py-1.5 rounded-xl bg-warm-50 border border-antique-300">
                <input type="text" name="bidang" maxlength="100" placeholder="Bidang..." class="px-3 py-1.5 rounded-xl bg-warm-50 border border-antique-300">
                <input type="number" name="urutan" value="1" min="1" class="w-16 px-2 py-1.5 rounded-xl bg-warm-50 border border-antique-300 font-bold">
                <button type="submit" class="px-3 py-1.5 rounded-xl bg-cypress-700 hover:bg-cypress-800 text-white font-bold">
                    + Tambah
                </button>
            </form>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
            <?php foreach ($pengurusList as $peng): ?>
                <div class="p-4 rounded-2xl border border-antique-200 bg-warm-50/50 flex items-center justify-between text-xs">
                    <div>
                        <span class="text-[10px] font-bold text-antique-700 uppercase bg-antique-100 px-2 py-0.5 rounded">
                            #<?= $peng['urutan'] ?> <?= e($peng['jabatan']) ?>
                        </span>
                        <h4 class="font-bold text-warm-900 text-sm mt-1"><?= e($peng['nama']) ?></h4>
                        <span class="text-[11px] text-warm-800/60"><?= e($peng['bidang'] ?: 'Pengurus') ?></span>
                    </div>
                    <a href="profil-admin?hapus_pengurus=<?= $peng['id'] ?>" data-hapus data-judul="Hapus Pengurus" data-pesan="Pengurus '<?= e($peng['nama']) ?>' akan dihapus dari struktur kepengurusan. Lanjutkan?" class="p-1.5 rounded-lg text-red-600 hover:bg-red-50">
                        <i class="fa-solid fa-trash-can"></i>
                    </a>
                </div>
            <?php endforeach; ?>
        </div>
        <?php render_pagination($pag['totalHalaman'], $pag['halaman'], $pag['total'], $pag['dari'], $pag['sampai']); ?>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    document.querySelectorAll('input[maxlength], textarea[maxlength]').forEach(function(input) {
        var counter = document.createElement('span');
        counter.className = 'text-[11px] text-stone-500 ml-1';
        var maxLen = input.getAttribute('maxlength');
        counter.innerHTML = '<span>' + input.value.length + '</span>/' + maxLen;
        input.parentNode.appendChild(counter);
        input.addEventListener('input', function() {
            counter.querySelector('span').textContent = this.value.length;
        });
    });
});
</script>

<?php require_once __DIR__ . '/../layouts/footer.php'; ?>
