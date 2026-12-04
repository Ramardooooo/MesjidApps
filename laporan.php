
<?php
// laporan.php - Pusat Laporan Keuangan Masjid
require_once __DIR__ . '/../config/database.php';
cek_role(['admin', 'bendahara']);

$profil = get_profil_masjid();
$user   = $_SESSION['user'];

// Mode Tampilan Laporan
$tipeLaporan = $_GET['tipe'] ?? 'bulanan';

// Filter Parameter
$bulan = (int)($_GET['bulan'] ?? date('n'));
if ($bulan < 1 || $bulan > 12) $bulan = date('n');

$tahun = (int)($_GET['tahun'] ?? date('Y'));
$minggu = (int)($_GET['minggu'] ?? 1);
$tglDari = $_GET['tgl_dari'] ?? date('Y-m-01');
$tglSampai = $_GET['tgl_sampai'] ?? date('Y-m-t');

$namaBulan = [
    '', 'Januari', 'Februari', 'Maret', 'April',
    'Mei', 'Juni', 'Juli', 'Agustus',
    'September', 'Oktober', 'November', 'Desember'
];

// Penentuan periode laporan
switch ($tipeLaporan) {
    case 'mingguan':
        $startOfMonth = strtotime(sprintf('%04d-%02d-01', $tahun, $bulan));
        $daysInMonth = date('t', $startOfMonth);

        $startDay = ($minggu - 1) * 7 + 1;
        $endDay = min($minggu * 7, $daysInMonth);

        $tglMulai = sprintf('%04d-%02d-%02d', $tahun, $bulan, $startDay);
        $tglSelesai = sprintf('%04d-%02d-%02d', $tahun, $bulan, $endDay);

        $judulPeriode = "Pekan ke-{$minggu} ({$startDay} - {$endDay} {$namaBulan[$bulan]} {$tahun})";
        break;

    case 'aktivitas_dana':
        $tglMulai = sprintf('%04d-%02d-01', $tahun, $bulan);
        $tglSelesai = date('Y-m-t', strtotime($tglMulai));
        $judulPeriode = "Laporan Aktivitas Dana Periode {$namaBulan[$bulan]} {$tahun}";
        break;

    case 'custom':
        $tglMulai = $tglDari;
        $tglSelesai = $tglSampai;
        $judulPeriode = "Periode " . tanggal_indo($tglMulai) . " s/d " . tanggal_indo($tglSelesai);
        break;

    case 'bulanan':
    default:
        $tipeLaporan = 'bulanan';
        $tglMulai = sprintf('%04d-%02d-01', $tahun, $bulan);
        $tglSelesai = date('Y-m-t', strtotime($tglMulai));
        $judulPeriode = "Bulan {$namaBulan[$bulan]} {$tahun}";
        break;
}

// Saldo awal periode
$stmtInPrev = $pdo->prepare("
    SELECT COALESCE(SUM(nominal),0)
    FROM transaksi_keuangan
    WHERE jenis = 'pemasukan'
    AND tanggal_transaksi < ?
");
$stmtInPrev->execute([$tglMulai]);
$inPrev = (float)$stmtInPrev->fetchColumn();

$stmtOutPrev = $pdo->prepare("
    SELECT COALESCE(SUM(nominal),0)
    FROM transaksi_keuangan
    WHERE jenis = 'pengeluaran'
    AND tanggal_transaksi < ?
");
$stmtOutPrev->execute([$tglMulai]);
$outPrev = (float)$stmtOutPrev->fetchColumn();

$saldoAwalPeriode = (float)$profil['saldo_awal_kas'] + $inPrev - $outPrev;

// Query transaksi
$sqlTrx = "
    SELECT
        t.*,
        k.nama_kategori,
        u.nama_lengkap AS pencatat,
        SUM(
            CASE
                WHEN t.jenis = 'pemasukan' THEN t.nominal
                ELSE -t.nominal
            END
        ) OVER (
            ORDER BY t.tanggal_transaksi ASC, t.id ASC
        ) AS saldo_dasar
    FROM transaksi_keuangan t
    JOIN kategori_transaksi k ON t.kategori_id = k.id
    LEFT JOIN users u ON t.user_id = u.id
    WHERE t.tanggal_transaksi BETWEEN ? AND ?
    ORDER BY t.tanggal_transaksi ASC, t.id ASC
";

$paramsTrx = [$tglMulai, $tglSelesai];

// Total pemasukan dan pengeluaran
$stmtTot = $pdo->prepare("
    SELECT
        COALESCE(SUM(
            CASE WHEN jenis = 'pemasukan' THEN nominal ELSE 0 END
        ), 0) AS masuk,
        COALESCE(SUM(
            CASE WHEN jenis = 'pengeluaran' THEN nominal ELSE 0 END
        ), 0) AS keluar
    FROM transaksi_keuangan
    WHERE tanggal_transaksi BETWEEN ? AND ?
");

$stmtTot->execute($paramsTrx);
$rowTot = $stmtTot->fetch();

$totalPemasukanPeriode = (float)$rowTot['masuk'];
$totalPengeluaranPeriode = (float)$rowTot['keluar'];

$saldoAkhirPeriode = $saldoAwalPeriode
    + $totalPemasukanPeriode
    - $totalPengeluaranPeriode;

$surplusDefisit = $totalPemasukanPeriode - $totalPengeluaranPeriode;

// Rekap pemasukan
$stmtRekapIn = $pdo->prepare("
    SELECT k.nama_kategori, SUM(t.nominal) AS total
    FROM transaksi_keuangan t
    JOIN kategori_transaksi k ON t.kategori_id = k.id
    WHERE t.jenis = 'pemasukan'
    AND t.tanggal_transaksi BETWEEN ? AND ?
    GROUP BY k.id
    ORDER BY total DESC
");
$stmtRekapIn->execute([$tglMulai, $tglSelesai]);
$rekapPemasukan = $stmtRekapIn->fetchAll();

// Rekap pengeluaran
$stmtRekapOut = $pdo->prepare("
    SELECT k.nama_kategori, SUM(t.nominal) AS total
    FROM transaksi_keuangan t
    JOIN kategori_transaksi k ON t.kategori_id = k.id
    WHERE t.jenis = 'pengeluaran'
    AND t.tanggal_transaksi BETWEEN ? AND ?
    GROUP BY k.id
    ORDER BY total DESC
");
$stmtRekapOut->execute([$tglMulai, $tglSelesai]);
$rekapPengeluaran = $stmtRekapOut->fetchAll();

// ============================================================
// EKSPOR EXCEL
// ============================================================

if (isset($_GET['export']) && $_GET['export'] === 'excel') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename=Laporan_Keuangan_' . str_replace(' ', '_', $judulPeriode) . '.csv');

    $out = fopen('php://output', 'w');
    fprintf($out, chr(0xEF) . chr(0xBB) . chr(0xBF));

    fputcsv($out, [strtoupper($profil['nama_masjid'])]);
    fputcsv($out, ['LAPORAN KEUANGAN KAS: ' . strtoupper($judulPeriode)]);
    fputcsv($out, ['Tanggal Cetak: ' . date('d-m-Y H:i')]);
    fputcsv($out, []);
    fputcsv($out, ['RINGKASAN POSISI KAS']);
    fputcsv($out, ['Saldo Awal Periode', $saldoAwalPeriode]);
    fputcsv($out, ['Total Penerimaan', $totalPemasukanPeriode]);
    fputcsv($out, ['Total Pengeluaran', $totalPengeluaranPeriode]);
    fputcsv($out, ['Surplus / Defisit', $surplusDefisit]);
    fputcsv($out, ['Saldo Akhir Kas', $saldoAkhirPeriode]);
    fputcsv($out, []);

    fputcsv($out, [
        'No', 'Tanggal', 'No. Transaksi',
        'Kategori', 'Keterangan', 'Akun Kas',
        'Penerimaan / Debit',
        'Pengeluaran / Kredit',
        'Saldo Berjalan'
    ]);

    $no = 1;
    $saldoJalan = $saldoAwalPeriode;

    $stmtExport = $pdo->prepare($sqlTrx);
    $stmtExport->execute($paramsTrx);

    foreach ($stmtExport->fetchAll() as $t) {
        $debit = ($t['jenis'] === 'pemasukan') ? (float)$t['nominal'] : 0;
        $kredit = ($t['jenis'] === 'pengeluaran') ? (float)$t['nominal'] : 0;

        $saldoJalan += $debit - $kredit;

        fputcsv($out, [
            $no++,
            $t['tanggal_transaksi'],
            $t['no_transaksi'],
            $t['nama_kategori'],
            $t['keterangan'],
            $t['akun_kas'],
            $debit,
            $kredit,
            $saldoJalan
        ]);
    }

    fclose($out);
    exit;
}

// ============================================================
// CETAK PDF LAPORAN KEUANGAN
// ============================================================

$isPrint = isset($_GET['print']) && $_GET['print'] === '1';

if ($isPrint):

    $stmtPrint = $pdo->prepare($sqlTrx);
    $stmtPrint->execute($paramsTrx);
    $semuaTransaksi = $stmtPrint->fetchAll(PDO::FETCH_ASSOC);

    $dataPendapatan = [];
    $dataPengeluaran = [];

    foreach ($semuaTransaksi as $transaksi) {
        if ($transaksi['jenis'] === 'pemasukan') {
            $dataPendapatan[] = $transaksi;
        } elseif ($transaksi['jenis'] === 'pengeluaran') {
            $dataPengeluaran[] = $transaksi;
        }
    }

    $formatRp = function ($nominal) {
        return 'Rp ' . number_format((float)$nominal, 0, ',', '.');
    };

    $namaMasjid = $profil['nama_masjid'] ?? 'Nama Masjid';
    $alamatMasjid = $profil['alamat'] ?? '-';
    $kotaMasjid = $profil['kota'] ?? '-';
    $whatsappMasjid = $profil['whatsapp'] ?? '-';

    $nomorLaporan = 'LAP-' . date('Ymd') . '-' . $bulan . $tahun;

    $saldoTersedia = $saldoAwalPeriode + $totalPemasukanPeriode;

    $saldoAkhir = $saldoAwalPeriode
        + $totalPemasukanPeriode
        - $totalPengeluaranPeriode;

    $tanggalCetak = tanggal_indo(date('Y-m-d'));
    $judulCetak = $judulPeriode;
?>

<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Laporan Keuangan <?= e($namaMasjid) ?></title>

<style>
* {
    box-sizing: border-box;
}

body {
    margin: 0;
    padding: 30px;
    background: #e5e5e5;
    color: #111;
    font-family: "Times New Roman", serif;
    font-size: 11px;
}

.document {
    width: 210mm;
    min-height: 297mm;
    margin: auto;
    padding: 15mm 16mm;
    background: #fff;
}

.toolbar {
    width: 210mm;
    margin: 0 auto 20px;
    display: flex;
    justify-content: space-between;
    align-items: center;
}

.toolbar a,
.toolbar button {
    border: none;
    padding: 11px 17px;
    border-radius: 5px;
    text-decoration: none;
    font-size: 12px;
    font-weight: bold;
    cursor: pointer;
}

.btn-back {
    background: white;
    color: #333;
}

.btn-print {
    background: #174c38;
    color: white;
}

.kop {
    display: flex;
    align-items: center;
    gap: 15px;
    padding-bottom: 10px;
    border-bottom: 3px double #111;
}

.kop-logo {
    width: 65px;
    height: 65px;
    border: 1px solid #ddd;
    display: flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
    font-size: 8px;
    color: #888;
    text-align: center;
}

.kop-identitas {
    flex: 1;
    text-align: center;
    padding-right: 65px;
}

.kop-identitas h1 {
    font-size: 19px;
    font-weight: bold;
    margin: 0 0 3px;
    text-transform: uppercase;
    line-height: 1.2;
}

.kop-identitas h2 {
    font-size: 12px;
    margin: 0 0 4px;
    text-transform: uppercase;
}

.kop-identitas p {
    font-size: 10px;
    margin: 2px 0;
}

.nomor-dokumen {
    text-align: right;
    font-size: 9px;
    margin-top: 5px;
}

.judul {
    text-align: center;
    margin: 20px 0 16px;
}

.judul h2 {
    font-size: 15px;
    text-decoration: underline;
    margin: 0 0 5px;
}

.judul p {
    margin: 0;
    font-size: 11px;
    font-weight: bold;
}

.bagian {
    margin-bottom: 22px;
    page-break-inside: auto;
}

.bagian h3 {
    font-size: 12px;
    margin: 0 0 7px;
    font-weight: bold;
}

table {
    width: 100%;
    border-collapse: collapse;
    table-layout: fixed;
    font-size: 10px;
}

thead {
    display: table-header-group;
}

tfoot {
    display: table-row-group;
}

th, td {
    border: 1px solid #111;
    padding: 6px 7px;
    vertical-align: middle;
}

th {
    background: #f4bd91 !important;
    color: #111 !important;
    text-align: center;
    font-weight: bold;
    -webkit-print-color-adjust: exact;
    print-color-adjust: exact;
}

td {
    line-height: 1.35;
}

tbody tr {
    page-break-inside: avoid;
}

.nomor {
    width: 5%;
    text-align: center;
}

.tanggal {
    width: 15%;
    text-align: center;
}

.uraian {
    width: 47%;
}

.akun {
    width: 13%;
    text-align: center;
}

.nominal {
    width: 20%;
    text-align: right;
    white-space: nowrap;
}

.total-row td {
    background: #f4bd91 !important;
    font-weight: bold;
    text-align: center;
    -webkit-print-color-adjust: exact;
    print-color-adjust: exact;
}

.total-row td:last-child {
    text-align: right;
}

.empty-row {
    text-align: center;
    padding: 12px;
    color: #666;
    font-style: italic;
}

.sisa-kas {
    margin-top: 8px;
}

.sisa-kas table th {
    background: #f4bd91 !important;
}

.sisa-kas .saldo-akhir td {
    background: #f4bd91 !important;
    font-weight: bold;
    -webkit-print-color-adjust: exact;
    print-color-adjust: exact;
}

.terbilang {
    background: #fce8d9 !important;
    text-align: center;
    font-weight: bold;
    font-style: italic;
    padding: 9px;
    -webkit-print-color-adjust: exact;
    print-color-adjust: exact;
}

.pengesahan {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 30px;
    text-align: center;
    margin-top: 35px;
    page-break-inside: avoid;
    break-inside: avoid;
}

.ttd {
    font-size: 11px;
}

.ttd strong {
    display: block;
    margin-top: 5px;
}

.ruang-ttd {
    height: 65px;
}

.nama-ttd {
    display: inline-block;
    min-width: 170px;
    border-bottom: 1px solid #111;
    padding-bottom: 3px;
    font-weight: bold;
}

.footer {
    border-top: 1px solid #aaa;
    padding-top: 6px;
    margin-top: 25px;
    display: flex;
    justify-content: space-between;
    font-size: 8px;
    color: #666;
}

@media screen and (max-width: 768px) {
    body {
        padding: 8px;
    }

    .toolbar {
        width: 100%;
    }

    .document {
        width: 100%;
        padding: 18px;
        min-height: auto;
    }

    .kop-identitas {
        padding-right: 0;
    }

    .kop-identitas h1 {
        font-size: 14px;
    }

    table {
        font-size: 9px;
    }
}

@page {
    size: A4 portrait;
    margin: 12mm;
}

@media print {
    body {
        padding: 0;
        margin: 0;
        background: #fff;
        font-size: 10px;
    }

    .toolbar {
        display: none !important;
    }

    .document {
        width: 100%;
        min-height: auto;
        margin: 0;
        padding: 0;
        box-shadow: none;
    }

    th,
    .total-row td,
    .terbilang,
    .saldo-akhir td {
        -webkit-print-color-adjust: exact !important;
        print-color-adjust: exact !important;
    }
}
</style>
</head>

<body>

<div class="toolbar">
    <a href="laporan?<?= e(http_build_query($_GET)) ?>" class="btn-back">
        &larr; Kembali
    </a>

    <button class="btn-print" onclick="window.print()">
        Cetak / Simpan PDF
    </button>
</div>

<main class="document">

    <header class="kop">
        <div class="kop-logo">
            LOGO<br>MASJID
        </div>

        <div class="kop-identitas">
            <h1><?= e($namaMasjid) ?></h1>
            <h2>DEWAN KEMAKMURAN MASJID (DKM)</h2>
            <p><?= e($alamatMasjid) ?>, <?= e($kotaMasjid) ?></p>
            <p>Kontak: <?= e($whatsappMasjid) ?></p>
        </div>
    </header>

    <div class="nomor-dokumen">
        Nomor: <?= e($nomorLaporan) ?>
    </div>

    <div class="judul">
        <h2>LAPORAN KEUANGAN <?= strtoupper(e($namaMasjid)) ?></h2>
        <p><?= e($judulCetak) ?></p>
    </div>

    <!-- 1. PENDAPATAN -->
    <section class="bagian">
        <h3>1. Pendapatan</h3>

        <table>
            <thead>
                <tr>
                    <th class="nomor">No</th>
                    <th class="tanggal">Tanggal</th>
                    <th class="uraian">Uraian</th>
                    <th class="akun">Akun Kas</th>
                    <th class="nominal">Nominal</th>
                </tr>
            </thead>

            <tbody>
                <tr>
                    <td class="nomor">-</td>
                    <td class="tanggal">-</td>
                    <td class="uraian">Saldo Kas Periode Sebelumnya</td>
                    <td class="akun">Saldo Awal</td>
                    <td class="nominal"><?= $formatRp($saldoAwalPeriode) ?></td>
                </tr>

                <?php if (empty($dataPendapatan)): ?>
                    <tr>
                        <td colspan="5" class="empty-row">
                            Belum ada transaksi pemasukan.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($dataPendapatan as $i => $tr): ?>
                        <tr>
                            <td class="nomor"><?= $i + 1 ?></td>
                            <td class="tanggal">
                                <?= tanggal_indo($tr['tanggal_transaksi']) ?>
                            </td>
                            <td class="uraian">
                                <strong><?= e($tr['nama_kategori']) ?></strong>
                                <br>
                                <?= e($tr['keterangan']) ?>
                                <br>
                                <small><?= e($tr['no_transaksi']) ?></small>
                            </td>
                            <td class="akun">
                                <?= e($tr['akun_kas'] ?? '-') ?>
                            </td>
                            <td class="nominal">
                                <?= $formatRp($tr['nominal']) ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>

                <tr class="total-row">
                    <td colspan="4">JUMLAH TOTAL PENDAPATAN</td>
                    <td><?= $formatRp($totalPemasukanPeriode) ?></td>
                </tr>

                <tr class="total-row">
                    <td colspan="4">TOTAL SALDO TERSEDIA</td>
                    <td><?= $formatRp($saldoTersedia) ?></td>
                </tr>
            </tbody>
        </table>
    </section>

    <!-- 2. PENGELUARAN -->
    <section class="bagian">
        <h3>2. Pengeluaran</h3>

        <table>
            <thead>
                <tr>
                    <th class="nomor">No</th>
                    <th class="tanggal">Tanggal</th>
                    <th class="uraian">Uraian</th>
                    <th class="akun">Akun Kas</th>
                    <th class="nominal">Nominal</th>
                </tr>
            </thead>

            <tbody>
                <?php if (empty($dataPengeluaran)): ?>
                    <tr>
                        <td colspan="5" class="empty-row">
                            Belum ada transaksi pengeluaran.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($dataPengeluaran as $i => $tr): ?>
                        <tr>
                            <td class="nomor"><?= $i + 1 ?></td>
                            <td class="tanggal">
                                <?= tanggal_indo($tr['tanggal_transaksi']) ?>
                            </td>
                            <td class="uraian">
                                <strong><?= e($tr['nama_kategori']) ?></strong>
                                <br>
                                <?= e($tr['keterangan']) ?>
                                <br>
                                <small><?= e($tr['no_transaksi']) ?></small>
                            </td>
                            <td class="akun">
                                <?= e($tr['akun_kas'] ?? '-') ?>
                            </td>
                            <td class="nominal">
                                <?= $formatRp($tr['nominal']) ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>

                <tr class="total-row">
                    <td colspan="4">JUMLAH TOTAL PENGELUARAN</td>
                    <td><?= $formatRp($totalPengeluaranPeriode) ?></td>
                </tr>
            </tbody>
        </table>
    </section>

    <!-- 3. SISA KAS -->
    <section class="bagian sisa-kas">
        <h3>3. Sisa Kas Periode</h3>

        <table>
            <thead>
                <tr>
                    <th class="nomor">No</th>
                    <th class="uraian">Uraian</th>
                    <th class="nominal">Debit</th>
                    <th class="nominal">Kredit</th>
                    <th class="nominal">Total</th>
                </tr>
            </thead>

            <tbody>
                <tr>
                    <td class="nomor">1</td>
                    <td>Saldo Kas Periode Sebelumnya</td>
                    <td class="nominal">-</td>
                    <td class="nominal">-</td>
                    <td class="nominal"><?= $formatRp($saldoAwalPeriode) ?></td>
                </tr>

                <tr>
                    <td class="nomor">2</td>
                    <td>Pendapatan / Penerimaan</td>
                    <td class="nominal">
                        <?= $formatRp($totalPemasukanPeriode) ?>
                    </td>
                    <td class="nominal">-</td>
                    <td class="nominal"><?= $formatRp($saldoTersedia) ?></td>
                </tr>

                <tr>
                    <td class="nomor">3</td>
                    <td>Pengeluaran / Penyaluran</td>
                    <td class="nominal">-</td>
                    <td class="nominal">
                        <?= $formatRp($totalPengeluaranPeriode) ?>
                    </td>
                    <td class="nominal"><?= $formatRp($saldoAkhir) ?></td>
                </tr>

                <tr class="saldo-akhir">
                    <td colspan="4" style="text-align:center">
                        SALDO AKHIR KAS
                    </td>
                    <td class="nominal"><?= $formatRp($saldoAkhir) ?></td>
                </tr>
            </tbody>
        </table>
    </section>

    <!-- PENGESAHAN -->
    <section class="pengesahan">
        <div class="ttd">
            <p>Mengetahui,</p>
            <strong>Ketua Dewan Kemakmuran Masjid</strong>
            <div class="ruang-ttd"></div>
            <span class="nama-ttd">( .................................... )</span>
        </div>

        <div class="ttd">
            <p><?= e($kotaMasjid) ?>, <?= e($tanggalCetak) ?></p>
            <strong>Bendahara Masjid</strong>
            <div class="ruang-ttd"></div>
            <span class="nama-ttd">( .................................... )</span>
        </div>
    </section>

    <footer class="footer">
        <span><?= e($namaMasjid) ?> - Laporan Keuangan</span>
        <span>Dicetak: <?= date('d/m/Y H:i') ?></span>
    </footer>

</main>

</body>
</html>

<?php
exit;
endif;
?>

<?php
// ============================================================
// DASHBOARD LAPORAN KEUANGAN
// ============================================================

$pageTitle = 'Laporan Keuangan Masjid · ' . $profil['nama_masjid'];
$activeMenu = 'laporan';
$pageSubtitle = 'Laporan Mingguan, Bulanan & Aktivitas Dana Kas';

require_once __DIR__ . '/../layouts/header.php';
require_once __DIR__ . '/../layouts/sidebar.php';
?>

<!-- HEADER DASHBOARD -->
<div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
    <div>
        <h2 class="text-2xl sm:text-3xl font-bold text-warm-900 font-classic">
            Pusat Laporan Keuangan Masjid
        </h2>
        <p class="text-xs sm:text-sm text-warm-800/70 mt-1">
            Menghasilkan laporan mingguan, bulanan, dan perbandingan aktivitas dana (surplus/defisit).
        </p>
    </div>

    <div class="flex items-center gap-2">
        <a href="laporan?<?= http_build_query(array_merge($_GET, ['export' => 'excel'])) ?>"
           class="px-3.5 py-2 rounded-xl bg-emerald-800 hover:bg-emerald-900 text-white font-semibold text-xs transition flex items-center gap-1.5 shadow-xs">
            <i class="fa-solid fa-file-excel"></i>
            <span>Export Excel</span>
        </a>

        <a href="laporan?<?= http_build_query(array_merge($_GET, ['print' => '1'])) ?>"
           class="px-4 py-2 rounded-xl bg-cypress-700 hover:bg-cypress-800 text-white font-bold text-xs transition flex items-center gap-1.5 shadow-xs">
            <i class="fa-solid fa-print"></i>
            <span>Cetak Laporan PDF</span>
        </a>
    </div>
</div>

<!-- TABS MODE LAPORAN -->
<div class="bg-white p-3 rounded-2xl border border-antique-300/40 shadow-xs flex items-center gap-2 overflow-x-auto text-xs font-semibold">
    <a href="laporan?tipe=bulanan&bulan=<?= $bulan ?>&tahun=<?= $tahun ?>"
       class="px-4 py-2 rounded-xl transition whitespace-nowrap <?= $tipeLaporan === 'bulanan' ? 'bg-cypress-800 text-white shadow-xs' : 'text-warm-800 hover:bg-warm-50' ?>">
        <i class="fa-solid fa-calendar-days mr-1.5"></i> Laporan Bulanan
    </a>

    <a href="laporan?tipe=mingguan&bulan=<?= $bulan ?>&tahun=<?= $tahun ?>&minggu=<?= $minggu ?>"
       class="px-4 py-2 rounded-xl transition whitespace-nowrap <?= $tipeLaporan === 'mingguan' ? 'bg-cypress-800 text-white shadow-xs' : 'text-warm-800 hover:bg-warm-50' ?>">
        <i class="fa-solid fa-calendar-week mr-1.5"></i> Laporan Mingguan
    </a>

    <a href="laporan?tipe=aktivitas_dana&bulan=<?= $bulan ?>&tahun=<?= $tahun ?>"
       class="px-4 py-2 rounded-xl transition whitespace-nowrap <?= $tipeLaporan === 'aktivitas_dana' ? 'bg-cypress-800 text-white shadow-xs' : 'text-warm-800 hover:bg-warm-50' ?>">
        <i class="fa-solid fa-scale-balanced mr-1.5"></i> Penerimaan &amp; Pengeluaran
    </a>

    <a href="laporan?tipe=custom"
       class="px-4 py-2 rounded-xl transition whitespace-nowrap <?= $tipeLaporan === 'custom' ? 'bg-cypress-800 text-white shadow-xs' : 'text-warm-800 hover:bg-warm-50' ?>">
        <i class="fa-solid fa-sliders mr-1.5"></i> Filter Kustom
    </a>
</div>

<!-- FORM FILTER -->
<div class="bg-white p-5 rounded-3xl border border-antique-300/50 shadow-sm">
    <form method="GET" action="" class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 lg:grid-cols-4 gap-3 text-xs">
        <input type="hidden" name="tipe" value="<?= e($tipeLaporan) ?>">

        <?php if ($tipeLaporan === 'mingguan'): ?>
            <div>
                <label class="block font-bold text-warm-800 mb-1">Pilih Minggu / Pekan</label>
                <select name="minggu" class="px-3 py-2 rounded-xl bg-warm-50 border border-antique-300 font-semibold focus:outline-none">
                    <?php for ($w = 1; $w <= 5; $w++): ?>
                        <option value="<?= $w ?>" <?= ($minggu == $w) ? 'selected' : '' ?>>
                            Pekan Ke-<?= $w ?>
                        </option>
                    <?php endfor; ?>
                </select>
            </div>
        <?php endif; ?>

        <?php if (in_array($tipeLaporan, ['bulanan', 'mingguan', 'aktivitas_dana'])): ?>
            <div>
                <label class="block font-bold text-warm-800 mb-1">Bulan</label>
                <select name="bulan" class="px-3 py-2 rounded-xl bg-warm-50 border border-antique-300 font-semibold focus:outline-none">
                    <option value="<?= date('n') ?>">-- Pilih Bulan --</option>
                    <?php
                    $bulanList = [
                        '', 'Januari', 'Februari', 'Maret', 'April',
                        'Mei', 'Juni', 'Juli', 'Agustus',
                        'September', 'Oktober', 'November', 'Desember'
                    ];
                    for ($m = 1; $m <= 12; $m++):
                    ?>
                        <option value="<?= $m ?>" <?= ($bulan == $m) ? 'selected' : '' ?>>
                            <?= $bulanList[$m] ?>
                        </option>
                    <?php endfor; ?>
                </select>
            </div>

            <div>
                <label class="block font-bold text-warm-800 mb-1">Tahun</label>
                <select name="tahun" class="px-3 py-2 rounded-xl bg-warm-50 border border-antique-300 font-semibold focus:outline-none">
                    <?php for ($y = date('Y'); $y >= date('Y') - 3; $y--): ?>
                        <option value="<?= $y ?>" <?= ($tahun == $y) ? 'selected' : '' ?>>
                            <?= $y ?>
                        </option>
                    <?php endfor; ?>
                </select>
            </div>
        <?php else: ?>
            <div>
                <label class="block font-bold text-warm-800 mb-1">Dari Tanggal</label>
                <input type="date" name="tgl_dari" value="<?= e($tglDari) ?>"
                       class="px-3 py-2 rounded-xl bg-warm-50 border border-antique-300 focus:outline-none">
            </div>

            <div>
                <label class="block font-bold text-warm-800 mb-1">Sampai Tanggal</label>
                <input type="date" name="tgl_sampai" value="<?= e($tglSampai) ?>"
                       class="px-3 py-2 rounded-xl bg-warm-50 border border-antique-300 focus:outline-none">
            </div>
        <?php endif; ?>

        <div class="pt-5">
            <button type="submit" class="px-5 py-2 rounded-xl bg-cypress-700 hover:bg-cypress-800 text-white font-bold transition">
                Tampilkan Laporan
            </button>
        </div>
    </form>
</div>

<!-- KARTU POSISI KAS -->
<div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5">
    <div class="bg-white rounded-3xl p-6 border border-antique-300/50 shadow-sm space-y-1">
        <span class="text-[10px] uppercase font-bold text-warm-800/60 block">1. Saldo Awal Periode</span>
        <h3 class="text-2xl font-bold font-classic text-warm-900"><?= format_rupiah($saldoAwalPeriode) ?></h3>
        <span class="text-[10px] text-warm-800/50 block">Posisi awal buku kas</span>
    </div>

    <div class="bg-white rounded-3xl p-6 border border-antique-300/50 shadow-sm space-y-1">
        <span class="text-[10px] uppercase font-bold text-emerald-700 block">2. Total Penerimaan (Debit)</span>
        <h3 class="text-2xl font-bold font-classic text-emerald-700"><?= format_rupiah($totalPemasukanPeriode) ?></h3>
        <span class="text-[10px] text-emerald-600 block">+ Infaq kotak &amp; transfer</span>
    </div>

    <div class="bg-white rounded-3xl p-6 border border-antique-300/50 shadow-sm space-y-1">
        <span class="text-[10px] uppercase font-bold text-amber-700 block">3. Total Penyaluran (Kredit)</span>
        <h3 class="text-2xl font-bold font-classic text-amber-700"><?= format_rupiah($totalPengeluaranPeriode) ?></h3>
        <span class="text-[10px] text-amber-600 block">- Operasional &amp; sarana</span>
    </div>

    <div class="bg-cypress-900 text-white rounded-3xl p-6 border border-antique-500/40 shadow-md space-y-1 pattern-arabesque-dark">
        <span class="text-[10px] uppercase font-bold text-antique-300 block">4. Saldo Akhir Kas</span>
        <h3 class="text-2xl font-bold font-classic text-white"><?= format_rupiah($saldoAkhirPeriode) ?></h3>
        <span class="text-[10px] text-antique-300 block">Surplus: <?= format_rupiah($surplusDefisit) ?></span>
    </div>
</div>

<?php if ($tipeLaporan === 'aktivitas_dana'): ?>

    <!-- LAPORAN AKTIVITAS DANA -->
    <div class="bg-white rounded-3xl p-6 sm:p-10 border border-antique-300/50 shadow-sm space-y-8">
        <div class="border-b border-antique-200 pb-4 text-center">
            <span class="text-xs uppercase font-bold text-antique-700 tracking-wider">
                Format Standar Akuntansi Nirlaba Masjid
            </span>
            <h3 class="font-classic text-xl font-bold text-warm-900 mt-1">
                Laporan Penerimaan dan Pengeluaran (Aktivitas Dana)
            </h3>
            <p class="text-xs text-warm-800/60 mt-0.5"><?= e($judulPeriode) ?></p>
        </div>

        <div class="space-y-6 text-xs sm:text-sm">
            <div>
                <div class="p-3 bg-emerald-50 rounded-xl font-bold text-emerald-900 flex items-center justify-between">
                    <span>A. PENERIMAAN DANA (INFAQ, SEDEKAH, WAKAF)</span>
                    <span>NOMINAL (RP)</span>
                </div>

                <div class="divide-y divide-antique-100 mt-2 px-2">
                    <?php foreach ($rekapPemasukan as $rin): ?>
                        <div class="py-2.5 flex items-center justify-between">
                            <span><?= e($rin['nama_kategori']) ?></span>
                            <span class="font-bold text-emerald-800"><?= format_rupiah($rin['total']) ?></span>
                        </div>
                    <?php endforeach; ?>
                </div>

                <div class="mt-2 p-3 bg-emerald-100/70 rounded-xl font-bold text-emerald-950 flex items-center justify-between">
                    <span>TOTAL PENERIMAAN (A)</span>
                    <span class="text-base font-classic"><?= format_rupiah($totalPemasukanPeriode) ?></span>
                </div>
            </div>

            <div>
                <div class="p-3 bg-amber-50 rounded-xl font-bold text-amber-900 flex items-center justify-between">
                    <span>B. PENYALURAN &amp; AKTIVITAS DANA (PENGELUARAN)</span>
                    <span>NOMINAL (RP)</span>
                </div>

                <div class="divide-y divide-antique-100 mt-2 px-2">
                    <?php foreach ($rekapPengeluaran as $rout): ?>
                        <div class="py-2.5 flex items-center justify-between">
                            <span><?= e($rout['nama_kategori']) ?></span>
                            <span class="font-bold text-amber-800"><?= format_rupiah($rout['total']) ?></span>
                        </div>
                    <?php endforeach; ?>
                </div>

                <div class="mt-2 p-3 bg-amber-100/70 rounded-xl font-bold text-amber-950 flex items-center justify-between">
                    <span>TOTAL PENGELUARAN (B)</span>
                    <span class="text-base font-classic"><?= format_rupiah($totalPengeluaranPeriode) ?></span>
                </div>
            </div>

            <div class="p-5 rounded-2xl bg-cypress-900 text-white pattern-arabesque-dark border border-antique-500/40 flex items-center justify-between">
                <div>
                    <span class="font-classic text-base font-bold block">
                        SURPLUS / (DEFISIT) DANA PERIODE (A - B)
                    </span>
                    <span class="text-xs text-antique-300">
                        Hasil bersih penerimaan setelah dikurangi penyaluran
                    </span>
                </div>

                <span class="text-2xl font-bold font-classic text-antique-300">
                    <?= format_rupiah($surplusDefisit) ?>
                </span>
            </div>
        </div>
    </div>

<?php else: ?>

    <!-- REKAPITULASI KATEGORI -->
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">

        <div class="bg-white rounded-3xl p-6 border border-antique-300/50 shadow-sm space-y-4">
            <h4 class="font-classic text-sm font-bold text-emerald-800 border-b border-antique-200 pb-2 flex items-center justify-between">
                <span>Rekapitulasi Penerimaan</span>
                <span><?= format_rupiah($totalPemasukanPeriode) ?></span>
            </h4>

            <div class="space-y-2 text-xs">
                <?php foreach ($rekapPemasukan as $rp): ?>
                    <div class="p-2.5 rounded-xl bg-warm-50 border border-antique-100 flex items-center justify-between">
                        <span><?= e($rp['nama_kategori']) ?></span>
                        <strong class="font-classic text-emerald-700"><?= format_rupiah($rp['total']) ?></strong>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>

        <div class="bg-white rounded-3xl p-6 border border-antique-300/50 shadow-sm space-y-4">
            <h4 class="font-classic text-sm font-bold text-amber-800 border-b border-antique-200 pb-2 flex items-center justify-between">
                <span>Rekapitulasi Pengeluaran</span>
                <span><?= format_rupiah($totalPengeluaranPeriode) ?></span>
            </h4>

            <div class="space-y-2 text-xs">
                <?php foreach ($rekapPengeluaran as $rq): ?>
                    <div class="p-2.5 rounded-xl bg-warm-50 border border-antique-100 flex items-center justify-between">
                        <span><?= e($rq['nama_kategori']) ?></span>
                        <strong class="font-classic text-amber-700"><?= format_rupiah($rq['total']) ?></strong>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>

    </div>

    <!-- DETAIL TRANSAKSI -->
    <?php $pag = paginate_data($pdo, $sqlTrx, $paramsTrx, 10); ?>

    <div class="bg-white rounded-3xl border border-antique-300/50 shadow-sm overflow-hidden">
        <div class="p-6 border-b border-antique-200 flex items-center justify-between">
            <h3 class="font-classic text-base font-bold text-warm-900">
                Detail Transaksi: <?= e($judulPeriode) ?>
            </h3>
            <span class="text-xs text-warm-800/60 font-semibold">
                <?= number_format($pag['total']) ?> Transaksi
            </span>
        </div>

        <?php if (empty($pag['items'])): ?>
            <div class="text-center py-12 space-y-2">
                <i class="fa-solid fa-folder-open text-4xl text-stone-300"></i>
                <p class="text-xs text-warm-800/60 font-medium">
                    Tidak ada transaksi pada periode ini.
                </p>
            </div>
        <?php else: ?>

            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead>
                        <tr class="border-b border-antique-200 bg-warm-50/70 text-warm-800/70 uppercase text-[10px] font-bold">
                            <th class="py-3 px-4">Tgl / No. Transaksi</th>
                            <th class="py-3 px-4">Kategori &amp; Keterangan</th>
                            <th class="py-3 px-4">Akun Kas</th>
                            <th class="py-3 px-4 text-right">Debit (Rp)</th>
                            <th class="py-3 px-4 text-right">Kredit (Rp)</th>
                            <th class="py-3 px-4 text-right">Saldo Berjalan (Rp)</th>
                        </tr>
                    </thead>

                    <tbody class="divide-y divide-antique-100">
                        <?php
                        foreach ($pag['items'] as $tp):
                            $deb = ($tp['jenis'] === 'pemasukan') ? (float)$tp['nominal'] : 0;
                            $kre = ($tp['jenis'] === 'pengeluaran') ? (float)$tp['nominal'] : 0;
                            $saldoBaris = $saldoAwalPeriode + (float)$tp['saldo_dasar'];
                        ?>
                            <tr class="hover:bg-warm-50/60 transition">
                                <td class="py-3.5 px-4 align-top whitespace-nowrap">
                                    <span class="font-bold text-warm-900 block">
                                        <?= tanggal_indo($tp['tanggal_transaksi']) ?>
                                    </span>
                                    <span class="font-mono text-[10px] text-stone-400 block">
                                        <?= e($tp['no_transaksi']) ?>
                                    </span>
                                </td>

                                <td class="py-3.5 px-4 align-top">
                                    <span class="font-bold text-warm-900 block">
                                        [<?= e($tp['nama_kategori']) ?>]
                                    </span>
                                    <p class="text-xs text-warm-800/80 leading-relaxed">
                                        <?= e($tp['keterangan']) ?>
                                    </p>
                                </td>

                                <td class="py-3.5 px-4 align-top whitespace-nowrap">
                                    <span class="px-2 py-0.5 rounded bg-warm-100 text-[10px] font-semibold">
                                        <?= e($tp['akun_kas']) ?>
                                    </span>
                                </td>

                                <td class="py-3.5 px-4 align-top text-right whitespace-nowrap">
                                    <?php if ($deb > 0): ?>
                                        <span class="font-bold font-classic text-emerald-700">
                                            <?= format_rupiah($deb) ?>
                                        </span>
                                    <?php else: ?>
                                        <span class="text-stone-300">-</span>
                                    <?php endif; ?>
                                </td>

                                <td class="py-3.5 px-4 align-top text-right whitespace-nowrap">
                                    <?php if ($kre > 0): ?>
                                        <span class="font-bold font-classic text-amber-700">
                                            <?= format_rupiah($kre) ?>
                                        </span>
                                    <?php else: ?>
                                        <span class="text-stone-300">-</span>
                                    <?php endif; ?>
                                </td>

                                <td class="py-3.5 px-4 align-top text-right whitespace-nowrap">
                                    <span class="font-bold font-classic text-cypress-900">
                                        <?= format_rupiah($saldoBaris) ?>
                                    </span>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <?php
            render_pagination(
                $pag['totalHalaman'],
                $pag['halaman'],
                $pag['total'],
                $pag['dari'],
                $pag['sampai']
            );
            ?>

        <?php endif; ?>
    </div>

<?php endif; ?>

<?php require_once __DIR__ . '/../layouts/footer.php'; ?>
