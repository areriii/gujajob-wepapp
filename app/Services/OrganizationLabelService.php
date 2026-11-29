<?php

namespace App\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * ตั้งชื่อหน่วยงานที่แสดงในรายการให้แยกออกจากกันได้
 *
 * GLB_ORGANIZATION มี 2157 แถว แต่ชื่อไม่ซ้ำเพียง 1271 ชื่อ เพราะโครงสร้างจริง
 * ของกรมฯ มีหน่วยงานชื่อเดียวกันอยู่ใต้หน่วยงานแม่คนละที่ เช่น "งานธุรการ" มี 89 แถว
 * (ของฝ่ายบริหารงานทั่วไปแต่ละจังหวัด ของกองแผนงาน ของกองฝึกอบรม ฯลฯ)
 * ทุกแถวเป็นหน่วยงานคนละหน่วยงานกันจริง org_id ไม่ซ้ำเลยสักแถว
 *
 * ถ้าเอา org_name มาแสดงเฉย ๆ ผู้ใช้จะเห็นบรรทัดซ้ำกันเป็นสิบ แล้วเลือกไม่ถูกว่าอันไหน
 * ของหน่วยงานตัวเอง จึงต่อท้ายด้วยชื่อหน่วยงานแม่ และถ้ายังชนกันอีกค่อยใส่รหัสกำกับ
 */
class OrganizationLabelService
{
    /**
     * ดึงหน่วยงานพร้อมชื่อหน่วยงานแม่
     *
     * ไม่ใช้ whereIn กรองสิทธิ์ เพราะผู้ใช้ระดับกรมมองเห็นเกิน 1000 แถว
     * ซึ่งชน ORA-01795 จึงดึงมาแล้วกรองใน PHP แทน
     *
     * @param  array<int,int>  $visibleOrgIds
     */
    public static function fetch(array $visibleOrgIds, string $keyword = '', ?int $limit = null): Collection
    {
        if (empty($visibleOrgIds)) {
            return collect();
        }

        $visible = array_flip($visibleOrgIds);
        $needle  = mb_strtoupper(trim($keyword));

        $rows = DB::connection('oracle')
            ->table('GLB_ORGANIZATION AS o')
            ->leftJoin('GLB_ORGANIZATION AS p', 'p.org_id', '=', 'o.org_org_id')
            ->orderBy('o.org_name')
            ->orderBy('o.org_id')
            ->get(['o.org_id', 'o.org_name', 'o.org_code', 'p.org_name AS parent_name'])
            ->filter(function ($org) use ($visible, $needle) {
                return isset($visible[(int) $org->org_id])
                    && ($needle === '' || mb_strpos(mb_strtoupper((string) $org->org_name), $needle) !== false);
            })
            ->values();

        return $limit !== null ? $rows->take($limit)->values() : $rows;
    }

    /**
     * เติมชื่อที่แสดงผลลงในแต่ละแถว ต้องส่งทั้งชุดมาพร้อมกัน
     * เพราะต้องรู้ว่าชื่อไหนยังชนกันอยู่ถึงจะตัดสินใจใส่รหัสได้
     *
     * @param  Collection<int,object>  $rows  แถวที่มี org_id, org_name, org_code, parent_name
     * @return Collection<int,object>  แถวเดิม + display_label
     */
    public static function withLabels(Collection $rows): Collection
    {
        $seen = [];

        foreach ($rows as $org) {
            $key = self::groupKey($org);
            $seen[$key] = ($seen[$key] ?? 0) + 1;
        }

        return $rows->map(function ($org) use ($seen) {
            $label = (string) $org->org_name;

            if (! empty($org->parent_name)) {
                $label .= ' — ' . $org->parent_name;
            }

            // ชื่อ + หน่วยงานแม่ ที่ยังชนกันอยู่ ต้องมีรหัสกำกับถึงจะเลือกได้ถูกแถว
            if (($seen[self::groupKey($org)] ?? 0) > 1 && ! empty($org->org_code)) {
                $label .= ' [' . $org->org_code . ']';
            }

            $org->display_label = $label;

            return $org;
        });
    }

    /**
     * รายการพร้อมใช้กับ x-searchable-select
     *
     * @param  array<int,int>  $visibleOrgIds
     * @return Collection<int,array{value:string,label:string}>
     */
    public static function options(array $visibleOrgIds, string $keyword = '', ?int $limit = null): Collection
    {
        return self::withLabels(self::fetch($visibleOrgIds, $keyword, $limit))
            ->map(fn ($org) => [
                'value' => (string) $org->org_id,
                'label' => $org->display_label,
            ])
            ->values();
    }

    /**
     * เติมตัวแยกให้ป้ายที่ซ้ำกัน ทีละขั้นเท่าที่จำเป็น
     *
     * ใช้ร่วมกันได้กับทุกรายการที่ป้ายซ้ำได้ ไม่เฉพาะหน่วยงาน
     * (รหัสครุภัณฑ์ใน ASS-009 ก็ใช้ตัวนี้) แต่ละขั้นเป็นฟังก์ชันที่รับ "ข้อมูลเสริม"
     * ของรายการนั้นแล้วคืนข้อความต่อท้าย ถ้ายังซ้ำอยู่ค่อยขยับไปขั้นถัดไป
     * จึงได้ป้ายที่สั้นที่สุดเท่าที่ยังแยกออกจากกันได้
     *
     * @param  array<int,string>            $labels  ป้ายตั้งต้น
     * @param  array<int,mixed>             $extras  ข้อมูลเสริมของแต่ละรายการ เรียงตรงกับ $labels
     * @param  array<int,callable>          $steps   ตัวสร้างข้อความต่อท้าย เรียงตามลำดับที่จะลองใช้
     * @return array<int,string>
     */
    public static function disambiguate(array $labels, array $extras, array $steps): array
    {
        foreach ($steps as $suffixOf) {
            $counts = array_count_values($labels);

            if ($counts === [] || max($counts) === 1) {
                break;
            }

            foreach ($labels as $i => $label) {
                if ($counts[$label] > 1) {
                    $labels[$i] = $label . $suffixOf($extras[$i]);
                }
            }
        }

        return $labels;
    }

    private static function groupKey(object $org): string
    {
        return $org->org_name . '|' . ($org->parent_name ?? '');
    }
}
