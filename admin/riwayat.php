<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_role('admin');

require_once __DIR__ . '/../config/koneksi.php';
require_once __DIR__ . '/../includes/layout.php';
require_once __DIR__ . '/../includes/peminjaman.php';

$cari = isset($_GET['q']) ? trim((string) $_GET['q']) : '';

$sql = "SELECT p.id_peminjaman, p.tanggal_pinjam, p.tanggal_kembali, p.status, p.catatan_admin, u.nama,
               pg.tanggal_pengembalian,
               (SELECT COUNT(*) FROM detail_pengembalian dp
                WHERE dp.id_pengembalian = pg.id_pengembalian AND dp.kondisi <> 'baik') AS bermasalah
        FROM peminjaman p
        JOIN users u ON u.id_user = p.id_user
        LEFT JOIN pengembalian pg ON pg.id_peminjaman = p.id_peminjaman
        WHERE p.status IN ('selesai', 'ditolak', 'dibatalkan')";
$params = [];

if ($cari !== '') {
    $sql .= ' AND u.nama LIKE :q';
    $params['q'] = '%' . $cari . '%';
}

$sql .= ' ORDER BY COALESCE(pg.tanggal_pengembalian, p.tanggal_persetujuan, p.tanggal_pengajuan) DESC LIMIT 100';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$daftar = $stmt->fetchAll();

$detail = ambil_detail_peminjaman($pdo, array_map(static fn(array $r): int => (int) $r['id_peminjaman'], $daftar));

layout_start('Riwayat Peminjaman', 'riwayat', 'admin');
?>

<section class="panel">
    <div class="toolbar">
        <form class="filters" method="get" action="riwayat.php">
            <label class="search-box">
                <?= icon('search') ?>
                <input type="search" name="q" value="<?= e($cari) ?>" placeholder="Cari nama peminjam..." autocomplete="off">
            </label>
            <button type="submit" class="btn-outline">Cari</button>
        </form>
        <span class="panel-note">Maksimal 100 riwayat terbaru</span>
    </div>

    <?php if (count($daftar) === 0): ?>
        <p class="empty">Belum ada riwayat peminjaman.</p>
    <?php else: ?>
        <div class="table-wrap">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Peminjam</th>
                        <th>Barang</th>
                        <th>Tanggal Pinjam</th>
                        <th>Dikembalikan</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($daftar as $row): ?>
                        <?php
                        $barang = array_map(
                            static fn(array $i): string => $i['label'] . ' x' . $i['jumlah'],
                            $detail[(int) $row['id_peminjaman']] ?? []
                        );
                        ?>
                        <tr>
                            <td data-label="Peminjam"><strong><?= e($row['nama']) ?></strong></td>
                            <td data-label="Barang" class="cell-barang"><?= e(implode(', ', $barang) ?: '-') ?></td>
                            <td data-label="Tanggal Pinjam">
                                <?= e(tgl_id($row['tanggal_pinjam'])) ?>
                                <?php if ($row['tanggal_kembali'] !== $row['tanggal_pinjam']): ?>
                                    <small class="muted">s/d <?= e(tgl_id($row['tanggal_kembali'])) ?></small>
                                <?php endif; ?>
                            </td>
                            <td data-label="Dikembalikan"><?= e(tgl_id($row['tanggal_pengembalian'])) ?></td>
                            <td data-label="Status">
                                <?= badge_status((string) $row['status']) ?>
                                <?php if ((int) $row['bermasalah'] > 0): ?>
                                    <small class="late-note"><?= angka((int) $row['bermasalah']) ?> barang bermasalah</small>
                                <?php endif; ?>
                                <?php if ($row['status'] === 'ditolak' && $row['catatan_admin']): ?>
                                    <small class="muted"><?= e($row['catatan_admin']) ?></small>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<?php layout_end(); ?>
