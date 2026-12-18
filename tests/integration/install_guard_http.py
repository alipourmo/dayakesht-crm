#!/usr/bin/env python3
"""Check installer gating using a disposable filesystem, never a real database."""
import os
from pathlib import Path
import shutil
import socket
import subprocess
import tempfile
import time
import urllib.error
import urllib.request

if os.environ.get('GITHUB_ACTIONS') != 'true':
    raise SystemExit('Installer test is restricted to CI')
root = Path(__file__).resolve().parents[2]

def fetch(url, data=None):
    try:
        response = urllib.request.urlopen(urllib.request.Request(url, data=data), timeout=5)
    except urllib.error.HTTPError as error:
        response = error
    with response:
        return response.status, response.read()

def check(rootdir, enabled, expected, text):
    with socket.socket() as sock:
        sock.bind(('127.0.0.1', 0))
        port = sock.getsockname()[1]
    env = os.environ.copy()
    env.pop('DAYAKESHT_INSTALL_ENABLED', None)
    if enabled is not None:
        env['DAYAKESHT_INSTALL_ENABLED'] = enabled
    process = subprocess.Popen(['php', '-S', f'127.0.0.1:{port}', '-t', str(rootdir / 'public')], env=env, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
    try:
        for _ in range(100):
            if process.poll() is not None:
                raise RuntimeError('Installer test server exited')
            try:
                with socket.create_connection(('127.0.0.1', port), timeout=0.1):
                    break
            except OSError:
                time.sleep(0.05)
        else:
            raise RuntimeError('Installer test server did not start')
        status, body = fetch(f'http://127.0.0.1:{port}/install.php')
        assert status == expected and text.encode() in body
        if expected == 200:
            status, body = fetch(f'http://127.0.0.1:{port}/install.php', b'_token=invalid')
            assert status == 200 and 'توکن امنیتی نصب معتبر نیست'.encode() in body
            assert not (rootdir / '.env').exists()
    finally:
        process.terminate()
        process.wait(timeout=10)

with tempfile.TemporaryDirectory(prefix='installer-guard-') as tmp:
    temp = Path(tmp)
    (temp / 'public').mkdir()
    (temp / 'storage').mkdir()
    shutil.copyfile(root / 'public' / 'install.php', temp / 'public' / 'install.php')
    check(temp, None, 403, 'نصب غیرفعال است')
    check(temp, 'true', 403, 'نصب غیرفعال است')
    check(temp, '1', 200, 'نصب سامانه')
    (temp / 'storage' / '.installed').write_text('test', encoding='utf-8')
    check(temp, '1', 403, 'نصب قفل است')
    (temp / 'storage' / '.installed').unlink()
    (temp / '.env').write_text('test', encoding='utf-8')
    check(temp, '1', 403, 'نصب قفل است')
print('PASS: installer disabled by default, requires explicit opt-in, and existing locks prevail')
