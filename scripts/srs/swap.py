"""เอาภาพที่ถ่ายใหม่ไปแทนไฟล์เดิมใน word/media

ปฏิเสธถ้าขนาดพิกเซลไม่ตรงกับของเดิมเป๊ะ เพราะ Word ตรึงกรอบรูปไว้ในเอกสาร
ถ้าสัดส่วนเพี้ยนภาพจะถูกยืดจนบี้โดยไม่มีอะไรเตือน
"""
import io
import json
import shutil
import struct
import sys
import os

sys.stdout.reconfigure(encoding='utf-8')

MEDIA = 'unpacked/word/media'
SHOTS = 'shots'
BACKUP = 'media-backup'

SKIP = {28, 30, 34, 91, 92}   # Report Layout ที่วาดเอง ไม่ใช่ภาพหน้าจอ


def png_size(path):
    d = io.open(path, 'rb').read(33)
    if d[:8] != b'\x89PNG\r\n\x1a\n':
        return None
    return struct.unpack('>II', d[16:24])


figmap = json.load(io.open('figmap.json', encoding='utf-8'))
os.makedirs(BACKUP, exist_ok=True)

done, refused = [], []
for f in figmap:
    no = f['no']
    if no in SKIP:
        continue
    src = os.path.join(SHOTS, 'fig%02d.png' % no)
    dst = os.path.join(MEDIA, f['file'])
    if not os.path.exists(src):
        refused.append('ภาพ %d : ไม่มีไฟล์ที่ถ่ายใหม่' % no)
        continue
    if not f['file'].lower().endswith('.png'):
        refused.append('ภาพ %d : ปลายทางไม่ใช่ .png (%s)' % (no, f['file']))
        continue
    s, d = png_size(src), png_size(dst)
    if s != d:
        refused.append('ภาพ %d : ขนาดไม่ตรง ถ่ายได้ %sx%s ต้องการ %sx%s' % (no, s[0], s[1], d[0], d[1]))
        continue
    if not os.path.exists(os.path.join(BACKUP, f['file'])):
        shutil.copy2(dst, os.path.join(BACKUP, f['file']))
    shutil.copy2(src, dst)
    done.append('ภาพ %2d -> %s  %dx%d' % (no, f['file'], s[0], s[1]))

print('เปลี่ยนแล้ว %d ภาพ' % len(done))
for x in done:
    print('  ' + x)
if refused:
    print('\nไม่เปลี่ยน %d ภาพ' % len(refused))
    for x in refused:
        print('  ' + x)
