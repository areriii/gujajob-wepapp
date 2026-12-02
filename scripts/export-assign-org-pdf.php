<?php
/**
 * ASS-004 "หน่วยงานผู้รับจัดสรร" -> PDF ทั้งฝั่งส่วนกลางและฝั่งภูมิภาค
 * เป็นรายการเดียวกับที่ขึ้นในช่องตอนล็อกอิน แยกตาม zone_flg ของผู้ใช้
 *
 * รัน:  php scripts\export-assign-org-pdf.php
 *       php scripts\export-assign-org-pdf.php 1512     (ระบุ org_id ของ สกจ. อื่น)
 *
 * หา org_id ของ สกจ. จาก org_id ของผู้ใช้ได้ด้วย query ข้อ 2 ใน
 * database/oracle/ass004-org-filter-final.sql
 */
define('LARAVEL_START', microtime(true));
require __DIR__ . '/../vendor/autoload.php';
$app = require_once __DIR__ . '/../bootstrap/app.php';
$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();

use Illuminate\Support\Facades\DB;
use Barryvdh\DomPDF\Facade\Pdf;

$provinceOrgId = isset($argv[1]) ? (int) $argv[1] : 1514;

$province = DB::connection('oracle')
    ->table('GLB_ORGANIZATION')
    ->where('org_id', $provinceOrgId)
    ->first(['org_id', 'org_name']);

if ($province === null) {
    fwrite(STDERR, "ไม่พบหน่วยงาน org_id {$provinceOrgId}
");
    exit(1);
}

$variants = [
    'ass004-assign-org-central.pdf' => [
        'title' => 'ASS-004 หน่วยงานผู้รับจัดสรร — ส่วนกลาง',
        'note'  => 'รายการที่แสดงในช่อง "หน่วยงานผู้รับจัดสรร" เมื่อผู้ใช้สังกัดส่วนกลาง (zone_flg = C)',
        'sql'   => "select org_id, org_code, org_name
"
                 . "from   glb_organization
"
                 . "where  zone_flg = 'C'
"
                 . "and    org_flg = 1
"
                 . "and    org_org_id = 0
"
                 . "and    org_code <> '00000000'
"
                 . "order  by org_code",
    ],
    'ass004-assign-org-regional.pdf' => [
        'title' => 'ASS-004 หน่วยงานผู้รับจัดสรร — ภูมิภาค',
        'note'  => 'รายการที่แสดงในช่อง "หน่วยงานผู้รับจัดสรร" เมื่อผู้ใช้สังกัด '
                 . trim((string) $province->org_name) . ' (zone_flg = R)',
        'sql'   => "select org_id, org_code, org_name
"
                 . "from   glb_organization
"
                 . "where  zone_flg = 'R'
"
                 . "and    org_flg = 1
"
                 . "and    org_org_id = " . $provinceOrgId . "
"
                 . "order  by org_code",
    ],
];

$columns = ['ORG_ID', 'ORG_CODE', 'ORG_NAME'];
$numeric = ['ORG_ID' => true, 'ORG_CODE' => false, 'ORG_NAME' => false];

foreach ($variants as $name => $v) {
    $raw = DB::connection('oracle')->select($v['sql']);

    $rows = array_map(function ($r) use ($columns) {
        $u = array_change_key_case((array) $r, CASE_UPPER);
        $out = [];
        foreach ($columns as $c) { $out[$c] = trim((string) ($u[$c] ?? '')); }
        return $out;
    }, $raw);

    $pdf = Pdf::loadView('exports.org-table', [
        'rows'        => $rows,
        'columns'     => $columns,
        'numeric'     => $numeric,
        'title'       => $v['title'],
        'subtitle'    => 'schema ASSET, ตาราง GLB_ORGANIZATION - ' . count($rows) . ' หน่วยงาน - '
                       . $v['note'] . ' - ดึงข้อมูล ' . date('d/m/Y H:i'),
        'sql'         => $v['sql'],
        'fontRegular' => strtr(public_path('fonts/THSarabunNew.ttf'), [chr(92) => '/']),
        'fontBold'    => strtr(public_path('fonts/THSarabunNew-Bold.ttf'), [chr(92) => '/']),
        'fontSize'    => '14pt',
        'titleSize'   => '18pt',
        'metaSize'    => '12pt',
    ])->setPaper('a4', 'portrait');

    $path = __DIR__ . '/../storage/app/exports/' . $name;
    file_put_contents($path, $pdf->output());

    echo str_pad($name, 36) . str_pad(count($rows) . ' rows', 12)
       . number_format(filesize($path)) . " bytes
";
}
