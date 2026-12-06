<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_role('admin');

require_once __DIR__ . '/../config/koneksi.php';
require_once __DIR__ . '/../includes/form.php';
require_once __DIR__ . '/../includes/peminjaman.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('peminjaman.php');
}

if (!csrf_valid()) {
    flash_set('error', 'Permintaan tidak valid. Muat ulang halaman, lalu coba lagi.');
    redirect('peminjaman.php');
}

$id = (int) post_str('id');
$aksi = post_str('aksi');
$catatan = post_str('catatan');
$versi = post_str('versi');
$idAdmin = (int) $_SESSION['user']['id'];

if (!in_array($aksi, ['setujui', 'tolak'], true) || $id <= 0) {
    flash_set('error', 'Aksi tidak dikenali. Muat ulang halaman, lalu coba lagi.');
    redirect('peminjaman.php');
}
if ($aksi === 'tolak' && $catatan === '') {
    flash_set('error', 'Isi alasan penolakan terlebih dahulu.');
    redirect('peminjaman.php');
}
if (mb_strlen($catatan) > 500) {
    flash_set('error', 'Alasan penolakan maksimal 500 karakter.');
    redirect('peminjaman.php');
}

try {
    $pdo->beginTransaction();

    $stmt = $pdo->prepare('SELECT status, diubah_at, tanggal_pinjam, tanggal_kembali FROM peminjaman WHERE id_peminjaman = :id FOR UPDATE');
    $stmt->execute(['id' => $id]);
    $baris = $stmt->fetch();

    if (!$baris || $baris['status'] !== 'menunggu') {
        throw new DomainException('Pengajuan sudah tidak tersedia atau telah diproses. Muat ulang halaman.');
    }

    // Guru boleh mengubah pengajuan selama masih menunggu. Bila isinya berubah sejak admin
    // membuka halaman, minta admin memeriksa ulang agar yang disetujui sama dengan yang dilihat.
    if ($versi !== (string) ($baris['diubah_at'] ?? '')) {
        throw new DomainException('Pengajuan diperbarui oleh guru. Periksa kembali sebelum memproses.');
    }

    if ($aksi === 'setujui') {
        // Cegah persetujuan untuk pengajuan yang tanggal mulai peminjamannya sudah lewat.
        $hariIni = (string) $pdo->query('SELECT CURDATE()')->fetchColumn();
        if ((string) $baris['tanggal_pinjam'] < $hariIni) {
            throw new DomainException('Tanggal mulai peminjaman sudah lewat. Minta guru mengajukan tanggal baru.');
        }

        $stmt = $pdo->prepare(
            'SELECT id_variasi, jumlah FROM detail_peminjaman
             WHERE id_peminjaman = :id ORDER BY id_variasi'
        );
        $stmt->execute(['id' => $id]);
        $items = $stmt->fetchAll();

        $kunci = $pdo->prepare(
            'SELECT v.stok_tersedia, v.stok_total, f.nama_fasilitas, v.jenis_budaya, v.ukuran
             FROM variasi_fasilitas v
             JOIN fasilitas f ON f.id_fasilitas = v.id_fasilitas
             WHERE v.id_variasi = :v FOR UPDATE'
        );
        // Hitung hanya peminjaman yang sudah disetujui dan tanggalnya bertabrakan.
        // Pengajuan berstatus menunggu sengaja tidak ikut dihitung.
        $cekPeriode = $pdo->prepare(
            "SELECT COALESCE(SUM(d.jumlah), 0)
             FROM peminjaman p
             JOIN detail_peminjaman d ON d.id_peminjaman = p.id_peminjaman
             WHERE d.id_variasi = :variasi
               AND p.status = 'disetujui'
               AND p.id_peminjaman <> :id
               AND p.tanggal_pinjam <= :tanggal_kembali
               AND p.tanggal_kembali >= :tanggal_pinjam"
        );
        $kurangi = $pdo->prepare(
            'UPDATE variasi_fasilitas SET stok_tersedia = stok_tersedia - :j WHERE id_variasi = :v'
        );

        foreach ($items as $item) {
            $kunci->execute(['v' => $item['id_variasi']]);
            $stok = $kunci->fetch();
            $jumlah = (int) $item['jumlah'];

            if (!$stok) {
                throw new DomainException('Data fasilitas tidak ditemukan. Muat ulang halaman.');
            }

            $cekPeriode->execute([
                'variasi' => $item['id_variasi'],
                'id' => $id,
                'tanggal_pinjam' => $baris['tanggal_pinjam'],
                'tanggal_kembali' => $baris['tanggal_kembali'],
            ]);
            $dipakaiPadaPeriode = (int) $cekPeriode->fetchColumn();
            $stokTotal = (int) $stok['stok_total'];
            if ($dipakaiPadaPeriode + $jumlah > $stokTotal) {
                throw new DomainException('STOK_TIDAK_CUKUP');
            }

            if ((int) $stok['stok_tersedia'] < $jumlah) {
                throw new DomainException('STOK_TIDAK_CUKUP');
            }

            $kurangi->execute(['j' => $jumlah, 'v' => $item['id_variasi']]);
        }

        $pdo->prepare(
            "UPDATE peminjaman
             SET status = 'disetujui', id_admin = :admin, tanggal_persetujuan = NOW(), catatan_admin = :catatan
             WHERE id_peminjaman = :id"
        )->execute([
            'admin' => $idAdmin, 'catatan' => $catatan === '' ? 'Pengajuan disetujui' : $catatan, 'id' => $id,
        ]);

        $pesan = 'Pengajuan disetujui dan stok sudah dikurangi.';
    } else {
        $pdo->prepare(
            "UPDATE peminjaman
             SET status = 'ditolak', id_admin = :admin, tanggal_persetujuan = NOW(), catatan_admin = :catatan
             WHERE id_peminjaman = :id"
        )->execute(['admin' => $idAdmin, 'catatan' => $catatan, 'id' => $id]);

        $pesan = 'Pengajuan ditolak.';
    }

    $pdo->commit();
    flash_set('sukses', $pesan);
} catch (Throwable $exception) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    if ($exception instanceof DomainException) {
        $pesanError = $exception->getMessage();
        if ($pesanError === 'STOK_TIDAK_CUKUP') {
            $periode = tgl_id($baris['tanggal_pinjam']) . '–' . tgl_id($baris['tanggal_kembali']);
            flash_set('peringatan_stok', 'Stok tidak mencukupi untuk periode ' . $periode . '.');
        } else {
            flash_set('error', $pesanError);
        }
    } else {
        error_log('Proses pengajuan gagal: ' . $exception->getMessage());
        flash_set('error', 'Pengajuan gagal diproses. Silakan coba lagi.');
    }
}

redirect('peminjaman.php');
