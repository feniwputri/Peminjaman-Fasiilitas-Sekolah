<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_role('admin');

require_once __DIR__ . '/../config/koneksi.php';
require_once __DIR__ . '/../includes/form.php';
require_once __DIR__ . '/../includes/upload.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('fasilitas.php');
}

if (!csrf_valid()) {
    flash_set('error', 'Permintaan tidak valid. Silakan coba lagi.');
    redirect('fasilitas.php');
}

$id = (int) post_str('id');

$stmt = $pdo->prepare('SELECT nama_fasilitas, foto FROM fasilitas WHERE id_fasilitas = :id');
$stmt->execute(['id' => $id]);
$fasilitas = $stmt->fetch();

if (!$fasilitas) {
    flash_set('error', 'Data fasilitas tidak ditemukan.');
    redirect('fasilitas.php');
}

// Fasilitas yang pernah dipinjam dipertahankan agar riwayat tidak rusak.
$stmt = $pdo->prepare(
    'SELECT COUNT(*)
     FROM detail_peminjaman d
     JOIN variasi_fasilitas v ON v.id_variasi = d.id_variasi
     WHERE v.id_fasilitas = :id'
);
$stmt->execute(['id' => $id]);

if ((int) $stmt->fetchColumn() > 0) {
    flash_set('error', 'Fasilitas "' . $fasilitas['nama_fasilitas'] . '" sudah pernah dipinjam sehingga tidak dapat dihapus. '
        . 'Ubah stok menjadi 0 bila sudah tidak dipakai.');
    redirect('fasilitas.php');
}

try {
    $pdo->beginTransaction();
    $pdo->prepare('DELETE FROM variasi_fasilitas WHERE id_fasilitas = :id')->execute(['id' => $id]);
    $pdo->prepare('DELETE FROM fasilitas WHERE id_fasilitas = :id')->execute(['id' => $id]);
    $pdo->commit();
} catch (Throwable $exception) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('Hapus fasilitas gagal: ' . $exception->getMessage());
    flash_set('error', 'Fasilitas gagal dihapus. Silakan coba lagi.');
    redirect('fasilitas.php');
}

hapus_foto($fasilitas['foto']);
flash_set('sukses', 'Fasilitas "' . $fasilitas['nama_fasilitas'] . '" berhasil dihapus.');
redirect('fasilitas.php');
