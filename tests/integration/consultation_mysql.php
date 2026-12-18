<?php
declare(strict_types=1);
require __DIR__ . '/test_db.php';

use Dayakesht\Services\ConsultationService;

$pdo = $db->pdo();
$pdo->beginTransaction();
try {
    $_SESSION = [];
    $party = $db->insert('parties', ['name' => 'Consultation test', 'created_at' => now()]);
    $farm = $db->insert('farms', ['party_id' => $party, 'name' => 'Test farm', 'created_at' => now()]);
    $service = new ConsultationService();
    $data = ['party_id' => $party, 'farm_id' => $farm, 'title' => 'Test symptoms', 'description' => 'Test details', 'request_type' => 'disease', 'source' => 'phone', 'priority' => 'normal'];
    $journalBefore = (int) $db->value('SELECT COUNT(*) FROM journal_entries');
    $id = $service->create($data);
    $row = $db->one('SELECT * FROM consultations WHERE id = ?', [$id]);
    if (!$row || $row['status'] !== 'new' || (int) $row['party_id'] !== $party || (int) $row['farm_id'] !== $farm) throw new RuntimeException('Consultation creation failed');
    if ((int) $db->value('SELECT COUNT(*) FROM consultation_status_history WHERE consultation_id = ? AND to_status = ?', [$id, 'new']) !== 1) throw new RuntimeException('Initial status history missing');
    if ((int) $db->value('SELECT COUNT(*) FROM audit_logs WHERE entity_type = ? AND entity_id = ?', ['consultation', $id]) !== 1) throw new RuntimeException('Audit missing');
    if ((int) $db->value('SELECT COUNT(*) FROM journal_entries') !== $journalBefore) throw new RuntimeException('Consultation created financial journal');
    $data['farm_id'] = 999999999;
    try { $service->create($data); throw new RuntimeException('Unknown farm was accepted'); } catch (InvalidArgumentException $e) { /* expected */ }
    $data['farm_id'] = null; $data['request_type'] = 'invalid';
    try { $service->create($data); throw new RuntimeException('Invalid request type was accepted'); } catch (InvalidArgumentException $e) { /* expected */ }
    if ((int) $db->value('SELECT COUNT(*) FROM consultations WHERE party_id = ?', [$party]) !== 1) throw new RuntimeException('Invalid input created a case');
    echo "PASS: consultation creation, validation, history, audit and no financial entries\n";
} finally {
    if ($pdo->inTransaction()) $pdo->rollBack();
}
