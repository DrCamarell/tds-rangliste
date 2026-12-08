<?php
// CLI: php tests/xlsx_dump.php <wordpress dir> <file.xlsx>  -> JSON {sheet: rows} (for tests/xlsx_test.py)
define('ABSPATH', rtrim($argv[1], '/') . '/');
require ABSPATH . 'wp-admin/includes/class-pclzip.php';
require __DIR__ . '/../plugin/tds-rangliste/includes/xlsx.php';
echo json_encode(tdsr_xlsx_read($argv[2]), JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);
