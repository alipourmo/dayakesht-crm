<?php
declare(strict_types=1);

// Integration tests must never read the application's .env or target a remote DB.
if (PHP_SAPI !== 'cli') { exit(1); }
$host = getenv('TEST_DB_HOST') ?: '';
$name = getenv('TEST_DB_NAME') ?: '';
$user = getenv('TEST_DB_USER') ?: '';
$port = getenv('TEST_DB_PORT') ?: '3306';
if (getenv('ALLOW_DISPOSABLE_DB_TESTS') !== 'yes' ||
    $host !== '127.0.0.1' || !preg_match('/^dayakesht_test_[a-z0-9_]+$/D', $name) ||
    $user === '' || !ctype_digit($port) || (int) $port < 1 || (int) $port > 65535) {
    fwrite(STDERR, "Refusing: use an explicitly permitted disposable local test database.\n");
    exit(2);
}
if (!extension_loaded('pdo_mysql')) {
    fwrite(STDERR, "pdo_mysql is required.\n");
    exit(2);
}

$root = dirname(__DIR__, 2);
require $root . '/app/Core/helpers.php';
spl_autoload_register(function (string $class) use ($root): void {
    $prefix = 'Dayakesht\\';
    if (str_starts_with($class, $prefix)) {
        $file = $root . '/app/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
        if (is_file($file)) require $file;
    }
});
$_ENV['DB_HOST'] = $host;
$_ENV['DB_PORT'] = $port;
$_ENV['DB_DATABASE'] = $name;
$_ENV['DB_USERNAME'] = $user;
$_ENV['DB_PASSWORD'] = getenv('TEST_DB_PASSWORD') ?: '';
$_ENV['DB_CHARSET'] = 'utf8mb4';
\Dayakesht\Core\App::boot($root);
$db = \Dayakesht\Core\App::db();
// This marker is deliberately separate from the application schema and must be
// created explicitly by the operator in a disposable database, never production.
try {
    $marker = $db->value("SELECT marker FROM dayakesht_test_safety WHERE marker = ?", ['disposable-only']);
} catch (\Throwable $e) {
    fwrite(STDERR, "Refusing: isolated test database marker is absent.\n");
    exit(2);
}
if ($marker !== 'disposable-only') {
    fwrite(STDERR, "Refusing: isolated test database marker is invalid.\n");
    exit(2);
}

