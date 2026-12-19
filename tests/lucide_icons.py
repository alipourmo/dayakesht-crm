#!/usr/bin/env python3
"""Verify every legacy icon alias resolves to a local valid Lucide SVG."""
from pathlib import Path
from urllib.parse import unquote
import re
import xml.etree.ElementTree as ET

root = Path(__file__).resolve().parents[1]
css = (root / 'public/assets/css/lucide-icons.css').read_text(encoding='utf-8')
icons = dict(re.findall(r'\.bi-([a-z0-9-]+)\{--dk-icon:url\("data:image/svg\+xml,([^"\s]+)"\)\}', css))
used = set()
for path in (root / 'app').rglob('*.php'):
    used.update(re.findall(r'\bbi-([a-z0-9-]+)', path.read_text(encoding='utf-8')))
assert used, 'No icons found'
assert used <= icons.keys(), f'Missing Lucide aliases: {sorted(used - icons.keys())}'
assert len(icons) == len(re.findall(r'\.bi-[a-z0-9-]+\{--dk-icon:', css)), 'Duplicate or invalid icon rules'
for name, data in icons.items():
    svg = ET.fromstring(unquote(data))
    assert svg.tag == '{http://www.w3.org/2000/svg}svg' and svg.attrib.get('viewBox') == '0 0 24 24', name
    assert svg.attrib.get('class', '').startswith('lucide '), name
    assert len(svg) > 0, name
for path in ['app/Views/layouts/app.php', 'app/Views/auth/login.php']:
    html = (root / path).read_text(encoding='utf-8')
    assert 'css/lucide-icons.css' in html and 'bootstrap-icons@' not in html, path
assert '-webkit-mask:' in css and 'mask:' in css and 'ISC License' in css
print(f'PASS: {len(used)} local Lucide icon aliases cover all PHP views and controllers')
