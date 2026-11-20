<?php

/*
 * MAT-007 material balance report: filtered by organization only. A parent organization reports on
 * itself and its children; a child organization only on itself.
 * Oracle is replaced by recordingOracle() (tests/Pest.php); Vite assets are not loaded.
 */

use App\Models\SysUser;
use Illuminate\Support\Facades\DB;

// Province office 1512 with two child units.
const MAT_TREE = [1512 => [1512, 1588, 1590], 1588 => [1588], 1590 => [1590]];
// 9999 อยู่นอกสายงานของผู้ใช้ มีไว้พิสูจน์ว่ารายการถูกกรองสิทธิ์จริง
const MAT_ORG_NAMES = [1512 => 'สำนักงานสหกรณ์จังหวัดสระบุรี', 1588 => 'งานธุรการ', 1590 => 'งานพัสดุ', 9999 => 'งานธุรการ'];

beforeEach(fn () => $this->withoutVite());

afterEach(fn () => DB::purge('oracle'));

function signInAtOrganization(int $orgId): void
{
    test()->actingAs((new SysUser())->forceFill(['id' => 900 + $orgId, 'org_id' => $orgId, 'user_name' => 'mat tester']));
}

function materialOracle(): \Yajra\Oci8\Oci8Connection
{
    return recordingOracle(function (string $sql, array $bindings) {
        if (str_contains($sql, 'START WITH org_id = ?')) {
            return array_map(fn (int $id) => (object) ['org_id' => $id], MAT_TREE[$bindings[0]] ?? []);
        }
        if (str_contains($sql, 'FROM MATERIAL_INVENTORY inv')) {
            return [(object) ['id' => 1, 'mat_code' => 'M-0001', 'mat_name' => 'กระดาษ A4', 'unit' => 'รีม', 'balance' => 1234, 'unit_price' => 125]];
        }
        // รายชื่อหน่วยงาน + หน่วยงานแม่ สำหรับ dropdown ในหน้าเงื่อนไข
        // OrganizationLabelService ดึงมาทั้งหมดแล้วกรองสิทธิ์กับคำค้นใน PHP
        if (str_contains($sql, 'GLB_ORGANIZATION') && str_contains($sql, 'left join')) {
            return array_map(
                fn (int $id) => (object) [
                    'org_id'      => $id,
                    'org_name'    => MAT_ORG_NAMES[$id],
                    'org_code'    => 'C' . $id,
                    'parent_name' => $id === 1512 ? null : MAT_ORG_NAMES[1512],
                ],
                array_keys(MAT_ORG_NAMES)
            );
        }

        return [(object) ['org_name' => 'สำนักงานสหกรณ์จังหวัดสระบุรี']];
    });
}

/** Organization ids the MATERIAL_INVENTORY query was scoped to. */
function reportedOrgIds(\Yajra\Oci8\Oci8Connection $oracle): array
{
    return collect($oracle->recorded)->first(fn (array $q) => str_contains($q['sql'], 'FROM MATERIAL_INVENTORY inv'))['bindings'];
}

it('asks only for the organization, without a sub-organization field', function () {
    signInAtOrganization(1512);
    materialOracle();

    $this->get('/material/MAT-007-print-material-report')
        ->assertOk()
        ->assertSee('id="mainDepartment"', false)
        ->assertDontSee('หน่วยงานย่อย')
        ->assertDontSee('id="subDepartment"', false);

    $this->get('/material/MAT-007-print-material-report/sub-organizations/search?q=x')->assertNotFound();
});

it('offers the organizations as a dropdown that starts on the signed-in one', function () {
    signInAtOrganization(1588);
    materialOracle();

    $page = $this->get('/material/MAT-007-print-material-report')->assertOk();

    // ค่าเริ่มต้นคือหน่วยงานของผู้ใช้ที่ล็อกอิน
    $page->assertSee('name="org_id"', false)
        ->assertSee('value="1588"', false);

    // รายการตัวเลือกถูกฉีดเป็น JSON ไว้ที่ window._saOptions — ตรวจที่ก้อนนี้แทนทั้งหน้า
    // เพราะชื่อหน่วยงานของผู้ใช้ปรากฏที่แถบด้านบนของ layout อยู่แล้ว
    preg_match('/_saOptions\[.{0,10}mainDepartment.{0,10}\] = (\[.*?\]);/s', $page->getContent(), $matches);
    $options = json_decode($matches[1] ?? '[]', true);

    expect(array_column($options, 'value'))->toBe([1588]);
});

it('leaves the file format to the preview page', function () {
    signInAtOrganization(1512);
    materialOracle();

    // อาจารย์ขอให้ดูบนจอก่อน แล้วค่อยเลือกไฟล์ หน้าเงื่อนไขจึงไม่มีตัวเลือก PDF/Excel แล้ว
    $this->get('/material/MAT-007-print-material-report')
        ->assertOk()
        ->assertDontSee('name="exportFormat"', false);

    $this->get('/material/MAT-007-print-material-report/report-stock?org_id=1512')
        ->assertOk()
        ->assertSee('ดาวน์โหลด Excel')
        ->assertSee('พิมพ์ PDF');
});

it('suggests only the signed-in organization and its children', function () {
    signInAtOrganization(1512);
    $oracle = materialOracle();

    $response = $this->getJson('/material/MAT-007-print-material-report/organizations/search?q=งานธุรการ')
        ->assertOk()
        // 9999 ชื่อ "งานธุรการ" เหมือนกันแต่อยู่นอกสายงาน ต้องไม่โผล่
        ->assertJsonPath('data.0.id', 1588);

    expect($response->json('data'))->toHaveCount(1);

    // สิทธิ์ถูกกรองใน PHP ไม่ได้ส่งเป็น IN (…) เพราะผู้ใช้ระดับกรมมองเห็นหน่วยงานเกิน
    // เพดาน 1000 รายการของ Oracle แล้วจะได้ ORA-01795
    $orgQuery = collect($oracle->recorded)
        ->first(fn (array $q) => str_contains($q['sql'], 'GLB_ORGANIZATION') && str_contains($q['sql'], 'left join'));
    expect($orgQuery['bindings'])->toBe([]);
});

it('tells apart organizations that share a name', function () {
    signInAtOrganization(1512);
    materialOracle();

    $page = $this->get('/material/MAT-007-print-material-report')->assertOk();

    preg_match('/_saOptions\[.{0,10}mainDepartment.{0,10}\] = (\[.*?\]);/s', $page->getContent(), $matches);
    $labels = array_column(json_decode($matches[1] ?? '[]', true), 'label', 'value');

    // ชื่อหน่วยงานซ้ำกันได้จริงในฐาน จึงต้องต่อท้ายด้วยหน่วยงานแม่
    expect($labels[1588])->toBe('งานธุรการ — สำนักงานสหกรณ์จังหวัดสระบุรี');
    // หน่วยงานบนสุดไม่มีแม่ ก็แสดงชื่อเปล่า ๆ ตามเดิม
    expect($labels[1512])->toBe('สำนักงานสหกรณ์จังหวัดสระบุรี');
});

it('reports a parent organization together with its children', function () {
    signInAtOrganization(1512);
    $oracle = materialOracle();

    $this->get('/material/MAT-007-print-material-report/report-stock?org_id=1512')
        ->assertOk()
        ->assertSee('สำนักงานสหกรณ์จังหวัดสระบุรี')
        ->assertSee('M-0001')
        // Remaining quantity is a whole number; only the price keeps decimals.
        ->assertSee('<td class="number-cell">1,234</td>', false)
        ->assertSee('<td class="number-cell">125.00</td>', false);

    expect(reportedOrgIds($oracle))->toBe([1512, 1588, 1590]);
});

it('reports only the chosen child when a parent picks one of its children', function () {
    signInAtOrganization(1512);
    $oracle = materialOracle();

    $this->get('/material/MAT-007-print-material-report/report-stock?org_id=1588')->assertOk();

    expect(reportedOrgIds($oracle))->toBe([1588]);
});

it('lets a child organization report only on itself', function () {
    signInAtOrganization(1588);
    $oracle = materialOracle();

    $this->get('/material/MAT-007-print-material-report/report-stock?org_id=1588')->assertOk();
    expect(reportedOrgIds($oracle))->toBe([1588]);

    $this->get('/material/MAT-007-print-material-report/report-stock?org_id=1512')->assertForbidden();
    $this->get('/material/MAT-007-print-material-report/report-stock?org_id=1590')->assertForbidden();
    $this->get('/material/MAT-007-print-material-report/report-stock/export?org_id=1512')->assertForbidden();
});

it('requires an organization', function () {
    signInAtOrganization(1512);
    materialOracle();

    $this->get('/material/MAT-007-print-material-report/report-stock')->assertSessionHasErrors(['org_id' => 'กรุณากรอกข้อมูล']);
});
