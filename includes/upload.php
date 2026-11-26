<?php
declare(strict_types=1);

const FOTO_MAKS_BYTE = 2 * 1024 * 1024; // 2 MB
const FOTO_FOLDER = ['fasilitas', 'pengembalian'];
const FOTO_MIME = [
    'image/jpeg' => 'jpg',
    'image/png'  => 'png',
    'image/webp' => 'webp',
];

/**
 * Simpan foto dari $_FILES[...] ke uploads/<folder>/.
 * Return path relatif (untuk kolom foto di database) atau null jika tidak ada file.
 * Melempar RuntimeException dengan pesan yang aman ditampilkan ke pengguna.
 */
function simpan_foto(array $file, string $folder): ?string
{
    if (!in_array($folder, FOTO_FOLDER, true)) {
        throw new RuntimeException('Folder upload tidak valid.');
    }

    $error = $file['error'] ?? UPLOAD_ERR_NO_FILE;

    if ($error === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if ($error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE) {
        throw new RuntimeException('Ukuran foto terlalu besar (maksimal 2 MB).');
    }
    if ($error !== UPLOAD_ERR_OK) {
        throw new RuntimeException('Foto gagal diunggah. Silakan coba lagi.');
    }

    $tmp = (string) ($file['tmp_name'] ?? '');
    if (!is_uploaded_file($tmp)) {
        throw new RuntimeException('Foto gagal diunggah. Silakan coba lagi.');
    }
    if ((int) ($file['size'] ?? 0) > FOTO_MAKS_BYTE) {
        throw new RuntimeException('Ukuran foto terlalu besar (maksimal 2 MB).');
    }

    // Cek isi file, bukan ekstensi bawaan pengguna.
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($tmp);
    if ($mime === false || !isset(FOTO_MIME[$mime]) || @getimagesize($tmp) === false) {
        throw new RuntimeException('Format foto harus JPG, PNG, atau WebP.');
    }

    $dir = dirname(__DIR__) . '/uploads/' . $folder;
    if (!is_dir($dir) && !mkdir($dir, 0755, true)) {
        throw new RuntimeException('Folder upload tidak dapat dibuat.');
    }

    $nama = bin2hex(random_bytes(12)) . '.' . FOTO_MIME[$mime];
    if (!move_uploaded_file($tmp, $dir . '/' . $nama)) {
        throw new RuntimeException('Foto gagal disimpan di server.');
    }

    return 'uploads/' . $folder . '/' . $nama;
}

function path_foto_valid(?string $path): bool
{
    return $path !== null
        && preg_match('#^uploads/(fasilitas|pengembalian)/[A-Za-z0-9._-]+$#', $path) === 1;
}

function hapus_foto(?string $path): void
{
    if (!path_foto_valid($path)) {
        return;
    }

    $full = dirname(__DIR__) . '/' . $path;
    if (is_file($full)) {
        @unlink($full);
    }
}

/** URL foto untuk <img>, atau null bila belum ada/filenya tidak ada. */
function foto_url(?string $path, string $prefix = '../'): ?string
{
    if (!path_foto_valid($path)) {
        return null;
    }

    return is_file(dirname(__DIR__) . '/' . $path) ? $prefix . $path : null;
}
