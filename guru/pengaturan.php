<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_role('guru');

require_once __DIR__ . '/../config/koneksi.php';
require_once __DIR__ . '/../includes/pengaturan.php';

halaman_pengaturan($pdo, 'guru');
