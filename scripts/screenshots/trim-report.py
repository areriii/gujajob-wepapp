"""ทำไฟล์รายงานฉบับย่อ เหลือเฉพาะหน้าปก บทคัดย่อไทย Abstract และบทที่ 1

ตัดจาก gujajob-report-updated.docx (ฉบับที่แก้ข้อความและเปลี่ยนรูปแล้ว)
ไม่แตะไฟล์ต้นทาง เขียนออกเป็นไฟล์ใหม่

ช่วงที่เก็บไว้ อ้างตามดัชนีย่อหน้าระดับบนสุดของ body (ชุดเดียวกับที่ outline.py แสดง)
  [0..23]    หน้าปก
  [115..142] หัวตารางของหน้าบทคัดย่อ + บทคัดย่อไทย + Abstract
  [393..454] บทที่ 1 ทั้งบท

ที่ตัดออกคือ ใบรองรับ ข้อตกลงอนุญาตให้ใช้สิทธิ ใบแห่งลิขสิทธิ์ กิตติกรรมประกาศ
สารบัญทั้งสามชุด และบทที่ 2 เป็นต้นไป

เรื่องที่ต้องระวัง
  - <w:sectPr> ที่ซ่อนอยู่ใน <w:pPr> ของย่อหน้าคือตัวแบ่ง section ถ้าลบทิ้งหมด
    หน้าที่เหลือจะรับค่าหน้ากระดาษจาก sectPr ตัวสุดท้ายของ body แทน
    สคริปต์จึงรายงานให้เห็นว่าตัดตัวไหนไปบ้าง
  - รูปที่ไม่ถูกอ้างถึงแล้วจะถูกลบออกทั้งไฟล์และ relationship เพื่อไม่ให้ไฟล์บวม
"""
import os
import re
import shutil
import xml.etree.ElementTree as ET
import zipfile

BASE = r'C:/Users/R/AppData/Local/Temp/claude/4f4f31e2fea3d053/f169b63f-3a98-4df4-a0de-5efce122e74b/scratchpad/report'
SRC = f'{BASE}/gujajob-report-updated.docx'
WORK = f'{BASE}/unpacked_trim'
OUT = f'{BASE}/gujajob-report-ch1.docx'

KEEP = [(0, 23), (115, 142), (393, 454)]

W = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main'
R = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships'

shutil.rmtree(WORK, ignore_errors=True)
zipfile.ZipFile(SRC).extractall(WORK)

doc_path = f'{WORK}/word/document.xml'
xml = open(doc_path, encoding='utf-8').read()

OPEN = re.compile(r'<w:p(?=[ >/])')


def spans_of(text, tag):
    opener = re.compile(r'<%s(?=[ >/])' % tag)
    closer = '</%s>' % tag
    out, i = [], 0
    while True:
        m = opener.search(text, i)
        if not m:
            return out
        start = m.start()
        tag_end = text.index('>', start)
        if text[tag_end - 1] == '/':
            out.append((start, tag_end + 1))
            i = tag_end + 1
            continue
        depth, j = 1, tag_end + 1
        while depth:
            nxt_open = opener.search(text, j)
            nxt_close = text.find(closer, j)
            if nxt_close == -1:
                raise RuntimeError('unbalanced ' + tag)
            if nxt_open and nxt_open.start() < nxt_close:
                k = text.index('>', nxt_open.start())
                if text[k - 1] != '/':
                    depth += 1
                j = k + 1
            else:
                depth -= 1
                j = nxt_close + len(closer)
        out.append((start, j))
        i = j


body_start = xml.index('<w:body>') + len('<w:body>')
body_end = xml.rindex('</w:body>')
tables = [(s + body_start, e + body_start) for s, e in spans_of(xml[body_start:body_end], 'w:tbl')]

paras = [(s, e) for s, e in spans_of(xml, 'w:p')
         if body_start <= s < body_end and not any(ts < s < te for ts, te in tables)]

print('ย่อหน้าระดับบนสุดทั้งหมด', len(paras))

keep_idx = set()
for a, b in KEEP:
    keep_idx.update(range(a, b + 1))

# ตารางที่อยู่ในช่วงที่เก็บ ต้องเก็บไว้ด้วย (หน้าบทคัดย่อมีตารางหัวเรื่อง)
drop = []
sectpr_lost = 0
for i, (s, e) in enumerate(paras):
    if i in keep_idx:
        continue
    if '<w:sectPr' in xml[s:e]:
        sectpr_lost += 1
    drop.append((s, e))

# ตารางที่ไม่ได้คาบเกี่ยวกับย่อหน้าที่เก็บไว้ ให้ตัดด้วย
keep_ranges = []
for a, b in KEEP:
    keep_ranges.append((paras[a][0], paras[b][1]))

for ts, te in tables:
    if not any(ks <= ts < ke for ks, ke in keep_ranges):
        drop.append((ts, te))

# เลขหน้าของส่วนหน้า (ปก บทคัดย่อ) เดิมเป็นเลขโรมัน ส่วนตัวแบ่ง section ที่กำหนดไว้
# อยู่ในย่อหน้าของสารบัญซึ่งถูกตัดทิ้ง ถ้าไม่ทำอะไรต่อ ทั้งเล่มย่อจะกลายเป็นเลขอารบิก
# จึงหยิบ sectPr ตัวที่เป็นโรมันจากไฟล์เดิม มาแปะไว้ที่ย่อหน้าสุดท้ายของช่วงบทคัดย่อ
roman = next((s for s in re.findall(r'<w:sectPr\b.*?</w:sectPr>', xml, re.S)
              if 'upperRoman' in s), None)
front_last = paras[KEEP[1][1]]

drop.sort(reverse=True)
for s, e in drop:
    xml = xml[:s] + xml[e:]
    if s < front_last[0]:
        front_last = (front_last[0] - (e - s), front_last[1] - (e - s))

if roman:
    s, e = front_last
    chunk = xml[s:e]
    if '<w:sectPr' not in chunk:
        if '<w:pPr>' in chunk:
            chunk = chunk.replace('<w:pPr>', '<w:pPr>' + roman, 1)
        else:
            chunk = re.sub(r'(<w:p\b[^>]*>)', r'\1<w:pPr>' + roman + '</w:pPr>', chunk, count=1)
        xml = xml[:s] + chunk + xml[e:]
        print('ใส่ sectPr เลขโรมันคืนให้ส่วนหน้าแล้ว')
else:
    print('ไม่พบ sectPr เลขโรมันในไฟล์ต้นทาง')

# ── ตัดย่อหน้าว่างท้ายเอกสาร ──
# หลังตาราง 1.1 มีย่อหน้าว่างเหลืออยู่ 3 ตัว ซึ่งดันให้เกิดหน้ากระดาษเปล่าเพิ่มอีกหนึ่งหน้า
# (Word รายงานว่าเนื้อหาจบหน้า 11 แต่ย่อหน้าว่างตัวสุดท้ายไปอยู่หน้า 12)
# เหลือไว้หนึ่งตัวเพราะ Word ต้องการย่อหน้าปิดท้ายหลังตาราง ไม่งั้นไฟล์อาจเปิดมาแล้วเพี้ยน
body_start = xml.index('<w:body>') + len('<w:body>')
body_end = xml.rindex('</w:body>')
tail_tables = [(s + body_start, e + body_start) for s, e in spans_of(xml[body_start:body_end], 'w:tbl')]
tail_paras = [(s, e) for s, e in spans_of(xml, 'w:p')
              if body_start <= s < body_end and not any(ts < s < te for ts, te in tail_tables)]


def is_blank(span):
    chunk = xml[span[0]:span[1]]
    if '<w:drawing' in chunk or '<w:br' in chunk:
        return False
    return ''.join(re.findall(r'<w:t(?: [^>]*)?>(.*?)</w:t>', chunk, re.S)).strip() == ''


# ย่อหน้าสุดท้ายของเล่มถือ <w:sectPr> ที่สั่งให้บทที่ 1 เริ่มนับเลขอารบิกใหม่
# ตารางเต็มหน้า 11 พอดี ย่อหน้าปิดท้ายตัวนี้จึงตกไปอยู่หน้า 12 กลายเป็นหน้ากระดาษเปล่า
# แก้โดยย้าย sectPr ตัวนั้นลงไปเป็น sectPr ระดับ body แทน แล้วลบย่อหน้าทิ้งได้เลย
# ผลเหมือนเดิมทุกอย่าง เพราะ sectPr ท้าย body คุมเนื้อหาส่วนที่เหลือหลังตัวแบ่งก่อนหน้าอยู่แล้ว
candidates = list(reversed(tail_paras))
moved_sectpr = False

if candidates and '<w:sectPr' in xml[candidates[0][0]:candidates[0][1]]:
    s, e = candidates.pop(0)
    chunk = xml[s:e]
    inner = re.search(r'<w:sectPr\b.*?</w:sectPr>', chunk, re.S).group(0)
    xml = xml[:s] + xml[e:]

    # หาตัว sectPr ระดับ body ด้วยตำแหน่ง ไม่ใช้ regex
    # เพราะ <w:sectPr .*? </w:sectPr> แบบ non-greedy จะเริ่มจับที่ sectPr ตัวแรกของเอกสาร
    # (ตัวเลขโรมันที่เพิ่งใส่ไป) แล้วลากยาวมาจบที่ท้าย body กินเนื้อหาหายไปทั้งก้อน
    tail_pos = xml.rindex('</w:body>')
    open_pos = xml.rindex('<w:sectPr', 0, tail_pos)
    close_pos = xml.index('</w:sectPr>', open_pos) + len('</w:sectPr>')
    if close_pos > tail_pos:
        raise RuntimeError('หา sectPr ระดับ body ไม่เจอ')
    xml = xml[:open_pos] + inner + xml[close_pos:]
    moved_sectpr = True
    # ตำแหน่งเปลี่ยนไปแล้ว ต้องไล่หาย่อหน้าใหม่
    body_start = xml.index('<w:body>') + len('<w:body>')
    body_end = xml.rindex('</w:body>')
    tail_tables = [(a + body_start, b + body_start) for a, b in spans_of(xml[body_start:body_end], 'w:tbl')]
    candidates = [(a, b) for a, b in spans_of(xml, 'w:p')
                  if body_start <= a < body_end and not any(ts < a < te for ts, te in tail_tables)]
    candidates.reverse()

trailing = []
for span in candidates:
    if is_blank(span):
        trailing.append(span)
    else:
        break

# เหลือย่อหน้าปิดท้ายไว้หนึ่งตัวเสมอ Word ต้องการย่อหน้าหลังตาราง
removed_blank = trailing[:-1] if len(trailing) > 1 else []
for s, e in sorted(removed_blank, reverse=True):
    xml = xml[:s] + xml[e:]

print('ย้าย sectPr ลง body:', 'ทำแล้ว' if moved_sectpr else 'ไม่ต้อง',
      '| ย่อหน้าว่างท้ายเอกสาร', len(trailing), 'ตัด', len(removed_blank), 'เหลือ 1')

open(doc_path, 'w', encoding='utf-8').write(xml)
print('ตัดออก', len(drop), 'บล็อก | sectPr ที่หายไปจากการตัด', sectpr_lost)

# ── ลบรูปที่ไม่มีใครอ้างถึงแล้ว ──
used_rids = set(re.findall(r'r:embed="([^"]+)"', xml)) | set(re.findall(r'r:id="([^"]+)"', xml))

rels_path = f'{WORK}/word/_rels/document.xml.rels'
rels_xml = open(rels_path, encoding='utf-8').read()
ns = {'pr': 'http://schemas.openxmlformats.org/package/2006/relationships'}
ET.register_namespace('', ns['pr'])
tree = ET.parse(rels_path)
root = tree.getroot()

removed_media, kept_media = [], set()
for rel in list(root):
    target = rel.get('Target') or ''
    if not target.startswith('media/'):
        continue
    if rel.get('Id') in used_rids:
        kept_media.add(os.path.basename(target))
    else:
        root.remove(rel)
        removed_media.append(os.path.basename(target))

tree.write(rels_path, encoding='UTF-8', xml_declaration=True)

media_dir = f'{WORK}/word/media'
deleted = 0
for name in os.listdir(media_dir):
    if name not in kept_media:
        os.remove(os.path.join(media_dir, name))
        deleted += 1

print('รูปที่ยังใช้', len(kept_media), '| ลบรูปที่ไม่ถูกอ้างถึง', deleted)

# ── แพ็กกลับ คงลำดับไฟล์เดิมไว้ ──
order = zipfile.ZipFile(SRC).namelist()
have = set()
for dirpath, _dirs, files in os.walk(WORK):
    for name in files:
        rel = os.path.relpath(os.path.join(dirpath, name), WORK).replace(os.sep, '/')
        have.add(rel)

names = [n for n in order if n in have] + sorted(have - set(order))
with zipfile.ZipFile(OUT, 'w', zipfile.ZIP_DEFLATED) as z:
    for n in names:
        z.write(os.path.join(WORK, n.replace('/', os.sep)), n)

print('เขียน', OUT, os.path.getsize(OUT), 'bytes |', len(names), 'entries')
