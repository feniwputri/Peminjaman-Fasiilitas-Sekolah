<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_role('admin');

require_once __DIR__ . '/../config/koneksi.php';
require_once __DIR__ . '/../includes/layout.php';
require_once __DIR__ . '/../includes/form.php';
require_once __DIR__ . '/../includes/peminjaman.php';

$status = ($_GET['status'] ?? 'menunggu') === 'disetujui' ? 'disetujui' : 'menunggu';
$hariIni = (string) $pdo->query('SELECT CURDATE()')->fetchColumn();
$besok = (new DateTimeImmutable($hariIni))->modify('+1 day')->format('Y-m-d');

$hitung = ['menunggu' => 0, 'disetujui' => 0];
foreach ($pdo->query("SELECT status, COUNT(*) AS n FROM peminjaman WHERE status IN ('menunggu','disetujui') GROUP BY status") as $row) {
    $hitung[$row['status']] = (int) $row['n'];
}

$stmt = $pdo->prepare(
    'SELECT p.id_peminjaman, p.tanggal_pengajuan, p.tanggal_pinjam, p.tanggal_kembali, p.keperluan, p.diubah_at, u.nama
     FROM peminjaman p
     JOIN users u ON u.id_user = p.id_user
     WHERE p.status = :status
     ORDER BY CASE WHEN p.tanggal_pinjam < CURDATE() THEN 0 WHEN p.tanggal_pinjam = CURDATE() THEN 1 ELSE 2 END,
              p.tanggal_pinjam ASC, p.tanggal_pengajuan ASC'
);
$stmt->execute(['status' => $status]);
$daftar = $stmt->fetchAll();

$detail = ambil_detail_peminjaman($pdo, array_map(static fn(array $r): int => (int) $r['id_peminjaman'], $daftar));
$jumlahLewat = 0;
$jumlahMendesak = 0;
if ($status === 'menunggu') {
    foreach ($daftar as $pengajuan) {
        if ($pengajuan['tanggal_pinjam'] < $hariIni) {
            $jumlahLewat++;
        } elseif ($pengajuan['tanggal_pinjam'] <= $besok) {
            $jumlahMendesak++;
        }
    }
}

layout_start('Peminjaman', 'peminjaman', 'admin');
echo flash_render();
?>

<section class="panel">
    <?php if ($status === 'menunggu' && $jumlahLewat > 0): ?>
        <div class="admin-notice admin-notice--overdue" role="alert">
            <span class="admin-notice__icon" aria-hidden="true">!</span>
            <div class="admin-notice__body"><strong>Pengajuan perlu ditindaklanjuti</strong>
            Ada <?= angka($jumlahLewat) ?> pengajuan yang tanggal mulai peminjamannya sudah lewat. Periksa dan tindak lanjuti; pengajuan ini tidak dapat disetujui.</div>
            <button type="button" class="admin-notice__close" aria-label="Tutup peringatan" onclick="this.parentElement.remove()">&times;</button>
        </div>
    <?php elseif ($status === 'menunggu' && $jumlahMendesak > 0): ?>
        <div class="alert alert-info" role="status">
            Ada <?= angka($jumlahMendesak) ?> pengajuan yang tanggal peminjamannya hari ini atau besok. Prioritaskan untuk diperiksa.
        </div>
    <?php endif; ?>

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
        $tanggalSudahLewat = $status === 'menunggu' && $row['tanggal_pinjam'] < $hariIni;
        $tanggalMendesak = $status === 'menunggu' && !$tanggalSudahLewat && $row['tanggal_pinjam'] <= $besok;
        ?>
        <article class="req-card">
            <div class="req-head">
                <div>
                    <strong><?= e($row['nama']) ?></strong>
                    <p class="req-meta">
                        Diajukan <?= e(tgl_id($row['tanggal_pengajuan'])) ?> ·
                        Pinjam <?= e(tgl_id($row['tanggal_pinjam'])) ?> s/d <?= e(tgl_id($row['tanggal_kembali'])) ?>
                        <?php if ($row['diubah_at'] !== null): ?>
                            · <strong>Diubah guru <?= e(tgl_id($row['diubah_at'])) ?></strong>
                        <?php endif; ?>
                    </p>
                </div>
                <?php if ($tanggalSudahLewat): ?>
                    <span class="badge badge-ditolak">Lewat tanggal mulai</span>
                <?php elseif ($tanggalMendesak): ?>
                    <span class="badge badge-menunggu">Segera diproses</span>
                <?php else: ?>
                    <?= badge_status($status) ?>
                <?php endif; ?>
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
                    <?php if ($tanggalSudahLewat): ?>
                        <p class="late-note">Tanggal mulai peminjaman sudah lewat. Pengajuan tidak dapat disetujui; hubungi guru untuk mengajukan tanggal baru.</p>
                    <?php else: ?>
                        <form method="post" action="peminjaman_proses.php">
                            <?= csrf_field() ?>
                            <input type="hidden" name="id" value="<?= $idPeminjaman ?>">
                            <input type="hidden" name="aksi" value="setujui">
                            <input type="hidden" name="versi" value="<?= e((string) ($row['diubah_at'] ?? '')) ?>">
                            <button type="submit" class="btn-solid btn-sm"
                                    onclick="return confirm('Setujui pengajuan ini? Stok akan langsung dikurangi.');">Setujui</button>
                        </form>
                    <?php endif; ?>
                    <form method="post" action="peminjaman_proses.php">
                        <?= csrf_field() ?>
                        <input type="hidden" name="id" value="<?= $idPeminjaman ?>">
                        <input type="hidden" name="aksi" value="tolak">
                        <input type="hidden" name="versi" value="<?= e((string) ($row['diubah_at'] ?? '')) ?>">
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

<script>
document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('.stock-toast').forEach(function (toast) {
        var close = function () {
            if (toast.isConnected) toast.remove();
        };
        var timer = window.setTimeout(close, 6000);
        var button = toast.querySelector('.stock-toast-close');
        if (button) button.addEventListener('click', function () { window.clearTimeout(timer); close(); });
    });
});
</script>
