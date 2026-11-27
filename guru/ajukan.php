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

$variasiById = [];
$katalog = [];
foreach ($baris as $row) {
    $idVariasi = (int) $row['id_variasi'];
    $variasiById[$idVariasi] = $row;

    $label = label_barang($row['nama_fasilitas'], $row['jenis_budaya'], $row['ukuran']);
    $katalog[] = [
        'id'       => $idVariasi,
        'label'    => $label,
        'kategori' => $row['nama_kategori'],
        'stok'     => (int) $row['stok_tersedia'],
        'foto'     => foto_url($row['foto']),
        'cari'     => mb_strtolower($label . ' ' . $row['nama_kategori'] . ' ' . $row['merek'] . ' ' . $row['tipe']),
    ];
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
        <p class="hint">Cari barang, lalu klik Tambah. Hanya barang yang ditambahkan yang diajukan.
            Stok baru berkurang setelah admin menyetujui pengajuan.</p>

        <div class="picker">
            <label class="search-box">
                <?= icon('search') ?>
                <input type="search" id="cariBarang" placeholder="Cari barang, mis. laptop atau pakaian tari..."
                       autocomplete="off" aria-label="Cari barang">
            </label>
            <ul class="picker-results" id="hasilCari" aria-live="polite"></ul>
        </div>

        <h4 class="section-title">Barang dipilih <span class="muted" id="jumlahDipilih"></span></h4>
        <ul class="chosen-list" id="daftarDipilih"></ul>

        <div class="form-actions">
            <button type="submit" class="btn-solid">Kirim Pengajuan</button>
            <a class="btn-outline" href="dashboard.php">Batal</a>
        </div>
    </form>
</section>

<script type="application/json" id="dataKatalog"><?= json_encode($katalog, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
<script type="application/json" id="dataAwal"><?= json_encode((object) $qty, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
<script>
(function () {
    var katalog = JSON.parse(document.getElementById('dataKatalog').textContent);
    var dipilih = {};
    var awal = JSON.parse(document.getElementById('dataAwal').textContent);
    var inputCari = document.getElementById('cariBarang');
    var hasil = document.getElementById('hasilCari');
    var daftar = document.getElementById('daftarDipilih');
    var jumlahEl = document.getElementById('jumlahDipilih');

    Object.keys(awal).forEach(function (id) { dipilih[id] = parseInt(awal[id], 10) || 1; });

    function el(tag, kelas, teks) {
        var e = document.createElement(tag);
        if (kelas) { e.className = kelas; }
        if (teks !== undefined) { e.textContent = teks; }
        return e;
    }

    function thumb(item) {
        if (item.foto) {
            var img = el('img', 'thumb');
            img.src = item.foto; img.alt = '';
            return img;
        }
        return el('span', 'thumb thumb-empty', '');
    }

    function cariLagi() {
        var kata = inputCari.value.trim().toLowerCase();
        var cocok = katalog.filter(function (i) { return kata === '' || i.cari.indexOf(kata) !== -1; });
        hasil.innerHTML = '';

        if (cocok.length === 0) {
            hasil.appendChild(el('li', 'picker-empty', 'Barang tidak ditemukan.'));
            return;
        }

        cocok.slice(0, 30).forEach(function (item) {
            var li = el('li', 'picker-item' + (item.stok <= 0 ? ' is-habis' : ''));
            var info = el('div', 'pick-info');
            info.appendChild(el('span', '', item.label));
            info.appendChild(el('small', '', item.kategori + ' · ' + (item.stok > 0 ? item.stok + ' tersedia' : 'stok habis')));

            var tombol = el('button', 'btn-outline btn-sm', dipilih[item.id] ? 'Ditambahkan' : 'Tambah');
            tombol.type = 'button';
            tombol.disabled = item.stok <= 0 || !!dipilih[item.id];
            tombol.addEventListener('click', function () {
                dipilih[item.id] = 1;
                gambarDipilih();
                cariLagi();
            });

            li.appendChild(thumb(item)); li.appendChild(info); li.appendChild(tombol);
            hasil.appendChild(li);
        });
    }

    function gambarDipilih() {
        daftar.innerHTML = '';
        var ids = Object.keys(dipilih);
        jumlahEl.textContent = ids.length ? '(' + ids.length + ')' : '';

        if (!ids.length) {
            daftar.appendChild(el('li', 'picker-empty', 'Belum ada barang dipilih.'));
            return;
        }

        ids.forEach(function (id) {
            var item = katalog.filter(function (i) { return String(i.id) === String(id); })[0];
            if (!item) { delete dipilih[id]; return; }

            var li = el('li', 'chosen-item');
            var info = el('div', 'pick-info');
            info.appendChild(el('span', '', item.label));
            info.appendChild(el('small', '', 'Maksimal ' + item.stok + ' unit'));

            var qty = el('input', 'pick-qty');
            qty.type = 'number'; qty.name = 'qty[' + item.id + ']';
            qty.min = 1; qty.max = item.stok; qty.step = 1; qty.required = true;
            qty.value = Math.min(dipilih[id], item.stok);
            qty.setAttribute('aria-label', 'Jumlah ' + item.label);
            qty.addEventListener('input', function () { dipilih[id] = parseInt(qty.value, 10) || 1; });

            var hapus = el('button', 'btn-danger btn-sm', 'Hapus');
            hapus.type = 'button';
            hapus.addEventListener('click', function () {
                delete dipilih[id];
                gambarDipilih();
                cariLagi();
            });

            li.appendChild(thumb(item)); li.appendChild(info); li.appendChild(qty); li.appendChild(hapus);
            daftar.appendChild(li);
        });
    }

    inputCari.addEventListener('input', cariLagi);
    inputCari.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); } });
    gambarDipilih();
    cariLagi();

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
