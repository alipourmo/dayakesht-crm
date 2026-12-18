<?php
namespace Dayakesht\Services;

use Dayakesht\Core\App;
use RuntimeException;

final class BackupService
{
    private string $directory;

    public function __construct()
    {
        $this->directory = dirname(__DIR__, 2) . '/storage/exports';
    }

    public function create(): string
    {
        $db = App::db();
        if (!is_dir($this->directory) && !@mkdir($this->directory, 0750, true) && !is_dir($this->directory)) {
            throw new RuntimeException('ایجاد پوشه پشتیبان ناموفق بود.');
        }
        $filename = 'dayakesht-' . date('Ymd-His') . '-' . bin2hex(random_bytes(16)) . '.sql';
        $path = $this->directory . '/' . $filename;
        // An incomplete file never matches files() or the cron retention pattern.
        $temporary = $this->directory . '/.' . $filename . '.part';
        $handle = @fopen($temporary, 'xb');
        if ($handle === false) throw new RuntimeException('ایجاد فایل پشتیبان ناموفق بود.');
        try {
            if (!@chmod($temporary, 0640)) throw new RuntimeException('تنظیم دسترسی پشتیبان ناموفق بود.');
            $writer = new BackupStreamWriter($handle);
            $writer->write("-- DAYAKESHT BACKUP\n-- Created: " . date('c') . "\nSET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\n\n");
            $tables = array_map(fn($row) => array_values($row)[0], $db->select('SHOW TABLES'));
            foreach ($tables as $table) {
                $escapedTable = str_replace('`', '``', $table);
                $create = $db->one('SHOW CREATE TABLE `' . $escapedTable . '`');
                if (!$create) throw new RuntimeException('خواندن ساختار جدول برای پشتیبان ناموفق بود.');
                $createSql = array_values($create)[1];
                $writer->write("DROP TABLE IF EXISTS `$escapedTable`;\n$createSql;\n\n");
                $generated = array_column($db->select("SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND GENERATION_EXPRESSION <> ''", [$table]), 'COLUMN_NAME');
                $stmt = $db->pdo()->query('SELECT * FROM `' . $escapedTable . '`');
                while ($row = $stmt->fetch(\PDO::FETCH_ASSOC)) {
                    foreach ($generated as $column) unset($row[$column]);
                    $columns = array_map(fn($column) => '`' . str_replace('`', '``', $column) . '`', array_keys($row));
                    $values = array_map(function ($value) use ($db) {
                        if ($value === null) return 'NULL';
                        $quoted = $db->pdo()->quote((string) $value);
                        if ($quoted === false) throw new RuntimeException('آماده‌سازی مقدار برای پشتیبان ناموفق بود.');
                        return $quoted;
                    }, array_values($row));
                    $writer->write('INSERT INTO `' . $escapedTable . '` (' . implode(',', $columns) . ') VALUES (' . implode(',', $values) . ");\n");
                }
                $writer->write("\n");
            }
            $writer->write("SET FOREIGN_KEY_CHECKS=1;\n");
            $writer->flush();
            $closed = fclose($handle);
            $handle = null;
            if (!$closed) throw new RuntimeException('بستن فایل پشتیبان ناموفق بود.');
            if (file_exists($path) || is_link($path) || !@rename($temporary, $path)) throw new RuntimeException('نهایی‌سازی فایل پشتیبان ناموفق بود.');
            return $path;
        } catch (\Throwable $e) {
            if (is_resource($handle)) @fclose($handle);
            if (is_file($temporary)) @unlink($temporary);
            throw $e;
        }
    }

    public function restore(string $path, string $confirmation): string
    {
        if ($confirmation !== 'بازیابی') {
            throw new RuntimeException('عبارت تأیید بازیابی صحیح نیست.');
        }
        $real = realpath($path);
        $allowed = realpath($this->directory);
        if (!$real || !$allowed || !str_starts_with($real, $allowed . DIRECTORY_SEPARATOR) || !is_file($real)) {
            throw new RuntimeException('فایل پشتیبان معتبر نیست.');
        }
        $contents = @file_get_contents($real);
        if ($contents === false) throw new RuntimeException('خواندن فایل پشتیبان ناموفق بود.');
        if (!str_contains($contents, '-- DAYAKESHT BACKUP')) {
            throw new RuntimeException('امضای فایل پشتیبان دایا‌کشت یافت نشد.');
        }
        $preRestore = $this->create();
        $db = App::db();
        $previousChecks = (int) $db->value('SELECT @@SESSION.FOREIGN_KEY_CHECKS');
        $failure = null;
        try {
            $db->pdo()->exec('SET SESSION FOREIGN_KEY_CHECKS=0');
            foreach ($this->splitSql($contents) as $statement) {
                if (trim($statement) !== '') {
                    $db->pdo()->exec($statement);
                }
            }
        } catch (\Throwable $e) {
            $failure = $e;
        }
        // A dump may change this session variable itself. Restore the original
        // setting on success and failure; SQL DDL is not transactional in MySQL.
        try {
            $db->pdo()->exec('SET SESSION FOREIGN_KEY_CHECKS=' . ($previousChecks === 1 ? '1' : '0'));
        } catch (\Throwable $e) {
            throw new RuntimeException('بازیابی ممکن است ناقص باشد و وضعیت کنترل کلید خارجی اتصال بازنشانی نشد. نسخه پیش از بازیابی: ' . basename($preRestore), 0, $e);
        }
        if ($failure !== null) {
            throw new RuntimeException('بازیابی ناموفق بود و ممکن است بخشی از داده‌ها تغییر کرده باشد؛ نسخه پیش از بازیابی: ' . basename($preRestore), 0, $failure);
        }
        return $preRestore;
    }

    public function files(): array
    {
        $files = [];
        foreach (glob($this->directory . '/dayakesht-*.sql') ?: [] as $candidate) {
            try {
                $files[] = $this->pathFor(basename($candidate));
            } catch (RuntimeException $e) {
                // Ignore unexpected files and symlinks, including for cron retention.
            }
        }
        usort($files, fn($a, $b) => filemtime($b) <=> filemtime($a));
        return $files;
    }

    public function pathFor(string $basename): string
    {
        // Only named backup files directly in exports are downloadable or
        // eligible as server-side restore sources. Never normalize traversal.
        if (!preg_match('/\Adayakesht-[A-Za-z0-9_-]+\.sql\z/D', $basename)) {
            throw new RuntimeException('فایل پشتیبان معتبر نیست.');
        }
        $directory = realpath($this->directory);
        $path = $this->directory . '/' . $basename;
        $real = realpath($path);
        if ($directory === false || $real === false || is_link($path) || dirname($real) !== $directory || !is_file($real)) {
            throw new RuntimeException('فایل پشتیبان معتبر نیست.');
        }
        return $real;
    }

    private function splitSql(string $sql): array
    {
        $statements = [];
        $buffer = '';
        $quote = null;
        $length = strlen($sql);
        for ($i = 0; $i < $length; $i++) {
            $char = $sql[$i];
            if ($quote !== null) {
                $buffer .= $char;
                if ($char === '\\' && $i + 1 < $length) {
                    $buffer .= $sql[++$i];
                } elseif ($char === $quote) {
                    if ($i + 1 < $length && $sql[$i + 1] === $quote) {
                        $buffer .= $sql[++$i];
                    } else {
                        $quote = null;
                    }
                }
                continue;
            }
            if ($char === "'" || $char === '"' || $char === '`') {
                $quote = $char;
                $buffer .= $char;
            } elseif ($char === '-' && $i + 1 < $length && $sql[$i + 1] === '-') {
                while ($i < $length && $sql[$i] !== "\n") $i++;
                $buffer .= "\n";
            } elseif ($char === ';') {
                $statements[] = $buffer;
                $buffer = '';
            } else {
                $buffer .= $char;
            }
        }
        if (trim($buffer) !== '') $statements[] = $buffer;
        return $statements;
    }
}
