<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_role('guru');

require_once __DIR__ . '/../config/koneksi.php';
require_once __DIR__ . '/../includes/layout.php';
require_once __DIR__ . '/../includes/peminjaman.php';

$rows = ambil_peminjaman_guru($pdo, (int) $_SESSION['user']['id'], ['selesai', 'ditolak', 'dibatalkan']);

layout_start('Riwayat Saya', 'riwayat', 'guru');
?>

<section class="panel">
    <header class="panel-head">
        <div>
            <h3>Riwayat Peminjaman</h3>
            <span class="panel-note">Pengajuan yang sudah selesai, ditolak, atau dibatalkan</span>
        </div>
    </header>

    <?= daftar_pinjaman_html($rows, 'Belum ada riwayat peminjaman.') ?>
</section>

<?php layout_end(); ?>
