#!/usr/bin/env python3
"""Keep the plugin's translation files up to date.

Reads every translatable string from the plugin (PHP, JS and the plugin header) and:
  - writes SEOFa/languages/seofa.pot (the template),
  - adds new strings to each SEOFa/languages/seofa-<locale>.po and drops strings that are gone,
  - builds seofa-<locale>.mo for PHP and one seofa-<locale>-<md5>.json per JS file,
    named the way WordPress looks for script translations.

The .po files are the ones people edit. Run after changing strings:
    python3 bin/i18n.py
In CI, fail when a string has no translation or a built file is out of date:
    python3 bin/i18n.py --check
Only the Python standard library is used.
"""
import hashlib
import json
import os
import re
import struct
import sys

ROOT = os.path.join(os.path.dirname(os.path.abspath(__file__)), '..', 'SEOFa')
LANG = os.path.join(ROOT, 'languages')
DOMAIN = 'seofa'
HEADER_FIELDS = ('Description', 'Author')

PHP_CALL = re.compile(r"\b(?:__|_e|esc_html__|esc_html_e|esc_attr__|esc_attr_e)\(\s*'((?:[^'\\]|\\.)*)'\s*,\s*'seofa'\s*\)")
JS_CALL = re.compile(r"\b__\(\s*'((?:[^'\\]|\\.)*)'\s*,\s*'seofa'\s*\)")


def unescape(s):
    return re.sub(r"\\(.)", r'\1', s)


def plugin_files(ext):
    for base, _, files in os.walk(ROOT):
        for f in sorted(files):
            if f.endswith(ext):
                yield os.path.join(base, f)


def rel(path):
    return os.path.relpath(path, ROOT).replace(os.sep, '/')


def extract():
    """Return ({msgid: [references]}, {js relative path: [msgids]})."""
    refs, js = {}, {}
    main = open(os.path.join(ROOT, 'seofa.php'), encoding='utf-8').read()
    for field in HEADER_FIELDS:
        m = re.search(r'^\s*\*\s*' + field + r':\s*(.+?)\s*$', main, re.M)
        if m:
            refs.setdefault(m.group(1), []).append('seofa.php')
    for path in plugin_files('.php'):
        src = open(path, encoding='utf-8').read()
        for m in PHP_CALL.finditer(src):
            line = src.count('\n', 0, m.start()) + 1
            refs.setdefault(unescape(m.group(1)), []).append('%s:%d' % (rel(path), line))
    for path in plugin_files('.js'):
        src = open(path, encoding='utf-8').read()
        ids = []
        for m in JS_CALL.finditer(src):
            line = src.count('\n', 0, m.start()) + 1
            msgid = unescape(m.group(1))
            refs.setdefault(msgid, []).append('%s:%d' % (rel(path), line))
            if msgid not in ids:
                ids.append(msgid)
        if ids:
            js[rel(path)] = ids
    return refs, js


def q(s):
    return '"' + s.replace('\\', '\\\\').replace('"', '\\"').replace('\n', '\\n') + '"'


def entry(msgid, msgstr, refs=None):
    out = ''
    if refs:
        out += '#: ' + ' '.join(refs) + '\n'
    if '%' in msgid:
        out += '#, php-format\n'
    return out + 'msgid %s\nmsgstr %s\n' % (q(msgid), q(msgstr))


def read_po(path):
    """Return (header text, {msgid: msgstr})."""
    header, msgs, cur, key = '', {}, {}, None
    for line in open(path, encoding='utf-8').read().split('\n') + ['']:
        s = line.strip()
        if not s:
            if 'msgid' in cur:
                if cur['msgid'] == '':
                    header = cur.get('msgstr', '')
                else:
                    msgs[cur['msgid']] = cur.get('msgstr', '')
            cur, key = {}, None
            continue
        if s.startswith('#'):
            continue
        m = re.match(r'^(msgid|msgstr)\s+(".*")$', s)
        if m:
            key = m.group(1)
            cur[key] = json.loads(m.group(2))
        elif s.startswith('"') and key:
            cur[key] += json.loads(s)
    return header, msgs


def po_text(header, msgs, refs):
    out = 'msgid ""\nmsgstr ""\n' + ''.join(q(line + '\n') + '\n' for line in header.rstrip('\n').split('\n')) + '\n'
    return out + '\n'.join(entry(k, msgs.get(k, ''), refs[k]) for k in refs)


def mo_bytes(msgs):
    pairs = sorted((k.encode('utf-8'), v.encode('utf-8')) for k, v in msgs.items() if v)
    n = len(pairs)
    ids = b''.join(k + b'\x00' for k, _ in pairs)
    strs = b''.join(v + b'\x00' for _, v in pairs)
    o_tab, t_tab = 28, 28 + n * 8
    data = t_tab + n * 8
    otable, ttable, off, off2 = [], [], 0, 0
    for k, v in pairs:
        otable += [len(k), data + off]
        off += len(k) + 1
        ttable += [len(v), data + len(ids) + off2]
        off2 += len(v) + 1
    out = struct.pack('<7I', 0x950412de, 0, n, o_tab, t_tab, 0, 0)
    return out + struct.pack('<%dI' % (2 * n), *otable) + struct.pack('<%dI' % (2 * n), *ttable) + ids + strs


def json_text(locale, msgs, ids):
    data = {'': {'domain': 'messages', 'lang': locale, 'plural-forms': 'nplurals=1; plural=0;'}}
    for k in ids:
        if msgs.get(k):
            data[k] = [msgs[k]]
    return json.dumps({'domain': 'messages', 'locale_data': {'messages': data}}, ensure_ascii=False, indent='\t', sort_keys=True) + '\n'


def main(check):
    refs, js = extract()
    wanted = {}
    pot_header = 'Project-Id-Version: SEOfa\nMIME-Version: 1.0\nContent-Type: text/plain; charset=UTF-8\nContent-Transfer-Encoding: 8bit\nX-Domain: seofa'
    wanted[os.path.join(LANG, 'seofa.pot')] = po_text(pot_header, {}, refs).encode('utf-8')
    problems = []
    for f in sorted(os.listdir(LANG)):
        m = re.match(r'^seofa-([a-z]{2,3}(?:_[A-Z]{2})?)\.po$', f)
        if not m:
            continue
        locale = m.group(1)
        header, msgs = read_po(os.path.join(LANG, f))
        missing = [k for k in refs if not msgs.get(k)]
        problems += ['%s: no translation for %r' % (f, k) for k in missing]
        wanted[os.path.join(LANG, f)] = po_text(header, msgs, refs).encode('utf-8')
        wanted[os.path.join(LANG, 'seofa-%s.mo' % locale)] = mo_bytes({k: msgs.get(k, '') for k in refs})
        for path, ids in js.items():
            name = 'seofa-%s-%s.json' % (locale, hashlib.md5(path.encode('utf-8')).hexdigest())
            wanted[os.path.join(LANG, name)] = json_text(locale, msgs, ids).encode('utf-8')
    stale = [os.path.join(LANG, f) for f in os.listdir(LANG) if f.endswith(('.mo', '.json')) and os.path.join(LANG, f) not in wanted]
    for path, data in wanted.items():
        old = open(path, 'rb').read() if os.path.exists(path) else None
        if old != data:
            if check:
                problems.append('out of date: ' + rel(path))
            else:
                open(path, 'wb').write(data)
    for path in stale:
        if check:
            problems.append('not built from a .po: ' + rel(path))
        else:
            os.remove(path)
    if problems:
        print('\n'.join(problems))
        if check:
            print('Run: python3 bin/i18n.py')
        return 1 if check else 0
    print('%d strings, %d script files: translations up to date' % (len(refs), len(js)))
    return 0


if __name__ == '__main__':
    sys.exit(main('--check' in sys.argv))
