<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_role('admin');

require_once __DIR__ . '/../config/koneksi.php';
require_once __DIR__ . '/../includes/layout.php';
require_once __DIR__ . '/../includes/form.php';
require_once __DIR__ . '/../includes/peminjaman.php';

$status = ($_GET['status'] ?? 'menunggu') === 'disetujui' ? 'disetujui' : 'menunggu';

$hitung = ['menunggu' => 0, 'disetujui' => 0];
foreach ($pdo->query("SELECT status, COUNT(*) AS n FROM peminjaman WHERE status IN ('menunggu','disetujui') GROUP BY status") as $row) {
    $hitung[$row['status']] = (int) $row['n'];
}

$stmt = $pdo->prepare(
    'SELECT p.id_peminjaman, p.tanggal_pengajuan, p.tanggal_pinjam, p.tanggal_kembali, p.keperluan, u.nama
     FROM peminjaman p
     JOIN users u ON u.id_user = p.id_user
     WHERE p.status = :status
     ORDER BY p.tanggal_pengajuan ASC'
);
$stmt->execute(['status' => $status]);
$daftar = $stmt->fetchAll();

$detail = ambil_detail_peminjaman($pdo, array_map(static fn(array $r): int => (int) $r['id_peminjaman'], $daftar));

layout_start('Peminjaman', 'peminjaman', 'admin');
echo flash_render();
?>

<section class="panel">
    <nav class="tabs" aria-label="Filter status">
        <a class="tab<?= $status === 'menunggu' ? ' is-active' : '' ?>" href="peminjaman.php?status=menunggu">
            Menunggu persetujuan (<?= angka($hitung['menunggu']) ?>)
        </a>
        <a class="tab<?= $status === 'disetujui' ? ' is-active' : '' ?>" href="peminjaman.php?status=disetujui">
            Sedang dipinjam (<?= angka($hitung['disetujui']) ?>)
        </a>
    </nav>

    <?php if (count($daftar) === 0): ?>
        <p class="empty">
            <?= $status === 'menunggu' ? 'Tidak ada pengajuan yang menunggu.' : 'Tidak ada barang yang sedang dipinjam.' ?>
        </p>
    <?php endif; ?>

    <?php foreach ($daftar as $row): ?>
        <?php
        $idPeminjaman = (int) $row['id_peminjaman'];
        $telat = $status === 'disetujui' ? hari_terlambat((string) $row['tanggal_kembali']) : 0;
        ?>
        <article class="req-card">
            <div class="req-head">
                <div>
                    <strong><?= e($row['nama']) ?></strong>
                    <p class="req-meta">
                        Diajukan <?= e(tgl_id($row['tanggal_pengajuan'])) ?> ·
                        Pinjam <?= e(tgl_id($row['tanggal_pinjam'])) ?> s/d <?= e(tgl_id($row['tanggal_kembali'])) ?>
                    </p>
                </div>
                <?= badge_status($status) ?>
            </div>

            <p class="req-keperluan"><?= e($row['keperluan']) ?></p>

            <ul class="req-items">
                <?php foreach ($detail[$idPeminjaman] ?? [] as $item): ?>
                    <li><?= e($item['label']) ?> × <?= angka((int) $item['jumlah']) ?></li>
                <?php endforeach; ?>
            </ul>

            <?php if ($telat > 0): ?>
                <p class="late-note">Terlambat <?= angka($telat) ?> hari dari batas pengembalian.</p>
            <?php endif; ?>

            <div class="req-actions">
                <?php if ($status === 'menunggu'): ?>
                    <form method="post" action="peminjaman_proses.php">
                        <?= csrf_field() ?>
                        <input type="hidden" name="id" value="<?= $idPeminjaman ?>">
                        <input type="hidden" name="aksi" value="setujui">
                        <button type="submit" class="btn-solid btn-sm"
                                onclick="return confirm('Setujui pengajuan ini? Stok akan langsung dikurangi.');">Setujui</button>
                    </form>
                    <form method="post" action="peminjaman_proses.php">
                        <?= csrf_field() ?>
                        <input type="hidden" name="id" value="<?= $idPeminjaman ?>">
                        <input type="hidden" name="aksi" value="tolak">
                        <input type="text" name="catatan" maxlength="500" required placeholder="Alasan penolakan"
                               aria-label="Alasan penolakan">
                        <button type="submit" class="btn-danger btn-sm">Tolak</button>
                    </form>
                <?php else: ?>
                    <a class="btn-solid btn-sm" href="pengembalian.php?id=<?= $idPeminjaman ?>">Proses Pengembalian</a>
                <?php endif; ?>
            </div>
        </article>
    <?php endforeach; ?>
</section>

<?php layout_end(); ?>
