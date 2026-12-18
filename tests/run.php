<?php
declare(strict_types=1);
$basePath = dirname(__DIR__);
require $basePath . '/app/Core/helpers.php';
spl_autoload_register(function (string $class) use ($basePath): void {
    $prefix = 'Dayakesht\\';
    if (str_starts_with($class, $prefix)) {
        $file = $basePath . '/app/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
        if (is_file($file)) require $file;
    }
});

use Dayakesht\Core\Jalali;
use Dayakesht\Services\InvoiceService;

$tests = 0;
$failures = [];
function test(string $name, callable $callback): void {
    global $tests, $failures;
    $tests++;
    try { $callback(); echo "PASS: $name\n"; }
    catch (Throwable $e) { $failures[] = [$name, $e->getMessage()]; echo "FAIL: $name — {$e->getMessage()}\n"; }
}
function assertSameValue(mixed $expected, mixed $actual, string $message = ''): void {
    if ($expected !== $actual) {
        throw new RuntimeException($message . ' expected=' . var_export($expected, true) . ' actual=' . var_export($actual, true));
    }
}
function assertTrueValue(bool $value, string $message = ''): void {
    if (!$value) throw new RuntimeException($message);
}

test('Gregorian to Jalali known dates', function () {
    assertSameValue([1403, 1, 1], Jalali::toJalali(2024, 3, 20));
    assertSameValue([1404, 1, 1], Jalali::toJalali(2025, 3, 21));
    assertSameValue([1399, 12, 30], Jalali::toJalali(2021, 3, 20));
    assertSameValue([1405, 9, 12], Jalali::toJalali(2026, 12, 3));
});

test('Jalali to Gregorian and leap years', function () {
    assertSameValue([2024, 3, 20], Jalali::toGregorian(1403, 1, 1));
    assertSameValue([2021, 3, 20], Jalali::toGregorian(1399, 12, 30));
    assertTrueValue(Jalali::isLeap(1399));
    assertTrueValue(Jalali::isLeap(1403));
    assertTrueValue(!Jalali::isLeap(1402));
    assertTrueValue(!Jalali::isLeap(1404));
});

test('Invalid Jalali dates rejected', function () {
    assertSameValue(null, Jalali::parse('1403/13/01'));
    assertSameValue(null, Jalali::parse('1402/12/30'));
    assertSameValue(null, Jalali::parse('not-a-date'));
    assertSameValue('2024-03-20 00:00:00', Jalali::parse('۱۴۰۳/۰۱/۰۱'));
});

test('Jalali round-trip for 2020-2030', function () {
    $date = new DateTimeImmutable('2020-01-01');
    $end = new DateTimeImmutable('2030-12-31');
    while ($date <= $end) {
        $gy = (int) $date->format('Y'); $gm = (int) $date->format('n'); $gd = (int) $date->format('j');
        [$jy, $jm, $jd] = Jalali::toJalali($gy, $gm, $gd);
        assertSameValue([$gy, $gm, $gd], Jalali::toGregorian($jy, $jm, $jd), $date->format('Y-m-d'));
        $date = $date->modify('+1 day');
    }
});

test('Money conversion uses Rial storage', function () {
    assertSameValue(12340, to_rial('۱٬۲۳۴'));
    assertSameValue(9007199254740993, to_rial('۹۰۰٬۷۱۹٬۹۲۵٬۴۷۴٬۰۹۹.۳'));
    assertSameValue(1, to_rial('0.05')); assertSameValue(-1, to_rial('-0.05'));
    assertSameValue(1000, to_rial('1e2')); assertSameValue(0, to_rial('1e-100000'));
    assertSameValue(PHP_INT_MAX, to_rial('922337203685477580.7'));
    assertSameValue(PHP_INT_MIN, to_rial('-922337203685477580.8'));
    $thrown = false; try { to_rial('922337203685477580.8'); } catch (OverflowException) { $thrown = true; }
    assertTrueValue($thrown, 'out-of-range toman input accepted');
    assertSameValue(0, to_rial('not-a-number'));
    assertSameValue(0, to_rial(''));
    assertSameValue('1،234.5 تومان', money(12345));
    assertSameValue('1234.5', money_input(12345));
    assertSameValue('-0.3 تومان', money(-3));
    assertSameValue('900،719،925،474،099.3 تومان', money(9007199254740993));
    assertSameValue('922337203685477580.7', money_input(PHP_INT_MAX));
    assertSameValue('-922337203685477580.8', money_input(PHP_INT_MIN));
    assertSameValue(12345, to_rial(money_input(12345)));
    assertSameValue(PHP_INT_MIN, to_rial(money_input(PHP_INT_MIN)));
});

test('Invoice totals and historical cost snapshots', function () {
    $service = new InvoiceService();
    $result = $service->calculate([
        ['quantity' => 2, 'unit_price' => 100000, 'discount' => 5000, 'cost_price' => 60000],
        ['quantity' => 1.5, 'unit_price' => 200000, 'discount' => 0, 'cost_price' => 100000],
    ], 10000, 20000, 0);
    assertSameValue(195000, $result['items'][0]['line_total']);
    assertSameValue(300000, $result['items'][1]['line_total']);
    assertSameValue(495000, $result['subtotal']);
    assertSameValue(270000, $result['costTotal']);
    assertSameValue(505000, $result['grand']);
});

test('Invoice line calculations use exact decimal quantities and reject overflow', function () {
    $service = new InvoiceService();
    $calc = $service->calculate([['quantity' => '۰.۱۲۳۴', 'unit_price' => 9007199254740993, 'cost_price' => 10000]]);
    assertSameValue(1111488388035039, $calc['grand']);
    assertSameValue(1234, $calc['costTotal']);
    $tie = $service->calculate([['quantity' => '0.0001', 'unit_price' => 5000, 'cost_price' => 5000]]);
    assertSameValue(1, $tie['grand']); assertSameValue(1, $tie['costTotal']);
    foreach (['1.00001', '1e2', '0.0000', '-1'] as $invalid) {
        $thrown = false; try { $service->calculate([['quantity' => $invalid, 'unit_price' => 100]]); } catch (InvalidArgumentException) { $thrown = true; }
        assertTrueValue($thrown, 'invalid invoice quantity accepted');
    }
    foreach ([
        fn() => $service->calculate([['quantity' => '2', 'unit_price' => PHP_INT_MAX]]),
        fn() => $service->calculate([['quantity' => '1', 'unit_price' => PHP_INT_MAX], ['quantity' => '1', 'unit_price' => 1]]),
        fn() => $service->calculate([['quantity' => '1', 'unit_price' => PHP_INT_MAX]], 0, 1),
    ] as $overflow) {
        $thrown = false; try { $overflow(); } catch (OverflowException) { $thrown = true; }
        assertTrueValue($thrown, 'invoice overflow accepted');
    }
});

test('Invoice rejects invalid discount and zero total', function () {
    $service = new InvoiceService();
    $thrown = false;
    try { $service->calculate([['quantity' => 1, 'unit_price' => 1000, 'discount' => 2000]], 0, 0, 0); }
    catch (InvalidArgumentException) { $thrown = true; }
    assertTrueValue($thrown, 'discount greater than row amount must fail');
    $thrown = false;
    try { $service->calculate([['quantity' => 1, 'unit_price' => 0, 'discount' => 0]], 0, 0, 0); }
    catch (InvalidArgumentException) { $thrown = true; }
    assertTrueValue($thrown, 'zero invoice must fail');
});

test('Attachment access requires a known entity and matching permission', function () {
    $allowFarm = fn(string $permission): bool => $permission === 'farms.view';
    assertTrueValue(\Dayakesht\Services\AttachmentAccessPolicy::allows('farm', $allowFarm));
    assertTrueValue(\Dayakesht\Services\AttachmentAccessPolicy::allows('farm_activity', $allowFarm));
    assertTrueValue(!\Dayakesht\Services\AttachmentAccessPolicy::allows('expense', $allowFarm));
    assertTrueValue(\Dayakesht\Services\AttachmentAccessPolicy::allows('consultation', fn($p) => $p === 'consultations.view'));
    assertTrueValue(!\Dayakesht\Services\AttachmentAccessPolicy::allows('consultation', fn($p) => $p === 'consultations.upload'));
    $resultPermissions = ['consultations.view', 'samples.view', 'lab_requests.view', 'lab_results.view'];
    assertTrueValue(\Dayakesht\Services\AttachmentAccessPolicy::allows('laboratory_result', fn($p) => in_array($p, $resultPermissions, true)));
    foreach ($resultPermissions as $missing) assertTrueValue(!\Dayakesht\Services\AttachmentAccessPolicy::allows('laboratory_result', fn($p) => $p !== $missing && in_array($p, $resultPermissions, true)));
    assertTrueValue(!\Dayakesht\Services\AttachmentAccessPolicy::allows('unknown', fn() => true));
    assertTrueValue(!\Dayakesht\Services\AttachmentAccessPolicy::allows('', fn() => true));
});

test('Exact rial arithmetic matches known financial precision examples', function () {
    assertSameValue(8, PHP_INT_SIZE);
    assertSameValue(1111488388035039, \Dayakesht\Services\ExactRialMath::quantityTimesRials('0.1234', 9007199254740993, 'half_up'));
    assertSameValue(9007199254740993, \Dayakesht\Services\ExactRialMath::tomanToRials('900719925474099.3'));
    assertSameValue(1, \Dayakesht\Services\ExactRialMath::quantityTimesRials('0.5', 1, 'half_up'));
    assertSameValue(0, \Dayakesht\Services\ExactRialMath::quantityTimesRials('0.5', 1, 'floor'));
    assertSameValue(PHP_INT_MAX, \Dayakesht\Services\ExactRialMath::tomanToRials('922337203685477580.7'));
    assertSameValue(PHP_INT_MAX, \Dayakesht\Services\ExactRialMath::proportion(PHP_INT_MAX, PHP_INT_MAX, PHP_INT_MAX, 'floor'));
});

test('Exact rial arithmetic agrees with independently generated integer reference vectors', function () {
    $vectors = json_decode(file_get_contents(__DIR__ . '/fixtures/exact_rial_math.json'), true, 512, JSON_THROW_ON_ERROR);
    foreach ($vectors['quantities'] as $v) {
        foreach (['floor', 'half_up'] as $mode) assertSameValue((int) $v[$mode], \Dayakesht\Services\ExactRialMath::quantityTimesRials($v['quantity'], (int) $v['rials'], $mode), 'quantity=' . $v['quantity'] . ' mode=' . $mode);
    }
    foreach ($vectors['ratios'] as $v) {
        foreach (['floor', 'half_up'] as $mode) assertSameValue((int) $v[$mode], \Dayakesht\Services\ExactRialMath::proportion((int) $v['rials'], (int) $v['numerator'], (int) $v['denominator'], $mode), 'ratio mode=' . $mode);
    }
    foreach ($vectors['conversions'] as $v) {
        assertSameValue((int) $v['rials'], \Dayakesht\Services\ExactRialMath::tomanToRialsRounded($v['toman']), 'toman=' . $v['toman']);
    }
    foreach ($vectors['sums'] as $v) {
        $items = array_map(fn($item) => ['quantity' => $item['quantity'], 'rials' => (int) $item['rials']], $v['items']);
        foreach (['floor', 'half_up'] as $mode) assertSameValue((int) $v[$mode], \Dayakesht\Services\ExactRialMath::sumQuantityProducts($items, $mode), 'sum mode=' . $mode);
    }
    foreach ($vectors['percentages'] as $v) {
        assertSameValue((int) $v['half_up'], \Dayakesht\Services\ExactRialMath::percentOfRials((int) $v['rials'], $v['rate']), 'percent rate=' . $v['rate']);
    }
    foreach ($vectors['commissions'] as $v) {
        foreach ([false => 'fixed_result', true => 'hybrid_result'] as $hybrid => $result) {
            assertSameValue((int) $v[$result], \Dayakesht\Services\ExactRialMath::commissionFixedOrHybrid((int) $v['basis'], $v['rate'], $v['quantities'], (int) $v['fixed'], (bool) $hybrid), $result);
        }
    }
});

test('Fixed and hybrid commissions round the combined amount once', function () {
    $calc = fn($basis, $rate, $quantities, $fixed, $hybrid) => \Dayakesht\Services\ExactRialMath::commissionFixedOrHybrid($basis, $rate, $quantities, $fixed, $hybrid);
    assertSameValue(1, $calc(1, '50', ['0.5'], 1, true));
    assertSameValue(1, $calc(0, '0', ['0.5', '0.5'], 1, false));
    assertSameValue('200000000000000.0000', \Dayakesht\Services\ExactRialMath::sumQuantities(['99999999999999.9999', '99999999999999.9999', '0.0002']));
    $thrown = false; try { $calc(PHP_INT_MAX, '100', ['0.5'], 1, true); } catch (OverflowException) { $thrown = true; }
    assertTrueValue($thrown, 'hybrid overflow accepted');
    $thrown = false; try { $calc(1, '1', ['1'], -1, false); } catch (InvalidArgumentException) { $thrown = true; }
    assertTrueValue($thrown, 'negative fixed commission accepted');
});

test('Commission percentages preserve decimal rates and reject invalid values', function () {
    $percent = fn($amount, $rate) => \Dayakesht\Services\ExactRialMath::percentOfRials($amount, $rate);
    assertSameValue('0.0001', \Dayakesht\Services\ExactRialMath::commissionRate('0.0001'));
    assertSameValue(1, $percent(50, '1'));
    assertSameValue(9007199254740993, $percent(9007199254740993, '100.0000'));
    foreach (['-1', '100000', '1.00001', '1e2', ''] as $rate) {
        $thrown = false; try { \Dayakesht\Services\ExactRialMath::commissionRate($rate); } catch (InvalidArgumentException) { $thrown = true; }
        assertTrueValue($thrown, 'invalid commission rate accepted');
    }
    $thrown = false; try { $percent(PHP_INT_MAX, '100.0001'); } catch (OverflowException) { $thrown = true; }
    assertTrueValue($thrown, 'percentage overflow accepted');
});

test('Exact quantity product sums round once and reject overflow', function () {
    $sum = fn($items) => \Dayakesht\Services\ExactRialMath::sumQuantityProducts($items, 'half_up');
    assertSameValue(1, $sum([['quantity' => '0.5', 'rials' => 1], ['quantity' => '0.5', 'rials' => 1]]));
    assertSameValue(1111488388035039, $sum([['quantity' => '0.1234', 'rials' => 9007199254740993]]));
    assertSameValue(PHP_INT_MAX, $sum([['quantity' => '1', 'rials' => PHP_INT_MAX]]));
    $thrown = false; try { $sum([['quantity' => '1', 'rials' => PHP_INT_MAX], ['quantity' => '0.5', 'rials' => 1]]); } catch (OverflowException) { $thrown = true; }
    assertTrueValue($thrown, 'sum overflow accepted');
    $thrown = false; try { $sum([['quantity' => '0.00001', 'rials' => 1]]); } catch (InvalidArgumentException) { $thrown = true; }
    assertTrueValue($thrown, 'invalid sum quantity accepted');
});

test('Exact signed toman conversion handles rounding, exponent and BIGINT boundaries', function () {
    $convert = fn(string $s): int => \Dayakesht\Services\ExactRialMath::tomanToRialsRounded($s);
    assertSameValue(9007199254740993, $convert('900719925474099.3'));
    assertSameValue(1, $convert('0.05')); assertSameValue(-1, $convert('-0.05'));
    assertSameValue(1000, $convert('1e2')); assertSameValue(0, $convert('1e-100000'));
    assertSameValue(PHP_INT_MAX, $convert('922337203685477580.7'));
    assertSameValue(PHP_INT_MIN, $convert('-922337203685477580.8'));
    foreach (['1e100000', '922337203685477580.75', '-922337203685477580.9'] as $value) {
        $thrown = false; try { $convert($value); } catch (OverflowException) { $thrown = true; }
        assertTrueValue($thrown, 'conversion overflow accepted');
    }
    foreach (['', '1e', '--1', 'NaN', str_repeat('9', 257)] as $value) {
        $thrown = false; try { $convert($value); } catch (InvalidArgumentException) { $thrown = true; }
        assertTrueValue($thrown, 'invalid conversion accepted');
    }
});

test('Exact rial arithmetic rejects invalid scales, negative inputs and overflow', function () {
    foreach ([fn() => \Dayakesht\Services\ExactRialMath::quantityTimesRials('1.00001', 1, 'half_up'), fn() => \Dayakesht\Services\ExactRialMath::quantityTimesRials('1e3', 1, 'floor'), fn() => \Dayakesht\Services\ExactRialMath::quantityTimesRials('1', -1, 'floor'), fn() => \Dayakesht\Services\ExactRialMath::quantityTimesRials('1', 1, 'unknown'), fn() => \Dayakesht\Services\ExactRialMath::proportion(1, 1, 0, 'floor'), fn() => \Dayakesht\Services\ExactRialMath::tomanToRials('1.01')] as $invalid) {
        $thrown = false; try { $invalid(); } catch (InvalidArgumentException) { $thrown = true; }
        assertTrueValue($thrown, 'invalid input accepted');
    }
    foreach ([fn() => \Dayakesht\Services\ExactRialMath::tomanToRials('922337203685477580.8'), fn() => \Dayakesht\Services\ExactRialMath::addRials(PHP_INT_MAX, 1), fn() => \Dayakesht\Services\ExactRialMath::quantityTimesRials('2', PHP_INT_MAX, 'floor')] as $overflow) {
        $thrown = false; try { $overflow(); } catch (OverflowException) { $thrown = true; }
        assertTrueValue($thrown, 'overflow was not rejected');
    }
});

test('Backup writer detects failed writes and flushes', function () {
    $stream = fopen('php://temp', 'w+b');
    $writer = new \Dayakesht\Services\BackupStreamWriter($stream);
    $writer->write('backup'); $writer->write(' data'); $writer->flush(); rewind($stream);
    assertSameValue('backup data', stream_get_contents($stream)); fclose($stream);
    $readOnly = fopen(__FILE__, 'rb');
    $thrown = false; try { (new \Dayakesht\Services\BackupStreamWriter($readOnly))->write('cannot write'); } catch (RuntimeException) { $thrown = true; }
    fclose($readOnly); assertTrueValue($thrown, 'read-only stream accepted a write');
    if (is_writable('/dev/full')) {
        $full = fopen('/dev/full', 'wb'); $thrown = false;
        try { $writer = new \Dayakesht\Services\BackupStreamWriter($full); $writer->write(str_repeat('x', 16384)); $writer->flush(); } catch (RuntimeException) { $thrown = true; }
        @fclose($full); assertTrueValue($thrown, 'full-device write did not fail');
    }
});

echo "\n{$tests} tests, " . count($failures) . " failure(s).\n";
exit($failures ? 1 : 0);
