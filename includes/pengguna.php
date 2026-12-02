<?php
declare(strict_types=1);

/** Aturan username: huruf, angka, titik, garis bawah, atau strip (3-50 karakter). */
function username_valid(string $username): bool
{
    return preg_match('/^[A-Za-z0-9._-]{3,50}$/', $username) === 1;
}

/** Pesan galat untuk password baru, atau null bila memenuhi syarat. */
function galat_password(string $password, string $konfirmasi): ?string
{
    if (mb_strlen($password) < 8) {
        return 'Password minimal 8 karakter.';
    }
    if (mb_strlen($password) > 72) {
        return 'Password maksimal 72 karakter.';
    }
    if ($password !== $konfirmasi) {
        return 'Konfirmasi password tidak sama dengan password baru.';
    }

    return null;
}

/** Ambil password dari $_POST apa adanya (tanpa trim, spasi bisa jadi bagian password). */
function post_password(string $key): string
{
    $nilai = $_POST[$key] ?? '';

    return is_string($nilai) ? $nilai : '';
}
