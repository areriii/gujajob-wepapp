/**
 * ฉากของภาพ Screen Layout ทั้ง 87 ภาพใน SRS and Design Spec
 *
 * ภาพที่ 28, 30, 34, 91, 92 เป็น Report Layout ที่วาดเองพร้อมหมายเลขกำกับ ไม่ใช่ภาพหน้าจอ
 * จึงไม่แตะ
 *
 * modal: ดัชนีของ .confirm-overlay บนหน้านั้น (เริ่มที่ 0) prep จะเปิดให้เอง
 * submit: prep กดปุ่มจนเปลี่ยนหน้า ต้องรอโหลดใหม่ก่อนถ่าย
 */

export const OPEN_MODAL = (i) => `
  const all = [...document.querySelectorAll('.confirm-overlay')];
  if (!all[${i}]) return 'ไม่มี overlay ลำดับ ${i} (มี ' + all.length + ' อัน)';
  all[${i}].classList.add('is-visible');
  all[${i}].setAttribute('aria-hidden', 'false');
  return 'เปิด overlay ' + ${i} + '/' + all.length + ' : ' +
         (all[${i}].querySelector('h3')?.textContent.trim() || '-');
`;

const M1 = '/material/MAT-001-manage-material-items';
const M2 = '/material/MAT-002-record-material-receiving';
const M3 = '/material/MAT-003-withdraw-material';
const M4 = '/material/MAT-004-receive-material-transfer';
const M5 = '/material/MAT-005-material-register';
const M6 = '/material/MAT-006-record-balance-setting';
const M7 = '/material/MAT-007-print-material-report';
const A1 = '/asset/ASS-001-manage-asset-categories';
const A2 = '/asset/ASS-002-manage-supplier-information';
const A3 = '/asset/ASS-003-manage-asset-registration';
const A4 = '/asset/ASS-004-assign-asset-to-department';
const A5 = '/asset/ASS-005-receive-department-registered-asset';
const A6 = '/asset/ASS-006-request-asset-disposal';
const A7 = '/asset/ASS-007-approve-asset-disposal';
const A8 = '/asset/ASS-008-record-asset-disposal-result';
const A9 = '/asset/ASS-009-print-asset-report';

const ok = `return document.querySelector('h2')?.textContent.trim() || '(ไม่มีหัวข้อ)';`;

export const SCENES = [
  { fig: 1, url: M1, prep: ok },
  { fig: 2, url: M1 + '/create', prep: ok },
  { fig: 3, url: M1 + '/create', modal: 0 },
  { fig: 4, url: M1 + '/MAT-1001', prep: ok },
  { fig: 5, url: M1 + '/MAT-1001/edit', prep: ok },
  { fig: 6, url: M1 + '/MAT-1001/edit', modal: 0 },
  { fig: 7, url: M1 + '/MAT-1001', modal: 0 },

  { fig: 8, url: M2, prep: ok },
  { fig: 9, url: M2 + '/create', prep: ok },
  { fig: 10, url: M2 + '/create', modal: 0 },
  { fig: 11, url: M2 + '/MPR-00001', prep: ok },
  { fig: 12, url: M2 + '/MPR-00001/edit', prep: ok },
  { fig: 13, url: M2 + '/MPR-00001/edit', modal: 0 },
  { fig: 14, url: M2, modal: 0 },

  { fig: 15, url: M3, prep: ok },
  { fig: 16, url: M3 + '/create?withdraw_mode=LARGE_LOT', prep: ok },
  { fig: 17, url: M3 + '/create?withdraw_mode=LARGE_LOT', modal: 0 },
  { fig: 18, url: M3 + '/MWD-6800001', prep: ok },
  { fig: 19, url: M3 + '/approvals', prep: ok },
  { fig: 20, url: M3 + '/approvals/MWD-6800001', prep: ok },
  { fig: 21, url: M3 + '/approvals/MWD-6800001', modal: 0 },
  { fig: 22, url: M3 + '/approvals/MWD-6800001', modal: 1 },

  { fig: 23, url: M4, prep: ok },
  { fig: 24, url: M4 + '/MWD-7000003', prep: ok },
  // MAT-004 ใช้ overlay คนละคลาส (.mat004-overlay) ไม่ใช่ .confirm-overlay
  {
    fig: 25, url: M4 + '/MWD-7000003', prep: `
      const ov = document.querySelector('.mat004-overlay');
      if (!ov) return 'ไม่พบ overlay ของ MAT-004';
      ov.classList.add('is-visible');
      ov.setAttribute('aria-hidden', 'false');
      return 'เปิด ' + ov.querySelector('.mat004-modal-title').textContent.trim();
    `,
  },

  { fig: 26, url: M5, prep: ok },
  { fig: 27, url: M5 + '?search_type=code&keyword=MAT-1001', prep: ok },

  { fig: 29, url: M6, prep: ok },

  // 1.31 = เงื่อนไข + พรีวิว (ส่วนที่ 2) / 1.32 = เลือกประเภทรายงาน (ส่วนที่ 1)
  {
    fig: 31, url: M7, prep: `
      const c = document.querySelector('.condition-section');
      if (c) c.scrollIntoView({ block: 'center' });
      return 'ปุ่ม ' + [...document.querySelectorAll('.export-actions button')].map(b => b.textContent.trim()).join(',');
    `,
  },
  // 1.32 = ขั้นตอนเลือกหน่วยงาน (เปิดรายการหน่วยงาน) ไม่ใช่หน้าเดียวกับ 1.31
  {
    fig: 32, url: M7, prep: `
      const box = document.querySelector('.guja-autocomplete');
      if (!box) return 'ไม่พบช่องเลือกหน่วยงาน';
      box.querySelector('.guja-autocomplete__input').click();
      await new Promise(r => globalThis.setTimeout(r, 500));
      const n = box.querySelectorAll('.guja-autocomplete__item').length;
      return 'เปิดรายการหน่วยงาน ' + n + ' รายการ';
    `,
  },
  { fig: 33, url: M7 + '/report-stock?org_id=382', prep: ok },

  { fig: 35, url: A1, prep: ok },
  { fig: 36, url: A1 + '/create', prep: ok },
  { fig: 37, url: A1 + '/create', modal: 0 },
  { fig: 38, url: A1 + '/655', prep: ok },
  { fig: 39, url: A1 + '/655/edit', prep: ok },
  { fig: 40, url: A1 + '/655/edit', modal: 0 },
  { fig: 41, url: A1, modal: 0 },

  { fig: 42, url: A2, prep: ok },
  { fig: 43, url: A2 + '/create', prep: ok },
  { fig: 44, url: A2 + '/create', modal: 0 },
  { fig: 45, url: A2 + '/16', prep: ok },
  { fig: 46, url: A2 + '/16/edit', prep: ok },
  { fig: 47, url: A2 + '/16/edit', modal: 0 },
  { fig: 48, url: A2, modal: 0 },

  { fig: 49, url: A3, prep: ok },
  { fig: 50, url: A3 + '/create', prep: ok },
  { fig: 51, url: A3 + '/create', modal: 0 },
  { fig: 52, url: A3 + '/1/edit', prep: ok },
  { fig: 53, url: A3 + '/1/edit', modal: 0 },
  { fig: 54, url: A3 + '/1', prep: ok },
  {
    fig: 55, url: A3 + '/replacement-forecast', prep: `
      const b = [...document.querySelectorAll('button')].find(x => x.textContent.includes('คำนวณ'));
      if (b) b.click();
      await new Promise(r => globalThis.setTimeout(r, 2500));
      const s = document.querySelector('.forecast-summary, .result-section, .forecast-result');
      return s ? 'มีผลการพยากรณ์' : 'ยังไม่มีผลการพยากรณ์';
    `,
  },
  {
    fig: 56, url: A3 + '/replacement-forecast', prep: `
      const b = [...document.querySelectorAll('button')].find(x => x.textContent.includes('คำนวณ'));
      if (b) b.click();
      await new Promise(r => globalThis.setTimeout(r, 2500));
      const link = document.querySelector('a[href*="replacement-forecast/assets"]');
      if (!link) return 'ไม่พบลิงก์ไปหน้ารายการครุภัณฑ์';
      location.href = link.href;
      return 'ไปที่ ' + link.getAttribute('href');
    `, submit: true,
  },
  // popup ยืนยันการลบของ ASS-003 อยู่บนหน้ารายการ ไม่ใช่หน้ารายละเอียด
  { fig: 57, url: A3, modal: 0 },

  { fig: 58, url: A4, prep: ok },
  { fig: 59, url: A4 + '/create', prep: ok },
  { fig: 60, url: A4 + '/create', modal: 0 },
  { fig: 61, url: A4 + '/5', prep: ok },
  { fig: 62, url: A4 + '/5/edit', prep: ok },
  { fig: 63, url: A4 + '/5/edit', modal: 0 },
  { fig: 64, url: A4, modal: 0 },

  { fig: 65, url: A5, prep: ok },
  { fig: 66, url: A5 + '/50/receive', prep: ok },
  { fig: 67, url: A5 + '/50/receive', modal: 0 },
  { fig: 68, url: A5 + '/53', prep: ok },

  { fig: 69, url: A6, prep: ok },
  { fig: 70, url: A6 + '/create', prep: ok },
  { fig: 71, url: A6 + '/create', modal: 0 },
  { fig: 72, url: A6 + '/41', prep: ok },
  { fig: 73, url: A6 + '/SL69009/edit', prep: ok },
  { fig: 74, url: A6 + '/SL69009/edit', modal: 0 },
  { fig: 75, url: A6, modal: 0 },

  { fig: 76, url: A7, prep: ok },
  { fig: 77, url: A7 + '/2/consider', prep: ok },
  // ASS-007 ใช้ popup อันเดียว แล้วเปลี่ยนหัวข้อตามปุ่มที่กด จึงต้องกดปุ่มจริง
  {
    fig: 78, url: A7 + '/2/consider', prep: `
      document.getElementById('approveTriggerBtn').click();
      await new Promise(r => globalThis.setTimeout(r, 400));
      return 'หัวข้อ ' + document.getElementById('approvalConfirmTitle').textContent.trim();
    `,
  },
  {
    fig: 79, url: A7 + '/2/consider', prep: `
      // ปุ่มไม่อนุมัติบังคับให้กรอกเหตุผลก่อน ไม่งั้น popup จะไม่เปิด
      const r = document.getElementById('rejectReasonInput');
      r.value = 'ครุภัณฑ์ยังอยู่ในสภาพใช้งานได้ ให้ซ่อมบำรุงแทนการจำหน่าย';
      r.dispatchEvent(new Event('input', { bubbles: true }));
      document.getElementById('rejectTriggerBtn').click();
      await new Promise(r => globalThis.setTimeout(r, 400));
      return 'หัวข้อ ' + document.getElementById('approvalConfirmTitle').textContent.trim();
    `,
  },
  { fig: 80, url: A7 + '/2', prep: ok },

  { fig: 81, url: A8, prep: ok },
  // 1.82 คือหน้า "บันทึกผล" ของใบที่ยังไม่เคยบันทึก ไม่ใช่หน้าแก้ไขผลเดิม
  // จึงต้องเข้าทางปุ่ม "บันทึกผล" บนหน้ารายการ ไม่ใช่ใส่เลข id ตรง ๆ
  {
    fig: 82, url: A8, prep: `
      const a = [...document.querySelectorAll('a')].find(x => x.textContent.trim() === 'บันทึกผล');
      if (!a) return 'ไม่พบปุ่มบันทึกผล';
      location.href = a.href;
      return 'ไปที่ ' + a.getAttribute('href');
    `, submit: true,
  },
  { fig: 83, url: A8 + '/5/create', modal: 0 },
  { fig: 84, url: A8 + '/3', prep: ok },

  // ASS-009 : การ์ดที่ 0 = ทะเบียนคุมทรัพย์สิน การ์ดที่ 1 = ทะเบียนครุภัณฑ์
  {
    // 1.85 = ขั้นตอนเลือกประเภทครุภัณฑ์ (เปิดรายการ) 1.86 = เงื่อนไขที่เลือกแล้ว + พรีวิว
    fig: 85, url: A9, prep: `
      document.querySelectorAll('.report-type-item')[0].click();
      await new Promise(r => globalThis.setTimeout(r, 400));
      const box = document.getElementById('categoryId').closest('.guja-autocomplete');
      box.querySelector('.guja-autocomplete__input').click();
      await new Promise(r => globalThis.setTimeout(r, 500));
      return 'เปิดรายการประเภทครุภัณฑ์ ' + box.querySelectorAll('.guja-autocomplete__item').length + ' รายการ';
    `,
  },
  {
    // เลือกประเภทและรหัสครุภัณฑ์ให้ครบ เพื่อให้ต่างจาก 1.85 ที่เป็นตอนกำลังเลือก
    fig: 86, url: A9, prep: `
      const wait = (ms) => new Promise(r => globalThis.setTimeout(r, ms));
      const choose = (el) => { el.dispatchEvent(new MouseEvent('mousedown', { bubbles: true })); el.click(); };
      document.querySelectorAll('.report-type-item')[0].click();
      await wait(350);
      const byCat = (window.ass009Options || {}).assetsByCategory || {};
      const best = Object.keys(byCat).sort((a, b) => byCat[b].length - byCat[a].length)[0];
      const catBox = document.getElementById('categoryId').closest('.guja-autocomplete');
      catBox.querySelector('.guja-autocomplete__input').click();
      await wait(350);
      const pick = catBox.querySelector('.guja-autocomplete__item[data-value="' + best + '"]');
      if (!pick) return 'เลือกประเภทครุภัณฑ์ไม่ได้';
      choose(pick);
      await wait(600);
      const aBox = document.getElementById('assetId').closest('.guja-autocomplete');
      aBox.querySelector('.guja-autocomplete__input').click();
      await wait(450);
      const a0 = aBox.querySelector('.guja-autocomplete__item');
      if (a0) choose(a0);
      await wait(400);
      document.activeElement.blur();
      return 'เลือกครบ : ' + catBox.querySelector('.guja-autocomplete__input').value.slice(0, 26);
    `,
  },
  {
    fig: 87, url: A9, prep: `
      const wait = (ms) => new Promise(r => globalThis.setTimeout(r, ms));
      const choose = (el) => { el.dispatchEvent(new MouseEvent('mousedown', { bubbles: true })); el.click(); };
      document.querySelectorAll('.report-type-item')[0].click();
      await wait(350);
      const byCat = (window.ass009Options || {}).assetsByCategory || {};
      const best = Object.keys(byCat).sort((a, b) => byCat[b].length - byCat[a].length)[0];
      const catBox = document.getElementById('categoryId').closest('.guja-autocomplete');
      catBox.querySelector('.guja-autocomplete__input').click();
      await wait(350);
      const pick = catBox.querySelector('.guja-autocomplete__item[data-value="' + best + '"]');
      if (!pick) return 'เลือกประเภทครุภัณฑ์ไม่ได้';
      choose(pick);
      await wait(600);
      const aBox = document.getElementById('assetId').closest('.guja-autocomplete');
      aBox.querySelector('.guja-autocomplete__input').click();
      await wait(450);
      const a0 = aBox.querySelector('.guja-autocomplete__item');
      if (!a0) return 'ไม่มีรหัสครุภัณฑ์ให้เลือก';
      choose(a0);
      await wait(500);
      document.getElementById('registerConditions')?.submit?.()
        || document.querySelector('form[action*="report-register"]').submit();
      return 'ส่งฟอร์มพรีวิวทะเบียนคุมทรัพย์สิน';
    `, submit: true,
  },
  {
    // 1.88 = ขั้นตอนเลือกหน่วยงาน (เปิดรายการ) 1.89 = เงื่อนไขที่เลือกแล้ว + พรีวิว
    fig: 88, url: A9, prep: `
      document.querySelectorAll('.report-type-item')[1].click();
      await new Promise(r => globalThis.setTimeout(r, 450));
      const box = document.querySelector('#ledgerConditions .guja-autocomplete');
      if (!box) return 'ไม่พบช่องเลือกหน่วยงานของรายงานทะเบียนครุภัณฑ์';
      box.querySelector('.guja-autocomplete__input').click();
      await new Promise(r => globalThis.setTimeout(r, 500));
      return 'เปิดรายการหน่วยงาน ' + box.querySelectorAll('.guja-autocomplete__item').length + ' รายการ';
    `,
  },
  {
    fig: 89, url: A9, prep: `
      document.querySelectorAll('.report-type-item')[1].click();
      await new Promise(r => globalThis.setTimeout(r, 400));
      const c = document.getElementById('ledgerConditions');
      if (c) c.scrollIntoView({ block: 'center' });
      return 'เงื่อนไขรายงานทะเบียนครุภัณฑ์';
    `,
  },
  { fig: 90, url: A9 + '/report-ledger?org_id=0&sub_org_id=1313&fiscal_year=2569', prep: ok },
];
