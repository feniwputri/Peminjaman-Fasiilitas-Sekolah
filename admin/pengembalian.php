<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_role('admin');

require_once __DIR__ . '/../config/koneksi.php';
require_once __DIR__ . '/../includes/layout.php';
require_once __DIR__ . '/../includes/form.php';
require_once __DIR__ . '/../includes/upload.php';
require_once __DIR__ . '/../includes/peminjaman.php';

$id = (int) ($_GET['id'] ?? 0);

$stmt = $pdo->prepare(
    "SELECT p.id_peminjaman, p.tanggal_pinjam, p.tanggal_kembali, p.keperluan, u.nama
     FROM peminjaman p
     JOIN users u ON u.id_user = p.id_user
     WHERE p.id_peminjaman = :id AND p.status = 'disetujui'"
);
$stmt->execute(['id' => $id]);
$peminjaman = $stmt->fetch();

if (!$peminjaman) {
    flash_set('error', 'Peminjaman tidak ditemukan atau sudah dikembalikan.');
    redirect('peminjaman.php?status=disetujui');
}

$items = ambil_detail_peminjaman($pdo, [$id])[$id] ?? [];
$idAdmin = (int) $_SESSION['user']['id'];

$errors = [];
$kondisi = [];
$catatanItem = [];
$catatanUmum = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $catatanUmum = post_str('catatan');

    if (!csrf_valid()) {
        $errors[] = 'Permintaan tidak valid. Silakan muat ulang halaman.';
    }
    if (mb_strlen($catatanUmum) > 500) {
        $errors[] = 'Catatan umum maksimal 500 karakter.';
    }

    $fotoTersimpan = [];   // id_detail => path
    $fileBaru = [];        // untuk dibersihkan bila transaksi gagal

    foreach ($items as $item) {
        $idDetail = (int) $item['id_detail'];
        $k = post_str('kondisi_' . $idDetail);
        $kondisi[$idDetail] = $k;
        $catatanItem[$idDetail] = post_str('catatan_' . $idDetail);

        if (!isset(KONDISI_LABEL[$k])) {
            $errors[] = 'Pilih kondisi untuk ' . $item['label'] . '.';
        }
        if (mb_strlen($catatanItem[$idDetail]) > 500) {
            $errors[] = 'Catatan untuk ' . $item['label'] . ' maksimal 500 karakter.';
        }

        $adaFile = (($_FILES['foto_' . $idDetail]['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE);
        if (in_array($k, ['rusak_ringan', 'rusak_berat'], true) && !$adaFile) {
            $errors[] = 'Foto bukti wajib dilampirkan untuk ' . $item['label'] . ' yang rusak.';
        }
    }

    if (count($errors) === 0) {
        try {
            foreach ($items as $item) {
                $idDetail = (int) $item['id_detail'];
                $path = simpan_foto($_FILES['foto_' . $idDetail] ?? [], 'pengembalian');
                if ($path !== null) {
                    $fotoTersimpan[$idDetail] = $path;
                    $fileBaru[] = $path;
                }
            }
        } catch (RuntimeException $exception) {
            $errors[] = $exception->getMessage();
        }
    }

    if (count($errors) === 0) {
        try {
            $pdo->beginTransaction();

            $stmt = $pdo->prepare('SELECT status FROM peminjaman WHERE id_peminjaman = :id FOR UPDATE');
            $stmt->execute(['id' => $id]);
            if ($stmt->fetchColumn() !== 'disetujui') {
                throw new DomainException('Peminjaman ini sudah dikembalikan sebelumnya.');
            }

            $pdo->prepare(
                'INSERT INTO pengembalian (id_peminjaman, id_admin, catatan) VALUES (:p, :a, :c)'
            )->execute(['p' => $id, 'a' => $idAdmin, 'c' => $catatanUmum === '' ? null : $catatanUmum]);
            $idPengembalian = (int) $pdo->lastInsertId();

            $simpanDetail = $pdo->prepare(
                'INSERT INTO detail_pengembalian (id_pengembalian, id_detail, kondisi, foto_bukti, catatan)
                 VALUES (:pg, :d, :k, :f, :c)'
            );
            $stokKembali = $pdo->prepare(
                'UPDATE variasi_fasilitas SET stok_tersedia = stok_tersedia + :j WHERE id_variasi = :v'
            );
            $stokKurang = $pdo->prepare(
                'UPDATE variasi_fasilitas SET stok_total = stok_total - :j WHERE id_variasi = :v'
            );

            foreach ($items as $item) {
                $idDetail = (int) $item['id_detail'];
                $k = $kondisi[$idDetail];
                $jumlah = (int) $item['jumlah'];

                $simpanDetail->execute([
                    'pg' => $idPengembalian,
                    'd'  => $idDetail,
                    'k'  => $k,
                    'f'  => $fotoTersimpan[$idDetail] ?? null,
                    'c'  => $catatanItem[$idDetail] === '' ? null : $catatanItem[$idDetail],
                ]);

                if ($k === 'baik' || $k === 'rusak_ringan') {
                    // Masih bisa dipakai: unit kembali ke stok tersedia.
                    $stokKembali->execute(['j' => $jumlah, 'v' => $item['id_variasi']]);
                } else {
                    // Rusak berat atau hilang: unit dikeluarkan dari stok total.
                    $stokKurang->execute(['j' => $jumlah, 'v' => $item['id_variasi']]);
                }
            }

            $pdo->prepare("UPDATE peminjaman SET status = 'selesai' WHERE id_peminjaman = :id")
                ->execute(['id' => $id]);

            $pdo->commit();

            flash_set('sukses', 'Pengembalian dari ' . $peminjaman['nama'] . ' berhasil dicatat.');
            redirect('peminjaman.php?status=disetujui');
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            foreach ($fileBaru as $path) {
                hapus_foto($path);
            }

            if ($exception instanceof DomainException) {
                $errors[] = $exception->getMessage();
            } else {
                error_log('Catat pengembalian gagal: ' . $exception->getMessage());
                $errors[] = 'Pengembalian gagal disimpan. Silakan coba lagi.';
            }
        }
    } else {
        foreach ($fotoTersimpan as $path) {
            hapus_foto($path);
        }
    }
}

layout_start('Proses Pengembalian', 'peminjaman', 'admin');
?>

<section class="panel">
    <header class="panel-head">
        <div>
            <h3><?= e($peminjaman['nama']) ?></h3>
            <span class="panel-note">
                Pinjam <?= e(tgl_id($peminjaman['tanggal_pinjam'])) ?> s/d <?= e(tgl_id($peminjaman['tanggal_kembali'])) ?>
                · <?= e($peminjaman['keperluan']) ?>
            </span>
        </div>
    </header>

    <?php if (count($errors) > 0): ?>
        <div class="alert alert-error" role="alert">
            <?php foreach ($errors as $pesan): ?>
                <div><?= e($pesan) ?></div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <form method="post" enctype="multipart/form-data" action="pengembalian.php?id=<?= $id ?>">
        <?= csrf_field() ?>

        <p class="hint">Cek kondisi tiap barang. Foto bukti wajib untuk barang rusak, opsional untuk barang yang baik,
            dan tidak perlu untuk barang yang hilang. Barang rusak berat atau hilang dikeluarkan dari stok total.</p>

        <?php foreach ($items as $item): ?>
            <?php
            $idDetail = (int) $item['id_detail'];
            $pilih = $kondisi[$idDetail] ?? 'baik';
            ?>
            <div class="pick-group">
                <div class="pick-head">
                    <?php $foto = foto_url($item['foto']); ?>
                    <?php if ($foto !== null): ?>
                        <img class="thumb" src="<?= e($foto) ?>" alt="">
                    <?php else: ?>
                        <span class="thumb thumb-empty"><?= icon('box') ?></span>
                    <?php endif; ?>
                    <div>
                        <strong><?= e($item['label']) ?></strong>
                        <small>Dipinjam <?= angka((int) $item['jumlah']) ?> unit</small>
                    </div>
                </div>

                <div class="kondisi-grid">
                    <div class="field">
                        <label for="kondisi_<?= $idDetail ?>">Kondisi</label>
                        <select id="kondisi_<?= $idDetail ?>" name="kondisi_<?= $idDetail ?>" required>
                            <?php foreach (KONDISI_LABEL as $nilai => $label): ?>
                                <option value="<?= e($nilai) ?>"<?= $pilih === $nilai ? ' selected' : '' ?>><?= e($label) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="field">
                        <label for="foto_<?= $idDetail ?>">Foto bukti</label>
                        <input type="file" id="foto_<?= $idDetail ?>" name="foto_<?= $idDetail ?>"
                               accept="image/jpeg,image/png,image/webp">
                    </div>

                    <div class="field field-full">
                        <label for="catatan_<?= $idDetail ?>">Catatan (opsional)</label>
                        <input type="text" id="catatan_<?= $idDetail ?>" name="catatan_<?= $idDetail ?>" maxlength="500"
                               value="<?= e($catatanItem[$idDetail] ?? '') ?>" placeholder="mis. layar laptop tergores">
                    </div>
                </div>
            </div>
        <?php endforeach; ?>

        <div class="field">
            <label for="catatan">Catatan umum (opsional)</label>
            <textarea id="catatan" name="catatan" maxlength="500"><?= e($catatanUmum) ?></textarea>
        </div>

        <div class="form-actions">
            <button type="submit" class="btn-solid">Simpan Pengembalian</button>
            <a class="btn-outline" href="peminjaman.php?status=disetujui">Batal</a>
        </div>
    </form>
</section>

<?php layout_end(); ?>
