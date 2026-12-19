<?php
declare(strict_types=1);
require __DIR__ . '/test_db.php';
if (getenv('GITHUB_ACTIONS') !== 'true' || count($argv) !== 4 || !ctype_digit($argv[1]) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $argv[2]) || !($argv[3] === 'null' || preg_match('/^\d{4}-\d{2}-\d{2}$/', $argv[3]))) exit(2);
$invoice = $db->one('SELECT i.status, i.issue_date, i.due_date FROM invoices i JOIN parties p ON p.id = i.party_id WHERE i.id = ? AND p.name = ?', [(int) $argv[1], 'HTTP test party']);
if (!$invoice || $invoice['status'] !== 'draft' || $invoice['issue_date'] !== $argv[2] || $invoice['due_date'] !== ($argv[3] === 'null' ? null : $argv[3])) throw new RuntimeException('HTTP invoice dates changed or were not converted correctly');
echo "PASS: HTTP invoice dates\n";
