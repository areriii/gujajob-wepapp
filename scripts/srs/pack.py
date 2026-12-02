"""ประกอบ unpacked/ กลับเป็น .docx

ไม่ใส่รายการโฟลเดอร์ลงใน zip เพราะ Word เคยปฏิเสธไฟล์ที่มีรายการโฟลเดอร์
เมื่อเปิดผ่านบริการแก้ไขร่วมบนคลาวด์
"""
import os
import sys as _s; _s.stdout.reconfigure(encoding='utf-8')
import sys
import zipfile

SRC = 'unpacked'
OUT = sys.argv[1] if len(sys.argv) > 1 else 'SRS-updated.docx'

# [Content_Types].xml ต้องเป็นรายการแรกในไฟล์ zip
first = '[Content_Types].xml'
names = []
for root, _dirs, files in os.walk(SRC):
    for f in files:
        p = os.path.join(root, f)
        rel = os.path.relpath(p, SRC).replace('\\', '/')
        if '.pre' in rel or rel.endswith('.bak'):
            continue
        names.append(rel)
names.sort(key=lambda n: (n != first, n))

with zipfile.ZipFile(OUT, 'w', zipfile.ZIP_DEFLATED) as z:
    for rel in names:
        z.write(os.path.join(SRC, rel), rel)

print('เขียน %s  %d ไฟล์  %.1f MB' % (OUT, len(names), os.path.getsize(OUT) / 1e6))
