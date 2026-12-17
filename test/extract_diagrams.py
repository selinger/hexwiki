#!/usr/bin/env python3
# Extract all <hexboard> and <hex> tags from a directory of wiki page
# sources (one file per page), and write them as a JSON list to
# stdout. Each entry has the fields "page", "tag" ("hexboard" or
# "hex"), "args" (the tag's attributes), and "input" (the text between
# the opening and closing tags, if any).
#
# Usage: extract_diagrams.py DIR > diagrams.json

import glob
import html
import json
import os
import re
import sys

TAG_RE = re.compile(r'<(hexboard|hex)\b((?:[^>"\']|"[^"]*"|\'[^\']*\')*?)(/?)>', re.S)
ATTR_RE = re.compile(r'(\w+)\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s"\'>]+))')


def page_name(path):
    name = os.path.basename(path)
    name = re.sub(r'^hexwiki-out-', '', name)
    name = re.sub(r'\.txt$', '', name)
    return name


def extract(text, page):
    out = []
    for m in TAG_RE.finditer(text):
        tag, attrs, selfclosing = m.group(1), m.group(2), m.group(3)
        args = {}
        for a in ATTR_RE.finditer(attrs):
            val = next(v for v in a.group(2, 3, 4) if v is not None)
            args[a.group(1).lower()] = html.unescape(val)
        inp = ''
        if not selfclosing:
            end = text.find('</%s>' % tag, m.end())
            if end >= 0:
                inp = text[m.end():end]
        out.append({'page': page, 'tag': tag, 'args': args, 'input': inp})
    return out


def main():
    diagrams = []
    for path in sorted(glob.glob(os.path.join(sys.argv[1], '*'))):
        with open(path, encoding='utf-8', errors='replace') as f:
            diagrams.extend(extract(f.read(), page_name(path)))
    json.dump(diagrams, sys.stdout, ensure_ascii=False, indent=0)


if __name__ == '__main__':
    main()
