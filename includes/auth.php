<?php
declare(strict_types=1);

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

// Dimuat di sini (lingkup file) agar $pdo tetap global bagi halaman yang memanggil auth.php.
require_once __DIR__ . '/../config/koneksi.php';

function is_logged_in(): bool
{
    return isset($_SESSION['user']['id'], $_SESSION['user']['role']);
}

function redirect_by_role(): never
{
    if (!is_logged_in()) {
        header('Location: /peminjaman_faslitas_sekolah/login.php');
        exit;
    }

    $destination = match ($_SESSION['user']['role']) {
        'admin' => '/peminjaman_faslitas_sekolah/admin/dashboard.php',
        'guru'  => '/peminjaman_faslitas_sekolah/guru/dashboard.php',
        default => null,
    };

    if ($destination === null) {
        $_SESSION = [];
        session_destroy();
        header('Location: /peminjaman_faslitas_sekolah/login.php');
        exit;
    }

    header('Location: ' . $destination);
    exit;
}

function require_login(): void
{
    if (!is_logged_in()) {
        header('Location: /peminjaman_faslitas_sekolah/login.php');
        exit;
    }

    pastikan_akun_aktif();
}

/** Akhiri sesi lalu arahkan ke halaman login. */
function akhiri_sesi(string $tujuan): never
{
    $_SESSION = [];
    session_destroy();
    header('Location: /peminjaman_faslitas_sekolah/' . $tujuan);
    exit;
}

/**
 * Cek ke database di setiap request: akun yang dinonaktifkan atau dihapus admin
 * langsung kehilangan akses, tidak menunggu sesinya habis.
 */
function pastikan_akun_aktif(): void
{
    global $pdo;

    try {
        $stmt = $pdo->prepare('SELECT aktif FROM users WHERE id_user = :id');
        $stmt->execute(['id' => (int) $_SESSION['user']['id']]);
        $aktif = $stmt->fetchColumn();
    } catch (Throwable $exception) {
        error_log('Cek status akun gagal: ' . $exception->getMessage());
        http_response_code(500);
        exit('Terjadi kesalahan pada sistem. Silakan coba lagi nanti.');
    }

    if ($aktif === false) {
        akhiri_sesi('login.php');
    }

    if ((int) $aktif !== 1) {
        akhiri_sesi('login.php?akun=nonaktif');
    }
}

function require_role(string $role): void
{
    require_login();

    if ($_SESSION['user']['role'] !== $role) {
        http_response_code(403);
        exit('403 - Kamu tidak memiliki akses ke halaman ini.');
    }
}
