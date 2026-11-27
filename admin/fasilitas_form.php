<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_role('admin');

require_once __DIR__ . '/../config/koneksi.php';
require_once __DIR__ . '/../includes/layout.php';
require_once __DIR__ . '/../includes/form.php';
require_once __DIR__ . '/../includes/upload.php';

/** Ambil nilai string dari array input ber-indeks (v_id[], v_stok[], dst). */
function nilai_baris(mixed $sumber, int|string $i): string
{
    if (!is_array($sumber)) {
        return '';
    }
    $nilai = $sumber[$i] ?? '';

    return is_scalar($nilai) ? trim((string) $nilai) : '';
}

/** HTML satu baris variasi (dipakai untuk data lama, data kiriman, dan template JS). */
function baris_variasi(array $v): string
{
    ob_start();
    ?>
    <div class="variasi-row">
        <input type="hidden" name="v_id[]" value="<?= (int) $v['vid'] ?>">
        <div class="field field-budaya">
            <label>Jenis / budaya</label>
            <input type="text" name="v_budaya[]" maxlength="100" value="<?= e($v['budaya']) ?>"
                   placeholder="mis. Melayu">
        </div>
        <div class="field field-ukuran">
            <label>Ukuran</label>
            <input type="text" name="v_ukuran[]" maxlength="20" value="<?= e($v['ukuran']) ?>"
                   placeholder="mis. M">
        </div>
        <div class="field field-stok">
            <label>Stok total</label>
            <input type="number" name="v_stok[]" min="<?= (int) $v['dipinjam'] ?>" max="100000" required
                   value="<?= e((string) $v['stok']) ?>" placeholder="0">
        </div>
        <?php if ((int) $v['vid'] === 0): ?>
            <button type="button" class="icon-btn" data-hapus-variasi aria-label="Hapus variasi" title="Hapus variasi">
                <?= icon('x') ?>
            </button>
        <?php endif; ?>
        <?php if ((int) $v['dipinjam'] > 0): ?>
            <p class="info-dipinjam">
                Sedang dipinjam <?= angka((int) $v['dipinjam']) ?> unit, jadi stok total minimal <?= angka((int) $v['dipinjam']) ?>.
            </p>
        <?php endif; ?>
    </div>
    <?php
    return (string) ob_get_clean();
}

$id = (int) ($_GET['id'] ?? 0);
$edit = $id > 0;

$kategoriList = $pdo->query(
    'SELECT id_kategori, nama_kategori FROM kategori ORDER BY nama_kategori'
)->fetchAll();

$fasilitas = [
    'id_kategori'    => 0,
    'nama_fasilitas' => '',
    'merek'          => '',
    'tipe'           => '',
    'deskripsi'      => '',
    'foto'           => null,
];
$variasiDb = [];

if ($edit) {
    $stmt = $pdo->prepare('SELECT * FROM fasilitas WHERE id_fasilitas = :id');
    $stmt->execute(['id' => $id]);
    $row = $stmt->fetch();

    if (!$row) {
        flash_set('error', 'Data fasilitas tidak ditemukan.');
        redirect('fasilitas.php');
    }
    $fasilitas = $row;

    $stmt = $pdo->prepare('SELECT * FROM variasi_fasilitas WHERE id_fasilitas = :id ORDER BY id_variasi');
    $stmt->execute(['id' => $id]);
    foreach ($stmt->fetchAll() as $v) {
        $variasiDb[(int) $v['id_variasi']] = $v;
    }
}

$fotoLama = $fasilitas['foto'];
$errors = [];
$variasiForm = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_valid()) {
        $errors[] = 'Permintaan tidak valid. Silakan muat ulang halaman.';
    } else {
        $fasilitas['id_kategori'] = (int) post_str('id_kategori');
        $fasilitas['nama_fasilitas'] = post_str('nama_fasilitas');
        $fasilitas['merek'] = post_str('merek');
        $fasilitas['tipe'] = post_str('tipe');
        $fasilitas['deskripsi'] = post_str('deskripsi');

        $kategoriAda = array_filter(
            $kategoriList,
            static fn(array $k): bool => (int) $k['id_kategori'] === $fasilitas['id_kategori']
        );
        if (count($kategoriAda) === 0) {
            $errors[] = 'Pilih kategori fasilitas.';
        }
        if ($fasilitas['nama_fasilitas'] === '' || mb_strlen($fasilitas['nama_fasilitas']) > 150) {
            $errors[] = 'Nama fasilitas wajib diisi (maksimal 150 karakter).';
        }
        if (mb_strlen($fasilitas['merek']) > 100 || mb_strlen($fasilitas['tipe']) > 100) {
            $errors[] = 'Merek dan tipe maksimal 100 karakter.';
        }

        // ---- Variasi ----
        $kunciSudahAda = [];
        $idDipakai = [];
        $daftarId = $_POST['v_id'] ?? [];
        $jumlahBaris = is_array($daftarId) ? count($daftarId) : 0;

        for ($i = 0; $i < $jumlahBaris; $i++) {
            $vid = (int) nilai_baris($daftarId, $i);
            $budaya = nilai_baris($_POST['v_budaya'] ?? [], $i);
            $ukuran = nilai_baris($_POST['v_ukuran'] ?? [], $i);
            $stokMentah = nilai_baris($_POST['v_stok'] ?? [], $i);

            if ($vid === 0 && $budaya === '' && $ukuran === '' && $stokMentah === '') {
                continue; // baris kosong diabaikan
            }

            $nomor = count($variasiForm) + 1;
            $dipinjam = 0;

            if ($vid > 0) {
                if (!isset($variasiDb[$vid]) || isset($idDipakai[$vid])) {
                    $errors[] = "Variasi ke-$nomor tidak valid.";
                    continue;
                }
                $idDipakai[$vid] = true;
                $dipinjam = (int) $variasiDb[$vid]['stok_total'] - (int) $variasiDb[$vid]['stok_tersedia'];
            }

            if (!ctype_digit($stokMentah) || (int) $stokMentah > 100000) {
                $errors[] = "Stok variasi ke-$nomor harus berupa angka 0 sampai 100.000.";
                $stok = 0;
            } else {
                $stok = (int) $stokMentah;
                if ($stok < $dipinjam) {
                    $errors[] = "Stok variasi ke-$nomor tidak boleh di bawah jumlah yang sedang dipinjam ($dipinjam unit).";
                }
            }
            if (mb_strlen($budaya) > 100 || mb_strlen($ukuran) > 20) {
                $errors[] = "Jenis/budaya maksimal 100 karakter dan ukuran maksimal 20 karakter (variasi ke-$nomor).";
            }

            $kunci = mb_strtolower($budaya) . '|' . mb_strtolower($ukuran);
            if (isset($kunciSudahAda[$kunci])) {
                $errors[] = "Variasi ke-$nomor sama dengan variasi sebelumnya (jenis/budaya dan ukuran kembar).";
            }
            $kunciSudahAda[$kunci] = true;

            $variasiForm[] = [
                'vid'      => $vid,
                'budaya'   => $budaya,
                'ukuran'   => $ukuran,
                'stok'     => $stokMentah,
                'dipinjam' => $dipinjam,
            ];
        }

        if (count($variasiForm) === 0) {
            $errors[] = 'Minimal satu variasi/stok harus diisi. Barang tanpa variasi cukup isi stok saja.';
        }

        // ---- Foto (opsional) ----
        $fotoBaru = null;
        if (count($errors) === 0) {
            try {
                $fotoBaru = simpan_foto($_FILES['foto'] ?? [], 'fasilitas');
            } catch (RuntimeException $exception) {
                $errors[] = $exception->getMessage();
            }
        }

        // ---- Simpan ----
        if (count($errors) === 0) {
            $hapusFoto = $edit && isset($_POST['hapus_foto']);
            $fotoFinal = $fotoBaru ?? ($hapusFoto ? null : $fotoLama);

            try {
                $pdo->beginTransaction();

                $nilai = [
                    'kat'  => $fasilitas['id_kategori'],
                    'nama' => $fasilitas['nama_fasilitas'],
                    'merek' => $fasilitas['merek'] === '' ? null : $fasilitas['merek'],
                    'tipe' => $fasilitas['tipe'] === '' ? null : $fasilitas['tipe'],
                    'desk' => $fasilitas['deskripsi'] === '' ? null : $fasilitas['deskripsi'],
                    'foto' => $fotoFinal,
                ];

                if ($edit) {
                    $pdo->prepare(
                        'UPDATE fasilitas
                         SET id_kategori = :kat, nama_fasilitas = :nama, merek = :merek,
                             tipe = :tipe, deskripsi = :desk, foto = :foto
                         WHERE id_fasilitas = :id'
                    )->execute($nilai + ['id' => $id]);
                } else {
                    $pdo->prepare(
                        'INSERT INTO fasilitas (id_kategori, nama_fasilitas, merek, tipe, deskripsi, foto)
                         VALUES (:kat, :nama, :merek, :tipe, :desk, :foto)'
                    )->execute($nilai);
                    $id = (int) $pdo->lastInsertId();
                }

                $cek = $pdo->prepare(
                    'SELECT stok_total, stok_tersedia FROM variasi_fasilitas
                     WHERE id_variasi = :v AND id_fasilitas = :f FOR UPDATE'
                );
                $ubah = $pdo->prepare(
                    'UPDATE variasi_fasilitas
                     SET jenis_budaya = :budaya, ukuran = :ukuran, stok_total = :total, stok_tersedia = :tersedia
                     WHERE id_variasi = :v AND id_fasilitas = :f'
                );
                $tambah = $pdo->prepare(
                    'INSERT INTO variasi_fasilitas (id_fasilitas, jenis_budaya, ukuran, stok_total, stok_tersedia)
                     VALUES (:f, :budaya, :ukuran, :total, :tersedia)'
                );

                foreach ($variasiForm as $baris) {
                    $budaya = $baris['budaya'] === '' ? null : $baris['budaya'];
                    $ukuran = $baris['ukuran'] === '' ? null : $baris['ukuran'];
                    $stok = (int) $baris['stok'];

                    if ($baris['vid'] > 0) {
                        // Baca ulang dengan kunci baris agar tidak bentrok dengan persetujuan yang sedang berjalan.
                        $cek->execute(['v' => $baris['vid'], 'f' => $id]);
                        $lama = $cek->fetch();
                        if (!$lama) {
                            throw new DomainException('Variasi tidak ditemukan.');
                        }

                        $dipinjam = (int) $lama['stok_total'] - (int) $lama['stok_tersedia'];
                        if ($stok < $dipinjam) {
                            throw new DomainException(
                                "Stok tidak boleh di bawah jumlah yang sedang dipinjam ($dipinjam unit)."
                            );
                        }

                        $ubah->execute([
                            'budaya' => $budaya, 'ukuran' => $ukuran, 'total' => $stok,
                            'tersedia' => $stok - $dipinjam, 'v' => $baris['vid'], 'f' => $id,
                        ]);
                    } else {
                        $tambah->execute([
                            'f' => $id, 'budaya' => $budaya, 'ukuran' => $ukuran,
                            'total' => $stok, 'tersedia' => $stok,
                        ]);
                    }
                }

                $pdo->commit();
            } catch (Throwable $exception) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                hapus_foto($fotoBaru);

                if ($exception instanceof DomainException) {
                    $errors[] = $exception->getMessage();
                } else {
                    error_log('Simpan fasilitas gagal: ' . $exception->getMessage());
                    $errors[] = 'Data gagal disimpan. Silakan coba lagi.';
                }
            }

            if (count($errors) === 0) {
                if ($fotoLama !== null && ($fotoBaru !== null || $hapusFoto)) {
                    hapus_foto($fotoLama);
                }
                flash_set('sukses', 'Fasilitas "' . $fasilitas['nama_fasilitas'] . '" berhasil disimpan.');
                redirect('fasilitas.php');
            }
        }
    }
} elseif ($edit) {
    foreach ($variasiDb as $v) {
        $variasiForm[] = [
            'vid'      => (int) $v['id_variasi'],
            'budaya'   => (string) $v['jenis_budaya'],
            'ukuran'   => (string) $v['ukuran'],
            'stok'     => (int) $v['stok_total'],
            'dipinjam' => (int) $v['stok_total'] - (int) $v['stok_tersedia'],
        ];
    }
}

if (count($variasiForm) === 0) {
    $variasiForm[] = ['vid' => 0, 'budaya' => '', 'ukuran' => '', 'stok' => '', 'dipinjam' => 0];
}

$fotoSekarang = foto_url($fotoLama);

$punyaVariasi = count($variasiForm) > 1;
foreach ($variasiForm as $baris) {
    if ($baris['budaya'] !== '' || $baris['ukuran'] !== '') {
        $punyaVariasi = true;
    }
}

layout_start($edit ? 'Edit Fasilitas' : 'Tambah Fasilitas', 'fasilitas', 'admin');
?>

<section class="panel">
    <?php if (count($errors) > 0): ?>
        <div class="alert alert-error" role="alert">
            <?php foreach ($errors as $pesan): ?>
                <div><?= e($pesan) ?></div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <form id="formFasilitas" method="post" enctype="multipart/form-data"
          action="fasilitas_form.php<?= $edit ? '?id=' . $id : '' ?>">
        <?= csrf_field() ?>

        <div class="form-section">
            <header class="form-section-head">
                <span class="step">1</span>
                <div>
                    <h3>Informasi barang</h3>
                    <p class="hint">Nama dan kategori wajib diisi, sisanya boleh dikosongkan.</p>
                </div>
            </header>

            <div class="form-grid">
                <div class="field">
                    <label for="nama_fasilitas">Nama fasilitas <span class="req">*</span></label>
                    <input type="text" id="nama_fasilitas" name="nama_fasilitas" maxlength="150" required
                           value="<?= e($fasilitas['nama_fasilitas']) ?>" placeholder="mis. Laptop">
                </div>

                <div class="field">
                    <label for="id_kategori">Kategori <span class="req">*</span></label>
                    <select id="id_kategori" name="id_kategori" required>
                        <option value="">Pilih kategori</option>
                        <?php foreach ($kategoriList as $k): ?>
                            <option value="<?= (int) $k['id_kategori'] ?>"<?= (int) $fasilitas['id_kategori'] === (int) $k['id_kategori'] ? ' selected' : '' ?>>
                                <?= e($k['nama_kategori']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="field">
                    <label for="merek">Merek</label>
                    <input type="text" id="merek" name="merek" maxlength="100" value="<?= e((string) $fasilitas['merek']) ?>">
                </div>

                <div class="field">
                    <label for="tipe">Tipe</label>
                    <input type="text" id="tipe" name="tipe" maxlength="100" value="<?= e((string) $fasilitas['tipe']) ?>">
                </div>

                <div class="field field-full">
                    <label for="deskripsi">Deskripsi</label>
                    <textarea id="deskripsi" name="deskripsi"><?= e((string) $fasilitas['deskripsi']) ?></textarea>
                </div>
            </div>
        </div>

        <div class="form-section">
            <header class="form-section-head">
                <span class="step">2</span>
                <div>
                    <h3>Foto <span class="muted">(opsional)</span></h3>
                    <p class="hint">Membantu guru mengenali barang. Boleh dilewati.</p>
                </div>
            </header>

            <input type="file" id="foto" name="foto" class="visually-hidden" accept="image/jpeg,image/png,image/webp">
            <label for="foto" class="dropzone" id="dropzone">
                <span class="drop-preview" id="dropPreview">
                    <?php if ($fotoSekarang !== null): ?>
                        <img src="<?= e($fotoSekarang) ?>" alt="Foto saat ini" id="dropImg">
                    <?php else: ?>
                        <span class="drop-icon" id="dropIcon"><?= icon('box') ?></span>
                        <img src="" alt="Pratinjau foto" id="dropImg" hidden>
                    <?php endif; ?>
                </span>
                <span class="drop-text">
                    <strong id="dropTitle"><?= $fotoSekarang !== null ? 'Ganti foto' : 'Klik atau tarik foto ke sini' ?></strong>
                    <small id="dropSub">JPG, PNG, atau WebP · maksimal 2 MB</small>
                </span>
            </label>

            <?php if ($edit && $fotoLama !== null): ?>
                <label class="check-line">
                    <input type="checkbox" name="hapus_foto" value="1" id="hapusFoto"> Hapus foto saat ini
                </label>
            <?php endif; ?>
        </div>

        <div class="form-section">
            <header class="form-section-head">
                <span class="step">3</span>
                <div>
                    <h3>Stok</h3>
                    <p class="hint">Laptop, proyektor, dan sejenisnya cukup isi stok saja.</p>
                </div>
            </header>

            <label class="switch">
                <input type="checkbox" id="punyaVariasi"<?= $punyaVariasi ? ' checked' : '' ?>>
                <span class="switch-track"></span>
                <span>Barang ini punya variasi (jenis budaya atau ukuran), misalnya pakaian tari</span>
            </label>

            <div class="variasi-list<?= $punyaVariasi ? '' : ' is-simple' ?>" id="variasiList">
                <?php foreach ($variasiForm as $baris): ?>
                    <?= baris_variasi($baris) ?>
                <?php endforeach; ?>
            </div>

            <p class="tambah-variasi" id="tambahWrap"<?= $punyaVariasi ? '' : ' hidden' ?>>
                <button type="button" class="btn-outline btn-sm" id="tambahVariasi"><?= icon('plus') ?> Tambah variasi</button>
            </p>

            <template id="templateVariasi">
                <?= baris_variasi(['vid' => 0, 'budaya' => '', 'ukuran' => '', 'stok' => '', 'dipinjam' => 0]) ?>
            </template>
        </div>

        <div class="form-actions sticky-actions">
            <button type="submit" class="btn-solid" id="tombolSimpan">Simpan</button>
            <a class="btn-outline" href="fasilitas.php">Batal</a>
        </div>
    </form>
</section>

<script>
(function () {
    /* ----- Foto: pratinjau langsung + drag & drop ----- */
    var input = document.getElementById('foto');
    var zona = document.getElementById('dropzone');
    var img = document.getElementById('dropImg');
    var ikon = document.getElementById('dropIcon');
    var judul = document.getElementById('dropTitle');
    var sub = document.getElementById('dropSub');
    var hapusFoto = document.getElementById('hapusFoto');
    var subAwal = sub.textContent;
    var MAKS = 2 * 1024 * 1024;

    function tampilkan(file) {
        if (!file) { return; }
        if (!/^image\/(jpeg|png|webp)$/.test(file.type)) {
            input.value = '';
            sub.textContent = 'Format harus JPG, PNG, atau WebP.';
            return;
        }
        if (file.size > MAKS) {
            input.value = '';
            sub.textContent = 'Ukuran foto melebihi 2 MB, pilih foto lain.';
            return;
        }
        img.src = URL.createObjectURL(file);
        img.hidden = false;
        if (ikon) { ikon.hidden = true; }
        judul.textContent = file.name;
        sub.textContent = Math.round(file.size / 1024) + ' KB · klik untuk mengganti';
        if (hapusFoto) { hapusFoto.checked = false; zona.classList.remove('is-dim'); }
    }

    input.addEventListener('change', function () { tampilkan(input.files[0]); });

    ['dragenter', 'dragover'].forEach(function (nama) {
        zona.addEventListener(nama, function (e) { e.preventDefault(); zona.classList.add('is-drag'); });
    });
    ['dragleave', 'drop'].forEach(function (nama) {
        zona.addEventListener(nama, function (e) { e.preventDefault(); zona.classList.remove('is-drag'); });
    });
    zona.addEventListener('drop', function (e) {
        if (e.dataTransfer && e.dataTransfer.files.length) {
            input.files = e.dataTransfer.files;
            tampilkan(input.files[0]);
        }
    });

    if (hapusFoto) {
        hapusFoto.addEventListener('change', function () {
            zona.classList.toggle('is-dim', hapusFoto.checked);
            if (hapusFoto.checked) { input.value = ''; sub.textContent = subAwal; }
        });
    }

    /* ----- Variasi ----- */
    var list = document.getElementById('variasiList');
    var tambah = document.getElementById('tambahVariasi');
    var tambahWrap = document.getElementById('tambahWrap');
    var template = document.getElementById('templateVariasi');
    var saklar = document.getElementById('punyaVariasi');

    tambah.addEventListener('click', function () {
        list.appendChild(template.content.cloneNode(true));
        var baris = list.querySelectorAll('.variasi-row');
        var terakhir = baris[baris.length - 1].querySelector('input[name="v_budaya[]"]');
        if (terakhir) { terakhir.focus(); }
    });

    list.addEventListener('click', function (event) {
        var hapus = event.target.closest('[data-hapus-variasi]');
        if (!hapus) { return; }
        var baris = hapus.closest('.variasi-row');
        baris.classList.add('is-removing');
        setTimeout(function () { baris.remove(); }, 160);
    });

    saklar.addEventListener('change', function () {
        var semua = list.querySelectorAll('.variasi-row');

        if (!saklar.checked) {
            var lama = 0;
            semua.forEach(function (b) { if (b.querySelector('input[name="v_id[]"]').value !== '0') { lama++; } });
            if (lama > 1) {
                saklar.checked = true;
                alert('Barang ini sudah punya lebih dari satu variasi tersimpan, jadi mode variasi tidak bisa dimatikan.');
                return;
            }
            semua.forEach(function (b, i) {
                var baru = b.querySelector('input[name="v_id[]"]').value === '0';
                if (baru && i > 0) { b.remove(); }
                if (baru && i === 0) {
                    b.querySelector('input[name="v_budaya[]"]').value = '';
                    b.querySelector('input[name="v_ukuran[]"]').value = '';
                }
            });
        }

        list.classList.toggle('is-simple', !saklar.checked);
        tambahWrap.hidden = !saklar.checked;
    });

    /* ----- Cegah klik ganda saat menyimpan ----- */
    document.getElementById('formFasilitas').addEventListener('submit', function () {
        var tombol = document.getElementById('tombolSimpan');
        tombol.disabled = true;
        tombol.textContent = 'Menyimpan...';
    });
})();
</script>

<?php layout_end(); ?>
