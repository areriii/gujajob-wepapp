<?php

namespace App\Http\Controllers;

use App\Services\OrganizationLabelService;
use App\Services\OrganizationVisibilityService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Barryvdh\DomPDF\Facade\Pdf;
use App\Services\AssetDepreciationCalculator;
use App\Services\XlsxReportService;

class AssetReportController extends Controller
{
    private const PER_PAGE = 10;

    /**
     * ปีงบประมาณที่เก่าที่สุดที่ยอมรับ
     *
     * ช่องปีงบประมาณเป็นช่องพิมพ์ จึงรับอะไรเข้ามาก็ได้ ต้องมีขอบล่างกันค่าขยะ
     * ใช้ 2500 ไม่ใช่ขอบของ datalist (ย้อนได้ 10 ปี) เพราะข้อมูลครุภัณฑ์จริง
     * เก่าไปถึงปีงบประมาณ 2559 ซึ่งเลยช่วงที่ datalist แสดง ถ้าตัดตาม datalist
     * ผู้ใช้จะออกรายงานปีที่มีข้อมูลอยู่จริงไม่ได้
     */
    private const OLDEST_FISCAL_YEAR = 2500;

    /**
     * เงื่อนไขการออกรายงานไม่ผ่าน
     *
     * บังคับให้กลับไปหน้าเงื่อนไขเสมอ ไม่ใช่หน้าก่อนหน้าตามค่าปริยายของ
     * ValidationException เพราะหน้าก่อนหน้าอาจเป็นหน้าพรีวิวที่ไม่มีฟอร์มให้แก้
     * ผู้ใช้จะเห็นข้อความแต่ไม่มีที่ให้แก้ไข (เส้นทางเดียวกับรายงานแบบที่ 1)
     */
    private function reportConditionError(string $message): \Illuminate\Validation\ValidationException
    {
        return \Illuminate\Validation\ValidationException::withMessages(['report' => $message])
            ->redirectTo(route('asset.reports.index'));
    }

    /**
     * ช่วงปีงบประมาณที่ยอมรับ — ขอบบนเผื่อปีถัดไปไว้หนึ่งปี
     * เพราะช่วงปลายปีงบประมาณผู้ใช้มักเตรียมรายงานของปีถัดไปล่วงหน้า
     *
     * @return array{0: int, 1: int}
     */
    private function fiscalYearBounds(): array
    {
        return [self::OLDEST_FISCAL_YEAR, \App\Services\FiscalYearService::current() + 1];
    }

    public function __construct(
        private readonly OrganizationVisibilityService $orgVisibility,
        private readonly AssetDepreciationCalculator $depreciationCalculator,
        private readonly XlsxReportService $xlsx,
    ) {}

    /**
     * Display the asset report form
     *
     * ทุกช่องเป็น dropdown ที่มีแต่ตัวเลือกที่ออกรายงานได้จริง (ให้เหมือนหน้าจัดพิมพ์รายงานวัสดุ)
     * เดิมเป็นช่องพิมพ์ค้นหา ผู้ใช้จึงเดาไม่ออกว่าต้องกรอกอะไรถึงจะมีข้อมูล
     */
    public function index(): View
    {
        $visibleOrgIds = $this->orgVisibility->visibleOrgIds((int) Auth::user()->org_id);
        $userOrgId = (int) Auth::user()->org_id;

        $assetOptions = $this->assetOptions($visibleOrgIds);
        $orgOptions = $this->organizationOptions($visibleOrgIds);
        [$oldestFiscalYear, $newestFiscalYear] = $this->fiscalYearBounds();

        return view('asset.ASS-009-print-asset-report.index', [
            'pageTitle'            => 'จัดพิมพ์รายงานครุภัณฑ์',
            'categoryOptions'      => $assetOptions['categories'],
            'assetsByCategory'     => $assetOptions['assetsByCategory'],
            'parentOrgOptions'     => $orgOptions['parents'],
            'subOrgsByParent'      => $orgOptions['subsByParent'],
            'fiscalYearsByOrg'     => $orgOptions['fiscalYearsByOrg'],
            'defaultParentOrgId'   => $orgOptions['defaultParentId'],
            'defaultSubOrgId'      => $orgOptions['defaultSubId'],
            'availableFiscalYears' => \App\Services\FiscalYearService::availableYears(10),
            'currentFiscalYear'    => \App\Services\FiscalYearService::current(),
            // ฝั่งหน้าเว็บเตือนช่วงปีด้วยเลขชุดเดียวกับที่เซิร์ฟเวอร์ตรวจ จะได้ไม่เพี้ยนกัน
            'oldestFiscalYear'     => $oldestFiscalYear,
            'newestFiscalYear'     => $newestFiscalYear,
            'userOrgId'            => $userOrgId,
        ]);
    }

    /**
     * ประเภทครุภัณฑ์ที่มีครุภัณฑ์อยู่จริง และรายการครุภัณฑ์ของแต่ละประเภท
     *
     * ดึงทั้งตารางแล้วกรองสิทธิ์ใน PHP เพราะรายชื่อหน่วยงานที่มองเห็นได้อาจเกินเพดาน IN ของ Oracle
     *
     * @param  array<int, int>  $visibleOrgIds
     * @return array{categories: array<int, array{value: int, label: string}>, assetsByCategory: array<int, array<int, array{value: int, label: string}>>}
     */
    private function assetOptions(array $visibleOrgIds): array
    {
        $visible = array_flip($visibleOrgIds);

        $rows = DB::connection('oracle')
            ->table('ASSET')
            ->join('ASSET_CATEGORY', 'ASSET.asscat_id', '=', 'ASSET_CATEGORY.id')
            ->leftJoin('GLB_ORGANIZATION', 'GLB_ORGANIZATION.org_id', '=', 'ASSET.org_id')
            ->selectRaw("ASSET.id, ASSET.org_id, ASSET.ass_code, ASSET.asscat_id, ASSET.ass_serail,
                ASSET_CATEGORY.asscat_code, ASSET_CATEGORY.asscat_name,
                GLB_ORGANIZATION.org_name,
                CASE WHEN ASSET.inspect_date IS NOT NULL THEN
                    TO_CHAR(ASSET.inspect_date,'DD-MM-')
                    || TO_CHAR(ASSET.inspect_date + INTERVAL '543' YEAR(3),'YYYY')
                END AS inspect_date_th,
                (SELECT MAX(aa2.status) KEEP (DENSE_RANK LAST ORDER BY aa2.id)
                 FROM ASSET_ASSIGNMENT_LIST aal2
                 JOIN ASSET_ASSIGNMENT aa2 ON aa2.id = aal2.ass_assign_id
                 WHERE aal2.asset_id = ASSET.id) AS aa_status")
            ->orderBy('ASSET_CATEGORY.asscat_code')
            ->orderBy('ASSET.ass_code')
            ->get()
            ->filter(fn ($row) => isset($visible[(int) $row->org_id]));

        $categories = [];
        $assetsByCategory = [];

        foreach ($rows as $row) {
            $categoryId = (int) $row->asscat_id;
            $categories[$categoryId] ??= [
                'value' => $categoryId,
                'label' => trim(((string) $row->asscat_code) . ' ' . ((string) $row->asscat_name)),
            ];

            // รหัสครุภัณฑ์จะต่อท้ายรหัสประเภทก็ต่อเมื่อครุภัณฑ์ถูกจัดสรรแล้ว (เหมือน AssetDisplayService)
            $code = ((string) ($row->aa_status ?? '') === '2' && trim((string) $row->ass_code) !== '')
                ? trim($row->asscat_code . ' ' . $row->ass_code)
                : (string) $row->asscat_code;

            $assetsByCategory[$categoryId][] = [
                'value' => (int) $row->id,
                'label' => $code . ' — ' . $row->asscat_name,
                'org'       => trim((string) ($row->org_name ?? '')),
                'serial'    => trim((string) ($row->ass_serail ?? '')),
                'inspected' => trim((string) ($row->inspect_date_th ?? '')),
            ];
        }

        foreach ($assetsByCategory as &$list) {
            $list = $this->disambiguateAssetLabels($list);
        }
        unset($list);

        return [
            'categories' => array_values($categories),
            'assetsByCategory' => $assetsByCategory,
        ];
    }

    /**
     * ทำให้รายการรหัสครุภัณฑ์ในหมวดเดียวกันแยกออกจากกันได้
     *
     * ครุภัณฑ์ที่ยังไม่ถูกจัดสรรจะไม่มีรหัสของตัวเอง ระบบจึงใช้รหัสประเภทแทน
     * ผลคือในหมวดหนึ่ง ๆ อาจมีหลายรายการที่ป้ายเหมือนกันเป๊ะ เช่นหมวดโน้ตบุ๊ก
     * มี 17 รายการที่อ่านว่า "7440-001-0004 — เครื่องคอมพิวเตอร์ ชนิดกระเป๋าหิ้ว" ทั้งหมด
     * ผู้ใช้จึงเลือกไม่ถูกว่าบรรทัดไหนคือเครื่องไหน
     *
     * เติมตัวแยกทีละขั้นเท่าที่จำเป็น เรียงจากสิ่งที่ผู้ใช้เข้าใจได้ก่อน
     * หน่วยงาน เลขเครื่อง แล้ววันที่ตรวจรับ ส่วนเลขอ้างอิงภายในระบบเป็นทางเลือกสุดท้าย
     * เพราะผู้ใช้ไม่รู้ความหมายของเลขนั้น
     *
     * @param  array<int,array{value:int,label:string,org:string,serial:string,inspected:string}>  $items
     * @return array<int,array{value:int,label:string}>
     */
    private function disambiguateAssetLabels(array $items): array
    {
        $labels = OrganizationLabelService::disambiguate(
            array_map(fn (array $i) => $i['label'], $items),
            $items,
            [
                fn (array $i) => $i['org'] !== '' ? ' · ' . $i['org'] : '',
                fn (array $i) => $i['serial'] !== '' ? ' · เลขเครื่อง ' . $i['serial'] : '',
                fn (array $i) => $i['inspected'] !== '' ? ' · ตรวจรับ ' . $i['inspected'] : '',
                fn (array $i) => ' · #' . $i['value'],
            ],
        );

        return array_map(
            fn (array $item, string $label) => ['value' => $item['value'], 'label' => $label],
            $items,
            $labels
        );
    }

    /**
     * คู่หน่วยงาน/หน่วยงานย่อยที่มีครุภัณฑ์อยู่จริง พร้อมปีงบประมาณที่มีข้อมูลของแต่ละคู่
     *
     * @param  array<int, int>  $visibleOrgIds
     */
    private function organizationOptions(array $visibleOrgIds): array
    {
        $visible = array_flip($visibleOrgIds);
        $userOrgId = (int) Auth::user()->org_id;

        // ปีงบประมาณไทยเริ่ม 1 ต.ค. เดือน 10-12 จึงนับเป็นปีถัดไป
        //
        // เงื่อนไขสถานะต้องตรงกับ assetLedgerData() ทุกตัว ไม่ใช่แค่ ASSET.ass_status
        // ครุภัณฑ์ที่จำหน่ายจบแล้วจะมีสถานะที่ใช้จริงเป็น 4/6 แม้ ass_status ยังเป็น 2 อยู่
        // ถ้ากรองด้วย ass_status เฉย ๆ dropdown จะเสนอหน่วยงาน/ปีที่กดแล้วได้รายงานว่าง
        $rows = DB::connection('oracle')->select("
            WITH completed_disposals AS (
                SELECT sl.ass_id, CASE WHEN s.reason = '3' THEN '6' ELSE '4' END AS final_status
                FROM ASSET_SELLING s
                JOIN ASSET_SELLING_LIST sl ON sl.selling_id = s.id
                WHERE s.reason IN ('1','2') AND s.selling_approval_status = 1
                GROUP BY s.id, sl.ass_id, s.reason, s.buyer
                HAVING COUNT(*) > 0 AND COUNT(*) = COUNT(sl.selling_real_price) AND TRIM(s.buyer) IS NOT NULL
                UNION ALL
                SELECT sl.ass_id, '6' AS final_status
                FROM ASSET_SELLING s
                JOIN ASSET_SELLING_LIST sl ON sl.selling_id = s.id
                WHERE s.reason = '3' AND s.selling_approval_status = 1
                GROUP BY s.id, sl.ass_id, s.reason
                HAVING COUNT(*) > 0 AND COUNT(*) = COUNT(sl.selling_real_price)
            )
            SELECT a.org_id,
                   o.org_name,
                   o.org_org_id AS parent_id,
                   p.org_name AS parent_name,
                   CASE WHEN EXTRACT(MONTH FROM a.inspect_date) >= 10
                        THEN EXTRACT(YEAR FROM a.inspect_date) + 544
                        ELSE EXTRACT(YEAR FROM a.inspect_date) + 543 END AS fiscal_year
            FROM ASSET a
            JOIN GLB_ORGANIZATION o ON o.org_id = a.org_id
            LEFT JOIN GLB_ORGANIZATION p ON p.org_id = o.org_org_id
            LEFT JOIN completed_disposals cd ON cd.ass_id = a.id
            WHERE a.inspect_date IS NOT NULL
              AND COALESCE(cd.final_status, a.ass_status) = '2'
        ");

        $parents = [];
        $subsByParent = [];
        $seenSub = [];
        $fiscalYearsByOrg = [];

        foreach ($rows as $row) {
            $orgId = (int) $row->org_id;
            $parentId = $row->parent_id === null ? null : (int) $row->parent_id;

            if ($parentId === null || ! isset($visible[$orgId]) || ! isset($visible[$parentId])) {
                continue;
            }

            $parents[$parentId] ??= ['value' => $parentId, 'label' => (string) $row->parent_name];

            if (! isset($seenSub[$parentId][$orgId])) {
                $seenSub[$parentId][$orgId] = true;
                $subsByParent[$parentId][] = ['value' => $orgId, 'label' => (string) $row->org_name];
            }

            $year = (int) $row->fiscal_year;
            $fiscalYearsByOrg[$orgId][$year] = true;
        }

        foreach ($fiscalYearsByOrg as $orgId => $years) {
            $list = array_keys($years);
            rsort($list);
            $fiscalYearsByOrg[$orgId] = $list;
        }

        foreach ($subsByParent as &$subs) {
            usort($subs, fn ($a, $b) => strcmp($a['label'], $b['label']));
        }
        unset($subs);

        // ค่าเริ่มต้น: หน่วยงานของผู้ใช้ที่ล็อกอิน ถ้าหน่วยงานนั้นไม่มีครุภัณฑ์ก็ใช้คู่แรกที่มี
        $defaultParentId = null;
        $defaultSubId = null;

        foreach ($subsByParent as $parentId => $subs) {
            foreach ($subs as $sub) {
                if ($sub['value'] === $userOrgId) {
                    $defaultParentId = $parentId;
                    $defaultSubId = $sub['value'];
                    break 2;
                }
            }
        }

        if ($defaultParentId === null) {
            $firstParent = array_key_first($subsByParent);
            if ($firstParent !== null) {
                $defaultParentId = $firstParent;
                $defaultSubId = $subsByParent[$firstParent][0]['value'];
            }
        }

        $parentList = array_values($parents);
        usort($parentList, fn ($a, $b) => strcmp($a['label'], $b['label']));

        return [
            'parents' => $parentList,
            'subsByParent' => $subsByParent,
            'fiscalYearsByOrg' => $fiscalYearsByOrg,
            'defaultParentId' => $defaultParentId,
            'defaultSubId' => $defaultSubId,
        ];
    }

    /**
     * Search for asset categories via autocomplete
     */
    public function searchCategories(Request $request): JsonResponse
    {
        $keyword = trim($request->string('q')->value());
        $visibleOrgIds = $this->orgVisibility->visibleOrgIds((int) Auth::user()->org_id);

        if ($keyword === '' || empty($visibleOrgIds)) {
            return response()->json(['data' => []]);
        }

        $escaped = $this->escapeLike($keyword);

        $categories = DB::connection('oracle')
            ->table('ASSET_CATEGORY')
            ->selectRaw("id, asscat_code, asscat_name")
            ->whereRaw("UPPER(asscat_code) LIKE UPPER(?) OR UPPER(asscat_name) LIKE UPPER(?)", 
                       ["%{$escaped}%", "%{$escaped}%"])
            ->orderBy('asscat_code')
            ->limit(20)
            ->get();

        $data = $categories->map(fn ($c) => [
            'id'    => $c->id,
            'code'  => $c->asscat_code,
            'name'  => $c->asscat_name,
            'label' => "{$c->asscat_code} {$c->asscat_name}",
        ]);

        return response()->json(['data' => $data]);
    }

    /**
     * Search for assets via autocomplete
     */
    public function searchAssets(Request $request): JsonResponse
    {
        $keyword = trim($request->string('q')->value());
        $categoryId = (int) $request->input('category_id', 0);
        $visibleOrgIds = $this->orgVisibility->visibleOrgIds((int) Auth::user()->org_id);

        // An asset code is only searchable within a chosen category.
        if ($keyword === '' || empty($visibleOrgIds) || $categoryId <= 0) {
            return response()->json(['data' => []]);
        }

        $escaped = $this->escapeLike($keyword);

        $assets = DB::connection('oracle')
            ->table('ASSET')
            ->join('ASSET_CATEGORY', 'ASSET.asscat_id', '=', 'ASSET_CATEGORY.id')
            ->selectRaw("ASSET.id, ASSET.ass_code, ASSET_CATEGORY.asscat_name, ASSET_CATEGORY.asscat_code,
                (SELECT MAX(aa2.status) KEEP (DENSE_RANK LAST ORDER BY aa2.id)
                 FROM ASSET_ASSIGNMENT_LIST aal2
                 JOIN ASSET_ASSIGNMENT aa2 ON aa2.id = aal2.ass_assign_id
                 WHERE aal2.asset_id = ASSET.id) AS aa_status")
            ->whereIn('ASSET.org_id', $visibleOrgIds)
            ->where('ASSET.asscat_id', $categoryId)
            ->whereRaw("UPPER(ASSET.ass_code) LIKE UPPER(?)", ["%{$escaped}%"])
            ->orderBy('ASSET.ass_code')
            ->limit(20)
            ->get();

        $data = $assets->map(fn ($a) => [
            'id'    => $a->id,
            'code'  => ((string) ($a->aa_status ?? '') === '2' && trim((string) $a->ass_code) !== '')
                ? trim($a->asscat_code . ' ' . $a->ass_code)
                : $a->asscat_code,
            'name'  => $a->asscat_name,
            'label' => (((string) ($a->aa_status ?? '') === '2' && trim((string) $a->ass_code) !== '')
                ? trim($a->asscat_code . ' ' . $a->ass_code)
                : $a->asscat_code) . " — {$a->asscat_name}",
        ]);

        return response()->json(['data' => $data]);
    }

    /**
     * Search for organizations via autocomplete
     */
    public function searchOrganizations(Request $request): JsonResponse
    {
        $keyword = trim($request->string('q')->value());
        $visibleOrgIds = $this->orgVisibility->visibleOrgIds((int) Auth::user()->org_id);

        if ($keyword === '' || empty($visibleOrgIds)) {
            return response()->json(['data' => []]);
        }

        $escaped = $this->escapeLike($keyword);

        $orgs = DB::connection('oracle')
            ->table('GLB_ORGANIZATION')
            ->select('org_id', 'org_name')
            ->whereIn('org_id', $visibleOrgIds)
            ->whereRaw("UPPER(org_name) LIKE UPPER(?)", ["%{$escaped}%"])
            ->orderBy('org_name')
            ->limit(20)
            ->get();

        $data = $orgs->map(fn ($o) => [
            'id'    => $o->org_id,
            'name'  => $o->org_name,
            'label' => $o->org_name,
        ]);

        return response()->json(['data' => $data]);
    }

    /**
     * Search for sub-organizations via autocomplete
     */
    public function searchSubOrganizations(Request $request): JsonResponse
    {
        $keyword = trim($request->string('q')->value());
        $parentOrgId = $request->filled('parent_org_id') ? (int) $request->input('parent_org_id') : null;
        $visibleOrgIds = $this->orgVisibility->visibleOrgIds((int) Auth::user()->org_id);

        if ($keyword === '' || empty($visibleOrgIds)) {
            return response()->json(['data' => []]);
        }

        $escaped = $this->escapeLike($keyword);

        $query = DB::connection('oracle')
            ->table('GLB_ORGANIZATION')
            ->select('org_id', 'org_name')
            ->whereIn('org_id', $visibleOrgIds)
            ->whereRaw("UPPER(org_name) LIKE UPPER(?)", ["%{$escaped}%"]);

        // If a parent org is specified, filter by hierarchy
        if ($parentOrgId !== null) {
            $query->where('org_org_id', $parentOrgId);
        }

        $subOrgs = $query->orderBy('org_name')
            ->limit(20)
            ->get();

        $data = $subOrgs->map(fn ($o) => [
            'id'    => $o->org_id,
            'name'  => $o->org_name,
            'label' => $o->org_name,
        ]);

        return response()->json(['data' => $data]);
    }

    /**
     * Generate asset register report (Report Type 1)
     */
    public function reportAssetRegister(Request $request): View|RedirectResponse
    {
        $categoryId = (int) $request->input('category_id', 0);
        $assetId = (int) $request->input('asset_id', 0);
        $visibleOrgIds = $this->orgVisibility->visibleOrgIds((int) Auth::user()->org_id);

        if ($assetId > 0 && ($error = $this->validateAssetBelongsToCategory($assetId, $categoryId, $visibleOrgIds)) !== null) {
            return redirect()
                ->route('asset.reports.index')
                ->withErrors(['report' => $error]);
        }

        $assets = $this->attachDepreciationData(
            $this->assetRegisterQuery($visibleOrgIds, $categoryId, $assetId)->orderBy('ASSET.ass_code')->get(),
            $request
        );

        return view('asset.ASS-009-print-asset-report.report-register', [
            'pageTitle' => 'รายงานทะเบียนคุมทรัพย์สิน',
            'assets'    => $assets,
            'generatedAt' => now('Asia/Bangkok')->addYears(543)->format('d/m/Y H.i') . ' น.',
        ]);
    }

    public function downloadAssetRegister(Request $request)
    {
        $categoryId = (int) $request->input('category_id', 0);
        $assetId = (int) $request->input('asset_id', 0);
        $visibleOrgIds = $this->orgVisibility->visibleOrgIds((int) Auth::user()->org_id);

        if ($assetId > 0 && ($error = $this->validateAssetBelongsToCategory($assetId, $categoryId, $visibleOrgIds)) !== null) {
            return redirect()->route('asset.reports.index')->withErrors(['report' => $error]);
        }

        $assets = $this->attachDepreciationData(
            $this->assetRegisterQuery($visibleOrgIds, $categoryId, $assetId)->orderBy('ASSET.ass_code')->get(),
            $request
        );
        $generatedAt = now('Asia/Bangkok')->addYears(543)->format('d/m/Y H.i') . ' น.';

        $pdf = Pdf::loadView('asset.ASS-009-print-asset-report.report-register-pdf', [
            'assets' => $assets,
            'generatedAt' => $generatedAt,
        ])->setPaper('a4', 'landscape');

        $response = (config('app.pdf_test_mode') || $this->pdfTestRequested($request))
            ? $pdf->stream('asset-register-report.pdf')
            : $pdf->download('asset-register-report.pdf');

        return $response->withHeaders([
            'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
            'Pragma' => 'no-cache',
        ]);
    }

    private function pdfTestRequested(Request $request): bool
    {
        return in_array(app()->environment(), ['local', 'testing'], true)
            && $request->boolean('pdf_test');
    }

    public function exportAssetRegister(Request $request)
    {
        $categoryId = (int) $request->input('category_id', 0);
        $assetId = (int) $request->input('asset_id', 0);
        $visibleOrgIds = $this->orgVisibility->visibleOrgIds((int) Auth::user()->org_id);
        $error = $this->validateAssetBelongsToCategory($assetId, $categoryId, $visibleOrgIds);

        if ($error !== null) {
            return redirect()->route('asset.reports.index')->withErrors(['report' => $error]);
        }

        $assets = $this->attachDepreciationData(
            $this->assetRegisterQuery($visibleOrgIds, $categoryId, $assetId)->orderBy('ASSET.ass_code')->get(),
            $request
        );

        if ($assets->isEmpty()) {
            return redirect()->route('asset.reports.index')->withErrors(['report' => 'ไม่พบข้อมูลสำหรับสร้างไฟล์รายงาน']);
        }

        $sheetAssets = $assets->map(fn ($asset) => $this->assetRegisterExportRow($asset))->values()->all();

        if ($this->xlsxTestRequested($request)) {
            return response()->view('asset.ASS-009-print-asset-report.excel-layout-test', [
                'assets' => $sheetAssets,
                'layout' => $this->xlsx->assetRegisterLayoutSpec($sheetAssets),
            ]);
        }

        return $this->xlsx->structuredAssetRegister('asset-register-report.xlsx', $sheetAssets);
    }

    private function xlsxTestRequested(Request $request): bool
    {
        return in_array(app()->environment(), ['local', 'testing'], true)
            && $request->boolean('xlsx_test');
    }

    private function assetRegisterExportRow(object $asset): array
    {
        $description = collect([
            $asset->ass_desc,
            $asset->ass_model ? 'รุ่น: ' . $asset->ass_model : null,
            $asset->ass_serail ? 'Serial No.: ' . $asset->ass_serail : null,
        ])->filter()->implode("\n");

        return [
            'government_department' => strtoupper(trim((string) ($asset->org_zone_flg ?? ''))) === 'C'
                ? 'กรมส่งเสริมสหกรณ์' : ($asset->org_name ?? '-'),
            'org_name' => $asset->org_name ?? '-',
            'asscat_name' => $asset->asscat_name ?? '-',
            'asset_code' => trim((string) ($asset->asscat_code ?? '') . ' ' . (string) ($asset->ass_code ?? '')),
            'sub_org_name' => $asset->sub_org_name ?? '-',
            'dealer_name' => $asset->dealer_name ?? '-',
            'inspect_date_th' => $asset->inspect_date_th ?? '-',
            'document' => collect([$asset->ass_contact_no, $asset->ass_contact_date_th])->filter()->implode(' / ') ?: '-',
            'description' => $description !== '' ? $description : '-',
            'ass_price' => $asset->ass_price !== null ? number_format((float) $asset->ass_price, 2, '.', '') : '0.00',
            'ass_lifetime' => $asset->ass_lifetime !== null ? (string) (int) $asset->ass_lifetime : '0',
            'depreciation_rate' => $asset->depreciation_rate !== null ? number_format((float) $asset->depreciation_rate, 2, '.', '') : '0.00',
            'annual_depreciation' => number_format((float) ($asset->annual_depreciation ?? 0), 2, '.', ''),
            'remarks' => $asset->remarks ?? '-',
            'depreciation_periods' => collect($asset->depreciation_periods ?? [])->map(fn ($period) => [
                'label' => $period['label'] ?? '-',
                'depreciation' => number_format((float) ($period['depreciation'] ?? 0), 2, '.', ''),
                'accumulated' => number_format((float) ($period['accumulated'] ?? 0), 2, '.', ''),
                'net_value' => number_format((float) ($period['net_value'] ?? 0), 2, '.', ''),
            ])->all(),
        ];
    }

    private function assetRegisterQuery(array $visibleOrgIds, int $categoryId, int $assetId): \Illuminate\Database\Query\Builder
    {
        $query = DB::connection('oracle')
            ->table('ASSET')
            ->join('ASSET_CATEGORY', 'ASSET.asscat_id', '=', 'ASSET_CATEGORY.id')
            ->leftJoin('GLB_ORGANIZATION AS ORG', 'ASSET.org_id', '=', 'ORG.org_id')
            ->leftJoin('GLB_ORGANIZATION AS SUB_ORG', 'ASSET.sub_org_id', '=', 'SUB_ORG.org_id')
            ->leftJoin('DEALER', 'ASSET.dealer_id', '=', 'DEALER.id')
            // Buddhist-era dates; adding INTERVAL '543' YEAR would fail on 29 February (ORA-01839).
            ->selectRaw("ASSET.id, ASSET.ass_code, ASSET.ass_desc, ASSET.ass_model, ASSET.ass_serail,
                ASSET.inspect_date, TO_CHAR(ASSET.inspect_date, 'DD/MM/') || (EXTRACT(YEAR FROM ASSET.inspect_date) + 543) AS inspect_date_th,
                ASSET.ass_price, ASSET.ass_lifetime, ASSET.ass_contact_no,
                TO_CHAR(ASSET.ass_contact_date, 'DD/MM/') || (EXTRACT(YEAR FROM ASSET.ass_contact_date) + 543) AS ass_contact_date_th,
                ASSET.remarks, ASSET.created_at, ASSET_CATEGORY.asscat_code, ASSET_CATEGORY.asscat_name,
                ASSET_CATEGORY.depreciation_rate, ORG.org_name, ORG.zone_flg AS org_zone_flg,
                SUB_ORG.org_name AS sub_org_name, DEALER.dealer_name,
                (SELECT MAX(aa2.status) KEEP (DENSE_RANK LAST ORDER BY aa2.id)
                 FROM ASSET_ASSIGNMENT_LIST aal2
                 JOIN ASSET_ASSIGNMENT aa2 ON aa2.id = aal2.ass_assign_id
                 WHERE aal2.asset_id = ASSET.id) AS aa_status")
            ->whereIn('ASSET.org_id', $visibleOrgIds);

        return $query->when($categoryId > 0, fn ($q) => $q->where('ASSET.asscat_id', $categoryId))
            ->when($assetId > 0, fn ($q) => $q->where('ASSET.id', $assetId));
    }

    private function attachDepreciationData(\Illuminate\Support\Collection $assets, Request $request): \Illuminate\Support\Collection
    {
        return $assets->map(function ($asset) use ($request) {
            $startDate = $asset->created_at ? \Carbon\Carbon::parse($asset->created_at) : null;
            $fiscalYear = (int) $request->input('fiscal_year', 0);
            if ($fiscalYear <= 0 && $startDate !== null) {
                $fiscalYear = $startDate->month >= 10 ? $startDate->year + 544 : $startDate->year + 543;
            }
            $calc = $this->depreciationCalculator->calculate((float) ($asset->ass_price ?? 0), (int) ($asset->ass_lifetime ?? 0), $startDate, $fiscalYear);
            $asset->annual_depreciation = $calc['annual'];
            $asset->depreciation_periods = $calc['periods'];
            return $asset;
        });
    }

    /**
     * Generate asset ledger report (Report Type 2)
     */
    public function reportAssetLedger(Request $request): View|RedirectResponse
    {
        $data = $this->assetLedgerData($request);

        return view('asset.ASS-009-print-asset-report.report-ledger', [
            'pageTitle'   => 'รายงานทะเบียนครุภัณฑ์',
            ...$data,
            'pdfUrl'      => route('asset.reports.ledger.download', $request->only(['fiscal_year', 'org_id', 'sub_org_id'])),
        ]);
    }

    public function downloadAssetLedger(Request $request)
    {
        $data = $this->assetLedgerData($request);

        $pdf = Pdf::loadView('asset.ASS-009-print-asset-report.report-ledger-pdf', $data)
            ->setPaper('a4', 'landscape');

        return config('app.pdf_test_mode')
            ? $pdf->stream('asset-ledger-report.pdf')
            : $pdf->download('asset-ledger-report.pdf');
    }

    public function exportAssetLedger(Request $request)
    {
        $data = $this->assetLedgerData($request);
        $fiscalYear = $data['fiscalYear'];
        $rows = $data['assets']->getCollection()->values()->map(function ($asset, $index) use ($fiscalYear) {
            $code = trim((string) ($asset->asscat_code ?? '')) . ' ' . trim((string) ($asset->ass_code ?? ''));

            return [
                $index + 1,
                $fiscalYear,
                $asset->inspect_date_th,
                $asset->asscat_group,
                $asset->asscat_name,
                trim($code),
                $asset->ass_desc,
                $asset->ass_model,
                $asset->ass_serail,
                1,
                $asset->asscat_unit,
                $asset->ass_price,
                $asset->sub_org_name,
                $asset->remarks,
                $asset->status_label,
            ];
        })->all();

        if (in_array(app()->environment(), ['local', 'testing'], true) && $request->boolean('xlsx_test')) {
            return response()->view('asset.ASS-009-print-asset-report.excel-ledger-layout-test', [
                'headers' => ['ลำดับ', 'ปีงบประมาณ', 'วันที่ตรวจรับ', 'หมวดครุภัณฑ์', 'ประเภทครุภัณฑ์', 'รหัสครุภัณฑ์', 'รายการ/รายละเอียด', 'ยี่ห้อ/รุ่น', 'Serial No.', 'จำนวน', 'หน่วยนับ', 'ราคาที่ได้มาต่อหน่วย', 'กลุ่ม/ฝ่าย', 'หมายเหตุ', 'สถานะ'],
                'rows' => $rows,
                'reportOrgLine' => $data['reportOrgLine'],
                'fiscalYear' => $fiscalYear,
            ]);
        }
        return $this->xlsx->structuredAssetLedger(
            'asset-ledger-report.xlsx',
            'รายงานทะเบียนครุภัณฑ์ ประจำปีงบประมาณ พ.ศ. ' . $fiscalYear,
            $data['reportOrgLine'],
            ['ลำดับ', 'ปีงบประมาณ', 'วันที่ตรวจรับ', 'หมวดครุภัณฑ์', 'ประเภทครุภัณฑ์', 'รหัสครุภัณฑ์', 'รายการ/รายละเอียด', 'ยี่ห้อ/รุ่น', 'Serial No.', 'จำนวน', 'หน่วยนับ', 'ราคาที่ได้มาต่อหน่วย', 'กลุ่ม/ฝ่าย', 'หมายเหตุ', 'สถานะ'],
            $rows,
        );
    }

    /** @return array{assets: \Illuminate\Pagination\LengthAwarePaginator, fiscalYear: int, orgId: int, subOrgId: int, reportOrgLine: string} */
    private function assetLedgerData(Request $request): array
    {
        // Buddhist-era fiscal year (e.g. 2568); a Gregorian year typed by mistake (e.g. 2025) is converted.
        $fiscalYear = (int) $request->input('fiscal_year', 0);
        if ($fiscalYear > 0 && $fiscalYear < 2400) {
            $fiscalYear += 543;
        }
        // GLB_ORGANIZATION เก็บกรมส่งเสริมสหกรณ์ไว้ด้วย ORG_ID = 0 และเป็นหน่วยงานแม่ของกองวิชาการ/กองฝึกอบรม
        // ถ้าแปลงค่าว่างเป็น 0 จะแยกไม่ออกจาก "ยังไม่ได้เลือก" แล้วหน่วยงานนั้นจะออกรายงานไม่ได้เลย
        $orgId = $request->filled('org_id') ? (int) $request->input('org_id') : null;
        $subOrgId = $request->filled('sub_org_id') ? (int) $request->input('sub_org_id') : null;
        $visibleOrgIds = $this->orgVisibility->visibleOrgIds((int) Auth::user()->org_id);

        if (($error = $this->validateOrganizationPair($orgId, $subOrgId, $visibleOrgIds)) !== null) {
            throw $this->reportConditionError($error);
        }

        // ปีที่ว่างหรือเป็นค่าขยะจะกลายเป็น 0 แล้ว dateRange() คืนปี -544/-543
        // ซึ่งทำให้ TO_DATE ฝั่ง Oracle ล้มด้วย ORA-01841 (ปีต้องไม่เป็นศูนย์) เป็น 500
        // จึงต้องตีกลับเป็นข้อความให้ผู้ใช้อ่านรู้เรื่องก่อนจะถึงคิวรี
        [$oldestFiscalYear, $newestFiscalYear] = $this->fiscalYearBounds();

        if ($fiscalYear < $oldestFiscalYear || $fiscalYear > $newestFiscalYear) {
            $typed = trim((string) $request->input('fiscal_year', ''));

            throw $this->reportConditionError($typed === ''
                ? 'กรุณากรอกปีงบประมาณ'
                : 'ปีงบประมาณ "' . \Illuminate\Support\Str::limit($typed, 20)
                    . '" ใช้ไม่ได้ กรุณากรอกเป็นปี พ.ศ. ระหว่าง ' . $oldestFiscalYear . ' ถึง ' . $newestFiscalYear);
        }

        // Fiscal year 2568 = 1 Oct 2024 - 30 Sep 2025, as everywhere else in the system.
        $range = \App\Services\FiscalYearService::dateRange($fiscalYear);

        $completedDisposals = DB::connection('oracle')
            ->table('ASSET_SELLING AS s')
            ->join('ASSET_SELLING_LIST AS sl', 'sl.selling_id', '=', 's.id')
            ->selectRaw("sl.ass_id, CASE WHEN s.reason = '3' THEN '6' ELSE '4' END AS final_status")
            ->whereIn('s.reason', ['1', '2'])
            ->where('s.selling_approval_status', 1)
            ->groupBy('s.id', 'sl.ass_id', 's.reason', 's.buyer')
            ->havingRaw("COUNT(*) > 0 AND COUNT(*) = COUNT(sl.selling_real_price) AND TRIM(s.buyer) IS NOT NULL")
            ->unionAll(
                DB::connection('oracle')
                    ->table('ASSET_SELLING AS s')
                    ->join('ASSET_SELLING_LIST AS sl', 'sl.selling_id', '=', 's.id')
                    ->selectRaw("sl.ass_id, '6' AS final_status")
                    ->where('s.reason', '3')
                    ->where('s.selling_approval_status', 1)
                    ->groupBy('s.id', 'sl.ass_id', 's.reason')
                    ->havingRaw('COUNT(*) > 0 AND COUNT(*) = COUNT(sl.selling_real_price)')
            );

        $query = DB::connection('oracle')
            ->table('ASSET')
            ->join('ASSET_CATEGORY', 'ASSET.asscat_id', '=', 'ASSET_CATEGORY.id')
            ->leftJoin('GLB_ORGANIZATION', 'ASSET.org_id', '=', 'GLB_ORGANIZATION.org_id')
            ->leftJoin('GLB_ORGANIZATION AS SUB_ORG', 'ASSET.sub_org_id', '=', 'SUB_ORG.org_id')
            ->leftJoinSub($completedDisposals, 'completed_disposals', 'completed_disposals.ass_id', '=', 'ASSET.id')
            ->selectRaw("ASSET.id, ASSET.ass_code, ASSET_CATEGORY.asscat_code, ASSET_CATEGORY.asscat_name,
                ASSET.ass_desc, ASSET.inspect_date,
                TO_CHAR(ASSET.inspect_date, 'DD-MM-') || (EXTRACT(YEAR FROM ASSET.inspect_date) + 543) AS inspect_date_th,
                ASSET.ass_price, ASSET.remain_price, ASSET.ass_status, ASSET.ass_model, ASSET.ass_serail,
                ASSET_CATEGORY.asscat_group, ASSET_CATEGORY.asscat_unit, ASSET.remarks,
                GLB_ORGANIZATION.org_name, SUB_ORG.org_name AS sub_org_name,
                CASE WHEN completed_disposals.final_status IS NOT NULL THEN completed_disposals.final_status ELSE ASSET.ass_status END AS effective_status,
                CASE WHEN completed_disposals.final_status IS NOT NULL THEN completed_disposals.final_status ELSE ASSET.ass_status END AS status_value,
                CASE WHEN COALESCE(completed_disposals.final_status, ASSET.ass_status) = '1' THEN 'ใช้งานได้'
                     WHEN COALESCE(completed_disposals.final_status, ASSET.ass_status) = '2' THEN 'ปกติ'
                     WHEN COALESCE(completed_disposals.final_status, ASSET.ass_status) = '3' THEN 'พร้อมจำหน่าย'
                     WHEN COALESCE(completed_disposals.final_status, ASSET.ass_status) = '4' THEN 'จำหน่ายแล้ว'
                     WHEN COALESCE(completed_disposals.final_status, ASSET.ass_status) = '5' THEN 'ชำรุด'
                     WHEN COALESCE(completed_disposals.final_status, ASSET.ass_status) = '6' THEN 'สูญหาย'
                     ELSE 'อื่น ๆ' END AS status_label")
            ->whereIn('ASSET.org_id', $visibleOrgIds)
            ->whereRaw("ASSET.inspect_date >= TO_DATE(?, 'YYYY-MM-DD') AND ASSET.inspect_date < TO_DATE(?, 'YYYY-MM-DD') + 1", [$range['start'], $range['end']])
            ->whereRaw("COALESCE(completed_disposals.final_status, ASSET.ass_status) = ?", ['2'])
            // The selected parent is validated against the child hierarchy above;
            // assets are stored against the selected child organization.
            ->when($subOrgId !== null, fn ($q) => $q->where('ASSET.org_id', $subOrgId));

        return [
            'assets' => $query->orderBy('ASSET.ass_code')->paginate(self::PER_PAGE),
            'fiscalYear' => $fiscalYear,
            'orgId' => $orgId,
            'subOrgId' => $subOrgId,
            'reportOrgLine' => $this->organizationLine($orgId, $subOrgId),
        ];
    }

    private function organizationLine(?int $orgId, ?int $subOrgId): string
    {
        // array_filter เฉย ๆ จะทิ้ง 0 ไปด้วย หัวรายงานจะหายชื่อกรมส่งเสริมสหกรณ์ไป
        $ids = array_values(array_filter([$orgId, $subOrgId], static fn ($id) => $id !== null));
        if ($ids === []) {
            return '';
        }

        $names = DB::connection('oracle')
            ->table('GLB_ORGANIZATION')
            ->whereIn('org_id', $ids)
            ->pluck('org_name', 'org_id');

        return collect($ids)->map(fn (int $id) => $names[$id] ?? null)->filter()->implode(' ');
    }

    /**
     * Ensure the requested asset really belongs to the requested category and is visible to the user.
     * Returns an error message, or null when the pair is valid.
     *
     * @param  array<int, int>  $visibleOrgIds
     */
    private function validateAssetBelongsToCategory(int $assetId, int $categoryId, array $visibleOrgIds): ?string
    {
        if ($categoryId <= 0) {
            return 'กรุณาเลือกประเภทครุภัณฑ์ก่อนเลือกรหัสครุภัณฑ์';
        }

        if (empty($visibleOrgIds)) {
            return 'ไม่พบครุภัณฑ์ที่เลือกในหน่วยงานที่ท่านมีสิทธิ์เข้าถึง';
        }

        $asset = DB::connection('oracle')
            ->table('ASSET')
            ->select('asscat_id')
            ->where('id', $assetId)
            ->whereIn('org_id', $visibleOrgIds)
            ->first();

        if ($asset === null) {
            return 'ไม่พบครุภัณฑ์ที่เลือกในหน่วยงานที่ท่านมีสิทธิ์เข้าถึง';
        }

        if ((int) $asset->asscat_id !== $categoryId) {
            return 'รหัสครุภัณฑ์ที่เลือกไม่อยู่ในประเภทครุภัณฑ์ที่เลือก';
        }

        return null;
    }

    /** @param array<int, int> $visibleOrgIds */
    private function validateOrganizationPair(?int $orgId, ?int $subOrgId, array $visibleOrgIds): ?string
    {
        // null = ยังไม่ได้เลือก ส่วน 0 คือ org_id ของกรมส่งเสริมสหกรณ์ ซึ่งเลือกได้จริง
        if ($orgId === null || $subOrgId === null) {
            return 'กรุณาเลือกหน่วยงานและหน่วยงานย่อย';
        }

        if (!in_array($orgId, $visibleOrgIds, true) || !in_array($subOrgId, $visibleOrgIds, true)) {
            return 'หน่วยงานที่เลือกอยู่นอกขอบเขตสิทธิ์ของผู้ใช้';
        }

        $isChild = DB::connection('oracle')
            ->table('GLB_ORGANIZATION')
            ->where('org_id', $subOrgId)
            ->where('org_org_id', $orgId)
            ->exists();

        return $isChild ? null : 'หน่วยงานย่อยไม่อยู่ภายใต้หน่วยงานที่เลือก';
    }

    /**
     * Helper to escape LIKE wildcards
     */
    private function escapeLike(string $value): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value);
    }
}

