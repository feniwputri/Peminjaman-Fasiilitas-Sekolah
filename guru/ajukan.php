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
$hariIni = hari_ini_date();

/* ---------- Daftar barang yang bisa dipilih ---------- */

['variasiById' => $variasiById, 'katalog' => $katalog] = katalog_barang($pdo);

/* ---------- Proses pengajuan ---------- */

$errors = [];
$input = ['tanggal_pinjam' => '', 'tanggal_kembali' => '', 'keperluan' => '', 'qty' => []];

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

            // Kunci baris stok agar dua guru tidak melewati batas stok bersamaan.
            kunci_dan_cek_stok($pdo, $input['qty'], $variasiById);

            $pdo->prepare(
                'INSERT INTO peminjaman (id_user, tanggal_pinjam, tanggal_kembali, keperluan)
                 VALUES (:user, :pinjam, :kembali, :keperluan)'
            )->execute([
                'user' => $idUser, 'pinjam' => $input['tanggal_pinjam'],
                'kembali' => $input['tanggal_kembali'], 'keperluan' => $input['keperluan'],
            ]);
            simpan_detail_pengajuan($pdo, (int) $pdo->lastInsertId(), $input['qty']);

            $pdo->commit();

            flash_set('sukses', 'Pengajuan berhasil dikirim. Tunggu persetujuan admin.');
            redirect('pinjaman.php');
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            if ($exception instanceof DomainException) {
                $errors[] = $exception->getMessage();
            } else {
                error_log('Ajukan peminjaman gagal: ' . $exception->getMessage());
                $errors[] = 'Pengajuan gagal disimpan. Silakan coba lagi.';
            }
        }
    }
}

layout_start('Ajukan Peminjaman', 'ajukan', 'guru');

form_pengajuan([
    'action'          => 'ajukan.php',
    'url_batal'       => 'dashboard.php',
    'label_kirim'     => 'Kirim Pengajuan',
    'info'            => '',
    'errors'          => $errors,
    'katalog'         => $katalog,
    'qty'             => $input['qty'],
    'tanggal_pinjam'  => $input['tanggal_pinjam'],
    'tanggal_kembali' => $input['tanggal_kembali'],
    'keperluan'       => $input['keperluan'],
    'hari_ini'        => $hariIni,
]);

layout_end();
