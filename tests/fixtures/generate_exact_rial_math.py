#!/usr/bin/env python3
"""Rebuild or check synthetic arithmetic vectors using Python arbitrary integers only."""
import argparse
import hashlib
import json
from pathlib import Path


def number(label: str, bound: int) -> int:
    digest = hashlib.sha256(('dayakesht-test-vectors-v1:' + label).encode()).digest()
    return int.from_bytes(digest, 'big') % bound


def vectors() -> dict:
    quantities, ratios = [], []
    for i in range(120):
        quantity = number(f'quantity:{i}', 9_000_000)
        rials = number(f'price:{i}', 10**16)
        product = quantity * rials
        quantities.append({'quantity': f'{quantity // 10000}.{quantity % 10000:04}', 'rials': str(rials), 'floor': str(product // 10000), 'half_up': str((product + 5000) // 10000)})
    for i in range(120):
        rials = number(f'rials:{i}', 2**63)
        denominator = number(f'denominator:{i}', 2**63 - 1) + 1
        numerator = number(f'numerator:{i}', denominator + 1)
        product = rials * numerator
        ratios.append({'rials': str(rials), 'numerator': str(numerator), 'denominator': str(denominator), 'floor': str(product // denominator), 'half_up': str((2 * product + denominator) // (2 * denominator))})
    return {'quantities': quantities, 'ratios': ratios}


def main() -> None:
    parser = argparse.ArgumentParser()
    parser.add_argument('--write', action='store_true', help='Regenerate the checked-in synthetic fixtures')
    args = parser.parse_args()
    path = Path(__file__).with_name('exact_rial_math.json')
    content = json.dumps(vectors(), indent=2) + '\n'
    if args.write:
        path.write_text(content, encoding='utf-8')
        print('Wrote exact arithmetic fixtures')
    elif not path.is_file() or path.read_text(encoding='utf-8') != content:
        raise SystemExit('Independent arithmetic fixtures do not match their generator')
    else:
        print('PASS: independent arithmetic fixtures match Python integer reference')


if __name__ == '__main__':
    main()
