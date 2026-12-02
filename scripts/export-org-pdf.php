<?php
define('LARAVEL_START', microtime(true));
require __DIR__ . '/../vendor/autoload.php';
$app = require_once __DIR__ . '/../bootstrap/app.php';
$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();
use Illuminate\Support\Facades\DB;
use Barryvdh\DomPDF\Facade\Pdf;

ini_set('memory_limit', '2048M');

$o = DB::connection('oracle');
$raw = $o->select('SELECT * FROM glb_organization ORDER BY org_id');
$all = array_map(fn ($r) => array_change_key_case((array) $r, CASE_UPPER), $raw);
$allCols = array_keys($all[0]);

$fontRegular = strtr(public_path('fonts/THSarabunNew.ttf'), [chr(92) => '/']);
$fontBold    = strtr(public_path('fonts/THSarabunNew-Bold.ttf'), [chr(92) => '/']);

$numericCols = ['ORG_ID','ORG_ORG_ID','SUPER_PARENT_ID','PROV_PROVINCE_ID','CENTER_CENTER_ID',
                'DISTRICT_AMPHUR_ID','CREATED_BY','LAST_UPDATED_BY','PAY_ORG_ID'];

function fmt(array $row, array $cols, array $numericCols): array {
    $out = [];
    foreach ($cols as $c) {
        $v = $row[$c] ?? null;
        if ($v instanceof \DateTimeInterface) { $v = $v->format('Y-m-d'); }
        $v = (string) ($v ?? '');
        if (preg_match('/^(\d{4}-\d{2}-\d{2}) 00:00:00$/', $v, $m)) { $v = $m[1]; }
        $out[$c] = trim($v);
    }
    return $out;
}

$variants = [
    'glb_organization.pdf' => [
        'cols'  => ['ORG_ID','ORG_CODE','ORG_NAME','ORG_ABBR','ORG_ORG_ID','ZONE_FLG','ORG_FLG','PROV_PROVINCE_ID','CENTER_CENTER_ID'],
        'paper' => 'a4', 'orient' => 'landscape',
        'font'  => '11pt', 'title' => '16pt', 'meta' => '10pt',
    ],
    'glb_organization-full.pdf' => [
        'cols'  => $allCols,
        'paper' => [0, 0, 2384, 1684], // A1 landscape, so 30 columns fit
        'orient' => 'landscape',
        'font'  => '10pt', 'title' => '18pt', 'meta' => '11pt',
    ],
];

foreach ($variants as $name => $v) {
    $rows = array_map(fn ($r) => fmt($r, $v['cols'], $numericCols), $all);
    $numeric = [];
    foreach ($v['cols'] as $c) { $numeric[$c] = in_array($c, $numericCols, true); }

    $pdf = Pdf::loadView('exports.org-table', [
        'rows' => $rows, 'columns' => $v['cols'], 'numeric' => $numeric,
        'title' => 'GLB_ORGANIZATION',
        'subtitle' => 'schema ASSET - ' . number_format(count($all)) . ' แถว - ' . count($v['cols']) . ' คอลัมน์ - ดึงข้อมูล ' . date('d/m/Y H:i'),
        'fontRegular' => $fontRegular, 'fontBold' => $fontBold,
        'fontSize' => $v['font'], 'titleSize' => $v['title'], 'metaSize' => $v['meta'],
    ])->setPaper($v['paper'], $v['orient']);

    $pdf->getDomPDF()->getOptions()->set('isPhpEnabled', true);
    $path = __DIR__ . '/../storage/app/exports/' . $name;
    file_put_contents($path, $pdf->output());
    echo str_pad($name, 32) . ' ' . number_format(filesize($path)) . " bytes\n";
}
