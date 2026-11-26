<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_role('guru');

require_once __DIR__ . '/../config/koneksi.php';
require_once __DIR__ . '/../includes/layout.php';
require_once __DIR__ . '/../includes/form.php';
require_once __DIR__ . '/../includes/upload.php';
require_once __DIR__ . '/../includes/peminjaman.php';

$idUser = (int) $_SESSION['user']['id'];
$hariIni = hari_ini_date();

/* ---------- Daftar barang yang bisa dipilih ---------- */

$baris = $pdo->query(
    'SELECT v.id_variasi, v.jenis_budaya, v.ukuran, v.stok_tersedia, v.stok_total,
            f.id_fasilitas, f.nama_fasilitas, f.merek, f.tipe, f.foto, k.nama_kategori
     FROM variasi_fasilitas v
     JOIN fasilitas f ON f.id_fasilitas = v.id_fasilitas
     JOIN kategori k ON k.id_kategori = f.id_kategori
     ORDER BY k.nama_kategori, f.nama_fasilitas, v.jenis_budaya, v.ukuran'
)->fetchAll();

$grup = [];
$variasiById = [];
foreach ($baris as $row) {
    $grup[(int) $row['id_fasilitas']][] = $row;
    $variasiById[(int) $row['id_variasi']] = $row;
}

/* ---------- Proses pengajuan ---------- */

$errors = [];
$tglPinjam = '';
$tglKembali = '';
$keperluan = '';
$qty = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $tglPinjam = post_str('tanggal_pinjam');
    $tglKembali = post_str('tanggal_kembali');
    $keperluan = post_str('keperluan');

    $kiriman = $_POST['qty'] ?? [];
    if (is_array($kiriman)) {
        foreach ($kiriman as $idVariasi => $jumlah) {
            if (is_scalar($jumlah) && ctype_digit(trim((string) $jumlah)) && (int) $jumlah > 0) {
                $qty[(int) $idVariasi] = (int) $jumlah;
            }
        }
    }

    if (!csrf_valid()) {
        $errors[] = 'Permintaan tidak valid. Silakan muat ulang halaman.';
    } else {
        $dPinjam = parse_tanggal($tglPinjam);
        $dKembali = parse_tanggal($tglKembali);

        if ($dPinjam === null || $dKembali === null) {
            $errors[] = 'Tanggal pinjam dan tanggal kembali wajib diisi dengan benar.';
        } else {
            if ($dPinjam < $hariIni) {
                $errors[] = 'Tanggal pinjam tidak boleh sebelum hari ini.';
            }
            if ($dKembali < $dPinjam) {
                $errors[] = 'Tanggal kembali tidak boleh sebelum tanggal pinjam.';
            }
            if ($dPinjam <= $dKembali && $dPinjam->modify('+30 days') < $dKembali) {
                $errors[] = 'Lama peminjaman maksimal 30 hari.';
            }
        }

        if ($keperluan === '' || mb_strlen($keperluan) > 500) {
            $errors[] = 'Keperluan wajib diisi (maksimal 500 karakter).';
        }

        if (count($qty) === 0) {
            $errors[] = 'Pilih minimal satu barang dengan jumlah lebih dari 0.';
        }
        foreach (array_keys($qty) as $idVariasi) {
            if (!isset($variasiById[$idVariasi])) {
                $errors[] = 'Ada barang yang tidak dikenali. Silakan muat ulang halaman.';
                break;
            }
        }
    }

    if (count($errors) === 0) {
        try {
            $pdo->beginTransaction();

            // Kunci baris stok agar dua guru tidak melewati batas stok bersamaan.
            $ids = array_keys($qty);
            sort($ids);
            $placeholder = implode(',', array_fill(0, count($ids), '?'));
            $stmt = $pdo->prepare(
                "SELECT id_variasi, stok_tersedia FROM variasi_fasilitas
                 WHERE id_variasi IN ($placeholder) ORDER BY id_variasi FOR UPDATE"
            );
            $stmt->execute($ids);
            $stokSekarang = [];
            foreach ($stmt->fetchAll() as $row) {
                $stokSekarang[(int) $row['id_variasi']] = (int) $row['stok_tersedia'];
            }

            foreach ($qty as $idVariasi => $jumlah) {
                $info = $variasiById[$idVariasi];
                $label = label_barang($info['nama_fasilitas'], $info['jenis_budaya'], $info['ukuran']);

                if (($stokSekarang[$idVariasi] ?? 0) < $jumlah) {
                    throw new DomainException(
                        "Stok $label tinggal " . ($stokSekarang[$idVariasi] ?? 0) . " unit, tidak cukup untuk $jumlah unit."
                    );
                }
            }

            $pdo->prepare(
                'INSERT INTO peminjaman (id_user, tanggal_pinjam, tanggal_kembali, keperluan)
                 VALUES (:user, :pinjam, :kembali, :keperluan)'
            )->execute([
                'user' => $idUser, 'pinjam' => $tglPinjam, 'kembali' => $tglKembali, 'keperluan' => $keperluan,
            ]);
            $idPeminjaman = (int) $pdo->lastInsertId();

            $detail = $pdo->prepare(
                'INSERT INTO detail_peminjaman (id_peminjaman, id_variasi, jumlah) VALUES (:p, :v, :j)'
            );
            foreach ($qty as $idVariasi => $jumlah) {
                $detail->execute(['p' => $idPeminjaman, 'v' => $idVariasi, 'j' => $jumlah]);
            }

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
?>

<section class="panel">
    <?php if (count($errors) > 0): ?>
        <div class="alert alert-error" role="alert">
            <?php foreach ($errors as $pesan): ?>
                <div><?= e($pesan) ?></div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <form method="post" action="ajukan.php">
        <?= csrf_field() ?>

        <div class="form-grid">
            <div class="field">
                <label for="tanggal_pinjam">Tanggal pinjam <span class="req">*</span></label>
                <input type="date" id="tanggal_pinjam" name="tanggal_pinjam" required
                       min="<?= e($hariIni->format('Y-m-d')) ?>" value="<?= e($tglPinjam) ?>">
            </div>

            <div class="field">
                <label for="tanggal_kembali">Tanggal kembali <span class="req">*</span></label>
                <input type="date" id="tanggal_kembali" name="tanggal_kembali" required
                       min="<?= e($hariIni->format('Y-m-d')) ?>" value="<?= e($tglKembali) ?>">
            </div>

            <div class="field field-full">
                <label for="keperluan">Keperluan <span class="req">*</span></label>
                <textarea id="keperluan" name="keperluan" maxlength="500" required
                          placeholder="mis. Presentasi kegiatan kelas XI IPA 2"><?= e($keperluan) ?></textarea>
            </div>
        </div>

        <h3 class="section-title">Pilih barang</h3>
        <p class="hint">Isi jumlah pada barang yang ingin dipinjam, biarkan 0 untuk yang tidak dipilih.
            Stok baru berkurang setelah admin menyetujui pengajuan.</p>

        <?php if (count($grup) === 0): ?>
            <p class="empty">Belum ada data fasilitas.</p>
        <?php endif; ?>

        <?php foreach ($grup as $daftar): ?>
            <?php
            $pertama = $daftar[0];
            $foto = foto_url($pertama['foto']);
            $detail = trim(((string) $pertama['merek']) . ' ' . ((string) $pertama['tipe']));
            ?>
            <div class="pick-group">
                <div class="pick-head">
                    <?php if ($foto !== null): ?>
                        <img class="thumb" src="<?= e($foto) ?>" alt="">
                    <?php else: ?>
                        <span class="thumb thumb-empty"><?= icon('box') ?></span>
                    <?php endif; ?>
                    <div>
                        <strong><?= e($pertama['nama_fasilitas']) ?></strong>
                        <small><?= e($pertama['nama_kategori']) ?><?= $detail !== '' ? ' · ' . e($detail) : '' ?></small>
                    </div>
                </div>

                <?php foreach ($daftar as $v): ?>
                    <?php
                    $idVariasi = (int) $v['id_variasi'];
                    $tersedia = (int) $v['stok_tersedia'];
                    $namaVariasi = trim(((string) $v['jenis_budaya']) . ' ' . ((string) $v['ukuran']));
                    ?>
                    <div class="pick-row<?= $tersedia <= 0 ? ' is-habis' : '' ?>">
                        <div class="pick-info">
                            <span><?= $namaVariasi !== '' ? e($namaVariasi) : 'Standar' ?></span>
                            <small><?= $tersedia > 0 ? angka($tersedia) . ' dari ' . angka((int) $v['stok_total']) . ' unit tersedia' : 'Stok habis' ?></small>
                        </div>
                        <input class="pick-qty" type="number" name="qty[<?= $idVariasi ?>]"
                               min="0" max="<?= $tersedia ?>" step="1"
                               value="<?= (int) ($qty[$idVariasi] ?? 0) ?>"
                               aria-label="Jumlah <?= e(label_barang($v['nama_fasilitas'], $v['jenis_budaya'], $v['ukuran'])) ?>"
                               <?= $tersedia <= 0 ? 'disabled' : '' ?>>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endforeach; ?>

        <div class="form-actions">
            <button type="submit" class="btn-solid">Kirim Pengajuan</button>
            <a class="btn-outline" href="dashboard.php">Batal</a>
        </div>
    </form>
</section>

<script>
(function () {
    var pinjam = document.getElementById('tanggal_pinjam');
    var kembali = document.getElementById('tanggal_kembali');
    pinjam.addEventListener('change', function () {
        if (pinjam.value) {
            kembali.min = pinjam.value;
            if (kembali.value && kembali.value < pinjam.value) { kembali.value = pinjam.value; }
        }
    });
})();
</script>

<?php layout_end(); ?>
