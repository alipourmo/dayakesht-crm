<?php
declare(strict_types=1);
// Pure diagnostics: no DB connection and no real data. Fails when precision differs.
$root = dirname(__DIR__, 2);
require $root . '/app/Core/helpers.php';
spl_autoload_register(function (string $class) use ($root): void {
    $prefix = 'Dayakesht\\';
    if (str_starts_with($class, $prefix)) {
        $file = $root . '/app/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
        if (is_file($file)) require $file;
    }
});
if (PHP_INT_SIZE !== 8) {
    fwrite(STDERR, "Precision gate requires 64-bit PHP integers.\n");
    exit(2);
}
$expected = 1111488388035039; // 9,007,199,254,740,993 × 0.1234, rounded half up.
$invoice = (new \Dayakesht\Services\InvoiceService())->calculate([
    ['quantity' => '0.1234', 'unit_price' => 9007199254740993, 'cost_price' => 0, 'discount' => 0],
]);
$checks = [
    ['invoice_quantity_times_rial', $expected, $invoice['grand']],
    ['toman_decimal_to_rial', 9007199254740993, to_rial('900719925474099.3')],
];
$failed = false;
foreach ($checks as [$name, $wanted, $actual]) {
    if ($wanted !== $actual) {
        $failed = true;
        echo "FAIL $name expected=$wanted actual=$actual\n";
        if (getenv('GITHUB_ACTIONS') === 'true') echo "::warning::Precision mismatch $name expected=$wanted actual=$actual\n";
    } else {
        echo "PASS $name actual=$actual\n";
    }
}
if ($failed) {
    fwrite(STDERR, "Financial precision gate failed; do not deploy for operational financial use.\n");
    exit(1);
}
echo "Precision examples passed; this does not prove complete financial correctness.\n";
