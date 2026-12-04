<?php
namespace Dayakesht\Core;

final class App
{
    private static array $config = [];
    private static ?Database $db = null;

    public static function boot(string $basePath): void
    {
        foreach (['app', 'database'] as $file) {
            self::$config[$file] = require $basePath . '/config/' . $file . '.php';
        }
        date_default_timezone_set(self::config('app.timezone', 'Asia/Tehran'));
        self::$db = new Database(self::$config['database']);
    }

    public static function config(string $key, mixed $default = null): mixed
    {
        $segments = explode('.', $key);
        $value = self::$config;
        foreach ($segments as $segment) {
            if (!is_array($value) || !array_key_exists($segment, $value)) {
                return $default;
            }
            $value = $value[$segment];
        }
        return $value;
    }

    public static function db(): Database
    {
        return self::$db;
    }
}
