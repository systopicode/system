<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
use Systopic\System\Auth\AuthConfig;
use Systopic\System\Config\Config;
use Systopic\System\Config\Schema;
use Systopic\System\Tables\Users\Operator;

// The minimum per stage comes from the definition, over it a value of the project.
$dir = sys_get_temp_dir() . '/password-stage-' . getmypid();
mkdir($dir);
$boot = static function (string $instance, ?int $length = null) use ($dir): void {
    Schema::reset();
    $auth = $length === null ? [] : ['auth' => ['passwordLength' => $length]];
    file_put_contents("$dir/config.json", json_encode(['packages' => ['system' => $auth + ['constants' => ['PROJECT_NAMESPACE' => 'Fixture']]]]));
    file_put_contents("$dir/config.local.json", json_encode(['packages' => ['system' => ['instance' => $instance]]]));
    Config::boot($dir, [], $dir);
};
try {
    foreach (['DEV.ojoffice' => 6, 'STAGING' => 6, 'RC' => 15, 'LIVE' => 15, 'LIVE.web2' => 15] as $instance => $length) {
        $boot($instance);
        check("$instance: new passwords need $length", AuthConfig::passwordLength() === $length);
        check("$instance: setting a short password", (Operator::passwordProblems('kv7q2m', 'kv7q2m', false) === []) === ($length === 6));
        $live = str_starts_with($instance, 'LIVE');
        check("$instance: a short password must be replaced only on LIVE", AuthConfig::mustReplace('kv7q2m') === $live);
        check("$instance: a long one signs in", !AuthConfig::mustReplace('a long passphrase'));
    }
    $boot('LIVE');
    check('14 characters are too short, umlauts count once', AuthConfig::mustReplace(str_repeat('äö', 7)));
    check('15 characters with umlauts are enough', !AuthConfig::mustReplace(str_repeat('äöü', 5)));
    $boot('LIVE', 8);
    check('a value of the project counts on LIVE, too', AuthConfig::passwordLength() === 8 && !AuthConfig::mustReplace('kv7q2m9x') && AuthConfig::mustReplace('kv7q2m9'));
} finally {
    array_map('unlink', glob("$dir/*"));
    rmdir($dir);
}
