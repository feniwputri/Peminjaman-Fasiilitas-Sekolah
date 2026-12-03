<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_role('guru');

require_once __DIR__ . '/../config/koneksi.php';
require_once __DIR__ . '/../includes/form.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('pinjaman.php');
}

if (!csrf_valid()) {
    flash_set('error', 'Permintaan tidak valid. Silakan coba lagi.');
    redirect('pinjaman.php');
}

$id = (int) post_str('id');
$idUser = (int) $_SESSION['user']['id'];

try {
    $pdo->beginTransaction();

    // Kunci baris dulu (sama seperti persetujuan admin), lalu pastikan masih 'menunggu'.
    $stmt = $pdo->prepare('SELECT status FROM peminjaman WHERE id_peminjaman = :id AND id_user = :user FOR UPDATE');
    $stmt->execute(['id' => $id, 'user' => $idUser]);
    $status = $stmt->fetchColumn();

    if ($status === false) {
        throw new DomainException('Pengajuan tidak ditemukan.');
    }
    if ($status !== 'menunggu') {
        throw new DomainException('Pengajuan ini sudah diproses admin sehingga tidak bisa dibatalkan.');
    }

    // Stok baru dikurangi saat disetujui, jadi membatalkan pengajuan tidak menyentuh stok.
    $pdo->prepare("UPDATE peminjaman SET status = 'dibatalkan' WHERE id_peminjaman = :id")
        ->execute(['id' => $id]);

    $pdo->commit();
    flash_set('sukses', 'Pengajuan dibatalkan. Riwayatnya bisa dilihat di Riwayat Saya.');
} catch (Throwable $exception) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    if ($exception instanceof DomainException) {
        flash_set('error', $exception->getMessage());
    } else {
        error_log('Batalkan pengajuan gagal: ' . $exception->getMessage());
        flash_set('error', 'Pengajuan gagal dibatalkan. Silakan coba lagi.');
    }
}

redirect('pinjaman.php');
