/**
 * ถ่ายภาพ Screen Layout ของ SRS ใหม่ทั้ง 87 ภาพ
 *
 * ภาพต้นฉบับแต่ละภาพขนาดไม่เท่ากันเลย (70 สัดส่วน จาก 92 ภาพ) และ Word ตรึงกรอบไว้
 * ถ้าถ่ายมาสัดส่วนไม่ตรง ภาพจะถูกยืดจนบี้ จึงต้องตั้ง viewport ให้เท่าไฟล์เดิมทุกภาพ
 *
 * ใช้: node srscapture.mjs [เลขภาพ...]   (ไม่ใส่ = ทุกภาพ)
 */
import { spawn } from 'node:child_process';
import { mkdir, writeFile, rm, readFile } from 'node:fs/promises';
import { setTimeout as sleep } from 'node:timers/promises';
import path from 'node:path';
import { SCENES, OPEN_MODAL } from './srsscenes.mjs';

const CHROME = 'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe';
const BASE = 'http://127.0.0.1:8000';
const OUT = path.resolve('shots');
const PROFILE = path.resolve('chrome-profile-srs');
const PORT = 9229;

const figmap = JSON.parse(await readFile('figmap.json', 'utf8'));
const sizeOf = new Map(figmap.map((f) => [f.no, f.real]));
const fileOf = new Map(figmap.map((f) => [f.no, f.file]));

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
      globalThis.setTimeout(() => { if (this.pending.delete(id)) rej(new Error('timeout ' + method)); }, 60000);
    });
  }
  once(pred, ms = 30000) {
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

const want = process.argv.slice(2).map(Number);
const scenes = want.length ? SCENES.filter((s) => want.includes(s.fig)) : SCENES;

await mkdir(OUT, { recursive: true });
await rm(PROFILE, { recursive: true, force: true });
const chrome = spawn(CHROME, ['--headless=new', '--remote-debugging-port=' + PORT,
  '--user-data-dir=' + PROFILE, '--hide-scrollbars', '--force-device-scale-factor=1',
  '--no-first-run', '--no-default-browser-check', '--disable-extensions', 'about:blank'], { stdio: 'ignore' });

const report = [];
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

  const evaluate = async (expr) => {
    const r = await cdp.send('Runtime.evaluate', { expression: expr, awaitPromise: true, returnByValue: true }, sessionId);
    if (r.exceptionDetails) throw new Error(r.exceptionDetails.text + ' ' + (r.exceptionDetails.exception?.description || '').slice(0, 120));
    return r.result.value;
  };
  const goto = async (url) => {
    const l = cdp.once((m) => m.method === 'Page.loadEventFired' && m.sessionId === sessionId);
    await cdp.send('Page.navigate', { url }, sessionId);
    await l; await sleep(900);
  };

  await cdp.send('Emulation.setDeviceMetricsOverride', { width: 1600, height: 1000, deviceScaleFactor: 1, mobile: false }, sessionId);
  await goto(BASE + '/login');
  await evaluate("document.querySelector('input[type=text]').value='user01';document.querySelector('input[type=password]').value='1234';document.querySelector('form').submit();");
  await sleep(2500);
  if ((await evaluate('location.pathname')).includes('login')) throw new Error('เข้าสู่ระบบไม่สำเร็จ');
  console.log('เข้าสู่ระบบแล้ว');

  for (const sc of scenes) {
    const size = sizeOf.get(sc.fig);
    if (!size) { console.log('ภาพ', sc.fig, 'ไม่มีในเอกสาร ข้าม'); continue; }
    const [W, H] = size;
    await cdp.send('Emulation.setDeviceMetricsOverride', { width: W, height: H, deviceScaleFactor: 1, mobile: false }, sessionId);
    await goto(BASE + sc.url);

    const prep = sc.modal !== undefined ? OPEN_MODAL(sc.modal) : sc.prep;
    let note = '-';
    try {
      note = await evaluate('(async () => {\n' + prep + '\n})()') ?? '(ไม่คืนค่า)';
    } catch (e) { note = 'prep พัง: ' + e.message.slice(0, 90); }
    await sleep(sc.submit ? 3000 : 600);

    const { data } = await cdp.send('Page.captureScreenshot', { format: 'png', captureBeyondViewport: false }, sessionId);
    const buf = Buffer.from(data, 'base64');
    const name = 'fig' + String(sc.fig).padStart(2, '0') + '.png';
    await writeFile(path.join(OUT, name), buf);
    const where = await evaluate('location.pathname + location.search');
    report.push({ fig: sc.fig, name, W, H, bytes: buf.length, where, note });
    console.log(`ภาพ ${String(sc.fig).padStart(2)}  ${W}x${H}  ${String(buf.length).padStart(7)}B  ${where.slice(-46).padEnd(46)} ${note}`);
  }
} finally { chrome.kill(); }

await writeFile('shots/report.json', JSON.stringify(report, null, 1), 'utf8');
console.log('\nถ่ายได้ ' + report.length + ' / ' + scenes.length + ' ภาพ ที่ ' + OUT);
const bad = report.filter((r) => String(r.note).includes('พัง') || String(r.note).includes('ไม่'));
if (bad.length) { console.log('\nต้องดูซ้ำ:'); bad.forEach((b) => console.log('  ภาพ', b.fig, b.note)); }
