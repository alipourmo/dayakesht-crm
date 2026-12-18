<?php
declare(strict_types=1);
// CI-only bootstrap for an EMPTY, dedicated local database. No .env is read.
if (PHP_SAPI !== 'cli' || getenv('GITHUB_ACTIONS') !== 'true' || getenv('ALLOW_DISPOSABLE_DB_TESTS') !== 'yes' || getenv('TEST_DB_HOST') !== '127.0.0.1' || getenv('TEST_DB_NAME') !== 'dayakesht_test_upgrade' || getenv('DB_DATABASE') !== 'dayakesht_test_upgrade' || getenv('DB_HOST') !== '127.0.0.1' || getenv('TEST_DB_USER') === false || getenv('TEST_DB_USER') === '') exit(2);
$port = getenv('TEST_DB_PORT') ?: '';
if (!ctype_digit($port) || (int) $port < 1 || (int) $port > 65535 || getenv('DB_PORT') !== $port || getenv('DB_USERNAME') !== getenv('TEST_DB_USER')) exit(2);
$pdo = new PDO('mysql:host=127.0.0.1;port=' . (int) $port . ';dbname=dayakesht_test_upgrade;charset=utf8mb4', getenv('TEST_DB_USER'), getenv('TEST_DB_PASSWORD') ?: '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
if ($pdo->query('SHOW TABLES')->fetch() !== false) throw new RuntimeException('Refusing to bootstrap a nonempty test database');
$sql = file_get_contents(__DIR__ . '/../../database/migrations/001_initial.sql');
if ($sql === false) throw new RuntimeException('Initial migration missing');
// Match the application migration runner, then mark only the first migration.
foreach (preg_split('/;\s*(?:\r?\n|$)/', $sql) as $statement) {
    $statement = trim((string) preg_replace('/^--.*$/m', '', $statement));
    if ($statement !== '') $pdo->exec($statement);
}
$pdo->exec('CREATE TABLE migrations (migration VARCHAR(190) PRIMARY KEY, executed_at DATETIME NOT NULL) ENGINE=InnoDB');
$pdo->exec("INSERT INTO migrations VALUES ('001_initial.sql', NOW())");
$pdo->exec('CREATE TABLE dayakesht_test_safety (marker VARCHAR(32) PRIMARY KEY) ENGINE=InnoDB');
$pdo->exec("INSERT INTO dayakesht_test_safety VALUES ('disposable-only')");
echo "PASS: initialized isolated 001 schema\n";
