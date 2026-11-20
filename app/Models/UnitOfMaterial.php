<?php

namespace App\Models;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Helper for unit-of-measure values.
 *
 * UNIT_OF_MATERIAL does not exist in this Oracle schema.
 * Units are sourced from distinct values already recorded in
 * MATERIALS.UNIT and ASSET_CATEGORY.ASSCAT_UNIT.
 * ASSCAT_UNIT stores the unit name directly as a VARCHAR2 string.
 */
class UnitOfMaterial
{
    /**
     * หน่วยนับสำหรับ "วัสดุ" — เอาจากที่ใช้จริงใน MATERIALS
     *
     * ของเดิมหน้า MAT-001 ฝังตัวเลือกไว้ในหน้าจอแค่ 5 แบบ (รีม กล่อง ชิ้น แพ็ค ขวด)
     * แต่ในฐานมีวัสดุ 19 แบบ ที่เหลือ เช่น ด้าม เล่ม ม้วน อัน จึงไม่มีให้เลือก
     * ร้ายกว่านั้นคือหน้าแก้ไขไม่มีตัวเลือกไหนตรงกับของเดิม เบราว์เซอร์เลยเลือก
     * ตัวแรกให้แทน พอกดบันทึก หน่วยนับก็เปลี่ยนเป็น "รีม" ทับของจริงโดยไม่มีอะไรเตือน
     *
     * ไม่รวมหน่วยของครุภัณฑ์ (เครื่อง คัน หลัง ตู้) เพราะคนละประเภทกัน
     * แต่คง 5 ตัวเดิมไว้เสมอ เผื่อฐานยังไม่มีวัสดุที่ใช้หน่วยนั้น
     */
    public static function materialNames(): Collection
    {
        $rows = DB::connection('oracle')->select("
            SELECT DISTINCT UNIT AS unit_name FROM MATERIALS WHERE UNIT IS NOT NULL ORDER BY 1
        ");

        return collect($rows)->pluck('unit_name')
            ->merge(['รีม', 'กล่อง', 'ชิ้น', 'แพ็ค', 'ขวด'])
            ->unique()
            ->sort()
            ->values();
    }

    /** Returns sorted distinct unit name strings from both master tables. */
    public static function allNames(): Collection
    {
        $rows = DB::connection('oracle')->select("
            SELECT DISTINCT u AS unit_name FROM (
                SELECT UNIT        AS u FROM MATERIALS        WHERE UNIT        IS NOT NULL
                UNION
                SELECT ASSCAT_UNIT AS u FROM ASSET_CATEGORY  WHERE ASSCAT_UNIT IS NOT NULL
            ) ORDER BY 1
        ");

        return collect($rows)->pluck('unit_name');
    }
}
