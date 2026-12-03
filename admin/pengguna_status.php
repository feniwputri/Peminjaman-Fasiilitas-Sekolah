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
$aksi = post_str('aksi');

if ($id <= 0 || !in_array($aksi, ['nonaktifkan', 'aktifkan'], true)) {
    flash_set('error', 'Aksi tidak dikenali.');
    redirect('pengguna.php');
}

// Admin yang sedang login selalu aktif, jadi selalu ada minimal satu admin aktif.
if ($id === (int) $_SESSION['user']['id']) {
    flash_set('error', 'Akun yang sedang kamu pakai tidak bisa dinonaktifkan.');
    redirect('pengguna.php');
}

try {
    $pdo->beginTransaction();

    // Kunci baris pengguna: pengajuan baru dari guru ini menunggu sampai proses ini selesai.
    $stmt = $pdo->prepare('SELECT nama, aktif FROM users WHERE id_user = :id FOR UPDATE');
    $stmt->execute(['id' => $id]);
    $pengguna = $stmt->fetch();

    if (!$pengguna) {
        throw new DomainException('Pengguna tidak ditemukan.');
    }

    $nama = (string) $pengguna['nama'];

    if ($aksi === 'nonaktifkan') {
        if ((int) $pengguna['aktif'] !== 1) {
            throw new DomainException('Akun "' . $nama . '" sudah nonaktif.');
        }

        // Pengajuan yang masih berjalan harus selesai dulu agar tidak ada barang yang "menggantung".
        $stmt = $pdo->prepare(
            "SELECT COUNT(*) FROM peminjaman WHERE id_user = :id AND status IN ('menunggu', 'disetujui')"
        );
        $stmt->execute(['id' => $id]);
        $berjalan = (int) $stmt->fetchColumn();

        if ($berjalan > 0) {
            throw new DomainException(
                'Akun "' . $nama . '" masih punya ' . $berjalan . ' pengajuan yang belum selesai '
                . '(menunggu atau sedang dipinjam). Proses atau tolak dulu, baru nonaktifkan.'
            );
        }

        $pdo->prepare('UPDATE users SET aktif = 0 WHERE id_user = :id')->execute(['id' => $id]);
        $pesan = 'Akun "' . $nama . '" dinonaktifkan. Riwayat peminjamannya tetap tersimpan.';
    } else {
        $pdo->prepare('UPDATE users SET aktif = 1 WHERE id_user = :id')->execute(['id' => $id]);
        $pesan = 'Akun "' . $nama . '" diaktifkan kembali.';
    }

    $pdo->commit();
    flash_set('sukses', $pesan);
} catch (Throwable $exception) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    if ($exception instanceof DomainException) {
        flash_set('error', $exception->getMessage());
    } else {
        error_log('Ubah status akun gagal: ' . $exception->getMessage());
        flash_set('error', 'Status akun gagal diubah. Silakan coba lagi.');
    }
}

redirect('pengguna.php');
