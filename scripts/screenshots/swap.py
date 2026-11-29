"""เอารูปที่ถ่ายใหม่ไปแทนรูปเดิมในคู่มือและรายงาน

ตรวจก่อนทุกไฟล์ว่า
  - ไฟล์ปลายทางมีอยู่จริง (ถ้าไม่มีแปลว่าจับคู่ผิด)
  - นามสกุลตรงกัน (Word อ้างชนิดไฟล์ไว้ใน [Content_Types].xml ถ้าสลับชนิดจะเปิดไม่ขึ้น)
  - ขนาดภาพเท่าเดิมเป๊ะ (ไม่งั้น Word ยืดให้พอดีกรอบเดิมแล้วภาพบี้)

ภาพที่ไม่ผ่านเงื่อนไขจะไม่เขียนทับ แล้วรายงานออกมาให้เห็น
"""
import os
import shutil
import struct
import sys

BASE = r'C:/Users/R/AppData/Local/Temp/claude/4f4f31e2fea3d053/f169b63f-3a98-4df4-a0de-5efce122e74b/scratchpad'
JOBS = [
    ('manual', f'{BASE}/shots/out/manual', f'{BASE}/manual/unpacked/word/media'),
    ('report', f'{BASE}/shots/out/report', f'{BASE}/report/unpacked/word/media'),
]


def size_of(path):
    with open(path, 'rb') as fh:
        head = fh.read(4096)
    if head[:8] == b'\x89PNG\r\n\x1a\n':
        return struct.unpack('>II', head[16:24])
    if head[:2] == b'\xff\xd8':
        with open(path, 'rb') as fh:
            d = fh.read()
        i = 2
        while i < len(d):
            if d[i] != 0xFF:
                i += 1
                continue
            m = d[i + 1]
            if m in (0xC0, 0xC1, 0xC2, 0xC3, 0xC5, 0xC6, 0xC7, 0xC9, 0xCA, 0xCB, 0xCD, 0xCE, 0xCF):
                h, w = struct.unpack('>HH', d[i + 5:i + 9])
                return w, h
            if m in (0xD8, 0xD9) or 0xD0 <= m <= 0xD7:
                i += 2
                continue
            i += 2 + struct.unpack('>H', d[i + 2:i + 4])[0]
    return None


swapped, skipped = [], []

for label, src_dir, dst_dir in JOBS:
    for name in sorted(os.listdir(src_dir)):
        src = os.path.join(src_dir, name)
        dst = os.path.join(dst_dir, name)

        if not os.path.exists(dst):
            skipped.append(f'{label}/{name}: ไม่มีไฟล์เดิมชื่อนี้ (จับคู่ผิด?)')
            continue

        old, new = size_of(dst), size_of(src)
        if old != new:
            skipped.append(f'{label}/{name}: ขนาดไม่ตรง เดิม {old} ใหม่ {new}')
            continue

        before = os.path.getsize(dst)
        shutil.copyfile(src, dst)
        swapped.append(f'{label}/{name}  {old[0]}x{old[1]}  {before:,} -> {os.path.getsize(dst):,} bytes')

print('แทนที่แล้ว %d รูป' % len(swapped))
for line in swapped:
    print('  ' + line)

if skipped:
    print('\nข้ามไป %d รูป' % len(skipped))
    for line in skipped:
        print('  ' + line)
    sys.exit(1)
