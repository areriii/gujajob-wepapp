"""แทนที่ข้อความใน word/document.xml โดยข้าม run ได้

Word ตัดข้อความหนึ่งประโยคเป็นหลาย <w:t> ทำให้ค้นหาตรง ๆ ไม่เจอ
โมดูลนี้ประกอบข้อความของแต่ละย่อหน้าขึ้นมาใหม่พร้อมจำตำแหน่งกลับไปยัง <w:t> เดิม

สำคัญ: เขียนทับเฉพาะ <w:t> ที่ทับกับช่วงที่แมตช์เท่านั้น ส่วนที่เหลือไม่แตะ
เพื่อไม่ให้รูปแบบตัวอักษรของ run อื่นในย่อหน้าเดียวกันหาย
"""
import io
import re

PATH = 'unpacked/word/document.xml'

P_RE = re.compile(r'<w:p[ >].*?</w:p>', re.S)
T_RE = re.compile(r'(<w:t(?:\s[^>]*)?>)(.*?)(</w:t>)', re.S)


def unescape(s):
    return (s.replace('&lt;', '<').replace('&gt;', '>')
             .replace('&quot;', '"').replace('&apos;', "'")
             .replace('&amp;', '&'))


def escape(s):
    return s.replace('&', '&amp;').replace('<', '&lt;').replace('>', '&gt;')


class Doc:
    def __init__(self, path=PATH):
        self.path = path
        self.text = io.open(path, encoding='utf-8').read()
        self.log = []

    def _paragraphs(self):
        return [(m.start(), m.end()) for m in P_RE.finditer(self.text)]

    def find(self, needle):
        """คืนข้อความเต็มของย่อหน้าที่มี needle (ไว้ตรวจก่อนแก้)"""
        res = []
        for s, e in self._paragraphs():
            parts = list(T_RE.finditer(self.text[s:e]))
            joined = ''.join(unescape(p.group(2)) for p in parts)
            if needle in joined:
                res.append(joined)
        return res

    def section(self, first_table, last_table):
        """ขอบเขตอักขระของหนึ่งหน้าจอ: ตั้งแต่คำบรรยายตารางที่ first ถึงก่อนตารางที่ last+1

        ใช้จำกัดการแทนที่ให้อยู่ในหน้าจอเดียว เพราะชื่อป้ายอย่าง "มูลค่า"
        ซ้ำกันหลายหน้าจอแต่ของจริงเปลี่ยนเฉพาะบางหน้า
        """
        def pos(n):
            pat = 'ตารางที่ %d ' % n
            for s, e in self._paragraphs():
                parts = list(T_RE.finditer(self.text[s:e]))
                joined = ''.join(unescape(p.group(2)) for p in parts)
                if joined.strip().startswith(pat):
                    return s
            return None

        a = pos(first_table)
        b = pos(last_table + 1)
        if a is None:
            raise SystemExit('!! ไม่เจอคำบรรยายตารางที่ %d' % first_table)
        return (a, b if b is not None else len(self.text))

    def replace(self, old, new, expect=None, where=None, nth=None, whole=None, scope=None):
        """แทนที่ old ด้วย new ภายในย่อหน้า

        expect = จำนวนครั้งที่คาดว่าจะเจอ ไม่ตรงแล้วหยุด เพื่อกันแก้ผิดที่
        where  = ฟังก์ชันรับข้อความทั้งย่อหน้า คืน True ถ้าย่อหน้านี้ใช่
        whole  = ข้อความเต็มของย่อหน้าที่ต้องตรงเป๊ะ (กันไปโดนย่อหน้าอื่น)
        nth    = เอาเฉพาะย่อหน้าที่เข้าเงื่อนไขลำดับที่ n (เริ่มที่ 1) ตามลำดับในเอกสาร
        """
        if whole is not None:
            base = where
            where = lambda t, _w=whole, _b=base: t.strip() == _w and (_b is None or _b(t))
        if nth is not None:
            seen = [0]
            base2 = where

            def where(t, _b=base2, _s=seen, _n=nth):
                if _b is not None and not _b(t):
                    return False
                _s[0] += 1
                return _s[0] == _n

        hits = 0
        edits = []
        for s, e in self._paragraphs():
            if scope is not None and not (scope[0] <= s < scope[1]):
                continue
            block = self.text[s:e]
            parts = list(T_RE.finditer(block))
            if not parts:
                continue
            segs = [unescape(p.group(2)) for p in parts]
            joined = ''.join(segs)
            if old not in joined:
                continue
            if where is not None and not where(joined):
                continue

            bounds = []
            pos = 0
            for seg in segs:
                bounds.append((pos, pos + len(seg)))
                pos += len(seg)

            out_segs = list(segs)
            # ไล่จากท้ายมาหน้า ตำแหน่งที่ยังไม่แก้จะได้ไม่เลื่อน
            starts = [m.start() for m in re.finditer(re.escape(old), joined)]
            for idx in reversed(starts):
                end = idx + len(old)
                overlap = [i for i, (a, b) in enumerate(bounds) if b > idx and a < end]
                if not overlap:
                    continue
                first = overlap[0]
                for i in overlap:
                    a, b = bounds[i]
                    cur = out_segs[i]
                    pre = cur[:max(0, idx - a)] if idx > a else ''
                    suf = cur[max(0, end - a):] if end < b else ''
                    out_segs[i] = pre + (new if i == first else '') + suf
                hits += 1

            newblock = []
            prev = 0
            for p, seg in zip(parts, out_segs):
                newblock.append(block[prev:p.start(2)])
                newblock.append(escape(seg))
                prev = p.end(2)
            newblock.append(block[prev:])
            edits.append((s, e, ''.join(newblock)))

        if hits == 0:
            extra = ''
            if whole is not None:
                extra = '  ในย่อหน้าที่ตรงกับ "%s"' % whole[:90]
            elif nth is not None:
                extra = '  ลำดับที่ %d' % nth
            raise SystemExit('!! ไม่เจอ "%s"%s' % (old[:70], extra))
        if expect is not None and hits != expect:
            raise SystemExit('!! "%s" เจอ %d ครั้ง แต่คาดไว้ %d' % (old[:60], hits, expect))

        for s, e, block in reversed(edits):
            self.text = self.text[:s] + block + self.text[e:]
        self.log.append('%3d x  %-52s -> %s' % (hits, old[:52], new[:52]))
        return hits

    # ───────── ทำงานกับแถวในตาราง ─────────

    def _table_after(self, caption):
        """ตำแหน่ง (start, end) ของ <w:tbl> ตัวแรกที่อยู่ถัดจากย่อหน้าคำบรรยายที่ขึ้นต้นด้วย caption"""
        for s, e in self._paragraphs():
            joined = ''.join(unescape(p.group(2)) for p in T_RE.finditer(self.text[s:e]))
            if not joined.strip().startswith(caption):
                continue
            i = self.text.find('<w:tbl>', e)
            if i < 0:
                break
            # หาตัวปิดที่คู่กัน เผื่อมีตารางซ้อน
            depth, j = 0, i
            while j < len(self.text):
                o = self.text.find('<w:tbl>', j)
                c = self.text.find('</w:tbl>', j)
                if c < 0:
                    break
                if 0 <= o < c:
                    depth += 1
                    j = o + 7
                else:
                    depth -= 1
                    j = c + 8
                    if depth == 0:
                        return (i, j)
            break
        raise SystemExit('!! ไม่เจอตารางหลังคำบรรยาย "%s"' % caption)

    def _rows(self, span):
        """(start, end, ข้อความแต่ละช่อง) ของทุก <w:tr> ในตาราง"""
        block = self.text[span[0]:span[1]]
        out, j = [], 0
        while True:
            a = block.find('<w:tr ', j)
            a2 = block.find('<w:tr>', j)
            a = min(x for x in (a, a2) if x >= 0) if (a >= 0 or a2 >= 0) else -1
            if a < 0:
                break
            b = block.find('</w:tr>', a)
            if b < 0:
                break
            b += 7
            cells = []
            for cm in re.finditer(r'<w:tc>.*?</w:tc>', block[a:b], re.S):
                cells.append(''.join(unescape(p.group(2)) for p in T_RE.finditer(cm.group(0))).strip())
            out.append((span[0] + a, span[0] + b, cells))
            j = b
        return out

    def show_table(self, caption):
        for a, b, cells in self._rows(self._table_after(caption)):
            print('   | '.join(cells))

    def drop_row(self, caption, cell0, cell1=None):
        """ลบแถวที่ช่องแรก = cell0 (และช่องที่สอง = cell1 ถ้าระบุ) แล้วไล่เลขลำดับใหม่"""
        span = self._table_after(caption)
        target = None
        for a, b, cells in self._rows(span):
            if cells and cells[0] == cell0 and (cell1 is None or (len(cells) > 1 and cells[1] == cell1)):
                target = (a, b, cells)
                break
        if target is None:
            raise SystemExit('!! ไม่เจอแถว "%s" ในตาราง "%s"' % (cell0, caption))
        a, b, cells = target
        self.text = self.text[:a] + self.text[b:]
        self.log.append('ลบแถว  %-48s  (%s)' % (' | '.join(cells[:3]), caption[:28]))

    def add_row(self, caption, after_cell0, values, template_cell0=None):
        """คัดลอกแถวหนึ่งมาเป็นแม่แบบ ใส่ข้อความใหม่ แล้ววางต่อจากแถวที่ช่องแรก = after_cell0

        ใช้แม่แบบจากแถวในตารางเดียวกันเสมอ รูปแบบตัวอักษรและความกว้างช่องจะได้ตรงกัน
        """
        span = self._table_after(caption)
        rows = self._rows(span)
        tmpl_key = template_cell0 if template_cell0 is not None else after_cell0
        tmpl = next((r for r in rows if r[2] and r[2][0] == tmpl_key), None)
        anchor = next((r for r in rows if r[2] and r[2][0] == after_cell0), None)
        if tmpl is None or anchor is None:
            raise SystemExit('!! หาแถวแม่แบบ/แถวอ้างอิงไม่เจอใน "%s"' % caption)

        block = self.text[tmpl[0]:tmpl[1]]
        cells = list(re.finditer(r'<w:tc>.*?</w:tc>', block, re.S))
        if len(cells) != len(values):
            raise SystemExit('!! แถวแม่แบบมี %d ช่อง แต่ใส่ค่ามา %d ช่อง' % (len(cells), len(values)))

        out, prev = [], 0
        for cm, val in zip(cells, values):
            out.append(block[prev:cm.start()])
            tc = cm.group(0)
            parts = list(T_RE.finditer(tc))
            if parts:
                pieces, p0 = [], 0
                for i, p in enumerate(parts):
                    pieces.append(tc[p0:p.start(2)])
                    pieces.append(escape(val) if i == 0 else '')
                    p0 = p.end(2)
                pieces.append(tc[p0:])
                tc = ''.join(pieces)
            elif val:
                raise SystemExit('!! ช่องแม่แบบว่างเปล่า ใส่ข้อความ "%s" ไม่ได้' % val)
            out.append(tc)
            prev = cm.end()
        out.append(block[prev:])
        newrow = ''.join(out)

        self.text = self.text[:anchor[1]] + newrow + self.text[anchor[1]:]
        self.log.append('เพิ่มแถว %-46s (%s)' % (' | '.join(v for v in values[:3] if v), caption[:28]))

    def set_cell(self, caption, row_cell0, col, value, row_cell1=None):
        """เขียนทับข้อความช่องที่ col (เริ่มที่ 0) ของแถวที่ช่องแรก = row_cell0"""
        span = self._table_after(caption)
        row = None
        for a, b, cells in self._rows(span):
            if cells and cells[0] == row_cell0 and (row_cell1 is None or (len(cells) > 1 and cells[1] == row_cell1)):
                row = (a, b, cells)
                break
        if row is None:
            raise SystemExit('!! ไม่เจอแถว "%s" ในตาราง "%s"' % (row_cell0, caption))
        a, b, cells = row
        block = self.text[a:b]
        tcs = list(re.finditer(r'<w:tc>.*?</w:tc>', block, re.S))
        if col >= len(tcs):
            raise SystemExit('!! แถวนี้มี %d ช่อง ไม่มีช่องที่ %d' % (len(tcs), col))
        tc = tcs[col]
        parts = list(T_RE.finditer(tc.group(0)))
        if not parts:
            raise SystemExit('!! ช่องที่ %d ของแถว "%s" ว่างเปล่า เขียนข้อความลงไม่ได้' % (col, row_cell0))
        pieces, p0 = [], 0
        for i, p in enumerate(parts):
            pieces.append(tc.group(0)[p0:p.start(2)])
            pieces.append(escape(value) if i == 0 else '')
            p0 = p.end(2)
        pieces.append(tc.group(0)[p0:])
        newblock = block[:tc.start()] + ''.join(pieces) + block[tc.end():]
        self.text = self.text[:a] + newblock + self.text[b:]
        self.log.append('ช่อง %d ของแถว %-22s %-10s -> %-10s (%s)'
                        % (col, row_cell0[:22], cells[col][:10], value[:10], caption[:26]))

    def renumber(self, caption, start=1):
        """เขียนเลขลำดับช่องแรกใหม่ให้ต่อเนื่อง ข้ามแถวหัวตารางและแถวที่ช่องแรกไม่ใช่ตัวเลข"""
        span = self._table_after(caption)
        rows = self._rows(span)
        n = start
        edits = []
        for a, b, cells in rows:
            if not cells or not cells[0].strip().isdigit():
                continue
            block = self.text[a:b]
            tc = re.search(r'<w:tc>.*?</w:tc>', block, re.S)
            parts = list(T_RE.finditer(tc.group(0)))
            if not parts:
                continue
            newtc = tc.group(0)
            # เขียนเลขลง <w:t> ตัวแรก ล้างตัวที่เหลือในช่องนั้น
            pieces, prev = [], 0
            for i, p in enumerate(parts):
                pieces.append(newtc[prev:p.start(2)])
                pieces.append(str(n) if i == 0 else '')
                prev = p.end(2)
            pieces.append(newtc[prev:])
            edits.append((a + tc.start(), a + tc.end(), ''.join(pieces)))
            n += 1
        for s, e, blk in reversed(edits):
            self.text = self.text[:s] + blk + self.text[e:]
        self.log.append('ไล่เลขลำดับใหม่ 1-%d  (%s)' % (n - 1, caption[:34]))

    def save(self):
        io.open(self.path, 'w', encoding='utf-8', newline='').write(self.text)
