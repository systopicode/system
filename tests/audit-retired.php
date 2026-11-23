<?php

declare(strict_types=1);

// A table a package retired is offered for removal although no class uses its
// prefix any more (log_requests, 2026-11-11); a foreign table under that
// prefix stays out of scope.
require __DIR__ . '/bootstrap.php';

use Systopic\Db\Connection;
use Systopic\Db\Schema\Audit;
use Systopic\Db\Schema\AuditKind;
use Systopic\Db\Schema\Registry;
use Systopic\Db\Schema\Schema;

$dsn = getenv('FLUXO_TEST_DSN') ?: throw new RuntimeException('Set FLUXO_TEST_DSN to an isolated MySQL database named fluxo_test_…');
$connection = Connection::create($dsn, getenv('FLUXO_TEST_USER') ?: 'root', getenv('FLUXO_TEST_PASSWORD') ?: '');
$database = (string) $connection->value('SELECT DATABASE()');
check('isolated test database', str_starts_with($database, 'fluxo_test_'));
$connection->exec("DROP DATABASE `$database`");
$connection->exec("CREATE DATABASE `$database` CHARACTER SET utf8mb4");
$connection->exec("USE `$database`");
$connection->database = $database;
Connection::setDefault($connection);
Schema::setDefaultTablePrefix('cms');

Registry::scanTables();
Registry::retire('log_requests');
$connection->exec('CREATE TABLE log_requests (request_id INT UNSIGNED PRIMARY KEY)');
$connection->exec('INSERT INTO log_requests VALUES (1)');
$connection->exec('CREATE TABLE log_foreign (foreign_id INT UNSIGNED PRIMARY KEY)');

$drops = static function () use ($connection): array {
    $found = [];
    foreach ((new Audit($connection))->run() as $action) {
        if ($action->kind === AuditKind::DropTable) {
            $found[$action->subject] = $action;
        }
    }
    return $found;
};

$found = $drops();
check('retired table offered for removal without a class on its prefix', isset($found['log_requests']));
check('it says why and that rows go with it', str_contains($found['log_requests']->describe, 'retired, 1 rows') && $found['log_requests']->destructive);
check('a foreign table under the same prefix stays out of scope', !isset($found['log_foreign']));

$audit = new Audit($connection);
$audit->apply(array_values(array_filter($audit->run(), static fn($a) => $a->kind === AuditKind::DropTable && $a->subject === 'log_requests')));
check('applied without failures', $audit->failures() === []);
check('gone after the drop, nothing offered again', !isset($drops()['log_requests']));

$connection->exec("DROP DATABASE `$database`");
echo "All retired-table audit checks passed.\n";
