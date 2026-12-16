<?php
declare(strict_types=1);

require __DIR__ . '/bootstrap.php';
define('OS', PHP_OS_FAMILY === 'Windows' ? 'windows' : 'linux');
require __DIR__ . '/../lib/interfaces/client.php';
require __DIR__ . '/../lib/class/fs/fs.php';
require __DIR__ . '/../lib/class/fs/helper/fsHelper.php';
require __DIR__ . '/../lib/class/str/str.php';

check('transfer starts at zero', str::formatbytes(0) === "0\u{00A0}Byte");
check('negative size is unknown', str::formatbytes(-1) === '--');
check('positive sizes still use binary units', str::formatbytes(1024) === "1\u{00A0}KB");
$file = tmpfile();
try {
    $path = stream_get_meta_data($file)['uri'];
    check('empty file', str::formatbytes($path) === str::formatbytes(0));
    fwrite($file, str_repeat('x', 1536));
    fflush($file);
    clearstatcache(true, $path);
    check('file and numeric sizes agree', str::formatbytes($path) === "1.5\u{00A0}KB");
} finally {
    fclose($file);
}
