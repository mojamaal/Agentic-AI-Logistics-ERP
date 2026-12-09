<?php
/**
 * Single entry point every page includes first.
 * Order matters: config -> db -> security/session -> auth -> functions -> domain engines.
 */
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/security.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/ui.php';
require_once __DIR__ . '/accounting.php';
require_once __DIR__ . '/freight.php';
require_once __DIR__ . '/billing.php';
require_once __DIR__ . '/docs.php';
require_once __DIR__ . '/crud.php';
require_once __DIR__ . '/navs.php';
