"""ขยับเลขหน้าในสารบัญเฉพาะรายการที่การแก้เนื้อหาทำให้เลื่อนจริง

เอกสารนี้ใช้ฟอนต์ TH Sarabun New ซึ่งไม่ได้ติดตั้งในเครื่องที่รันสคริปต์
Word จึงแทนด้วยฟอนต์อื่น เลขหน้าที่วัดได้จึงไม่ใช่การจัดหน้าของเครื่องผู้เขียน
ถ้าเอาไปเขียนทับทั้งเล่มจะผิดบนเครื่องที่มีฟอนต์จริง
(ตรวจแล้ว: สารบัญของไฟล์ต้นฉบับเองก็ไม่ตรงกับที่วัดได้ถึง 255 บรรทัด)

จึงใช้ "ส่วนต่าง" แทน: วัดทั้งไฟล์ต้นฉบับและไฟล์ที่แก้แล้วบนเครื่องเดียวกัน
แล้วบวกส่วนต่างเข้ากับเลขหน้าเดิมที่พิมพ์ไว้ เฉพาะรายการที่ส่วนต่างไม่เป็นศูนย์

ใช้: python fixpages.py          -> ดูว่าจะแก้อะไรบ้าง
     python fixpages.py --apply  -> แก้จริง
"""
import io
import re
import sys

sys.stdout.reconfigure(encoding='utf-8')
sys.stderr.reconfigure(encoding='utf-8')

from docedit import Doc, T_RE, unescape

APPLY = '--apply' in sys.argv


def load(path):
    rows, total = [], None
    for line in io.open(path, encoding='utf-8'):
        line = line.rstrip('\n').lstrip('﻿')
        if line.startswith('#pages'):
            total = int(line.split('\t')[1])
            continue
        p = line.split('\t', 2)
        if len(p) == 3:
            rows.append((int(p[1]), re.sub(r'\s+', ' ', p[2]).strip()))
    fig, tbl, sec = {}, {}, {}
    for i, (pg, t) in enumerate(rows):
        m = re.match(r'^ภาพที่ (\d+) ', t)
        if m:
            fig.setdefault(int(m.group(1)), pg)
        m = re.match(r'^ตารางที่ (\d+) ', t)
        if m:
            n = int(m.group(1))
            tbl.setdefault(n, pg)
            if n % 4 == 1 and t.startswith('ตารางที่ %d ข้อมูลโปรแกรม' % n) and (n + 3) // 4 not in sec:
                b = i - 1
                while b >= 0 and not rows[b][1]:
                    b -= 1
                sec[(n + 3) // 4] = rows[b][0]
    return total, fig, tbl, sec


t0, f0, b0, s0 = load('pages-original.txt')
t1, f1, b1, s1 = load('pages-final.txt')
print('ต้นฉบับ %d หน้า -> ไฟล์ที่แก้แล้ว %d หน้า (%+d)' % (t0, t1, t1 - t0))

dsec = {k: s1[k] - s0[k] for k in s0 if k in s1 and s1[k] != s0[k]}
dfig = {k: f1[k] - f0[k] for k in f0 if k in f1 and f1[k] != f0[k]}
dtbl = {k: b1[k] - b0[k] for k in b0 if k in b1 and b1[k] != b0[k]}
print('รายการที่เลื่อน: หัวข้อ %d, ภาพ %d, ตาราง %d' % (len(dsec), len(dfig), len(dtbl)))

d = Doc()
paras = []
for s, e in d._paragraphs():
    j = ''.join(unescape(p.group(2)) for p in T_RE.finditer(d.text[s:e]))
    paras.append((s, e, re.sub(r'\s+', ' ', j).strip()))

KIND = r'(?:ข้อมูลโปรแกรม|Screen Description|Action|Event|Report Description|Report Parameter)'
changes = []
for s, e, t in paras:
    delta = None
    m = re.match(r'^1\.(\d+)(.*?)(\d+)$', t)
    if m and int(m.group(1)) in dsec:
        delta, had = dsec[int(m.group(1))], m.group(3)
    if delta is None:
        m = re.match(r'^(\d+)((?:Screen|Report) Layout ของ.*?)(\d+)$', t)
        if m and int(m.group(1)) in dfig:
            delta, had = dfig[int(m.group(1))], m.group(3)
    if delta is None:
        m = re.match(r'^(\d+)(' + KIND + r'.*?)(\d+)$', t)
        if m and int(m.group(1)) in dtbl:
            delta, had = dtbl[int(m.group(1))], m.group(3)
    if delta is None:
        continue
    changes.append((s, e, t, had, str(int(had) + delta)))

print('\nบรรทัดสารบัญที่ต้องขยับ: %d' % len(changes))
for _s, _e, t, had, want in changes:
    print('  %-64s %s -> %s' % (t[:64], had, want))

if not APPLY:
    print('\n(ยังไม่เขียนไฟล์ ใส่ --apply เพื่อแก้จริง)')
    raise SystemExit(0)

fail = 0
for s, e, t, had, want in reversed(changes):      # ไล่จากท้ายมาหน้า ตำแหน่งจะได้ไม่เลื่อน
    block = d.text[s:e]
    done = False
    for p in reversed(list(T_RE.finditer(block))):
        seg = unescape(p.group(2))
        st = seg.rstrip()
        if st.endswith(had):
            new = st[:len(st) - len(had)] + want + seg[len(st):]
            new = new.replace('&', '&amp;').replace('<', '&lt;').replace('>', '&gt;')
            block = block[:p.start(2)] + new + block[p.end(2):]
            done = True
            break
    if not done:
        fail += 1
        print('!! เขียนไม่ได้:', t[:60])
        continue
    d.text = d.text[:s] + block + d.text[e:]

d.save()
print('\nขยับเลขหน้าแล้ว %d บรรทัด (พลาด %d)' % (len(changes) - fail, fail))
