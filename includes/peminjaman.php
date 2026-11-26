<?php
declare(strict_types=1);

require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/form.php';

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
