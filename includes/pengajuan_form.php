<?php
declare(strict_types=1);

require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/form.php';

/**
 * Form pengajuan peminjaman (dipakai guru/ajukan.php dan guru/ajukan_edit.php).
 *
 * Kunci $o: action, url_batal, label_kirim, info, errors, katalog, qty,
 *           tanggal_pinjam, tanggal_kembali, keperluan, hari_ini (DateTimeImmutable).
 */
function form_pengajuan(array $o): void
{
    $errors = $o['errors'];
    $katalog = $o['katalog'];
    $qty = $o['qty'];
    $keperluan = $o['keperluan'];

    $hariIniStr = $o['hari_ini']->format('Y-m-d');
    $besokStr = $o['hari_ini']->modify('+1 day')->format('Y-m-d');
    $nilaiPinjam = $o['tanggal_pinjam'] !== '' ? $o['tanggal_pinjam'] : $hariIniStr;
    $nilaiKembali = $o['tanggal_kembali'] !== '' ? $o['tanggal_kembali'] : $nilaiPinjam;
    ?>
<section class="panel">
    <?php if (count($errors) > 0): ?>
        <div class="alert alert-error" role="alert">
            <?php foreach ($errors as $pesan): ?>
                <div><?= e($pesan) ?></div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <?php if ($o['info'] !== ''): ?>
        <div class="alert alert-info" role="status"><?= e($o['info']) ?></div>
    <?php endif; ?>

    <form id="formAjukan" method="post" action="<?= e($o['action']) ?>">
        <?= csrf_field() ?>

        <div class="form-section">
            <header class="form-section-head">
                <span class="step">1</span>
                <div>
                    <h3>Jadwal peminjaman</h3>
                    <p class="hint">Pilih tanggal pinjam dan tanggal barang dikembalikan (maksimal 30 hari).</p>
                </div>
            </header>

            <div class="chips">
                <button type="button" class="chip" data-tgl="<?= e($hariIniStr) ?>">Hari ini</button>
                <button type="button" class="chip" data-tgl="<?= e($besokStr) ?>">Besok</button>
            </div>

            <div class="form-grid">
                <div class="field">
                    <label for="tanggal_pinjam">Tanggal pinjam <span class="req">*</span></label>
                    <input type="date" id="tanggal_pinjam" name="tanggal_pinjam" required
                           min="<?= e($hariIniStr) ?>" value="<?= e($nilaiPinjam) ?>">
                </div>

                <div class="field">
                    <label for="tanggal_kembali">Tanggal kembali <span class="req">*</span></label>
                    <input type="date" id="tanggal_kembali" name="tanggal_kembali" required
                           min="<?= e($nilaiPinjam) ?>" value="<?= e($nilaiKembali) ?>">
                </div>
            </div>
            <p class="hint lama-pinjam" id="lamaPinjam"></p>
        </div>

        <div class="form-section">
            <header class="form-section-head">
                <span class="step">2</span>
                <div>
                    <h3>Barang yang dipinjam</h3>
                    <p class="hint">Cari barang lalu klik Tambah. Stok baru berkurang setelah admin menyetujui.</p>
                </div>
            </header>

            <div class="picker" id="picker">
                <label class="search-box">
                    <?= icon('search') ?>
                    <input type="search" id="cariBarang" placeholder="Cari barang, mis. laptop atau pakaian tari..."
                           autocomplete="off" aria-label="Cari barang">
                </label>
                <ul class="picker-results" id="hasilCari" aria-live="polite" hidden></ul>
            </div>

            <ul class="chosen-list" id="daftarDipilih"></ul>
        </div>

        <div class="form-section">
            <header class="form-section-head">
                <span class="step">3</span>
                <div>
                    <h3>Keperluan</h3>
                    <p class="hint">Jelaskan singkat untuk apa barang dipakai.</p>
                </div>
            </header>

            <div class="field">
                <textarea id="keperluan" name="keperluan" maxlength="500" required
                          placeholder="mis. Presentasi kegiatan kelas XI IPA 2"
                          aria-label="Keperluan"><?= e($keperluan) ?></textarea>
                <p class="hint counter"><span id="hitungKeperluan">0</span>/500</p>
            </div>
        </div>

        <div class="form-actions sticky-actions summary-bar">
            <span class="summary" id="ringkasan">Belum ada barang dipilih</span>
            <div class="summary-buttons">
                <a class="btn-outline" href="<?= e($o['url_batal']) ?>">Batal</a>
                <button type="submit" class="btn-solid" id="tombolKirim" disabled><?= e($o['label_kirim']) ?></button>
            </div>
        </div>
    </form>
</section>

<script type="application/json" id="dataKatalog"><?= json_encode($katalog, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
<script type="application/json" id="dataAwal"><?= json_encode((object) $qty, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
<script>
(function () {
    var katalog = JSON.parse(document.getElementById('dataKatalog').textContent);
    var awal = JSON.parse(document.getElementById('dataAwal').textContent);
    var dipilih = {};
    var baruId = null;

    var picker = document.getElementById('picker');
    var inputCari = document.getElementById('cariBarang');
    var hasil = document.getElementById('hasilCari');
    var daftar = document.getElementById('daftarDipilih');
    var ringkasan = document.getElementById('ringkasan');
    var tombolKirim = document.getElementById('tombolKirim');

    Object.keys(awal).forEach(function (id) { dipilih[id] = parseInt(awal[id], 10) || 1; });

    function el(tag, kelas, teks) {
        var e = document.createElement(tag);
        if (kelas) { e.className = kelas; }
        if (teks !== undefined) { e.textContent = teks; }
        return e;
    }

    function cariItem(id) {
        return katalog.filter(function (i) { return String(i.id) === String(id); })[0];
    }

    function thumb(item) {
        if (item.foto) {
            var img = el('img', 'thumb');
            img.src = item.foto;
            img.alt = '';
            return img;
        }
        return el('span', 'thumb thumb-empty', '');
    }

    function tutupHasil() { hasil.hidden = true; }

    function tambahItem(item) {
        dipilih[item.id] = 1;
        baruId = String(item.id);
        inputCari.value = '';
        tutupHasil();
        gambarDipilih();
    }

    function cariLagi() {
        var kata = inputCari.value.trim().toLowerCase();
        var cocok = katalog.filter(function (i) { return kata === '' || i.cari.indexOf(kata) !== -1; });
        var batas = kata === '' ? 8 : 30;
        hasil.innerHTML = '';

        if (cocok.length === 0) {
            hasil.appendChild(el('li', 'picker-empty', 'Barang tidak ditemukan.'));
        }

        cocok.slice(0, batas).forEach(function (item) {
            var sudah = !!dipilih[item.id];
            var li = el('li', 'picker-item' + (item.stok <= 0 ? ' is-habis' : ''));
            var info = el('div', 'pick-info');
            info.appendChild(el('span', '', item.label));
            info.appendChild(el('small', '', item.kategori + ' · ' + (item.stok > 0 ? item.stok + ' tersedia' : 'stok habis')));

            var tombol = el('button', 'btn-outline btn-sm', sudah ? 'Ditambahkan' : 'Tambah');
            tombol.type = 'button';
            tombol.disabled = item.stok <= 0 || sudah;
            tombol.addEventListener('click', function () { tambahItem(item); });

            li.appendChild(thumb(item));
            li.appendChild(info);
            li.appendChild(tombol);
            hasil.appendChild(li);
        });

        if (kata === '' && cocok.length > batas) {
            hasil.appendChild(el('li', 'picker-hint', 'Ketik nama barang untuk melihat ' + (cocok.length - batas) + ' lainnya.'));
        }

        hasil.hidden = false;
    }

    function atur(id, nilai) {
        var item = cariItem(id);
        if (!item) { return; }
        dipilih[id] = Math.max(1, Math.min(item.stok, nilai || 1));
        gambarDipilih();
    }

    function gambarDipilih() {
        daftar.innerHTML = '';
        var ids = Object.keys(dipilih).filter(function (id) {
            if (!cariItem(id)) { delete dipilih[id]; return false; }
            return true;
        });

        if (!ids.length) {
            var kosong = el('li', 'chosen-empty', 'Belum ada barang. Cari dan tambahkan di kolom pencarian di atas.');
            daftar.appendChild(kosong);
        }

        var totalUnit = 0;

        ids.forEach(function (id) {
            var item = cariItem(id);
            dipilih[id] = Math.max(1, Math.min(item.stok, dipilih[id]));
            totalUnit += dipilih[id];

            var li = el('li', 'chosen-item' + (baruId === id ? ' is-new' : ''));
            var info = el('div', 'pick-info');
            info.appendChild(el('span', '', item.label));
            info.appendChild(el('small', '', 'Tersedia ' + item.stok + ' unit'));

            var stepper = el('div', 'stepper');
            var kurang = el('button', '', '\u2212');
            kurang.type = 'button';
            kurang.setAttribute('aria-label', 'Kurangi jumlah');
            kurang.disabled = dipilih[id] <= 1;
            kurang.addEventListener('click', function () { atur(id, dipilih[id] - 1); });

            var qty = el('input');
            qty.type = 'number';
            qty.name = 'qty[' + item.id + ']';
            qty.min = 1; qty.max = item.stok; qty.step = 1; qty.required = true;
            qty.value = dipilih[id];
            qty.setAttribute('aria-label', 'Jumlah ' + item.label);
            qty.addEventListener('change', function () { atur(id, parseInt(qty.value, 10)); });

            var tambah = el('button', '', '+');
            tambah.type = 'button';
            tambah.setAttribute('aria-label', 'Tambah jumlah');
            tambah.disabled = dipilih[id] >= item.stok;
            tambah.addEventListener('click', function () { atur(id, dipilih[id] + 1); });

            stepper.appendChild(kurang);
            stepper.appendChild(qty);
            stepper.appendChild(tambah);

            var hapus = el('button', 'icon-btn', '');
            hapus.type = 'button';
            hapus.title = 'Hapus barang';
            hapus.setAttribute('aria-label', 'Hapus ' + item.label);
            hapus.innerHTML = <?= json_encode(icon('x'), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
            hapus.addEventListener('click', function () {
                delete dipilih[id];
                gambarDipilih();
            });

            li.appendChild(thumb(item));
            li.appendChild(info);
            li.appendChild(stepper);
            li.appendChild(hapus);
            daftar.appendChild(li);
        });

        baruId = null;
        ringkasan.textContent = ids.length
            ? ids.length + ' barang · ' + totalUnit + ' unit'
            : 'Belum ada barang dipilih';
        tombolKirim.disabled = ids.length === 0;
    }

    inputCari.addEventListener('focus', cariLagi);
    inputCari.addEventListener('input', cariLagi);
    inputCari.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') { tutupHasil(); }
        if (e.key === 'Enter') {
            e.preventDefault();
            var pertama = hasil.querySelector('.picker-item button:not([disabled])');
            if (pertama) { pertama.click(); }
        }
    });
    document.addEventListener('click', function (e) {
        if (!picker.contains(e.target)) { tutupHasil(); }
    });

    /* ----- Tanggal ----- */
    var pinjam = document.getElementById('tanggal_pinjam');
    var kembali = document.getElementById('tanggal_kembali');
    var lama = document.getElementById('lamaPinjam');

    function hitungLama() {
        lama.classList.remove('is-warn');
        if (!pinjam.value || !kembali.value) { lama.textContent = ''; return; }
        var hari = Math.round((new Date(kembali.value) - new Date(pinjam.value)) / 86400000) + 1;
        if (hari < 1) {
            lama.textContent = 'Tanggal kembali tidak boleh sebelum tanggal pinjam.';
            lama.classList.add('is-warn');
        } else if (hari > 31) {
            lama.textContent = 'Lama peminjaman maksimal 30 hari.';
            lama.classList.add('is-warn');
        } else {
            lama.textContent = 'Lama peminjaman: ' + hari + ' hari.';
        }
    }

    pinjam.addEventListener('change', function () {
        if (pinjam.value) {
            kembali.min = pinjam.value;
            if (!kembali.value || kembali.value < pinjam.value) { kembali.value = pinjam.value; }
        }
        hitungLama();
    });
    kembali.addEventListener('change', hitungLama);

    document.querySelectorAll('.chip').forEach(function (chip) {
        chip.addEventListener('click', function () {
            pinjam.value = chip.dataset.tgl;
            kembali.min = pinjam.value;
            kembali.value = chip.dataset.tgl;
            hitungLama();
        });
    });

    /* ----- Keperluan & kirim ----- */
    var teks = document.getElementById('keperluan');
    var hitung = document.getElementById('hitungKeperluan');
    function hitungTeks() { hitung.textContent = teks.value.length; }
    teks.addEventListener('input', hitungTeks);

    document.getElementById('formAjukan').addEventListener('submit', function () {
        tombolKirim.disabled = true;
        tombolKirim.textContent = 'Mengirim...';
    });

    hitungLama();
    hitungTeks();
    gambarDipilih();
    tutupHasil();
})();
</script>
<?php
}
