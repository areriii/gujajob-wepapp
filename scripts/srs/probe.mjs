/**
 * ดึงโครงสร้างจริงของแต่ละหน้าจอ (ป้ายกำกับ ช่องกรอก ปุ่ม หัวตาราง)
 * เพื่อเอาไปเทียบกับตาราง Screen Description ใน SRS
 */
import { spawn } from 'node:child_process';
import { writeFile, rm } from 'node:fs/promises';
import { setTimeout as sleep } from 'node:timers/promises';
import path from 'node:path';

const CHROME = 'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe';
const BASE = 'http://127.0.0.1:8000';
const PROFILE = path.resolve('chrome-profile-probe');
const PORT = 9227;

const PAGES = [
  ['1.1  MAT-001 index', '/material/MAT-001-manage-material-items'],
  ['1.2  MAT-001 create', '/material/MAT-001-manage-material-items/create'],
  ['1.4  MAT-001 show', '/material/MAT-001-manage-material-items/MAT-1001'],
  ['1.5  MAT-001 edit', '/material/MAT-001-manage-material-items/MAT-1001/edit'],
  ['1.8  MAT-002 index', '/material/MAT-002-record-material-receiving'],
  ['1.9  MAT-002 create', '/material/MAT-002-record-material-receiving/create'],
  ['1.15 MAT-003 index', '/material/MAT-003-withdraw-material'],
  ['1.16 MAT-003 create', '/material/MAT-003-withdraw-material/create'],
  ['1.19 MAT-003 approvals', '/material/MAT-003-withdraw-material/approvals'],
  ['1.23 MAT-004 index', '/material/MAT-004-receive-material-transfer'],
  ['1.24 MAT-004 show', '/material/MAT-004-receive-material-transfer/MWD-7000003'],
  ['1.26 MAT-005 index', '/material/MAT-005-material-register'],
  ['1.29 MAT-006 index', '/material/MAT-006-record-balance-setting'],
  ['1.31 MAT-007 index', '/material/MAT-007-print-material-report'],
  ['1.35 ASS-001 index', '/asset/ASS-001-manage-asset-categories'],
  ['1.36 ASS-001 create', '/asset/ASS-001-manage-asset-categories/create'],
  ['1.42 ASS-002 index', '/asset/ASS-002-manage-supplier-information'],
  ['1.43 ASS-002 create', '/asset/ASS-002-manage-supplier-information/create'],
  ['1.49 ASS-003 index', '/asset/ASS-003-manage-asset-registration'],
  ['1.50 ASS-003 create', '/asset/ASS-003-manage-asset-registration/create'],
  ['1.55 ASS-003 forecast', '/asset/ASS-003-manage-asset-registration/replacement-forecast'],
  ['1.58 ASS-004 index', '/asset/ASS-004-assign-asset-to-department'],
  ['1.59 ASS-004 create', '/asset/ASS-004-assign-asset-to-department/create'],
  ['1.65 ASS-005 index', '/asset/ASS-005-receive-department-registered-asset'],
  ['1.69 ASS-006 index', '/asset/ASS-006-request-asset-disposal'],
  ['1.70 ASS-006 create', '/asset/ASS-006-request-asset-disposal/create'],
  ['1.76 ASS-007 index', '/asset/ASS-007-approve-asset-disposal'],
  ['1.77 ASS-007 consider', '/asset/ASS-007-approve-asset-disposal/2/consider'],
  ['1.81 ASS-008 index', '/asset/ASS-008-record-asset-disposal-result'],
  ['1.82 ASS-008 create', '/asset/ASS-008-record-asset-disposal-result/3/create'],
  ['1.85 ASS-009 index', '/asset/ASS-009-print-asset-report'],
];

const PROBE = [
  '(() => {',
  "  const txt = (e) => (e.textContent || '').replace(/\\s+/g, ' ').trim();",
  '  const vis = (e) => { const r = e.getBoundingClientRect(); return r.width > 0 && r.height > 0; };',
  "  const labels = [...document.querySelectorAll('label')].filter(vis).map(txt).filter(Boolean);",
  "  const ctrls = [...document.querySelectorAll('input,select,textarea')].filter(vis).map(e => {",
  "    const t = e.tagName.toLowerCase() === 'input' ? e.type : e.tagName.toLowerCase();",
  "    const ro = e.readOnly ? ' RO' : '';",
  "    const di = e.disabled ? ' DIS' : '';",
  "    const nm = e.name || e.id || '';",
  "    return t + ro + di + (nm ? ' [' + nm + ']' : '');",
  '  });',
  "  const btns = [...document.querySelectorAll('button,a.create-btn,a.search-btn,a.back-btn,.table-action-icon,input[type=submit]')]",
  "    .filter(vis).map(e => txt(e) || e.getAttribute('title') || e.getAttribute('aria-label') || '(icon)');",
  "  const ths = [...document.querySelectorAll('table thead th')].filter(vis).map(txt);",
  "  return { title: txt(document.querySelector('h2,.page-title') || {textContent:''}),",
  "           cards: [...document.querySelectorAll('.card-title,.create-title')].filter(vis).map(txt),",
  '           labels, ctrls, btns, ths };',
  '})()',
].join('\n');

class Cdp {
  constructor(ws) {
    this.ws = ws; this.id = 0; this.pending = new Map(); this.listeners = [];
    ws.addEventListener('message', (ev) => {
      const m = JSON.parse(ev.data);
      if (m.id && this.pending.has(m.id)) {
        const { resolve, reject } = this.pending.get(m.id);
        this.pending.delete(m.id);
        m.error ? reject(new Error(JSON.stringify(m.error))) : resolve(m.result);
      } else this.listeners.forEach((f) => f(m));
    });
  }
  send(method, params = {}, sessionId) {
    const id = ++this.id;
    this.ws.send(JSON.stringify(sessionId ? { id, method, params, sessionId } : { id, method, params }));
    return new Promise((res, rej) => {
      this.pending.set(id, { resolve: res, reject: rej });
      globalThis.setTimeout(() => { if (this.pending.delete(id)) rej(new Error('timeout ' + method)); }, 45000);
    });
  }
  once(pred, ms = 25000) {
    return new Promise((res, rej) => {
      const t = globalThis.setTimeout(() => { this.listeners = this.listeners.filter((f) => f !== fn); rej(new Error('timeout ev')); }, ms);
      const fn = (m) => { if (!pred(m)) return; globalThis.clearTimeout(t); this.listeners = this.listeners.filter((f) => f !== fn); res(m); };
      this.listeners.push(fn);
    });
  }
}

const connect = (u) => new Promise((res, rej) => {
  const ws = new WebSocket(u);
  ws.addEventListener('open', () => res(ws));
  ws.addEventListener('error', (e) => rej(new Error(e.message)));
});

await rm(PROFILE, { recursive: true, force: true });
const chrome = spawn(CHROME, ['--headless=new', '--remote-debugging-port=' + PORT,
  '--user-data-dir=' + PROFILE, '--hide-scrollbars', '--no-first-run',
  '--no-default-browser-check', '--disable-extensions', 'about:blank'], { stdio: 'ignore' });

let out = '';
try {
  let wsUrl = null;
  for (let i = 0; i < 60 && !wsUrl; i++) {
    try { wsUrl = (await (await fetch('http://127.0.0.1:' + PORT + '/json/version')).json()).webSocketDebuggerUrl; } catch {}
    if (!wsUrl) await sleep(500);
  }
  const cdp = new Cdp(await connect(wsUrl));
  const { targetId } = await cdp.send('Target.createTarget', { url: 'about:blank' });
  const { sessionId } = await cdp.send('Target.attachToTarget', { targetId, flatten: true });
  await cdp.send('Page.enable', {}, sessionId);
  await cdp.send('Runtime.enable', {}, sessionId);
  await cdp.send('Emulation.setDeviceMetricsOverride', { width: 1600, height: 1011, deviceScaleFactor: 1, mobile: false }, sessionId);

  const evaluate = async (e) => {
    const r = await cdp.send('Runtime.evaluate', { expression: e, awaitPromise: true, returnByValue: true }, sessionId);
    if (r.exceptionDetails) throw new Error(r.exceptionDetails.text);
    return r.result.value;
  };
  const goto = async (u) => {
    const l = cdp.once((m) => m.method === 'Page.loadEventFired' && m.sessionId === sessionId);
    await cdp.send('Page.navigate', { url: u }, sessionId);
    await l; await sleep(800);
  };

  await goto(BASE + '/login');
  await evaluate("document.querySelector('input[type=text]').value='user01';document.querySelector('input[type=password]').value='1234';document.querySelector('form').submit();");
  await sleep(2500);

  for (const [name, url] of PAGES) {
    await goto(BASE + url);
    let d;
    try { d = await evaluate(PROBE); } catch (e) { out += '\n========== ' + name + '  ' + url + '\n  probe พัง: ' + e.message + '\n'; continue; }
    out += '\n========== ' + name + '  ' + url + '\n';
    out += 'หัวข้อ  : ' + d.title + '\n';
    out += 'การ์ด   : ' + d.cards.join(' / ') + '\n';
    out += 'ป้าย    : ' + d.labels.join(' | ') + '\n';
    out += 'ช่อง    : ' + d.ctrls.join(' | ') + '\n';
    out += 'ปุ่ม    : ' + d.btns.join(' | ') + '\n';
    out += 'หัวตาราง: ' + d.ths.join(' | ') + '\n';
  }
} finally {
  chrome.kill();
}
await writeFile('probe.txt', out, 'utf8');
console.log('pages', PAGES.length, 'bytes', out.length);
