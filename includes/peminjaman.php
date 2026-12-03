<?php
declare(strict_types=1);

require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/form.php';
require_once __DIR__ . '/upload.php';

/** Dilempar saat pengajuan sudah diproses admin sehingga tidak boleh diubah lagi. */
final class PengajuanSudahDiproses extends DomainException
{
}

/** Zona waktu sekolah (WIB, Pontianak) untuk perbandingan tanggal. */
function hari_ini_date(): DateTimeImmutable
{
    return new DateTimeImmutable('today', new DateTimeZone('Asia/Pontianak'));
}

/** Parse tanggal Y-m-d yang ketat. Null bila tidak valid. */
function parse_tanggal(string $nilai): ?DateTimeImmutable
{
    $tanggal = DateTimeImmutable::createFromFormat('!Y-m-d', $nilai, new DateTimeZone('Asia/Pontianak'));
    $galat = DateTimeImmutable::getLastErrors();

    if ($tanggal === false || ($galat !== false && ($galat['warning_count'] > 0 || $galat['error_count'] > 0))) {
        return null;
    }

    return $tanggal;
}

/**
 * Semua variasi barang untuk form pengajuan.
 * Mengembalikan ['variasiById' => [...], 'katalog' => [...]] (katalog dikirim ke JavaScript).
 */
function katalog_barang(PDO $pdo): array
{
    $baris = $pdo->query(
        'SELECT v.id_variasi, v.jenis_budaya, v.ukuran, v.stok_tersedia, v.stok_total,
                f.id_fasilitas, f.nama_fasilitas, f.merek, f.tipe, f.foto, k.nama_kategori
         FROM variasi_fasilitas v
         JOIN fasilitas f ON f.id_fasilitas = v.id_fasilitas
         JOIN kategori k ON k.id_kategori = f.id_kategori
         ORDER BY k.nama_kategori, f.nama_fasilitas, v.jenis_budaya, v.ukuran'
    )->fetchAll();

    $variasiById = [];
    $katalog = [];
    foreach ($baris as $row) {
        $idVariasi = (int) $row['id_variasi'];
        $variasiById[$idVariasi] = $row;

        $label = label_barang($row['nama_fasilitas'], $row['jenis_budaya'], $row['ukuran']);
        $katalog[] = [
            'id'       => $idVariasi,
            'label'    => $label,
            'kategori' => $row['nama_kategori'],
            'stok'     => (int) $row['stok_tersedia'],
            'foto'     => foto_url($row['foto']),
            'cari'     => mb_strtolower($label . ' ' . $row['nama_kategori'] . ' ' . $row['merek'] . ' ' . $row['tipe']),
        ];
    }

    return ['variasiById' => $variasiById, 'katalog' => $katalog];
}

/** Baca isian form pengajuan dari $_POST (dipakai form ajukan dan form ubah). */
function baca_input_pengajuan(): array
{
    $qty = [];
    $kiriman = $_POST['qty'] ?? [];
    if (is_array($kiriman)) {
        foreach ($kiriman as $idVariasi => $jumlah) {
            if (is_scalar($jumlah) && ctype_digit(trim((string) $jumlah)) && (int) $jumlah > 0) {
                $qty[(int) $idVariasi] = (int) $jumlah;
            }
        }
    }

    return [
        'tanggal_pinjam'  => post_str('tanggal_pinjam'),
        'tanggal_kembali' => post_str('tanggal_kembali'),
        'keperluan'       => post_str('keperluan'),
        'qty'             => $qty,
    ];
}

/** Daftar pesan galat untuk isian pengajuan; kosong bila valid. */
function validasi_pengajuan(array $input, array $variasiById, DateTimeImmutable $hariIni): array
{
    $errors = [];
    $dPinjam = parse_tanggal($input['tanggal_pinjam']);
    $dKembali = parse_tanggal($input['tanggal_kembali']);

    if ($dPinjam === null || $dKembali === null) {
        $errors[] = 'Tanggal pinjam dan tanggal kembali wajib diisi dengan benar.';
    } else {
        if ($dPinjam < $hariIni) {
            $errors[] = 'Tanggal pinjam tidak boleh sebelum hari ini.';
        }
        if ($dKembali < $dPinjam) {
            $errors[] = 'Tanggal kembali tidak boleh sebelum tanggal pinjam.';
        }
        if ($dPinjam <= $dKembali && $dPinjam->modify('+30 days') < $dKembali) {
            $errors[] = 'Lama peminjaman maksimal 30 hari.';
        }
    }

    if ($input['keperluan'] === '' || mb_strlen($input['keperluan']) > 500) {
        $errors[] = 'Keperluan wajib diisi (maksimal 500 karakter).';
    }

    if (count($input['qty']) === 0) {
        $errors[] = 'Pilih minimal satu barang dengan jumlah lebih dari 0.';
    }
    foreach (array_keys($input['qty']) as $idVariasi) {
        if (!isset($variasiById[$idVariasi])) {
            $errors[] = 'Ada barang yang tidak dikenali. Silakan muat ulang halaman.';
            break;
        }
    }

    return $errors;
}

/**
 * Kunci baris stok lalu pastikan stok cukup untuk semua barang.
 * Harus dipanggil di dalam transaksi. Melempar DomainException bila stok kurang.
 */
function kunci_dan_cek_stok(PDO $pdo, array $qty, array $variasiById): void
{
    $ids = array_keys($qty);
    sort($ids);
    $placeholder = implode(',', array_fill(0, count($ids), '?'));
    $stmt = $pdo->prepare(
        "SELECT id_variasi, stok_tersedia FROM variasi_fasilitas
         WHERE id_variasi IN ($placeholder) ORDER BY id_variasi FOR UPDATE"
    );
    $stmt->execute($ids);
    $stokSekarang = [];
    foreach ($stmt->fetchAll() as $row) {
        $stokSekarang[(int) $row['id_variasi']] = (int) $row['stok_tersedia'];
    }

    foreach ($qty as $idVariasi => $jumlah) {
        $info = $variasiById[$idVariasi];
        $label = label_barang($info['nama_fasilitas'], $info['jenis_budaya'], $info['ukuran']);

        if (($stokSekarang[$idVariasi] ?? 0) < $jumlah) {
            throw new DomainException(
                "Stok $label tinggal " . ($stokSekarang[$idVariasi] ?? 0) . " unit, tidak cukup untuk $jumlah unit."
            );
        }
    }
}

/** Isi detail_peminjaman untuk satu pengajuan (di dalam transaksi). */
function simpan_detail_pengajuan(PDO $pdo, int $idPeminjaman, array $qty): void
{
    $detail = $pdo->prepare(
        'INSERT INTO detail_peminjaman (id_peminjaman, id_variasi, jumlah) VALUES (:p, :v, :j)'
    );
    foreach ($qty as $idVariasi => $jumlah) {
        $detail->execute(['p' => $idPeminjaman, 'v' => $idVariasi, 'j' => $jumlah]);
    }
}

/**
 * Daftar peminjaman milik satu guru, lengkap dengan ringkasan barang.
 * $status berasal dari kode (bukan input pengguna).
 */
function ambil_peminjaman_guru(PDO $pdo, int $idUser, array $status): array
{
    $placeholder = implode(',', array_fill(0, count($status), '?'));

    $stmt = $pdo->prepare(
        "SELECT p.id_peminjaman, p.tanggal_pinjam, p.tanggal_kembali, p.status, p.keperluan, p.catatan_admin,
                (SELECT GROUP_CONCAT(
                            CONCAT(f.nama_fasilitas,
                                   IF(v.jenis_budaya IS NULL, '', CONCAT(' ', v.jenis_budaya)),
                                   IF(v.ukuran IS NULL, '', CONCAT(' ', v.ukuran)),
                                   ' x', d.jumlah)
                            SEPARATOR ', ')
                 FROM detail_peminjaman d
                 JOIN variasi_fasilitas v ON v.id_variasi = d.id_variasi
                 JOIN fasilitas f ON f.id_fasilitas = v.id_fasilitas
                 WHERE d.id_peminjaman = p.id_peminjaman) AS barang
         FROM peminjaman p
         WHERE p.id_user = ? AND p.status IN ($placeholder)
         ORDER BY p.tanggal_pengajuan DESC"
    );
    $stmt->execute(array_merge([$idUser], array_values($status)));

    return $stmt->fetchAll();
}

/** Kartu daftar pinjaman (dipakai di halaman Pinjaman Saya dan Riwayat Saya). */
function daftar_pinjaman_html(array $rows, string $kosong): string
{
    if (count($rows) === 0) {
        return '<p class="empty">' . e($kosong) . '</p>';
    }

    $hariIni = hari_ini_date()->format('Y-m-d');

    ob_start();
    ?>
    <ul class="loan-list">
        <?php foreach ($rows as $row): ?>
            <li>
                <div class="loan-main">
                    <strong><?= e($row['barang'] ?? '-') ?></strong>
                    <p><?= e($row['keperluan']) ?></p>
                    <?php if ($row['status'] === 'disetujui' && $row['tanggal_kembali'] < $hariIni): ?>
                        <p class="late-note">Batas pengembalian sudah lewat, segera kembalikan ke admin.</p>
                    <?php endif; ?>
                    <?php if ($row['status'] === 'ditolak' && $row['catatan_admin'] !== null && $row['catatan_admin'] !== ''): ?>
                        <p class="loan-note">Catatan admin: <?= e($row['catatan_admin']) ?></p>
                    <?php endif; ?>
                </div>
                <div class="loan-meta">
                    <span class="loan-date">
                        <?= icon('calendar') ?>
                        <?= e(tgl_id($row['tanggal_pinjam'])) ?>
                        <?php if ($row['tanggal_kembali'] !== $row['tanggal_pinjam']): ?>
                            - <?= e(tgl_id($row['tanggal_kembali'])) ?>
                        <?php endif; ?>
                    </span>
                    <?= badge_status((string) $row['status']) ?>
                    <?php if ($row['status'] === 'menunggu'): ?>
                        <div class="row-actions">
                            <a class="btn-outline btn-sm" href="ajukan_edit.php?id=<?= (int) $row['id_peminjaman'] ?>">Ubah</a>
                            <form method="post" action="pinjaman_batal.php"
                                  onsubmit="return confirm('Batalkan pengajuan ini? Pengajuan tidak akan diproses admin.');">
                                <?= csrf_field() ?>
                                <input type="hidden" name="id" value="<?= (int) $row['id_peminjaman'] ?>">
                                <button type="submit" class="btn-danger btn-sm">Batalkan</button>
                            </form>
                        </div>
                    <?php endif; ?>
                </div>
            </li>
        <?php endforeach; ?>
    </ul>
    <?php
    return (string) ob_get_clean();
}

const KONDISI_LABEL = [
    'baik'         => 'Baik',
    'rusak_ringan' => 'Rusak ringan',
    'rusak_berat'  => 'Rusak berat',
    'hilang'       => 'Hilang',
];

/** Lencana kondisi barang saat dikembalikan. */
function badge_kondisi(string $kondisi): string
{
    $kelas = [
        'baik'         => 'ada',
        'rusak_ringan' => 'menipis',
        'rusak_berat'  => 'habis',
        'hilang'       => 'habis',
    ][$kondisi] ?? 'selesai';

    return '<span class="badge badge-' . $kelas . '">' . e(KONDISI_LABEL[$kondisi] ?? $kondisi) . '</span>';
}

/**
 * Barang per peminjaman, dikelompokkan menurut id_peminjaman.
 * Tiap item: id_detail, id_variasi, jumlah, label, foto.
 */
function ambil_detail_peminjaman(PDO $pdo, array $idPeminjaman): array
{
    if (count($idPeminjaman) === 0) {
        return [];
    }

    $placeholder = implode(',', array_fill(0, count($idPeminjaman), '?'));
    $stmt = $pdo->prepare(
        "SELECT d.id_detail, d.id_peminjaman, d.id_variasi, d.jumlah,
                f.nama_fasilitas, f.foto, v.jenis_budaya, v.ukuran
         FROM detail_peminjaman d
         JOIN variasi_fasilitas v ON v.id_variasi = d.id_variasi
         JOIN fasilitas f ON f.id_fasilitas = v.id_fasilitas
         WHERE d.id_peminjaman IN ($placeholder)
         ORDER BY d.id_detail"
    );
    $stmt->execute(array_values($idPeminjaman));

    $hasil = [];
    foreach ($stmt->fetchAll() as $row) {
        $row['label'] = label_barang($row['nama_fasilitas'], $row['jenis_budaya'], $row['ukuran']);
        $hasil[(int) $row['id_peminjaman']][] = $row;
    }

    return $hasil;
}

/** Berapa hari batas pengembalian sudah lewat (0 bila belum lewat). */
function hari_terlambat(string $tanggalKembali): int
{
    $batas = parse_tanggal($tanggalKembali);
    $hariIni = hari_ini_date();

    if ($batas === null || $batas >= $hariIni) {
        return 0;
    }

    return (int) $batas->diff($hariIni)->days;
}
