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
    conversions = []
    for i in range(120):
        mantissa = number(f'mantissa:{i}', 9 * 10**12)
        places = number(f'places:{i}', 7)
        exponent = number(f'exponent:{i}', 11) - 5
        negative = bool(number(f'sign:{i}', 2))
        whole, fraction = divmod(mantissa, 10**places)
        decimal = str(whole) + (f'.{fraction:0{places}d}' if places else '')
        value = ('-' if negative else '') + decimal + f'e{exponent:+d}'
        shift = 1 + exponent - places
        if shift >= 0:
            result = mantissa * 10**shift
        else:
            denominator = 10**(-shift)
            result = (mantissa * 2 + denominator) // (2 * denominator)
        conversions.append({'toman': value, 'rials': str(-result if negative else result)})
    sums = []
    for i in range(120):
        items, total = [], 0
        for j in range(1 + number(f'count:{i}', 5)):
            quantity = number(f'sum-quantity:{i}:{j}', 100_000)
            price = number(f'sum-price:{i}:{j}', 10**16)
            total += quantity * price
            items.append({'quantity': f'{quantity // 10000}.{quantity % 10000:04}', 'rials': str(price)})
        sums.append({'items': items, 'floor': str(total // 10000), 'half_up': str((total + 5000) // 10000)})
    percentages = []
    for i in range(120):
        rials = number(f'percent-basis:{i}', 10**15)
        rate = number(f'percent-rate:{i}', 999_999_999)
        product = rials * rate
        percentages.append({'rials': str(rials), 'rate': f'{rate // 10000}.{rate % 10000:04}', 'half_up': str((product + 500000) // 1000000)})
    commissions = []
    for i in range(120):
        basis = number(f'commission-basis:{i}', 10**15)
        rate = number(f'commission-rate:{i}', 1000000)
        fixed = number(f'commission-fixed:{i}', 10**13)
        units = [number(f'commission-quantity:{i}:{j}', 10**6) for j in range(1 + number(f'commission-count:{i}', 5))]
        fixed_numerator = sum(units) * fixed * 100
        commissions.append({'basis': str(basis), 'rate': f'{rate // 10000}.{rate % 10000:04}', 'fixed': str(fixed), 'quantities': [f'{q // 10000}.{q % 10000:04}' for q in units], 'fixed_result': str((fixed_numerator + 500000) // 1000000), 'hybrid_result': str((fixed_numerator + basis * rate + 500000) // 1000000)})
    return {'quantities': quantities, 'ratios': ratios, 'conversions': conversions, 'sums': sums, 'percentages': percentages, 'commissions': commissions}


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
