#!/usr/bin/env python3
"""Exercise an isolated manual private-file archive/restore of a known CI upload."""
import base64
import hashlib
import json
import os
from pathlib import Path
import shutil
import subprocess
import tarfile
import tempfile

root = Path(__file__).resolve().parents[2]
os.chdir(root)
if os.environ.get('GITHUB_ACTIONS') != 'true':
    raise SystemExit('Refusing: private-file restore test is limited to disposable CI')
# Guarded PHP fixture confirms loopback test DB, marker, and known CI record.
fixture = json.loads(subprocess.check_output(['php', 'tests/integration/private_file_fixture.php']))
relative = Path(fixture['stored_name'])
base = (root / 'storage/private-uploads').resolve(strict=True)
source = (base / relative).resolve(strict=True)
if not source.is_file() or not source.is_relative_to(base):
    raise RuntimeError('Private source outside expected storage')
expected = base64.b64decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jRZkAAAAASUVORK5CYII=')
if source.read_bytes() != expected:
    raise RuntimeError('Fixture content does not match the synthetic CI upload')
with tempfile.TemporaryDirectory(prefix='dayakesht-private-restore-') as tmp:
    directory = Path(tmp)
    archive = directory / 'private-files.tar.gz'
    with tarfile.open(archive, 'w:gz') as bundle:
        bundle.add(source, arcname=relative.as_posix(), recursive=False)
    archive.chmod(0o600)
    target = directory / 'isolated-restore' / relative
    target.parent.mkdir(mode=0o700, parents=True)
    with tarfile.open(archive, 'r:gz') as bundle:
        members = bundle.getmembers()
        if len(members) != 1 or members[0].name != relative.as_posix() or not members[0].isfile():
            raise RuntimeError('Unexpected archive member')
        stream = bundle.extractfile(members[0])
        if stream is None:
            raise RuntimeError('Cannot read archive member')
        with stream, target.open('xb') as output:
            shutil.copyfileobj(stream, output)
    if hashlib.sha256(target.read_bytes()).digest() != hashlib.sha256(expected).digest():
        raise RuntimeError('Restored private file differs from synthetic original')
print('PASS: CI upload record and private file archived and restored to isolated directory with matching SHA-256')
