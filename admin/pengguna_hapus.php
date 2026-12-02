<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_role('admin');

require_once __DIR__ . '/../config/koneksi.php';
require_once __DIR__ . '/../includes/form.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('pengguna.php');
}

if (!csrf_valid()) {
    flash_set('error', 'Permintaan tidak valid. Silakan coba lagi.');
    redirect('pengguna.php');
}

$id = (int) post_str('id');

if ($id === (int) $_SESSION['user']['id']) {
    flash_set('error', 'Akun yang sedang kamu pakai tidak bisa dihapus.');
    redirect('pengguna.php');
}

$stmt = $pdo->prepare('SELECT nama FROM users WHERE id_user = :id');
$stmt->execute(['id' => $id]);
$nama = $stmt->fetchColumn();

if ($nama === false) {
    flash_set('error', 'Pengguna tidak ditemukan.');
    redirect('pengguna.php');
}

// Pengguna yang sudah punya riwayat dipertahankan agar data peminjaman tidak rusak.
$stmt = $pdo->prepare(
    'SELECT (SELECT COUNT(*) FROM peminjaman WHERE id_user = :a OR id_admin = :b)
          + (SELECT COUNT(*) FROM pengembalian WHERE id_admin = :c)'
);
$stmt->execute(['a' => $id, 'b' => $id, 'c' => $id]);

if ((int) $stmt->fetchColumn() > 0) {
    flash_set('error', 'Pengguna "' . $nama . '" sudah punya riwayat peminjaman sehingga tidak dapat dihapus agar riwayatnya tidak rusak.');
    redirect('pengguna.php');
}

try {
    $pdo->prepare('DELETE FROM users WHERE id_user = :id')->execute(['id' => $id]);
} catch (Throwable $exception) {
    error_log('Hapus pengguna gagal: ' . $exception->getMessage());
    flash_set('error', 'Pengguna gagal dihapus. Silakan coba lagi.');
    redirect('pengguna.php');
}

flash_set('sukses', 'Pengguna "' . $nama . '" berhasil dihapus.');
redirect('pengguna.php');
