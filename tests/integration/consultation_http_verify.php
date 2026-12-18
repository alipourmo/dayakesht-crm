<?php
declare(strict_types=1);
require __DIR__ . '/test_db.php';
if (getenv('GITHUB_ACTIONS') !== 'true' || count($argv) !== 4) exit(2);
[$script, $case, $closed, $attachment] = $argv;
foreach ([$case, $closed, $attachment] as $value) if (!ctype_digit($value)) exit(2);
$row = $db->one('SELECT * FROM attachments WHERE id = ? AND entity_type = ? AND entity_id = ?', [(int) $attachment, 'consultation', (int) $case]);
if (!$row || (int) $db->value('SELECT COUNT(*) FROM attachments WHERE entity_type = ? AND entity_id IN (?, ?)', ['consultation', (int) $case, (int) $closed]) !== 1) throw new RuntimeException('Unexpected attachment rows');
if ((int) $db->value('SELECT COUNT(*) FROM audit_logs WHERE entity_type = ? AND entity_id = ? AND action = ?', ['consultation', (int) $case, 'upload_attachment']) !== 1) throw new RuntimeException('Attachment audit missing');
if ((int) $db->value('SELECT COUNT(*) FROM laboratory_results v JOIN laboratory_requests r ON r.id = v.laboratory_request_id JOIN consultation_samples s ON s.id = r.sample_id WHERE s.consultation_id = ?', [(int) $case]) !== 2) throw new RuntimeException('Unexpected lab results persisted');
echo "PASS: persisted attachment, audit and expected lab results verified in isolated database\n";
