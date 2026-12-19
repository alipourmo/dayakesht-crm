<?php
declare(strict_types=1);
require __DIR__ . '/test_db.php';
if (getenv('GITHUB_ACTIONS') !== 'true' || count($argv) !== 5) exit(2);
[$script, $case, $closed, $attachment, $resultAttachment] = $argv;
foreach ([$case, $closed, $attachment, $resultAttachment] as $value) if (!ctype_digit($value)) exit(2);
$row = $db->one('SELECT * FROM attachments WHERE id = ? AND entity_type = ? AND entity_id = ?', [(int) $attachment, 'consultation', (int) $case]);
if (!$row || (int) $db->value('SELECT COUNT(*) FROM attachments WHERE entity_type = ? AND entity_id IN (?, ?)', ['consultation', (int) $case, (int) $closed]) !== 1) throw new RuntimeException('Unexpected attachment rows');
if ((int) $db->value('SELECT COUNT(*) FROM audit_logs WHERE entity_type = ? AND entity_id = ? AND action = ?', ['consultation', (int) $case, 'upload_attachment']) !== 1) throw new RuntimeException('Attachment audit missing');
if ((int) $db->value('SELECT COUNT(*) FROM laboratory_results v JOIN laboratory_requests r ON r.id = v.laboratory_request_id JOIN consultation_samples s ON s.id = r.sample_id WHERE s.consultation_id = ?', [(int) $case]) !== 2) throw new RuntimeException('Unexpected lab results persisted');
if ((int) $db->value('SELECT COUNT(*) FROM laboratory_result_reviews rev JOIN laboratory_results v ON v.id = rev.result_id JOIN laboratory_requests r ON r.id = v.laboratory_request_id JOIN consultation_samples s ON s.id = r.sample_id WHERE s.consultation_id = ?', [(int) $case]) !== 1) throw new RuntimeException('Unexpected lab reviews persisted');
$resultFile = $db->one("SELECT a.id FROM attachments a JOIN laboratory_results v ON v.id = a.entity_id JOIN laboratory_requests r ON r.id = v.laboratory_request_id JOIN consultation_samples s ON s.id = r.sample_id WHERE a.id = ? AND a.entity_type = 'laboratory_result' AND s.consultation_id = ?", [(int) $resultAttachment, (int) $case]);
if (!$resultFile || (int) $db->value("SELECT COUNT(*) FROM attachments a JOIN laboratory_results v ON v.id = a.entity_id JOIN laboratory_requests r ON r.id = v.laboratory_request_id JOIN consultation_samples s ON s.id = r.sample_id WHERE a.entity_type = 'laboratory_result' AND s.consultation_id = ?", [(int) $case]) !== 1) throw new RuntimeException('Unexpected result attachment rows');
if ((int) $db->value('SELECT COUNT(*) FROM audit_logs WHERE entity_type = ? AND entity_id = ? AND action = ?', ['consultation', (int) $case, 'upload_lab_result_file']) !== 1) throw new RuntimeException('Result attachment audit missing');
echo "PASS: persisted attachments, audit and expected lab results verified in isolated database\n";
