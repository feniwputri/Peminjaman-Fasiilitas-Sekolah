<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_role('guru');

require_once __DIR__ . '/../config/koneksi.php';
require_once __DIR__ . '/../includes/layout.php';
require_once __DIR__ . '/../includes/form.php';
require_once __DIR__ . '/../includes/peminjaman.php';
require_once __DIR__ . '/../includes/pengajuan_form.php';

$idUser = (int) $_SESSION['user']['id'];
$idPeminjaman = (int) ($_GET['id'] ?? 0);
$hariIni = hari_ini_date();

/* ---------- Pengajuan harus milik guru ini dan masih menunggu ---------- */

$stmt = $pdo->prepare(
    'SELECT id_peminjaman, tanggal_pinjam, tanggal_kembali, keperluan, status
     FROM peminjaman WHERE id_peminjaman = :id AND id_user = :user'
);
$stmt->execute(['id' => $idPeminjaman, 'user' => $idUser]);
$pengajuan = $stmt->fetch();

if (!$pengajuan) {
    flash_set('error', 'Pengajuan tidak ditemukan.');
    redirect('pinjaman.php');
}
if ($pengajuan['status'] !== 'menunggu') {
    flash_set('error', $pengajuan['status'] === 'dibatalkan'
        ? 'Pengajuan ini sudah dibatalkan sehingga tidak bisa diubah.'
        : 'Pengajuan ini sudah diproses admin sehingga tidak bisa diubah. Silakan ajukan baru bila perlu.');
    redirect('pinjaman.php');
}

['variasiById' => $variasiById, 'katalog' => $katalog] = katalog_barang($pdo);

/* ---------- Nilai awal form: isi pengajuan yang tersimpan ---------- */

$qtyTersimpan = [];
$stmt = $pdo->prepare('SELECT id_variasi, jumlah FROM detail_peminjaman WHERE id_peminjaman = :id');
$stmt->execute(['id' => $idPeminjaman]);
foreach ($stmt->fetchAll() as $row) {
    $qtyTersimpan[(int) $row['id_variasi']] = (int) $row['jumlah'];
}

$errors = [];
$input = [
    'tanggal_pinjam'  => (string) $pengajuan['tanggal_pinjam'],
    'tanggal_kembali' => (string) $pengajuan['tanggal_kembali'],
    'keperluan'       => (string) $pengajuan['keperluan'],
    'qty'             => $qtyTersimpan,
];

/* ---------- Simpan perubahan ---------- */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $input = baca_input_pengajuan();

    if (!csrf_valid()) {
        $errors[] = 'Permintaan tidak valid. Silakan muat ulang halaman.';
    } else {
        $errors = validasi_pengajuan($input, $variasiById, $hariIni);
    }

    if (count($errors) === 0) {
        try {
            $pdo->beginTransaction();

            // Kunci pengajuan lebih dulu (urutan yang sama dengan persetujuan admin),
            // lalu pastikan statusnya masih 'menunggu' di dalam transaksi.
            $stmt = $pdo->prepare(
                'SELECT status FROM peminjaman WHERE id_peminjaman = :id AND id_user = :user FOR UPDATE'
            );
            $stmt->execute(['id' => $idPeminjaman, 'user' => $idUser]);

            if ($stmt->fetchColumn() !== 'menunggu') {
                throw new PengajuanSudahDiproses(
                    'Pengajuan ini sudah diproses admin sehingga tidak bisa diubah. Silakan ajukan baru bila perlu.'
                );
            }

            kunci_dan_cek_stok($pdo, $input['qty'], $variasiById);

            $pdo->prepare(
                'UPDATE peminjaman
                 SET tanggal_pinjam = :pinjam, tanggal_kembali = :kembali, keperluan = :keperluan, diubah_at = NOW()
                 WHERE id_peminjaman = :id'
            )->execute([
                'pinjam' => $input['tanggal_pinjam'], 'kembali' => $input['tanggal_kembali'],
                'keperluan' => $input['keperluan'], 'id' => $idPeminjaman,
            ]);

            // Stok belum dikurangi selama menunggu, jadi daftar barang cukup diganti.
            $pdo->prepare('DELETE FROM detail_peminjaman WHERE id_peminjaman = :id')
                ->execute(['id' => $idPeminjaman]);
            simpan_detail_pengajuan($pdo, $idPeminjaman, $input['qty']);

            $pdo->commit();

            flash_set('sukses', 'Pengajuan berhasil diperbarui. Admin akan memeriksa versi terbaru.');
            redirect('pinjaman.php');
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            if ($exception instanceof PengajuanSudahDiproses) {
                flash_set('error', $exception->getMessage());
                redirect('pinjaman.php');
            }

            if ($exception instanceof DomainException) {
                $errors[] = $exception->getMessage();
            } else {
                error_log('Ubah pengajuan gagal: ' . $exception->getMessage());
                $errors[] = 'Perubahan gagal disimpan. Silakan coba lagi.';
            }
        }
    }
}

layout_start('Ubah Pengajuan', 'pinjaman', 'guru');

form_pengajuan([
    'action'          => 'ajukan_edit.php?id=' . $idPeminjaman,
    'url_batal'       => 'pinjaman.php',
    'label_kirim'     => 'Simpan Perubahan',
    'info'            => 'Kamu sedang mengubah pengajuan yang masih menunggu persetujuan. '
                         . 'Setelah admin memprosesnya, pengajuan tidak bisa diubah lagi.',
    'errors'          => $errors,
    'katalog'         => $katalog,
    'qty'             => $input['qty'],
    'tanggal_pinjam'  => $input['tanggal_pinjam'],
    'tanggal_kembali' => $input['tanggal_kembali'],
    'keperluan'       => $input['keperluan'],
    'hari_ini'        => $hariIni,
]);

layout_end();
