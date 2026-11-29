-- คืน SL2569005 กลับเป็น "รอการอนุมัติ" เพื่อให้มีใบชำรุดไว้เดโมการกรอกราคาขายขั้นต่ำ
--
-- ทำไมต้องมีไฟล์นี้
--   ตอนทดลองใช้ ใบชำรุดที่เคย "รอการอนุมัติ" (SL2569001, SL2569003) ถูกกดอนุมัติไปหมด
--   เหลือใบรออนุมัติใบเดียวคือ SL2569002 ซึ่งเหตุผลเป็น "สูญหาย" และระบบล็อกช่อง
--   ราคาขายขั้นต่ำไว้โดยตั้งใจ (ของหายไม่มีการขาย) เวลาเดโมจึงกรอกราคาไม่ได้เลย
--   ซึ่งเป็นอาการเดียวกับที่อาจารย์เจอตอน demo
--
-- ทำไมเลือกใบนี้
--   SL2569005 อนุมัติแล้วแต่ยังไม่เคยบันทึกผล ไม่มีผู้ซื้อ ไม่มีราคาขายจริง
--   และครุภัณฑ์ยัง ASS_STATUS = '1' การย้อนจึงแตะแค่หัวใบกับราคาขั้นต่ำ ไม่ต้องแก้อะไรอีก
--
--   ห้ามใช้ SL2569003 แทน เพราะใบนั้นบันทึกผลไปแล้ว มีผู้ซื้อ "ธีรทัต วงศ์จันทรา"
--   ราคาขายจริง 10000/2500 และครุภัณฑ์ถูกตั้งเป็น ASS_STATUS = '5' (จำหน่ายแล้ว)
--   ถ้าย้อนใบนั้นต้องลบผลการจำหน่ายกับรีเซ็ตสถานะครุภัณฑ์ตามไปด้วย
--
--   และห้ามใช้ SL2569004 เพราะ runbook กันใบนั้นไว้เดโม ASS-008 (บันทึกผลสดหน้าชั้น)
--
-- ล้างราคาขั้นต่ำด้วย เพื่อให้ตอนเดโมได้กรอกเองจริง ๆ ไม่ใช่เห็นค่าเดิมเติมไว้แล้ว
--
-- วิธีรัน (Git Bash)
--   { cat database/oracle/revert_sl2569005_to_pending.sql; echo; echo exit; } \
--     | sqlplus -S -L asset/<รหัส>@localhost:1521/orclpdb

SET DEFINE OFF;

UPDATE ASSET_SELLING
   SET SELLING_APPROVAL_STATUS = '0',
       SELLING_APPROVAL_DATE   = NULL,
       REJECT_REASON           = NULL,
       UPDATED_AT              = SYSDATE
 WHERE SELLING_CODE = 'SL2569005';

UPDATE ASSET_SELLING_LIST
   SET SELLING_MIN_PRICE = NULL,
       UPDATED_AT        = SYSDATE
 WHERE SELLING_ID = (SELECT ID FROM ASSET_SELLING WHERE SELLING_CODE = 'SL2569005');

COMMIT;

-- ตรวจผล ต้องได้สถานะ 0 วันที่ว่าง และราคาขั้นต่ำว่างทั้งสองรายการ
SELECT s.SELLING_CODE,
       s.SELLING_APPROVAL_STATUS,
       s.SELLING_APPROVAL_DATE,
       l.ID AS LIST_ID,
       l.SELLING_MIN_PRICE
  FROM ASSET_SELLING s
  JOIN ASSET_SELLING_LIST l ON l.SELLING_ID = s.ID
 WHERE s.SELLING_CODE = 'SL2569005'
 ORDER BY l.ID;

-- ───────────────────────────────────────────────────────────────────────────
-- ย้อนกลับเป็นแบบเดิม (ค่าก่อนแก้ อ่านจากฐานเมื่อ 2026-11-30)
--
-- UPDATE ASSET_SELLING
--    SET SELLING_APPROVAL_STATUS = '1',
--        SELLING_APPROVAL_DATE   = DATE '2026-09-15'
--  WHERE SELLING_CODE = 'SL2569005';
--
-- ราคาขั้นต่ำเดิม เรียงตาม ASSET_SELLING_LIST.ID จากน้อยไปมาก คือ 800 และ 9000
-- (ครุภัณฑ์ DEMO-ASSET-006 และ DEMO-ASSET-007 ตามลำดับ)
-- ───────────────────────────────────────────────────────────────────────────
