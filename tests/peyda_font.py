#!/usr/bin/env python3
"""Verify the PHP interface uses the bundled TrueType Peyda fonts."""
from pathlib import Path
import re

root = Path(__file__).resolve().parents[1]
css = (root / 'public/assets/css/app.css').read_text(encoding='utf-8')
for weight, name in [(400, 'REGULAR'), (700, 'BOLD'), (900, 'BLACK')]:
    path = root / f'public/assets/fonts/PEYDAFANUM-{name}.ttf'
    data = path.read_bytes()
    assert data[:4] == b'\x00\x01\x00\x00', f'{name} is not TrueType'
    assert data == (root / f'v2/public/assets/fonts/PEYDAFANUM-{name}.ttf').read_bytes(), f'{name} differs from bundled font'
    assert re.search(rf"@font-face\{{[^}}]*PEYDAFANUM-{name}\.ttf[^}}]*format\('truetype'\)[^}}]*font-weight:{weight}[;}}]", css), name
assert '*{font-family:Peydafanum,Tahoma,Arial,sans-serif}' in css
for name in ['app/Views/layouts/app.php', 'app/Views/auth/login.php']:
    text = (root / name).read_text(encoding='utf-8')
    assert 'fonts.googleapis.com' not in text and "asset('css/app.css')" in text and '?v=2' in text, name
invoice = (root / 'app/Views/invoices/print.php').read_text(encoding='utf-8')
assert '<?php if (empty($pdfMode)): ?>\n@font-face' in invoice
assert "asset('fonts/PEYDAFANUM-REGULAR.ttf')" in invoice
print('PASS: bundled Peyda TrueType fonts used in PHP interface and browser print')
