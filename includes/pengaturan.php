<?php
declare(strict_types=1);

require_once __DIR__ . '/layout.php';
require_once __DIR__ . '/form.php';
require_once __DIR__ . '/pengguna.php';

/** Halaman Pengaturan akun: ubah nama dan ganti password. Dipakai admin dan guru. */
function halaman_pengaturan(PDO $pdo, string $role): void
{
    $idSaya = (int) $_SESSION['user']['id'];

    $stmt = $pdo->prepare('SELECT nama, username, password FROM users WHERE id_user = :id');
    $stmt->execute(['id' => $idSaya]);
    $akun = $stmt->fetch();

    if (!$akun) {
        $_SESSION = [];
        redirect('../login.php');
    }

    $errorProfil = [];
    $errorPassword = [];
    $nama = (string) $akun['nama'];

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $aksi = post_str('aksi');

        if (!csrf_valid()) {
            flash_set('error', 'Permintaan tidak valid. Silakan coba lagi.');
            redirect('pengaturan.php');
        }

        if ($aksi === 'profil') {
            $nama = post_str('nama');

            if ($nama === '' || mb_strlen($nama) > 100) {
                $errorProfil[] = 'Nama wajib diisi dan maksimal 100 karakter.';
            } else {
                $pdo->prepare('UPDATE users SET nama = :nama WHERE id_user = :id')
                    ->execute(['nama' => $nama, 'id' => $idSaya]);
                $_SESSION['user']['nama'] = $nama;
                flash_set('sukses', 'Nama berhasil diperbarui.');
                redirect('pengaturan.php');
            }
        } elseif ($aksi === 'password') {
            $lama = post_password('password_lama');
            $baru = post_password('password_baru');
            $konfirmasi = post_password('konfirmasi');

            if (!password_verify($lama, (string) $akun['password'])) {
                $errorPassword[] = 'Password lama tidak sesuai.';
            } elseif (($galat = galat_password($baru, $konfirmasi)) !== null) {
                $errorPassword[] = $galat;
            } elseif ($baru === $lama) {
                $errorPassword[] = 'Password baru harus berbeda dari password lama.';
            } else {
                $pdo->prepare('UPDATE users SET password = :p WHERE id_user = :id')
                    ->execute(['p' => password_hash($baru, PASSWORD_DEFAULT), 'id' => $idSaya]);
                session_regenerate_id(true);
                flash_set('sukses', 'Password berhasil diganti.');
                redirect('pengaturan.php');
            }
        }
    }

    layout_start('Pengaturan', 'pengaturan', $role);
    echo flash_render();
    ?>

<section class="panel">
    <header class="panel-head">
        <h3>Profil</h3>
    </header>

    <?php if (count($errorProfil) > 0): ?>
        <div class="alert alert-error" role="alert">
            <?php foreach ($errorProfil as $pesan): ?>
                <div><?= e($pesan) ?></div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <form method="post" action="pengaturan.php">
        <?= csrf_field() ?>
        <input type="hidden" name="aksi" value="profil">

        <div class="form-grid">
            <div class="field">
                <label for="nama">Nama lengkap</label>
                <input type="text" id="nama" name="nama" maxlength="100" required value="<?= e($nama) ?>">
            </div>
            <div class="field">
                <label for="username">Username</label>
                <input type="text" id="username" value="<?= e((string) $akun['username']) ?>" disabled>
                <p class="hint">Username hanya bisa diubah oleh admin.</p>
            </div>
        </div>

        <div class="form-actions">
            <button type="submit" class="btn-solid">Simpan Nama</button>
        </div>
    </form>
</section>

<section class="panel">
    <header class="panel-head">
        <h3>Ganti Password</h3>
    </header>

    <?php if (count($errorPassword) > 0): ?>
        <div class="alert alert-error" role="alert">
            <?php foreach ($errorPassword as $pesan): ?>
                <div><?= e($pesan) ?></div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <form method="post" action="pengaturan.php" autocomplete="off">
        <?= csrf_field() ?>
        <input type="hidden" name="aksi" value="password">

        <div class="form-grid">
            <div class="field field-full">
                <label for="password_lama">Password lama</label>
                <input type="password" id="password_lama" name="password_lama" maxlength="72" required autocomplete="current-password">
            </div>
            <div class="field">
                <label for="password_baru">Password baru</label>
                <input type="password" id="password_baru" name="password_baru" maxlength="72" required autocomplete="new-password">
                <p class="hint">Minimal 8 karakter.</p>
            </div>
            <div class="field">
                <label for="konfirmasi">Ulangi password baru</label>
                <input type="password" id="konfirmasi" name="konfirmasi" maxlength="72" required autocomplete="new-password">
            </div>
        </div>

        <div class="form-actions">
            <button type="submit" class="btn-solid">Ganti Password</button>
        </div>
    </form>
</section>

<?php
    layout_end();
}
