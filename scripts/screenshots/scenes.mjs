/**
 * ฉากที่ต้องถ่าย และปลายทางของแต่ละฉากในคู่มือกับรายงาน
 *
 * ฉากเดียวกันต้องถ่ายสองขนาด เพราะสองเล่มใช้รูปคนละสเปก
 *   คู่มือ (GTC)   JPEG 1600x1011 ทุกรูป อัตราส่วน 1.583
 *   รายงาน GUJAJOB PNG ขนาดไม่เท่ากันเลยสักรูป ราว 1253 x 550-642 อัตราส่วน 2.0-2.2
 *     ต้องถ่ายให้ตรงขนาดเดิมเป๊ะ ไม่งั้น Word ยืดรูปให้พอดีกรอบเดิมแล้วภาพจะบี้
 *
 * ชื่อไฟล์ชนกันข้ามเล่ม เช่น image100 มีทั้งสองเล่มแต่คนละภาพ จึงต้องแยกโฟลเดอร์
 */

const wait = 'const wait = (ms) => new Promise(r => globalThis.setTimeout(r, ms));';
const choose = `const choose = (el) => {
  el.dispatchEvent(new MouseEvent('mousedown', { bubbles: true }));
  el.dispatchEvent(new MouseEvent('mouseup', { bubbles: true }));
  el.click();
};`;

export const SCENES = [
  {
    id: 'mat001Form',
    url: '/material/MAT-001-manage-material-items/create',
    manual: 'image8',
    report: 'image30',
    prep: `
      const set = (sel, v) => { const e = document.querySelector(sel); if (e) { e.value = v; e.dispatchEvent(new Event('input', { bubbles: true })); } };
      set('[name="MAT_CODE"]', 'MAT-1102');
      set('[name="MAT_NAME"]', 'ปากกาลูกลื่นสีน้ำเงิน 0.5 มม.');
      const ta = document.querySelector('.form-field textarea');
      if (ta) {
        ta.value = 'ปากกาลูกลื่นแบบกด ขนาดเส้น 0.5 มิลลิเมตร หมึกสีน้ำเงิน\\n'
          + 'ด้ามพลาสติกใส มีคลิปหนีบ เปลี่ยนไส้ได้ เขียนลื่นไม่สะดุด\\n'
          + 'บรรจุกล่องละ 50 ด้าม มีใบรับรองมาตรฐานผลิตภัณฑ์อุตสาหกรรม';
        ta.dispatchEvent(new Event('input', { bubbles: true }));
      }
      const sel = document.getElementById('materialUnit');
      if (sel) { sel.value = 'ด้าม'; sel.dispatchEvent(new Event('change', { bubbles: true })); }
      return 'หน่วยนับ ' + (sel ? sel.options.length - 1 : 0) + ' ตัวเลือก เลือก ' + (sel ? sel.value : '-');
    `,
  },
  {
    id: 'mat004Detail',
    url: '/material/MAT-004-receive-material-transfer/MWD-7000003',
    manual: 'image42',
    report: 'image54',
    prep: `
      const real = document.getElementById('showInspDate');
      const fp = real && real._flatpickr;
      const rm = document.getElementById('showInspRemark');
      if (rm) rm.value = 'รับโอนครบตามจำนวนที่อนุมัติ ตรวจสอบสภาพวัสดุแล้วไม่พบความเสียหาย';
      return fp ? ('ช่องแสดง ' + fp.altInput.value + ' ส่ง ' + real.value) : 'ไม่พบปฏิทิน';
    `,
  },
  {
    id: 'mat004Calendar',
    url: '/material/MAT-004-receive-material-transfer/MWD-7000003',
    manual: 'image42b',
    prep: `
      const fp = document.getElementById('showInspDate')._flatpickr;
      fp.open();
      return 'หัวปฏิทิน ' + fp.calendarContainer.querySelector('.cur-year').value;
    `,
  },
  {
    id: 'mat005',
    url: '/material/MAT-005-material-register',
    manual: 'image45',
    report: 'image56',
    prep: `
      const k = Object.keys(window._saOptions || {}).find(x => x.includes('orgId'));
      const o = (window._saOptions || {})[k] || [];
      const labels = o.map(x => x.label);
      return 'ตัวเลือก ' + o.length + ' ป้ายซ้ำ ' + (labels.length - new Set(labels).size);
    `,
  },
  {
    id: 'mat006',
    url: '/material/MAT-006-record-balance-setting',
    manual: 'image48',
    report: 'image58',
    prep: `return document.querySelector('.fiscal-year-hint') ? 'ยังมีข้อความช่วงปี' : 'ไม่มีข้อความช่วงปีแล้ว';`,
  },
  {
    id: 'mat007Cond',
    url: '/material/MAT-007-print-material-report',
    manual: 'image52',
    report: 'image61',
    prep: `return document.body.innerHTML.includes('.xlsx') ? 'ยังมีตัวเลือกไฟล์' : 'ไม่มีตัวเลือกไฟล์แล้ว';`,
  },
  {
    id: 'mat007Preview',
    url: '/material/MAT-007-print-material-report/report-stock?org_id=382',
    manual: 'image53',
    report: 'image62',
    prep: `
      const a = document.querySelector('.report-actions');
      if (a) a.scrollIntoView({ block: 'center' });
      const b = document.querySelector('.report-actions .excel-btn');
      return b ? 'ปุ่มสูง ' + Math.round(b.getBoundingClientRect().height) + 'px' : 'ไม่พบปุ่ม';
    `,
  },
  {
    id: 'ass004Create',
    url: '/asset/ASS-004-assign-asset-to-department/create',
    manual: 'image85',
    report: 'image86',
    prep: `return 'ok';`,
  },
  {
    id: 'ass005',
    url: '/asset/ASS-005-receive-department-registered-asset',
    manual: 'image92',
    report: 'image93',
    prep: `return 'ok';`,
  },
  {
    id: 'ass006Create',
    url: '/asset/ASS-006-request-asset-disposal/create',
    manual: 'image96',
    report: 'image97',
    prep: `return 'ok';`,
  },
  {
    id: 'ass006EditRejected',
    url: '/asset/ASS-006-request-asset-disposal/SL2569008/edit',
    manual: 'image100',
    report: 'image100',
    prep: `
      const n = document.querySelector('.disposal-resubmit-note');
      if (n) n.scrollIntoView({ block: 'center' });
      return n ? 'พบแถบแจ้งเตือน' : 'ไม่พบแถบแจ้งเตือน';
    `,
  },
  {
    id: 'ass008List',
    url: '/asset/ASS-008-record-asset-disposal-result',
    manual: 'image113',
    report: 'image109',
    prep: `
      const n = document.querySelectorAll('.table-action-edit').length;
      return n ? 'พบปุ่มดินสอ ' + n + ' ปุ่ม' : 'ไม่พบปุ่มดินสอ';
    `,
  },
  {
    id: 'ass008EditResult',
    url: '/asset/ASS-008-record-asset-disposal-result/3/create',
    manual: 'image114',
    report: 'image111',
    prep: `return document.querySelector('h3, .create-title')?.textContent.trim() || 'ไม่พบหัวข้อ';`,
  },
  {
    id: 'ass009CondRegister',
    url: '/asset/ASS-009-print-asset-report',
    manual: 'image117',
    prep: `
      ${wait}
      document.querySelectorAll('.report-type-item')[0].click();
      await wait(300);
      return 'เลือก ' + document.querySelector('.report-type-item.active').textContent.trim().slice(0, 26);
    `,
  },
  {
    id: 'ass009AssetDropdown',
    url: '/asset/ASS-009-print-asset-report',
    manual: 'image118',
    prep: `
      ${wait}
      ${choose}
      document.querySelectorAll('.report-type-item')[0].click();
      await wait(300);
      const byCat = window.ass009Options.assetsByCategory || {};
      const bestCat = Object.keys(byCat).sort((a, b) => byCat[b].length - byCat[a].length)[0];
      const catBox = document.getElementById('categoryId').closest('.guja-autocomplete');
      catBox.querySelector('.guja-autocomplete__input').click();
      await wait(350);
      const pick = catBox.querySelector('.guja-autocomplete__item[data-value="' + bestCat + '"]');
      if (!pick) return 'เปิดรายการประเภทไม่ได้';
      const catName = pick.dataset.label;
      pick.scrollIntoView({ block: 'nearest' });
      choose(pick);
      await wait(600);
      const assetBox = document.getElementById('assetId').closest('.guja-autocomplete');
      const ai = assetBox.querySelector('.guja-autocomplete__input');
      if (ai.disabled) return 'ช่องรหัสครุภัณฑ์ยังล็อก';
      ai.focus(); ai.click();
      await wait(450);
      return 'ประเภท ' + catName.slice(0, 22) + ' -> รหัส ' + assetBox.querySelectorAll('.guja-autocomplete__item').length + ' รายการ';
    `,
  },
  {
    id: 'ass009CondLedger',
    url: '/asset/ASS-009-print-asset-report',
    manual: 'image121',
    prep: `
      ${wait}
      document.querySelectorAll('.report-type-item')[1].click();
      await wait(400);
      return 'เลือก ' + document.querySelector('.report-type-item.active').textContent.trim().slice(0, 26);
    `,
  },
  {
    id: 'ass009LedgerPreview',
    url: '/asset/ASS-009-print-asset-report/report-ledger?org_id=0&sub_org_id=1313&fiscal_year=2569',
    manual: 'image122',
    prep: `
      const a = document.querySelector('.report-actions');
      if (a) a.scrollIntoView({ block: 'center' });
      return a ? 'ปุ่ม ' + a.querySelectorAll('a,button').length + ' ปุ่ม' : 'ไม่พบแถบปุ่ม';
    `,
  },
];

/** คู่มือใช้ขนาดเดียวกันหมด ส่วนรายงานอ่านขนาดจากไฟล์เดิมของแต่ละรูป */
export const MANUAL_SIZE = { w: 1600, h: 1011, format: 'jpeg', quality: 92, ext: 'jpg' };
