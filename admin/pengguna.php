<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_role('admin');

require_once __DIR__ . '/../config/koneksi.php';
require_once __DIR__ . '/../includes/layout.php';
require_once __DIR__ . '/../includes/form.php';

$cari = isset($_GET['q']) ? trim((string) $_GET['q']) : '';
$peran = $_GET['peran'] ?? '';
$peran = in_array($peran, ['admin', 'guru'], true) ? $peran : '';
$status = $_GET['status'] ?? '';
$status = in_array($status, ['aktif', 'nonaktif'], true) ? $status : '';
$idSaya = (int) $_SESSION['user']['id'];

// jml_proses = berapa kali akun ini tercatat sebagai admin pemroses; ikut menentukan boleh-tidaknya dihapus.
$sql = 'SELECT u.id_user, u.nama, u.username, u.role, u.aktif, u.created_at,
               (SELECT COUNT(*) FROM peminjaman p WHERE p.id_user = u.id_user) AS jml_pinjam,
               (SELECT COUNT(*) FROM peminjaman p2 WHERE p2.id_admin = u.id_user)
             + (SELECT COUNT(*) FROM pengembalian g WHERE g.id_admin = u.id_user) AS jml_proses
        FROM users u
        WHERE 1 = 1';
$params = [];

if ($cari !== '') {
    $sql .= ' AND (u.nama LIKE :q1 OR u.username LIKE :q2)';
    $params['q1'] = $params['q2'] = '%' . $cari . '%';
}
if ($peran !== '') {
    $sql .= ' AND u.role = :peran';
    $params['peran'] = $peran;
}

if ($status !== '') {
    $sql .= ' AND u.aktif = :aktif';
    $params['aktif'] = $status === 'aktif' ? 1 : 0;
}

$sql .= ' ORDER BY u.aktif DESC, u.role, u.nama';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$daftar = $stmt->fetchAll();

layout_start('Data Pengguna', 'pengguna', 'admin');
echo flash_render();
?>

<section class="panel">
    <div class="toolbar">
        <form class="filters" method="get" action="pengguna.php">
            <label class="search-box">
                <?= icon('search') ?>
                <input type="search" name="q" value="<?= e($cari) ?>" placeholder="Cari nama atau username..." autocomplete="off">
            </label>
            <select name="peran" aria-label="Filter peran" onchange="this.form.submit()">
                <option value="">Semua peran</option>
                <option value="admin"<?= $peran === 'admin' ? ' selected' : '' ?>>Admin</option>
                <option value="guru"<?= $peran === 'guru' ? ' selected' : '' ?>>Guru</option>
            </select>
            <select name="status" aria-label="Filter status" onchange="this.form.submit()">
                <option value="">Semua status</option>
                <option value="aktif"<?= $status === 'aktif' ? ' selected' : '' ?>>Aktif</option>
                <option value="nonaktif"<?= $status === 'nonaktif' ? ' selected' : '' ?>>Nonaktif</option>
            </select>
            <button type="submit" class="btn-outline">Cari</button>
        </form>
        <a class="btn-solid" href="pengguna_form.php"><?= icon('plus') ?> Tambah Pengguna</a>
    </div>

    <p class="hint">
        Akun guru dibuat oleh admin di halaman ini. Tidak ada pendaftaran mandiri di halaman login.
        Akun yang sudah punya riwayat tidak bisa dihapus, tetapi bisa dinonaktifkan agar tidak bisa masuk.
    </p>

    <?php if (count($daftar) === 0): ?>
        <p class="empty">Tidak ada pengguna yang cocok.</p>
    <?php else: ?>
        <div class="table-wrap">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Nama</th>
                        <th>Username</th>
                        <th>Peran</th>
                        <th>Status</th>
                        <th>Peminjaman</th>
                        <th>Dibuat</th>
                        <th>Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($daftar as $row): ?>
                        <?php
                        $saya = (int) $row['id_user'] === $idSaya;
                        $aktif = (int) $row['aktif'] === 1;
                        $punyaRiwayat = ((int) $row['jml_pinjam'] + (int) $row['jml_proses']) > 0;
                        ?>
                        <tr<?= $aktif ? '' : ' class="is-nonaktif"' ?>>
                            <td data-label="Nama">
                                <strong><?= e($row['nama']) ?></strong>
                                <?php if ($saya): ?><small class="muted">Akun kamu</small><?php endif; ?>
                            </td>
                            <td data-label="Username"><?= e($row['username']) ?></td>
                            <td data-label="Peran">
                                <span class="badge <?= $row['role'] === 'admin' ? 'badge-selesai' : 'badge-disetujui' ?>">
                                    <?= $row['role'] === 'admin' ? 'Admin' : 'Guru' ?>
                                </span>
                            </td>
                            <td data-label="Status">
                                <span class="badge <?= $aktif ? 'badge-ada' : 'badge-ditolak' ?>">
                                    <?= $aktif ? 'Aktif' : 'Nonaktif' ?>
                                </span>
                            </td>
                            <td data-label="Peminjaman"><?= angka((int) $row['jml_pinjam']) ?></td>
                            <td data-label="Dibuat"><?= e(tgl_id($row['created_at'])) ?></td>
                            <td data-label="Aksi">
                                <div class="row-actions">
                                    <a class="btn-outline btn-sm" href="pengguna_form.php?id=<?= (int) $row['id_user'] ?>">Edit</a>
                                    <?php if (!$saya): ?>
                                        <form method="post" action="pengguna_status.php"
                                              <?php if ($aktif): ?>onsubmit="return confirm('Nonaktifkan akun ini? Pengguna tidak bisa masuk sampai diaktifkan lagi. Riwayat peminjaman tetap tersimpan.');"<?php endif; ?>>
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="id" value="<?= (int) $row['id_user'] ?>">
                                            <input type="hidden" name="aksi" value="<?= $aktif ? 'nonaktifkan' : 'aktifkan' ?>">
                                            <button type="submit" class="<?= $aktif ? 'btn-outline' : 'btn-solid' ?> btn-sm">
                                                <?= $aktif ? 'Nonaktifkan' : 'Aktifkan' ?>
                                            </button>
                                        </form>
                                    <?php endif; ?>
                                    <?php if (!$saya && !$punyaRiwayat): ?>
                                        <form method="post" action="pengguna_hapus.php"
                                              onsubmit="return confirm('Hapus pengguna ini? Tindakan tidak dapat dibatalkan.');">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="id" value="<?= (int) $row['id_user'] ?>">
                                            <button type="submit" class="btn-danger btn-sm">Hapus</button>
                                        </form>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<?php layout_end(); ?>
