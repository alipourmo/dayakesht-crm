<?php
declare(strict_types=1);
require __DIR__ . '/test_db.php';
if (getenv('GITHUB_ACTIONS') !== 'true' || count($argv) !== 4) exit(2);
[$script, $case, $closed, $attachment] = $argv;
foreach ([$case, $closed, $attachment] as $value) if (!ctype_digit($value)) exit(2);
$row = $db->one('SELECT * FROM attachments WHERE id = ? AND entity_type = ? AND entity_id = ?', [(int) $attachment, 'consultation', (int) $case]);
if (!$row || (int) $db->value('SELECT COUNT(*) FROM attachments WHERE entity_type = ? AND entity_id IN (?, ?)', ['consultation', (int) $case, (int) $closed]) !== 1) throw new RuntimeException('Unexpected attachment rows');
if ((int) $db->value('SELECT COUNT(*) FROM audit_logs WHERE entity_type = ? AND entity_id = ? AND action = ?', ['consultation', (int) $case, 'upload_attachment']) !== 1) throw new RuntimeException('Attachment audit missing');
echo "PASS: persisted attachment and audit verified in isolated database\n";
