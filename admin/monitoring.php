<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_role('admin');

require_once __DIR__ . '/../config/koneksi.php';
require_once __DIR__ . '/../includes/layout.php';
require_once __DIR__ . '/../includes/upload.php';
require_once __DIR__ . '/../includes/peminjaman.php';

/* ---------- Sedang dipinjam ---------- */

$aktif = $pdo->query(
    "SELECT p.id_peminjaman, p.tanggal_pinjam, p.tanggal_kembali, u.nama
     FROM peminjaman p
     JOIN users u ON u.id_user = p.id_user
     WHERE p.status = 'disetujui'
     ORDER BY p.tanggal_kembali ASC"
)->fetchAll();
$detailAktif = ambil_detail_peminjaman($pdo, array_map(static fn(array $r): int => (int) $r['id_peminjaman'], $aktif));

/* ---------- Pengembalian bermasalah (dengan foto bukti) ---------- */

$bermasalah = $pdo->query(
    "SELECT dp.kondisi, dp.foto_bukti, dp.catatan, pg.tanggal_pengembalian, u.nama, d.jumlah,
            f.nama_fasilitas, v.jenis_budaya, v.ukuran
     FROM detail_pengembalian dp
     JOIN pengembalian pg ON pg.id_pengembalian = dp.id_pengembalian
     JOIN detail_peminjaman d ON d.id_detail = dp.id_detail
     JOIN peminjaman p ON p.id_peminjaman = d.id_peminjaman
     JOIN users u ON u.id_user = p.id_user
     JOIN variasi_fasilitas v ON v.id_variasi = d.id_variasi
     JOIN fasilitas f ON f.id_fasilitas = v.id_fasilitas
     WHERE dp.kondisi <> 'baik'
     ORDER BY pg.tanggal_pengembalian DESC
     LIMIT 20"
)->fetchAll();

/* ---------- Stok per barang ---------- */

$stok = $pdo->query(
    'SELECT f.nama_fasilitas, v.jenis_budaya, v.ukuran, v.stok_total, v.stok_tersedia
     FROM variasi_fasilitas v
     JOIN fasilitas f ON f.id_fasilitas = v.id_fasilitas
     ORDER BY (v.stok_tersedia / NULLIF(v.stok_total, 0)) ASC, f.nama_fasilitas, v.jenis_budaya, v.ukuran'
)->fetchAll();

layout_start('Monitoring Fasilitas', 'monitoring', 'admin');
?>

<section class="panel">
    <header class="panel-head">
        <h3>Sedang Dipinjam</h3>
        <span class="panel-note"><?= angka(count($aktif)) ?> peminjaman aktif</span>
    </header>

    <?php if (count($aktif) === 0): ?>
        <p class="empty">Tidak ada barang yang sedang dipinjam.</p>
    <?php else: ?>
        <div class="table-wrap">
            <table class="data-table">
                <thead>
                    <tr><th>Peminjam</th><th>Barang</th><th>Batas Kembali</th><th>Keterangan</th></tr>
                </thead>
                <tbody>
                    <?php foreach ($aktif as $row): ?>
                        <?php
                        $telat = hari_terlambat((string) $row['tanggal_kembali']);
                        $barang = array_map(
                            static fn(array $i): string => $i['label'] . ' x' . $i['jumlah'],
                            $detailAktif[(int) $row['id_peminjaman']] ?? []
                        );
                        ?>
                        <tr>
                            <td data-label="Peminjam"><strong><?= e($row['nama']) ?></strong></td>
                            <td data-label="Barang" class="cell-barang"><?= e(implode(', ', $barang) ?: '-') ?></td>
                            <td data-label="Batas Kembali"><?= e(tgl_id($row['tanggal_kembali'])) ?></td>
                            <td data-label="Keterangan">
                                <?php if ($telat > 0): ?>
                                    <span class="badge badge-habis">Terlambat <?= angka($telat) ?> hari</span>
                                <?php else: ?>
                                    <span class="badge badge-ada">Sesuai jadwal</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<section class="panel">
    <header class="panel-head">
        <h3>Pengembalian Bermasalah</h3>
        <span class="panel-note">20 kejadian terakhir, lengkap dengan foto bukti</span>
    </header>

    <?php if (count($bermasalah) === 0): ?>
        <p class="empty">Belum ada barang yang dikembalikan dalam kondisi rusak atau hilang.</p>
    <?php else: ?>
        <div class="table-wrap">
            <table class="data-table">
                <thead>
                    <tr><th>Bukti</th><th>Barang</th><th>Kondisi</th><th>Peminjam</th><th>Tanggal</th><th>Catatan</th></tr>
                </thead>
                <tbody>
                    <?php foreach ($bermasalah as $row): ?>
                        <?php $foto = foto_url($row['foto_bukti']); ?>
                        <tr>
                            <td data-label="Bukti" class="cell-foto">
                                <?php if ($foto !== null): ?>
                                    <a class="bukti-link" href="<?= e($foto) ?>" target="_blank" rel="noopener">
                                        <img class="thumb" src="<?= e($foto) ?>" alt="Foto bukti">
                                    </a>
                                <?php else: ?>
                                    <span class="muted">-</span>
                                <?php endif; ?>
                            </td>
                            <td data-label="Barang">
                                <?= e(label_barang($row['nama_fasilitas'], $row['jenis_budaya'], $row['ukuran'])) ?>
                                x<?= angka((int) $row['jumlah']) ?>
                            </td>
                            <td data-label="Kondisi"><?= badge_kondisi((string) $row['kondisi']) ?></td>
                            <td data-label="Peminjam"><?= e($row['nama']) ?></td>
                            <td data-label="Tanggal"><?= e(tgl_id($row['tanggal_pengembalian'])) ?></td>
                            <td data-label="Catatan"><?= e($row['catatan'] ?? '-') ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<section class="panel">
    <header class="panel-head">
        <h3>Stok per Barang</h3>
        <span class="panel-note">Diurutkan dari yang paling sedikit tersedia</span>
    </header>

    <?php if (count($stok) === 0): ?>
        <p class="empty">Belum ada data stok.</p>
    <?php else: ?>
        <div class="table-wrap">
            <table class="data-table">
                <thead>
                    <tr><th>Barang</th><th>Tersedia</th><th>Dipinjam</th><th>Status</th></tr>
                </thead>
                <tbody>
                    <?php foreach ($stok as $row): ?>
                        <?php
                        $total = (int) $row['stok_total'];
                        $tersedia = (int) $row['stok_tersedia'];
                        $pct = persen($tersedia, $total);

                        if ($tersedia <= 0) {
                            $kelas = 'habis';
                            $teks = 'Habis';
                        } elseif ($pct <= 25) {
                            $kelas = 'menipis';
                            $teks = 'Terbatas';
                        } else {
                            $kelas = 'ada';
                            $teks = 'Aman';
                        }
                        ?>
                        <tr>
                            <td data-label="Barang"><?= e(label_barang($row['nama_fasilitas'], $row['jenis_budaya'], $row['ukuran'])) ?></td>
                            <td data-label="Tersedia"><strong><?= angka($tersedia) ?></strong> / <?= angka($total) ?></td>
                            <td data-label="Dipinjam"><?= angka(max(0, $total - $tersedia)) ?></td>
                            <td data-label="Status"><span class="badge badge-<?= $kelas ?>"><?= e($teks) ?></span></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<?php layout_end(); ?>
