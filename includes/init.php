<?php
declare(strict_types=1);

/** Bootstrap: wajib di-require di baris pertama setiap halaman. */
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/csrf.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/tickets.php';
require_once __DIR__ . '/upload.php';
require_once __DIR__ . '/crm.php';
require_once __DIR__ . '/admin.php';
require_once __DIR__ . '/reports.php';

session_boot();
