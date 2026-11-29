/**
 * ถ่ายภาพหน้าจอระบบสำหรับคู่มือ (GTC) และรายงาน (GUJAJOB)
 *
 * ขับ Chrome ที่ติดตั้งอยู่แล้วผ่าน CDP โดยตรง ไม่ต้องลง puppeteer/playwright
 * เพราะ Node 24 มี WebSocket ในตัว
 *
 * ภาพของ browser pane ส่งกลับมาได้กว้างราว 800px ซึ่งเล็กกว่าภาพต้นฉบับในเล่มมาก
 * วิธีนี้จึงถ่ายได้ตรงขนาดจริงทุกรูป
 *
 * ขนาดของฝั่งรายงานอ่านจากไฟล์ PNG เดิมของแต่ละรูป เพื่อให้แทนที่ได้โดย Word
 * ไม่ต้องยืดรูป (Word จำกรอบเดิมไว้ ถ้าสัดส่วนไม่ตรงภาพจะบี้)
 */
import { spawn } from 'node:child_process';
import { mkdir, writeFile, rm, readFile } from 'node:fs/promises';
import { setTimeout as sleep } from 'node:timers/promises';
import path from 'node:path';
import { SCENES, MANUAL_SIZE } from './scenes.mjs';

const CHROME = 'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe';
const BASE = 'http://127.0.0.1:8000';
const SCRATCH = 'C:\\Users\\R\\AppData\\Local\\Temp\\claude\\4f4f31e2fea3d053\\f169b63f-3a98-4df4-a0de-5efce122e74b\\scratchpad';
const MEDIA = {
  manual: SCRATCH + '\\manual\\unpacked\\word\\media',
  report: SCRATCH + '\\report\\unpacked\\word\\media',
};
const OUT = path.resolve('out');
const PROFILE = path.resolve('chrome-profile');
const PORT = 9223;

class Cdp {
  constructor(ws) {
    this.ws = ws; this.id = 0; this.pending = new Map(); this.listeners = [];
    ws.addEventListener('message', (ev) => {
      const msg = JSON.parse(ev.data);
      if (msg.id && this.pending.has(msg.id)) {
        const { resolve, reject } = this.pending.get(msg.id);
        this.pending.delete(msg.id);
        msg.error ? reject(new Error(JSON.stringify(msg.error))) : resolve(msg.result);
      } else this.listeners.forEach((fn) => fn(msg));
    });
  }
  send(method, params = {}, sessionId) {
    const id = ++this.id;
    this.ws.send(JSON.stringify(sessionId ? { id, method, params, sessionId } : { id, method, params }));
    return new Promise((resolve, reject) => {
      this.pending.set(id, { resolve, reject });
      globalThis.setTimeout(() => { if (this.pending.delete(id)) reject(new Error('timeout: ' + method)); }, 60000);
    });
  }
  once(pred, ms = 30000) {
    return new Promise((resolve, reject) => {
      const t = globalThis.setTimeout(() => { this.listeners = this.listeners.filter(f => f !== fn); reject(new Error('timeout event')); }, ms);
      const fn = (m) => { if (!pred(m)) return; globalThis.clearTimeout(t); this.listeners = this.listeners.filter(f => f !== fn); resolve(m); };
      this.listeners.push(fn);
    });
  }
}

async function browserWs() {
  for (let i = 0; i < 60; i++) {
    try {
      const j = await (await fetch(`http://127.0.0.1:${PORT}/json/version`)).json();
      if (j.webSocketDebuggerUrl) return j.webSocketDebuggerUrl;
    } catch {}
    await sleep(500);
  }
  throw new Error('Chrome ไม่เปิดพอร์ต debugging');
}

const connect = (url) => new Promise((resolve, reject) => {
  const ws = new WebSocket(url);
  ws.addEventListener('open', () => resolve(ws));
  ws.addEventListener('error', (e) => reject(new Error('ws: ' + e.message)));
});

/**
 * อ่านขนาดจริงของรูปเดิม เพื่อถ่ายรูปใหม่ให้ตรงขนาดเป๊ะ
 *
 * ทั้งสองเล่มกว้าง 1600 และ 1253 ตามลำดับก็จริง แต่ความสูงไม่เท่ากันสักรูป
 * คู่มือมีตั้งแต่ 1011 ถึง 1359 เพราะคนถ่ายครอปตามเนื้อหาของแต่ละหน้า
 * ถ้ายัดรูปที่สัดส่วนต่างจากเดิม Word จะยืดให้พอดีกรอบที่จำไว้ แล้วภาพจะบี้
 */
async function imageSize(file) {
  const d = await readFile(file);

  if (d.subarray(0, 8).toString('binary') === '\x89PNG\r\n\x1a\n') {
    return { w: d.readUInt32BE(16), h: d.readUInt32BE(20) };
  }

  if (d[0] === 0xFF && d[1] === 0xD8) {
    let i = 2;
    while (i < d.length) {
      if (d[i] !== 0xFF) { i++; continue; }
      const m = d[i + 1];
      if ([0xC0, 0xC1, 0xC2, 0xC3, 0xC5, 0xC6, 0xC7, 0xC9, 0xCA, 0xCB, 0xCD, 0xCE, 0xCF].includes(m)) {
        return { w: d.readUInt16BE(i + 7), h: d.readUInt16BE(i + 5) };
      }
      if (m === 0xD8 || m === 0xD9 || (m >= 0xD0 && m <= 0xD7)) { i += 2; continue; }
      i += 2 + d.readUInt16BE(i + 2);
    }
  }

  throw new Error('อ่านขนาดไม่ได้: ' + file);
}

await mkdir(path.join(OUT, 'manual'), { recursive: true });
await mkdir(path.join(OUT, 'report'), { recursive: true });
await rm(PROFILE, { recursive: true, force: true });

const chrome = spawn(CHROME, [
  '--headless=new', `--remote-debugging-port=${PORT}`, `--user-data-dir=${PROFILE}`,
  '--hide-scrollbars', '--force-device-scale-factor=1',
  '--no-first-run', '--no-default-browser-check', '--disable-extensions', 'about:blank',
], { stdio: 'ignore' });

const log = [];
try {
  const cdp = new Cdp(await connect(await browserWs()));
  const { targetId } = await cdp.send('Target.createTarget', { url: 'about:blank' });
  const { sessionId } = await cdp.send('Target.attachToTarget', { targetId, flatten: true });
  await cdp.send('Page.enable', {}, sessionId);
  await cdp.send('Runtime.enable', {}, sessionId);

  const metrics = (w, h) => cdp.send('Emulation.setDeviceMetricsOverride',
    { width: w, height: h, deviceScaleFactor: 1, mobile: false }, sessionId);

  const goto = async (url) => {
    const loaded = cdp.once((m) => m.method === 'Page.loadEventFired' && m.sessionId === sessionId);
    await cdp.send('Page.navigate', { url }, sessionId);
    await loaded;
    await sleep(900);
  };

  const evaluate = async (expression) => {
    const r = await cdp.send('Runtime.evaluate', { expression, awaitPromise: true, returnByValue: true }, sessionId);
    if (r.exceptionDetails) throw new Error(r.exceptionDetails.text + ' ' + (r.exceptionDetails.exception?.description || '').slice(0, 90));
    return r.result.value;
  };

  await metrics(1600, 1011);
  await goto(BASE + '/login');
  await evaluate(`
    document.querySelector('input[name="username"], input[type="text"]').value = 'user01';
    document.querySelector('input[type="password"]').value = '1234';
    document.querySelector('form').submit();
  `);
  await sleep(2500);
  const landed = await evaluate('location.pathname');
  if (landed.includes('login')) throw new Error('เข้าสู่ระบบไม่สำเร็จ');
  console.log('เข้าสู่ระบบแล้ว\n');

  for (const scene of SCENES) {
    const jobs = [];
    // ขนาดของทุกรูปอ่านจากไฟล์เดิมในเล่ม ไม่ตั้งค่าตายตัว เพราะความสูงไม่เท่ากันสักรูป
    if (scene.manual) {
      const f = path.join(MEDIA.manual, scene.manual + '.jpg');
      try {
        const { w, h } = await imageSize(f);
        jobs.push({ dir: 'manual', name: scene.manual, w, h, format: 'jpeg', quality: 92, ext: 'jpg' });
      } catch {
        console.log(`ข้าม manual/${scene.manual}: ไม่มีไฟล์เดิมให้เทียบขนาด`);
      }
    }
    if (scene.report) {
      const { w, h } = await imageSize(path.join(MEDIA.report, scene.report + '.png'));
      jobs.push({ dir: 'report', name: scene.report, w, h, format: 'png', ext: 'png' });
    }

    for (const job of jobs) {
      await metrics(job.w, job.h);
      await goto(BASE + scene.url);
      let note = '';
      try {
        note = await evaluate(`(async () => {\n${scene.prep}\n})()`) ?? '';
      } catch (e) {
        note = 'prep พัง: ' + e.message.slice(0, 70);
      }
      await sleep(450);
      const shotParams = { format: job.format, captureBeyondViewport: false };
      if (job.format === 'jpeg') shotParams.quality = job.quality;
      const { data } = await cdp.send('Page.captureScreenshot', shotParams, sessionId);
      const buf = Buffer.from(data, 'base64');
      const file = path.join(OUT, job.dir, job.name + '.' + job.ext);
      await writeFile(file, buf);
      const line = `${job.dir.padEnd(6)} ${(job.name + '.' + job.ext).padEnd(15)} ${job.w}x${job.h}  ${String(buf.length).padStart(7)}B  ${note}`;
      log.push(line);
      console.log(line);
    }
  }
} finally {
  chrome.kill();
}

console.log(`\nถ่ายได้ ${log.length} รูป ที่ ${OUT}`);
