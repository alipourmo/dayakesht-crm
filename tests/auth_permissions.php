<?php
declare(strict_types=1);

// Isolated unit test: substitute App's database dependency without touching a database.
namespace Dayakesht\Core {
    final class TestDatabase
    {
        public array $permissions = [];
        public int $queries = 0;
        public function one(string $sql, array $params): ?array
        {
            return ['id' => 42, 'name' => 'Test', 'username' => 'test', 'email' => null, 'is_active' => 1];
        }
        public function select(string $sql, array $params): array
        {
            if (!str_contains($sql, 'role_permissions') || $params !== [42]) {
                throw new \RuntimeException('Unexpected permissions query');
            }
            $this->queries++;
            return array_map(fn(string $code) => ['code' => $code], $this->permissions);
        }
    }
    final class App
    {
        public static TestDatabase $database;
        public static function db(): TestDatabase { return self::$database; }
    }
}

namespace {
    require dirname(__DIR__) . '/app/Core/Auth.php';
    $db = new \Dayakesht\Core\TestDatabase();
    \Dayakesht\Core\App::$database = $db;
    $_SESSION = ['user_id' => 42, 'permissions' => ['*']]; // stale prior-session cache
    $checks = 0;
    $check = function (bool $condition, string $label) use (&$checks): void {
        $checks++;
        if (!$condition) throw new \RuntimeException($label);
        echo "PASS: $label\n";
    };
    $check(!\Dayakesht\Core\Auth::can('invoices.issue'), 'stale session wildcard is ignored');
    $db->permissions = ['invoices.issue'];
    $check(\Dayakesht\Core\Auth::can('invoices.issue'), 'new grant applies');
    $db->permissions = [];
    $check(!\Dayakesht\Core\Auth::can('invoices.issue'), 'revocation applies immediately');
    $db->permissions = ['*'];
    $check(\Dayakesht\Core\Auth::can('invoices.issue'), 'database wildcard applies');
    $check($db->queries === 4, 'permissions are read for every authorization check');
    echo "\n$checks checks, 0 failures.\n";
}
