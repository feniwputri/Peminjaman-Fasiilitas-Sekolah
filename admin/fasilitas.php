<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_role('admin');

require_once __DIR__ . '/../config/koneksi.php';
require_once __DIR__ . '/../includes/layout.php';
require_once __DIR__ . '/../includes/form.php';
require_once __DIR__ . '/../includes/upload.php';

$cari = isset($_GET['q']) ? trim((string) $_GET['q']) : '';
$idKategori = (int) ($_GET['kategori'] ?? 0);

$kategoriList = $pdo->query(
    'SELECT id_kategori, nama_kategori FROM kategori ORDER BY nama_kategori'
)->fetchAll();

$sql = 'SELECT f.id_fasilitas, f.nama_fasilitas, f.merek, f.tipe, f.foto, k.nama_kategori,
               COUNT(v.id_variasi) AS jml_variasi,
               COALESCE(SUM(v.stok_total), 0) AS total,
               COALESCE(SUM(v.stok_tersedia), 0) AS tersedia,
               GROUP_CONCAT(DISTINCT v.jenis_budaya ORDER BY v.jenis_budaya SEPARATOR ", ") AS budaya
        FROM fasilitas f
        JOIN kategori k ON k.id_kategori = f.id_kategori
        LEFT JOIN variasi_fasilitas v ON v.id_fasilitas = f.id_fasilitas
        WHERE 1 = 1';
$params = [];

if ($cari !== '') {
    $sql .= ' AND (f.nama_fasilitas LIKE :q1 OR f.merek LIKE :q2 OR f.tipe LIKE :q3)';
    $params['q1'] = $params['q2'] = $params['q3'] = '%' . $cari . '%';
}
if ($idKategori > 0) {
    $sql .= ' AND f.id_kategori = :kat';
    $params['kat'] = $idKategori;
}

$sql .= ' GROUP BY f.id_fasilitas, f.nama_fasilitas, f.merek, f.tipe, f.foto, k.nama_kategori
          ORDER BY k.nama_kategori, f.nama_fasilitas, budaya';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$daftar = $stmt->fetchAll();

layout_start('Data Fasilitas', 'fasilitas', 'admin');
echo flash_render();
?>

<section class="panel">
    <div class="toolbar">
        <form class="filters" method="get" action="fasilitas.php">
            <label class="search-box">
                <?= icon('search') ?>
                <input type="search" name="q" value="<?= e($cari) ?>" placeholder="Cari nama, merek, atau tipe..." autocomplete="off">
            </label>
            <select name="kategori" aria-label="Filter kategori" onchange="this.form.submit()">
                <option value="0">Semua kategori</option>
                <?php foreach ($kategoriList as $k): ?>
                    <option value="<?= (int) $k['id_kategori'] ?>"<?= $idKategori === (int) $k['id_kategori'] ? ' selected' : '' ?>>
                        <?= e($k['nama_kategori']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <button type="submit" class="btn-outline">Cari</button>
        </form>
        <a class="btn-solid" href="fasilitas_form.php"><?= icon('plus') ?> Tambah Fasilitas</a>
    </div>

    <?php if (count($daftar) === 0): ?>
        <p class="empty">Tidak ada fasilitas yang cocok.</p>
    <?php else: ?>
        <div class="table-wrap">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Foto</th>
                        <th>Fasilitas</th>
                        <th>Kategori</th>
                        <th>Variasi</th>
                        <th>Stok</th>
                        <th>Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($daftar as $row): ?>
                        <?php
                        $judul = $row['nama_fasilitas'];
                        if ($row['budaya'] !== null && $row['budaya'] !== '') {
                            $judul .= ' ' . $row['budaya'];
                        }
                        $detail = trim(((string) $row['merek']) . ' ' . ((string) $row['tipe']));
                        $foto = foto_url($row['foto']);
                        ?>
                        <tr>
                            <td data-label="Foto" class="cell-foto">
                                <?php if ($foto !== null): ?>
                                    <img class="thumb" src="<?= e($foto) ?>" alt="Foto <?= e($judul) ?>">
                                <?php else: ?>
                                    <span class="thumb thumb-empty" title="Belum ada foto"><?= icon('box') ?></span>
                                <?php endif; ?>
                            </td>
                            <td data-label="Fasilitas">
                                <strong><?= e($judul) ?></strong>
                                <?php if ($detail !== ''): ?><small class="muted"><?= e($detail) ?></small><?php endif; ?>
                            </td>
                            <td data-label="Kategori"><?= e($row['nama_kategori']) ?></td>
                            <td data-label="Variasi"><?= angka((int) $row['jml_variasi']) ?></td>
                            <td data-label="Stok">
                                <strong><?= angka((int) $row['tersedia']) ?></strong> / <?= angka((int) $row['total']) ?>
                            </td>
                            <td data-label="Aksi">
                                <div class="row-actions">
                                    <a class="btn-outline btn-sm" href="fasilitas_form.php?id=<?= (int) $row['id_fasilitas'] ?>">Edit</a>
                                    <form method="post" action="fasilitas_hapus.php"
                                          onsubmit="return confirm('Hapus fasilitas ini? Tindakan tidak dapat dibatalkan.');">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="id" value="<?= (int) $row['id_fasilitas'] ?>">
                                        <button type="submit" class="btn-danger btn-sm">Hapus</button>
                                    </form>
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
