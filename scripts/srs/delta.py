"""คำนวณว่าการแก้ของเราทำให้แต่ละหัวข้อ/ภาพ/ตาราง เลื่อนไปกี่หน้า

ทำไมไม่ใช้เลขหน้าที่ Word วัดได้ตรง ๆ: เอกสารใช้ฟอนต์ TH Sarabun New ซึ่ง
ไม่ได้ติดตั้งในเครื่องนี้ Word จึงแทนด้วยฟอนต์อื่น การจัดหน้าที่ได้จึงไม่ใช่
ของเครื่องผู้เขียน ถ้าเอาเลขนั้นไปเขียนทับสารบัญจะผิดบนเครื่องที่มีฟอนต์จริง

แต่ "ส่วนต่าง" ระหว่างไฟล์เดิมกับไฟล์ที่แก้แล้ว วัดบนฟอนต์เดียวกันทั้งคู่
จึงสะท้อนผลของการแก้เนื้อหาเอง ใช้บวกเข้ากับเลขหน้าเดิมที่พิมพ์ไว้ได้
"""
import io
import re
import sys

sys.stdout.reconfigure(encoding='utf-8')


def load(path):
    rows = []
    total = None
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
print('ต้นฉบับ %d หน้า  ไฟล์ที่แก้แล้ว %d หน้า  ต่างกัน %+d' % (t0, t1, t1 - t0))

for name, a, b in (('หัวข้อ', s0, s1), ('ภาพ', f0, f1), ('ตาราง', b0, b1)):
    d = {k: b[k] - a[k] for k in a if k in b}
    moved = {k: v for k, v in d.items() if v}
    print('\n%s: ทั้งหมด %d  เลื่อน %d' % (name, len(d), len(moved)))
    if moved:
        lo, hi = min(moved), max(moved)
        from collections import Counter
        c = Counter(moved.values())
        print('   เลื่อนตั้งแต่ลำดับ %s ถึง %s  ส่วนต่างที่พบ: %s'
              % (lo, hi, dict(sorted(c.items()))))
