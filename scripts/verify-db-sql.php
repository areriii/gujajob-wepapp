<?php
/**
 * Proves the generated export really restores.
 *
 * For every table it builds an empty scratch copy, replays that table's INSERT
 * file into it, then compares the copy against the live table both ways with
 * MINUS. Anything lost, mangled or mis-typed in the export shows up here.
 *
 * The scratch tables are dropped again; the live tables are never written to.
 */

require __DIR__ . '/../vendor/autoload.php';
$app = require_once __DIR__ . '/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Illuminate\Support\Facades\DB;

$root = realpath(__DIR__ . '/..');
$dir  = $root . '/storage/app/db-export/02-data';
$db   = DB::connection('oracle');
$db->statement("alter session set nls_numeric_characters = '.,'");

$files = glob($dir . '/*.sql');
sort($files);

$fail = 0;
$okRows = 0;

foreach ($files as $file) {
    // The header line names the table: "-- Data for X (n rows)"
    $text = file_get_contents($file);
    if (! preg_match('/^-- Data for (\S+) \((\d+) rows\)/m', $text, $m)) {
        echo 'SKIP (no header): ' . basename($file) . PHP_EOL;
        continue;
    }
    [$table, $expected] = [$m[1], (int) $m[2]];
    $scratch = 'ZZV_' . $table;
    if (strlen($scratch) > 30) {
        $scratch = 'ZZV_' . substr(md5($table), 0, 20);
    }

    // Split on INSERT line starts so a newline inside a string cannot break a statement.
    $lines = preg_split('/\R/', $text);
    $stmts = [];
    $cur   = null;
    foreach ($lines as $line) {
        if (str_starts_with($line, 'INSERT INTO "')) {
            if ($cur !== null) {
                $stmts[] = $cur;
            }
            $cur = $line;
        } elseif ($cur !== null) {
            if (str_starts_with($line, 'COMMIT;') || trim($line) === '') {
                $stmts[] = $cur;
                $cur = null;
            } else {
                $cur .= "\n" . $line;
            }
        }
    }
    if ($cur !== null) {
        $stmts[] = $cur;
    }

    try {
        $db->statement('DROP TABLE "' . $scratch . '" PURGE');
    } catch (Throwable $e) {
        // not there yet, which is the normal case
    }
    $db->statement('CREATE TABLE "' . $scratch . '" AS SELECT * FROM "' . $table . '" WHERE 1 = 0');

    $loaded = 0;
    $errors = [];
    foreach ($stmts as $s) {
        $s = rtrim(trim($s), ';');
        if ($s === '') {
            continue;
        }
        $s = preg_replace('/^INSERT INTO "' . preg_quote($table, '/') . '"/', 'INSERT INTO "' . $scratch . '"', $s, 1);
        try {
            $db->getPdo()->exec($s);
            $loaded++;
        } catch (Throwable $e) {
            if (count($errors) < 3) {
                $errors[] = substr($e->getMessage(), 0, 160);
            }
        }
    }

    $copyCount = (int) $db->selectOne('select count(*) as c from "' . $scratch . '"')->c;
    $liveCount = (int) $db->selectOne('select count(*) as c from "' . $table . '"')->c;
    $missing   = (int) $db->selectOne(
        'select count(*) as c from (select * from "' . $table . '" minus select * from "' . $scratch . '")'
    )->c;
    $extra = (int) $db->selectOne(
        'select count(*) as c from (select * from "' . $scratch . '" minus select * from "' . $table . '")'
    )->c;

    $db->statement('DROP TABLE "' . $scratch . '" PURGE');

    $good = $loaded === count($stmts)
        && $copyCount === $liveCount
        && $liveCount === $expected
        && $missing === 0
        && $extra === 0;

    printf(
        "%-7s %-28s stmts %5d  loaded %5d  live %5d  diff -%d/+%d\n",
        $good ? 'OK' : 'FAIL',
        $table,
        count($stmts),
        $loaded,
        $liveCount,
        $missing,
        $extra
    );
    foreach ($errors as $e) {
        echo '        ! ' . $e . PHP_EOL;
    }

    if ($good) {
        $okRows += $liveCount;
    } else {
        $fail++;
    }
}

echo PHP_EOL . ($fail === 0
    ? 'ALL TABLES VERIFIED - ' . number_format($okRows) . ' rows replay identically'
    : $fail . ' TABLE(S) FAILED') . PHP_EOL;

exit($fail === 0 ? 0 : 1);
