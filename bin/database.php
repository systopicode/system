<?php

declare(strict_types=1);

/**
 * The database of the project in the current folder: the connection `main`,
 * as config.json and config.local.json give it.
 *
 *   php vendor/systopic/system/bin/database.php --status
 *       which database, how many tables, what else is in it. Writes nothing.
 *   php vendor/systopic/system/bin/database.php --rename=<name>
 *       gives the database a new name: creates <name> when it is missing,
 *       moves every table into it (one RENAME TABLE, nothing is copied), and
 *       writes <name> into config.local.json. The old database stays, empty.
 *       Stops before it starts when <name> is not empty, or when the old one
 *       has views, triggers, routines or events.
 *   php vendor/systopic/system/bin/database.php --drop=<name>
 *       drops a database that is empty, never the one `main` uses.
 *
 * On a hosting panel (Plesk) the user may not create databases: --rename
 * then says so; create <name> in the panel for the same user and run it
 * again. The empty old one is dropped there too.
 *
 * config.local.json is copied to var/config-backup/<time>/ before it
 * changes. Asks before it moves and before it drops (ScriptRun::confirm()).
 * Logic: Systopic\Db\RenameDatabase.
 *
 * @setup      the database: what is in it, give it a new name, drop an empty one
 * @setup-run  --status
 */

use Systopic\Db\Connection;
use Systopic\Db\RenameDatabase;
use Systopic\System\Config\Config;
use Systopic\System\Config\Layout;
use Systopic\System\Config\Tree;
use Systopic\System\Setup\ScriptRun;
use Systopic\System\Setup\Setup;

$root = str_replace('\\', '/', (string) getcwd());
if (!is_file("$root/vendor/autoload.php") || !is_dir("$root/config")) {
	fwrite(STDERR, "run this in a project: no vendor/autoload.php or config/ here\n");
	exit(2);
}
require "$root/vendor/autoload.php";

$say = static fn(string $line) => print($line . "\n");
$fail = static function (string $line): never {
	fwrite(STDERR, $line . "\n");
	exit(1);
};

[$option, $value] = array_pad(explode('=', $argv[1] ?? '--status', 2), 2, '');
if (!in_array($option, ['--status', '--rename', '--drop'], true)) {
	fwrite(STDERR, "usage: database.php --status | --rename=<name> | --drop=<name>\n");
	exit(2);
}

try {
	$access = Config::boot("$root/config", ScriptRun::server(), $root)->connection('main');
} catch (Throwable $e) {
	$fail('no config to read the database from: ' . $e->getMessage());
}
$current = (string) ($access['name'] ?? '');
if (($access['driver'] ?? 'mysql') !== 'mysql') {
	$fail('only MySQL / MariaDB: the connection main is ' . $access['driver']);
}
try {
	$server = RenameDatabase::connect($access);
} catch (Throwable $e) {
	$fail('the database server does not answer: ' . $e->getMessage());
}
$host = (string) ($access['host'] ?? 'localhost');

if ($option === '--status') {
	$say("main: '$current' on $host as " . $server->user());
	if ($current === '' || !$server->exists($current)) {
		$say($current === '' ? 'no database named' : 'it does not exist');
		exit(0);
	}
	$say(count($server->tables($current)) . ' tables');
	foreach ($server->others($current) as $kind => $names) {
		$say("$kind: " . implode(', ', $names));
	}
	exit(0);
}

$name = trim($value);
if ($name === '') {
	$fail("$option needs a name: $option=<name>");
}

if ($option === '--drop') {
	if (strcasecmp($name, $current) === 0) {
		$fail("'$name' is the database main uses, it is not dropped");
	}
	if (!$server->exists($name)) {
		$fail("there is no database '$name'");
	}
	if (!$server->isEmpty($name)) {
		$fail("'$name' is not empty (" . count($server->tables($name)) . ' tables), it is not dropped');
	}
	if (!ScriptRun::confirm("Drop the empty database '$name' on $host?")) {
		$say('nothing dropped');
		exit(0);
	}
	try {
		$server->dropEmpty($name);
	} catch (Throwable $e) {
		$fail("cannot drop '$name': " . $e->getMessage() . ' — drop it in the hosting panel');
	}
	$say("'$name' dropped");
	exit(0);
}

// --rename
if ($current === '') {
	$fail('the connection main names no database');
}
$problems = $server->problems($current, $name);
if ($problems !== []) {
	$fail(implode("\n", $problems));
}
$tables = $server->tables($current);
$create = !$server->exists($name);
$question = 'Move the ' . count($tables) . " tables of '$current' into "
	. ($create ? "a new database '$name'" : "the empty database '$name'")
	. " on $host, and let main use '$name' from then on?";
if (!ScriptRun::confirm($question)) {
	$say('nothing changed');
	exit(0);
}

$localFile = "$root/config/config.local.json";
$local = Setup::readJson($localFile);
if ($local === null) {
	$fail('config.local.json is no plain JSON (comments?) — nothing changed');
}

if ($create) {
	try {
		$server->create($name, $current);
	} catch (Throwable $e) {
		$fail("cannot create '$name': " . $e->getMessage() . "\n"
			. "nothing changed. Create the database '$name' in the hosting panel, with access for "
			. ($server->user() ?: (string) ($access['user'] ?? '')) . ', then run this again.');
	}
	$say("'$name' created");
}
try {
	$moved = $server->move($current, $name);
} catch (Throwable $e) {
	// one statement: nothing has moved. A database made a moment ago goes again
	if ($create && $server->isEmpty($name)) {
		try {
			$server->dropEmpty($name);
		} catch (Throwable) {
			// it stays, empty - the message below is what matters
		}
	}
	$fail('nothing moved: ' . $e->getMessage() . "\nThe user needs ALTER and DROP on '$current', CREATE and INSERT on '$name'.");
}
$say("$moved tables moved from '$current' to '$name'");

$stamp = date('Ymd-His');
if (is_file($localFile)) {
	$dir = "$root/var/config-backup/$stamp";
	@mkdir($dir, 0775, true);
	copy($localFile, "$dir/config.local.json");
	@chmod("$dir/config.local.json", 0600);
}
$data = Layout::lift($local);
Tree::put($data, ['packages', 'db', 'connections', 'main', 'name'], $name);
if (!Setup::writeJson($localFile, $data)) {
	$fail("the tables are in '$name' now, but config.local.json could not be written.\n"
		. "Set packages.db.connections.main.name to '$name' by hand (or in the setup).");
}
$say("config.local.json: main uses '$name'");

try {
	$check = Connection::open(['name' => $name] + $access);
	$count = (int) $check->value('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()');
	$say("checked: '$name' answers with $count tables");
} catch (Throwable $e) {
	$say("the tables are in '$name', but it does not answer with this access: " . $e->getMessage());
}
$say("'$current' is empty now. Drop it: database.php --drop=$current (or in the hosting panel)");
exit(0);
