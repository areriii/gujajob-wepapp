<?php
/**
 * Full Oracle schema export to portable SQL (structure + every row).
 *
 * Output: storage/app/db-export/
 *   01-schema/   tables, indexes, sequences, foreign keys
 *   02-data/     one INSERT file per table, parents before children
 *   load-all.sql master script that restores the schema from scratch
 */

require __DIR__ . '/../vendor/autoload.php';
$app = require_once __DIR__ . '/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Illuminate\Support\Facades\DB;

$root = realpath(__DIR__ . '/..');
$out  = $root . '/storage/app/db-export';
foreach (['01-schema', '02-data'] as $d) {
    if (! is_dir($out . '/' . $d)) {
        mkdir($out . '/' . $d, 0777, true);
    }
}

$db = DB::connection('oracle');

// Deterministic number formatting regardless of the client locale.
$db->statement("alter session set nls_numeric_characters = '.,'");

// DBMS_METADATA: readable DDL, no storage/tablespace noise, FKs emitted separately.
$transforms = [
    "'PRETTY',true",
    "'SQLTERMINATOR',true",
    "'SEGMENT_ATTRIBUTES',false",
    "'STORAGE',false",
    "'TABLESPACE',false",
    "'REF_CONSTRAINTS',false",
    "'CONSTRAINTS',true",
];
foreach ($transforms as $arg) {
    $db->statement('begin dbms_metadata.set_transform_param(dbms_metadata.session_transform,' . $arg . '); end;');
}

// DBMS_METADATA qualifies every object as "ASSET"."X". Dropping the prefix lets
// the same file restore into whatever schema the loader connects as.
$unqualify = fn (string $ddl): string => str_replace('"ASSET".', '', $ddl);

$header = function (string $what): string {
    return "-- GUJAJOB database export\n"
        . '-- ' . $what . "\n"
        . '-- schema: ASSET   generated: ' . date('Y-m-d H:i:s') . "\n"
        . "-- Run with NLS_LANG=.AL32UTF8 so Thai text loads correctly.\n\n";
};

$tables = array_map(
    fn ($r) => $r->table_name,
    $db->select('select table_name from user_tables order by table_name')
);

echo 'tables: ' . count($tables) . PHP_EOL;

// ---------- 01-schema/01-tables.sql ----------
$sql = $header('Tables, primary keys, unique and check constraints');
foreach ($tables as $t) {
    $ddl = $db->selectOne("select dbms_metadata.get_ddl('TABLE', :t) as d from dual", ['t' => $t])->d;
    $sql .= trim($unqualify((string) $ddl)) . "\n\n";
}
file_put_contents($out . '/01-schema/01-tables.sql', $sql);
echo "wrote 01-tables.sql\n";

// ---------- 01-schema/02-indexes.sql ----------
// Indexes that merely back a PK/UK are created with the table, so skip them.
$idx = $db->select(
    "select index_name from user_indexes
      where index_type <> 'LOB'
        and index_name not in (select index_name from user_constraints where index_name is not null)
      order by index_name"
);
$sql = $header('Indexes (' . count($idx) . ')');
foreach ($idx as $i) {
    $ddl = $db->selectOne("select dbms_metadata.get_ddl('INDEX', :n) as d from dual", ['n' => $i->index_name])->d;
    $sql .= trim($unqualify((string) $ddl)) . "\n\n";
}
file_put_contents($out . '/01-schema/02-indexes.sql', $sql);
echo 'wrote 02-indexes.sql (' . count($idx) . ")\n";

// ---------- 01-schema/03-sequences.sql ----------
$seqs = $db->select('select sequence_name from user_sequences order by sequence_name');
$sql = $header('Sequences (' . count($seqs) . ') - START WITH is the current live value');
foreach ($seqs as $s) {
    $ddl = $db->selectOne("select dbms_metadata.get_ddl('SEQUENCE', :n) as d from dual", ['n' => $s->sequence_name])->d;
    $sql .= trim($unqualify((string) $ddl)) . "\n\n";
}
file_put_contents($out . '/01-schema/03-sequences.sql', $sql);
echo 'wrote 03-sequences.sql (' . count($seqs) . ")\n";

// ---------- 01-schema/04-foreign-keys.sql ----------
// Applied after the data loads, so row order can never block a restore.
$fkRows = $db->select(
    "select c.table_name as child, r.table_name as parent, c.constraint_name as cname, c.status
       from user_constraints c
       join user_constraints r on r.constraint_name = c.r_constraint_name
      where c.constraint_type = 'R'
      order by c.table_name, c.constraint_name"
);
$sql = $header('Foreign keys (' . count($fkRows) . ') - run AFTER loading 02-data');
foreach ($tables as $t) {
    $has = false;
    foreach ($fkRows as $f) {
        if ($f->child === $t) {
            $has = true;
            break;
        }
    }
    if (! $has) {
        continue;
    }
    $ddl = $db->selectOne(
        "select dbms_metadata.get_dependent_ddl('REF_CONSTRAINT', :t) as d from dual",
        ['t' => $t]
    )->d;
    $sql .= trim($unqualify((string) $ddl)) . "\n\n";
}
file_put_contents($out . '/01-schema/04-foreign-keys.sql', $sql);
echo 'wrote 04-foreign-keys.sql (' . count($fkRows) . ")\n";

// ---------- load order: parents before children ----------
$deps = [];
foreach ($tables as $t) {
    $deps[$t] = [];
}
foreach ($fkRows as $f) {
    if ($f->child !== $f->parent && isset($deps[$f->child])) {
        $deps[$f->child][$f->parent] = true;
    }
}
$order = [];
$done  = [];
$guard = 0;
while (count($order) < count($tables) && $guard++ < 200) {
    foreach ($tables as $t) {
        if (isset($done[$t])) {
            continue;
        }
        $ready = true;
        foreach (array_keys($deps[$t]) as $p) {
            if (! isset($done[$p])) {
                $ready = false;
                break;
            }
        }
        if ($ready) {
            $order[]  = $t;
            $done[$t] = true;
        }
    }
}
foreach ($tables as $t) {   // any dependency cycle: append so nothing is lost
    if (! isset($done[$t])) {
        $order[] = $t;
    }
}

// ---------- 02-data ----------
$total  = 0;
$report = [];
foreach ($order as $i => $t) {
    $cols = $db->select(
        'select column_name, data_type from user_tab_columns
          where table_name = :t order by column_id',
        ['t' => $t]
    );

    // Render every value as a load-ready literal, so no client locale can alter it.
    $select = [];
    $names  = [];
    foreach ($cols as $c) {
        $names[] = $c->column_name;
        $cn      = '"' . $c->column_name . '"';
        $type    = strtoupper($c->data_type);
        if ($type === 'DATE') {
            $select[] = "to_char($cn, 'YYYY-MM-DD HH24:MI:SS')";
        } elseif (str_starts_with($type, 'TIMESTAMP')) {
            $select[] = "to_char($cn, 'YYYY-MM-DD HH24:MI:SS.FF6')";
        } elseif (in_array($type, ['NUMBER', 'FLOAT', 'BINARY_DOUBLE', 'BINARY_FLOAT'], true)) {
            $select[] = "to_char($cn, 'TM')";
        } else {
            $select[] = $cn;
        }
    }

    $colList = '"' . implode('", "', $names) . '"';
    $rows    = $db->select('select ' . implode(', ', $select) . ' from "' . $t . '"');

    $body  = $header('Data for ' . $t . ' (' . count($rows) . ' rows)');
    $body .= '-- load order ' . ($i + 1) . ' of ' . count($order) . "\n\n";

    $n = 0;
    foreach ($rows as $row) {
        $vals = [];
        $v    = array_values((array) $row);
        foreach ($cols as $k => $c) {
            $val  = $v[$k] ?? null;
            $type = strtoupper($c->data_type);
            if ($val === null || $val === '') {
                // An Oracle empty string IS null, so both map to NULL.
                $vals[] = 'NULL';
            } elseif ($type === 'DATE') {
                $vals[] = "TO_DATE('" . $val . "', 'YYYY-MM-DD HH24:MI:SS')";
            } elseif (str_starts_with($type, 'TIMESTAMP')) {
                $vals[] = "TO_TIMESTAMP('" . $val . "', 'YYYY-MM-DD HH24:MI:SS.FF6')";
            } elseif (in_array($type, ['NUMBER', 'FLOAT', 'BINARY_DOUBLE', 'BINARY_FLOAT'], true)) {
                $vals[] = (string) $val;
            } else {
                $vals[] = "'" . str_replace("'", "''", (string) $val) . "'";
            }
        }
        $body .= 'INSERT INTO "' . $t . '" (' . $colList . ') VALUES (' . implode(', ', $vals) . ");\n";
        $n++;
        if ($n % 500 === 0) {
            $body .= "COMMIT;\n";
        }
    }
    $body .= "\nCOMMIT;\n";

    $file = sprintf('%02d-%s.sql', $i + 1, strtolower($t));
    file_put_contents($out . '/02-data/' . $file, $body);
    $total   += $n;
    $report[] = [$t, $n, $file];
    echo sprintf("  %-28s %6d rows -> %s\n", $t, $n, $file);
}

// ---------- load-all.sql ----------
$master = "-- GUJAJOB: restore the whole ASSET schema from scratch.\n"
    . '-- Generated ' . date('Y-m-d H:i:s') . " from the live database.\n"
    . "--\n"
    . "-- Windows:  set NLS_LANG=.AL32UTF8\n"
    . "-- Linux:    export NLS_LANG=.AL32UTF8\n"
    . "-- then:     sqlplus asset/<password>@localhost:1521/orclpdb @load-all.sql\n"
    . "--\n"
    . '-- Total: ' . count($order) . ' tables, ' . number_format($total) . " rows.\n\n"
    . "set define off\nset sqlblanklines on\nset feedback off\nwhenever sqlerror continue\n\n"
    . "prompt == structure ==\n"
    . "@@01-schema/01-tables.sql\n"
    . "@@01-schema/02-indexes.sql\n"
    . "@@01-schema/03-sequences.sql\n\n"
    . "prompt == data ==\n";
foreach ($report as [$t, $n, $file]) {
    $master .= sprintf("prompt   %-28s %s rows\n", $t, number_format($n));
    $master .= '@@02-data/' . $file . "\n";
}
$master .= "\nprompt == foreign keys ==\n"
    . "@@01-schema/04-foreign-keys.sql\n\n"
    . "prompt == done ==\n"
    . "COMMIT;\n"
    . "exit\n";
file_put_contents($out . '/load-all.sql', $master);

echo PHP_EOL . 'TOTAL ROWS: ' . number_format($total) . PHP_EOL;
echo 'output: ' . $out . PHP_EOL;
