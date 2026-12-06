<?php
declare(strict_types=1);

require_once __DIR__ . '/helpers.php';

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

/** Token CSRF untuk form di area admin/guru. */
function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}

function csrf_valid(): bool
{
    $kirim = $_POST['csrf'] ?? '';

    return is_string($kirim) && $kirim !== '' && hash_equals(csrf_token(), $kirim);
}

/** Pesan satu kali tampil (setelah redirect). */
function flash_set(string $tipe, string $pesan): void
{
    $_SESSION['flash'] = ['tipe' => $tipe, 'pesan' => $pesan];
}

function flash_render(): string
{
    if (empty($_SESSION['flash'])) {
        return '';
    }

    $flash = $_SESSION['flash'];
    unset($_SESSION['flash']);

    if ($flash['tipe'] === 'peringatan_stok') {
        return '<div class="stock-toast" role="alert" aria-live="assertive">'
            . '<span class="stock-toast-icon" aria-hidden="true">!</span>'
            . '<div class="stock-toast-content"><strong>Stok tidak mencukupi</strong><p>'
            . e((string) $flash['pesan'])
            . '</p></div><button class="stock-toast-close" type="button" aria-label="Tutup notifikasi">&times;</button></div>';
    }

    $kelas = $flash['tipe'] === 'sukses' ? 'alert-success' : 'alert-error';

    return '<div class="alert ' . $kelas . '" role="alert">' . e((string) $flash['pesan']) . '</div>';
}

function redirect(string $url): never
{
    header('Location: ' . $url);
    exit;
}

/** Ambil string dari $_POST dengan trim. */
function post_str(string $key): string
{
    $nilai = $_POST[$key] ?? '';

    return is_string($nilai) ? trim($nilai) : '';
}

/** Label barang: "Pakaian Tari Melayu M". */
function label_barang(string $nama, ?string $budaya, ?string $ukuran): string
{
    $label = $nama;
    if ($budaya !== null && $budaya !== '') {
        $label .= ' ' . $budaya;
    }
    if ($ukuran !== null && $ukuran !== '') {
        $label .= ' ' . $ukuran;
    }

    return $label;
}
