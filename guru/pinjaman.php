<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_role('guru');

require_once __DIR__ . '/../config/koneksi.php';
require_once __DIR__ . '/../includes/layout.php';
require_once __DIR__ . '/../includes/peminjaman.php';

$rows = ambil_peminjaman_guru($pdo, (int) $_SESSION['user']['id'], ['menunggu', 'disetujui']);

layout_start('Pinjaman Saya', 'pinjaman', 'guru');
echo flash_render();
?>

<section class="panel">
    <header class="panel-head">
        <div>
            <h3>Pengajuan Aktif</h3>
            <span class="panel-note">Menunggu persetujuan atau sedang dipinjam</span>
        </div>
        <a class="btn-solid btn-sm" href="ajukan.php"><?= icon('plus') ?> Ajukan Baru</a>
    </header>

    <?= daftar_pinjaman_html($rows, 'Tidak ada pengajuan aktif. Klik "Ajukan Baru" untuk meminjam fasilitas.') ?>
</section>

<?php layout_end(); ?>
