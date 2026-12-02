<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_role('admin');

require_once __DIR__ . '/../config/koneksi.php';
require_once __DIR__ . '/../includes/layout.php';
require_once __DIR__ . '/../includes/form.php';
require_once __DIR__ . '/../includes/pengguna.php';

$idEdit = (int) ($_GET['id'] ?? 0);
$edit = $idEdit > 0;
$idSaya = (int) $_SESSION['user']['id'];
$diriSendiri = $edit && $idEdit === $idSaya;

$data = ['nama' => '', 'username' => '', 'role' => 'guru'];

if ($edit) {
    $stmt = $pdo->prepare('SELECT nama, username, role FROM users WHERE id_user = :id');
    $stmt->execute(['id' => $idEdit]);
    $baris = $stmt->fetch();

    if (!$baris) {
        flash_set('error', 'Pengguna tidak ditemukan.');
        redirect('pengguna.php');
    }

    $data = [
        'nama' => (string) $baris['nama'],
        'username' => (string) $baris['username'],
        'role' => (string) $baris['role'],
    ];
}

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_valid()) {
        $errors[] = 'Permintaan tidak valid. Silakan muat ulang halaman.';
    }

    $data['nama'] = post_str('nama');
    $data['username'] = post_str('username');
    $data['role'] = post_str('role');
    $password = post_password('password');
    $konfirmasi = post_password('konfirmasi');

    // Admin tidak boleh menurunkan perannya sendiri.
    if ($diriSendiri) {
        $data['role'] = 'admin';
    }

    if ($data['nama'] === '' || mb_strlen($data['nama']) > 100) {
        $errors[] = 'Nama wajib diisi dan maksimal 100 karakter.';
    }
    if (!username_valid($data['username'])) {
        $errors[] = 'Username 3-50 karakter, hanya huruf, angka, titik, garis bawah, atau strip.';
    }
    if (!in_array($data['role'], ['admin', 'guru'], true)) {
        $errors[] = 'Pilih peran pengguna.';
    }
    if (!$edit || $password !== '' || $konfirmasi !== '') {
        $galat = galat_password($password, $konfirmasi);
        if ($galat !== null) {
            $errors[] = $galat;
        }
    }

    if (count($errors) === 0) {
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM users WHERE username = :u AND id_user <> :id');
        $stmt->execute(['u' => $data['username'], 'id' => $idEdit]);
        if ((int) $stmt->fetchColumn() > 0) {
            $errors[] = 'Username "' . $data['username'] . '" sudah dipakai pengguna lain.';
        }
    }

    if (count($errors) === 0) {
        try {
            if ($edit) {
                $sql = 'UPDATE users SET nama = :nama, username = :username, role = :role';
                $param = [
                    'nama' => $data['nama'], 'username' => $data['username'],
                    'role' => $data['role'], 'id' => $idEdit,
                ];
                if ($password !== '') {
                    $sql .= ', password = :password';
                    $param['password'] = password_hash($password, PASSWORD_DEFAULT);
                }
                $pdo->prepare($sql . ' WHERE id_user = :id')->execute($param);

                if ($diriSendiri) {
                    $_SESSION['user']['nama'] = $data['nama'];
                    $_SESSION['user']['username'] = $data['username'];
                }
                flash_set('sukses', 'Data pengguna berhasil diperbarui.');
            } else {
                $pdo->prepare(
                    'INSERT INTO users (nama, username, password, role)
                     VALUES (:nama, :username, :password, :role)'
                )->execute([
                    'nama' => $data['nama'], 'username' => $data['username'],
                    'password' => password_hash($password, PASSWORD_DEFAULT),
                    'role' => $data['role'],
                ]);
                flash_set('sukses', 'Pengguna "' . $data['nama'] . '" berhasil ditambahkan.');
            }

            redirect('pengguna.php');
        } catch (PDOException $exception) {
            if ($exception->getCode() === '23000') {
                $errors[] = 'Username "' . $data['username'] . '" sudah dipakai pengguna lain.';
            } else {
                error_log('Simpan pengguna gagal: ' . $exception->getMessage());
                $errors[] = 'Data pengguna gagal disimpan. Silakan coba lagi.';
            }
        }
    }
}

layout_start($edit ? 'Edit Pengguna' : 'Tambah Pengguna', 'pengguna', 'admin');
?>

<section class="panel">
    <header class="panel-head">
        <h3><?= $edit ? 'Edit data pengguna' : 'Akun baru' ?></h3>
        <span class="panel-note">Berikan username dan password awal ke pengguna, lalu minta mereka menggantinya di menu Pengaturan.</span>
    </header>

    <?php if (count($errors) > 0): ?>
        <div class="alert alert-error" role="alert">
            <?php foreach ($errors as $pesan): ?>
                <div><?= e($pesan) ?></div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <form method="post" action="pengguna_form.php<?= $edit ? '?id=' . $idEdit : '' ?>" autocomplete="off">
        <?= csrf_field() ?>

        <div class="form-grid">
            <div class="field">
                <label for="nama">Nama lengkap</label>
                <input type="text" id="nama" name="nama" maxlength="100" required value="<?= e($data['nama']) ?>">
            </div>

            <div class="field">
                <label for="username">Username</label>
                <input type="text" id="username" name="username" maxlength="50" required value="<?= e($data['username']) ?>">
            </div>

            <div class="field">
                <label for="role">Peran</label>
                <select id="role" name="role"<?= $diriSendiri ? ' disabled' : '' ?>>
                    <option value="guru"<?= $data['role'] === 'guru' ? ' selected' : '' ?>>Guru</option>
                    <option value="admin"<?= $data['role'] === 'admin' ? ' selected' : '' ?>>Admin</option>
                </select>
            </div>

            <div class="field">
                <label for="password"><?= $edit ? 'Password baru (kosongkan bila tidak diganti)' : 'Password' ?></label>
                <input type="password" id="password" name="password" maxlength="72" autocomplete="new-password"
                       <?= $edit ? '' : 'required' ?>>
            </div>

            <div class="field">
                <label for="konfirmasi">Ulangi password</label>
                <input type="password" id="konfirmasi" name="konfirmasi" maxlength="72" autocomplete="new-password"
                       <?= $edit ? '' : 'required' ?>>
            </div>

            <?php if ($diriSendiri): ?>
                <p class="hint field-full">Ini akun yang sedang kamu pakai, jadi perannya tidak bisa diubah.</p>
            <?php endif; ?>
        </div>

        <div class="form-actions">
            <button type="submit" class="btn-solid"><?= $edit ? 'Simpan Perubahan' : 'Simpan Pengguna' ?></button>
            <a class="btn-outline" href="pengguna.php">Batal</a>
        </div>
    </form>
</section>

<?php layout_end(); ?>
