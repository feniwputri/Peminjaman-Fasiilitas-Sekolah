<?php
declare(strict_types=1);

/**
 * Membuat hash password untuk kolom users.password.
 *
 * Pakai dari terminal (jalankan lokal, jangan simpan password asli di repo):
 *   php database/buat_hash.php "PasswordBaruKamu"
 *
 * Lalu salin hasilnya ke query, contoh:
 *   UPDATE users SET password = '<hash>' WHERE username = 'admin';
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Skrip ini hanya untuk dijalankan lewat terminal.');
}

$password = $argv[1] ?? '';

if ($password === '') {
    fwrite(STDERR, "Cara pakai: php database/buat_hash.php \"PasswordBaru\"\n");
    exit(1);
}

echo password_hash($password, PASSWORD_DEFAULT), PHP_EOL;
