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
    $other = $db->insert('parties', ['name' => 'Other farmer', 'created_at' => now()]);
    $otherFarm = $db->insert('farms', ['party_id' => $other, 'name' => 'Other farm', 'created_at' => now()]);
    $data['request_type'] = 'disease'; $data['farm_id'] = $otherFarm;
    try { $service->create($data); throw new RuntimeException('Another party farm was accepted'); } catch (InvalidArgumentException $e) { /* expected */ }
    if ((int) $db->value('SELECT COUNT(*) FROM consultations WHERE party_id = ?', [$party]) !== 1) throw new RuntimeException('Invalid input created a case');

    $tag = bin2hex(random_bytes(5));
    $user = $db->insert('users', ['name' => 'Test expert', 'username' => 'consult_' . $tag, 'password_hash' => 'not-a-login-password', 'created_at' => now()]);
    $role = $db->insert('roles', ['code' => 'consult_' . $tag, 'name' => 'Test expert', 'created_at' => now()]);
    $db->insert('user_roles', ['user_id' => $user, 'role_id' => $role]);
    $_SESSION = ['user_id' => $user];
    try { $service->changeStatus($id, 'reviewing'); throw new RuntimeException('Missing status permission was accepted'); } catch (DomainException $e) { /* expected */ }
    $grant = function (string $code) use ($db, $role): void {
        $permission = (int) $db->value('SELECT id FROM permissions WHERE code = ?', [$code]);
        if (!$permission) throw new RuntimeException('Missing migration permission: ' . $code);
        $db->insert('role_permissions', ['role_id' => $role, 'permission_id' => $permission]);
    };
    $grant('consultations.manage_status');
    $grant('consultations.assign');
    try { $service->assign($id, $user); throw new RuntimeException('Expert without view permission was accepted'); } catch (InvalidArgumentException $e) { /* expected */ }
    $grant('consultations.edit');
    $update = ['title' => 'Updated title', 'description' => 'Updated details', 'request_type' => 'pest', 'source' => 'phone', 'priority' => 'high', 'party_id' => $other, 'farm_id' => $otherFarm, 'version' => ConsultationService::detailsVersion($row)];
    try { $service->updateDetails($id, $update); throw new RuntimeException('Unauthorized update accepted'); } catch (DomainException $e) { /* expected */ }
    $grant('consultations.update');
    try { $service->updateDetails($id, $update); throw new RuntimeException('Update without view accepted'); } catch (DomainException $e) { /* expected */ }
    try { $service->addNote($id, 'note', 'No view access', false); throw new RuntimeException('Note without view access accepted'); } catch (DomainException $e) { /* expected */ }
    $timeline = new \Dayakesht\Services\ConsultationTimelineService();
    try { $timeline->events($id); throw new RuntimeException('Timeline without view access accepted'); } catch (DomainException $e) { /* expected */ }
    try { $service->listCases(); throw new RuntimeException('Case list without view access accepted'); } catch (DomainException $e) { /* expected */ }
    $grant('consultations.view');
    $samples = new \Dayakesht\Services\ConsultationSampleService();
    try { $samples->listForCase($id); throw new RuntimeException('Sample list without permission accepted'); } catch (DomainException $e) { /* expected */ }
    $grant('samples.create');
    try { $samples->create($id, 'soil', '', ''); throw new RuntimeException('Sample without view permission accepted'); } catch (DomainException $e) { /* expected */ }
    $grant('samples.view');
    foreach ([['invalid', '', ''], ['soil', '', '1402/12/30'], ['soil', '', '1499/01/01'], ['soil', str_repeat('a', 2001), '']] as [$type, $description, $collected]) {
        try { $samples->create($id, $type, $description, $collected); throw new RuntimeException('Invalid sample accepted'); } catch (InvalidArgumentException $e) { /* expected */ }
    }
    $sampleId = $samples->create($id, 'soil', 'Sample test', '۱۴۰۳/۰۱/۰۱');
    $unknownDateId = $samples->create($id, 'water', '', '');
    $sample = $db->one('SELECT * FROM consultation_samples WHERE id = ?', [$sampleId]);
    if ($sample['collected_on'] !== '2024-03-20' || (int) $sample['consultation_id'] !== $id || !str_starts_with($sample['code'], 'SMP-')) throw new RuntimeException('Sample details incorrect');
    if ($db->value('SELECT collected_on FROM consultation_samples WHERE id = ?', [$unknownDateId]) !== null || count($samples->listForCase($id)) !== 2) throw new RuntimeException('Sample list or optional date incorrect');
    if ((int) $db->value('SELECT COUNT(*) FROM audit_logs WHERE entity_type = ? AND entity_id = ? AND action = ?', ['consultation', $id, 'register_sample']) !== 2) throw new RuntimeException('Sample audit missing or duplicated');
    if (count(array_filter($timeline->events($id), fn($e) => $e['kind'] === 'sample')) !== 2) throw new RuntimeException('Sample timeline event missing');
    $db->execute('DELETE rp FROM role_permissions rp JOIN permissions p ON p.id = rp.permission_id WHERE rp.role_id = ? AND p.code = ?', [$role, 'samples.view']);
    if (count(array_filter($timeline->events($id), fn($e) => $e['kind'] === 'sample')) !== 0) throw new RuntimeException('Sample timeline event leaked');
    try { $samples->listForCase($id); throw new RuntimeException('Revoked sample access was retained'); } catch (DomainException $e) { /* expected */ }
    try { $samples->search(); throw new RuntimeException('Sample index without permission accepted'); } catch (DomainException $e) { /* expected */ }
    $grant('samples.view');
    $labService = new \Dayakesht\Services\LaboratoryRequestService();
    try { $labService->listForCase($id); throw new RuntimeException('Lab requests visible without permission'); } catch (DomainException $e) { /* expected */ }
    $grant('lab_requests.create');
    try { $labService->create($id, $sampleId, $party, 'Test', '1403/01/01'); throw new RuntimeException('Lab create without view accepted'); } catch (DomainException $e) { /* expected */ }
    $grant('lab_requests.view');
    $lab = $db->insert('parties', ['name' => 'Test laboratory', 'created_at' => now()]);
    $db->insert('party_roles', ['party_id' => $lab, 'role_code' => 'laboratory', 'created_at' => now()]);
    $foreignCase = $db->insert('consultations', ['code' => 'FOREIGN-' . $tag, 'party_id' => $other, 'title' => 'Foreign case', 'request_type' => 'other', 'source' => 'phone', 'description' => 'test', 'priority' => 'normal', 'status' => 'new', 'created_at' => now()]);
    $foreignSample = $db->insert('consultation_samples', ['code' => 'FOREIGN-SAMPLE-' . $tag, 'consultation_id' => $foreignCase, 'sample_type' => 'soil', 'created_at' => now()]);
    for ($i = 0; $i < 26; $i++) {
        $db->insert('consultation_samples', ['code' => 'SMPI-' . $tag . '-' . $i, 'consultation_id' => $foreignCase, 'sample_type' => $i % 2 ? 'water' : 'soil', 'description' => 'Private sample description', 'created_at' => now()]);
    }
    $sampleIndex1 = $samples->search('SMPI-' . $tag);
    $sampleIndex2 = $samples->search('SMPI-' . $tag, '', 2);
    if ($sampleIndex1['total'] !== 26 || $sampleIndex1['pages'] !== 2 || count($sampleIndex1['rows']) !== 25 || count($sampleIndex2['rows']) !== 1 || $samples->search('SMPI-' . $tag, 'soil')['total'] !== 13 || $samples->search('SMPI-' . $tag, '', 999)['page'] !== 2) throw new RuntimeException('Sample index pagination or type filter failed');
    if ($samples->search('SMPI-' . $tag . '%')['total'] !== 0 || str_contains(json_encode($sampleIndex1, JSON_UNESCAPED_UNICODE), 'Private sample description')) throw new RuntimeException('Sample index wildcard or data leak');
    try { $samples->search('', 'invalid'); throw new RuntimeException('Invalid sample index type accepted'); } catch (InvalidArgumentException $e) { /* expected */ }
    foreach ([[$foreignSample, $lab, 'Test', '1403/01/01'], [$sampleId, $party, 'Test', '1403/01/01'], [$sampleId, $lab, '', '1403/01/01'], [$sampleId, $lab, 'Test', '1402/12/30'], [$sampleId, $lab, 'Test', '1499/01/01']] as [$sid, $laboratory, $tests, $date]) {
        try { $labService->create($id, $sid, $laboratory, $tests, $date); throw new RuntimeException('Invalid laboratory request accepted'); } catch (InvalidArgumentException $e) { /* expected */ }
    }
    $db->update('parties', ['is_active' => 0], 'id = ?', [$lab]);
    try { $labService->create($id, $sampleId, $lab, 'Test', '1403/01/01'); throw new RuntimeException('Inactive laboratory accepted'); } catch (InvalidArgumentException $e) { /* expected */ }
    $db->update('parties', ['is_active' => 1], 'id = ?', [$lab]);
    $labRequestId = $labService->create($id, $sampleId, $lab, 'Soil analysis', '۱۴۰۳/۰۱/۰۱');
    $labRequest = $db->one('SELECT * FROM laboratory_requests WHERE id = ?', [$labRequestId]);
    if ($labRequest['requested_on'] !== '2024-03-20' || (int) $labRequest['sample_id'] !== $sampleId || count($labService->listForCase($id)) !== 1) throw new RuntimeException('Laboratory request details incorrect');
    if ((int) $db->value('SELECT COUNT(*) FROM audit_logs WHERE entity_type = ? AND entity_id = ? AND action = ?', ['consultation', $id, 'create_lab_request']) !== 1) throw new RuntimeException('Laboratory request audit missing');
    if (count(array_filter($timeline->events($id), fn($e) => $e['kind'] === 'lab_request')) !== 1) throw new RuntimeException('Laboratory timeline event missing');
    $db->execute('DELETE rp FROM role_permissions rp JOIN permissions p ON p.id = rp.permission_id WHERE rp.role_id = ? AND p.code = ?', [$role, 'lab_requests.view']);
    if (count(array_filter($timeline->events($id), fn($e) => $e['kind'] === 'lab_request')) !== 0) throw new RuntimeException('Laboratory timeline event leaked');
    try { $labService->listForCase($id); throw new RuntimeException('Revoked lab access retained'); } catch (DomainException $e) { /* expected */ }
    try { $labService->search(); throw new RuntimeException('Lab index without permission accepted'); } catch (DomainException $e) { /* expected */ }
    $grant('lab_requests.view');
    $deliveryService = new \Dayakesht\Services\LaboratoryDeliveryService();
    try { $deliveryService->listForCase($id); throw new RuntimeException('Delivery visible without permission'); } catch (DomainException $e) { /* expected */ }
    $grant('lab_deliveries.create');
    try { $deliveryService->create($id, $labRequestId, '1403/01/01', 'Recipient'); throw new RuntimeException('Delivery create without view accepted'); } catch (DomainException $e) { /* expected */ }
    $grant('lab_deliveries.view');
    foreach ([[$labRequestId, '1402/12/29', 'Recipient'], [$labRequestId, '1499/01/01', 'Recipient'], [$labRequestId, '1403/01/01', ''], [$labRequestId, '1403/01/01', str_repeat('a', 191)]] as [$requestId, $date, $recipient]) {
        try { $deliveryService->create($id, $requestId, $date, $recipient); throw new RuntimeException('Invalid delivery accepted'); } catch (InvalidArgumentException $e) { /* expected */ }
    }
    try { $deliveryService->create($foreignCase, $labRequestId, '1403/01/01', 'Recipient'); throw new RuntimeException('Cross-case delivery accepted'); } catch (InvalidArgumentException $e) { /* expected */ }
    $deliveryId = $deliveryService->create($id, $labRequestId, '۱۴۰۳/۰۱/۰۱', 'Test recipient');
    $delivery = $db->one('SELECT * FROM laboratory_deliveries WHERE id = ?', [$deliveryId]);
    if ($delivery['delivered_on'] !== '2024-03-20' || $delivery['recipient_name'] !== 'Test recipient' || count($deliveryService->listForCase($id)) !== 1) throw new RuntimeException('Delivery details incorrect');
    try { $deliveryService->create($id, $labRequestId, '1403/01/01', 'Duplicate'); throw new RuntimeException('Duplicate delivery accepted'); } catch (InvalidArgumentException $e) { /* expected */ }
    if ((int) $db->value('SELECT COUNT(*) FROM audit_logs WHERE entity_type = ? AND entity_id = ? AND action = ?', ['consultation', $id, 'create_lab_delivery']) !== 1) throw new RuntimeException('Delivery audit missing');
    if (count(array_filter($timeline->events($id), fn($e) => $e['kind'] === 'lab_delivery')) !== 1) throw new RuntimeException('Delivery timeline missing');
    $db->execute('DELETE rp FROM role_permissions rp JOIN permissions p ON p.id = rp.permission_id WHERE rp.role_id = ? AND p.code = ?', [$role, 'lab_deliveries.view']);
    if (count(array_filter($timeline->events($id), fn($e) => $e['kind'] === 'lab_delivery')) !== 0) throw new RuntimeException('Delivery timeline leaked');
    try { $deliveryService->listForCase($id); throw new RuntimeException('Revoked delivery access retained'); } catch (DomainException $e) { /* expected */ }
    $grant('lab_deliveries.view');
    try { $deliveryService->correct($id, $deliveryId, '1403/01/02', 'Correct recipient', 'Reason', 0); throw new RuntimeException('Unauthorized correction accepted'); } catch (DomainException $e) { /* expected */ }
    $grant('lab_deliveries.correct');
    foreach ([['1402/12/29', 'Recipient', 'Reason', 0], ['1499/01/01', 'Recipient', 'Reason', 0], ['1403/01/02', '', 'Reason', 0], ['1403/01/02', 'Recipient', '', 0], ['1403/01/02', 'Recipient', str_repeat('a', 501), 0], ['1403/01/02', 'Recipient', 'Reason', 'bad']] as [$date, $recipient, $reason, $expected]) {
        try { $deliveryService->correct($id, $deliveryId, $date, $recipient, $reason, $expected); throw new RuntimeException('Invalid delivery correction accepted'); } catch (InvalidArgumentException $e) { /* expected */ }
    }
    try { $deliveryService->correct($foreignCase, $deliveryId, '1403/01/02', 'Recipient', 'Reason', 0); throw new RuntimeException('Cross-case correction accepted'); } catch (InvalidArgumentException $e) { /* expected */ }
    $deliveryCorrection = $deliveryService->correct($id, $deliveryId, '۱۴۰۳/۰۱/۰۲', 'Correct recipient', 'Corrected entry', 0);
    try { $deliveryService->correct($id, $deliveryId, '1403/01/03', 'Stale recipient', 'Stale', 0); throw new RuntimeException('Stale correction accepted'); } catch (InvalidArgumentException $e) { /* expected */ }
    $latestCorrection = $deliveryService->correct($id, $deliveryId, '1403/01/03', 'Latest recipient', 'Additional correction', $deliveryCorrection);
    $corrections = $deliveryService->correctionsForCase($id);
    if (count($corrections) !== 2 || (int) $corrections[0]['id'] !== $latestCorrection || $corrections[0]['recipient_name'] !== 'Latest recipient' || $db->value('SELECT recipient_name FROM laboratory_deliveries WHERE id = ?', [$deliveryId]) !== 'Test recipient') throw new RuntimeException('Append-only correction history incorrect');
    if ((int) $db->value('SELECT COUNT(*) FROM audit_logs WHERE entity_type = ? AND entity_id = ? AND action = ?', ['consultation', $id, 'correct_lab_delivery']) !== 2) throw new RuntimeException('Delivery correction audit missing');
    if (count(array_filter($timeline->events($id), fn($e) => $e['kind'] === 'lab_delivery_correction')) !== 2) throw new RuntimeException('Delivery correction timeline missing');
    $db->execute('DELETE rp FROM role_permissions rp JOIN permissions p ON p.id = rp.permission_id WHERE rp.role_id = ? AND p.code = ?', [$role, 'lab_deliveries.view']);
    try { $deliveryService->correctionsForCase($id); throw new RuntimeException('Revoked correction access retained'); } catch (DomainException $e) { /* expected */ }
    if (count(array_filter($timeline->events($id), fn($e) => $e['kind'] === 'lab_delivery_correction')) !== 0) throw new RuntimeException('Delivery correction timeline leaked');
    $grant('lab_deliveries.view');
    $resultService = new \Dayakesht\Services\LaboratoryResultService();
    try { $resultService->listForCase($id); throw new RuntimeException('Result visible without permission'); } catch (DomainException $e) { /* expected */ }
    $grant('lab_results.create');
    try { $resultService->create($id, $labRequestId, 'result', null, '1403/01/01', 'Test'); throw new RuntimeException('Result create without view accepted'); } catch (DomainException $e) { /* expected */ }
    $grant('lab_results.view');
    foreach ([['invalid', null, '1403/01/01', 'Text'], ['result', 1, '1403/01/01', 'Text'], ['correction', null, '1403/01/01', 'Text'], ['result', null, '1402/12/30', 'Text'], ['result', null, '1499/01/01', 'Text'], ['result', null, '1403/01/01', ''], ['result', null, '1403/01/01', str_repeat('a', 20001)]] as [$type, $corrects, $date, $text]) {
        try { $resultService->create($id, $labRequestId, $type, $corrects, $date, $text); throw new RuntimeException('Invalid laboratory result accepted'); } catch (InvalidArgumentException $e) { /* expected */ }
    }
    try { $resultService->create($foreignCase, $labRequestId, 'result', null, '1403/01/01', 'Wrong case'); throw new RuntimeException('Cross-case lab result accepted'); } catch (InvalidArgumentException $e) { /* expected */ }
    $resultId = $resultService->create($id, $labRequestId, 'result', null, '۱۴۰۳/۰۱/۰۱', 'Result private test');
    $otherRequestId = $labService->create($id, $sampleId, $lab, 'Additional test', '1403/01/01');
    try { $resultService->create($id, $otherRequestId, 'correction', $resultId, '1403/01/01', 'Wrong request'); throw new RuntimeException('Cross-request correction accepted'); } catch (InvalidArgumentException $e) { /* expected */ }
    $correctionId = $resultService->create($id, $labRequestId, 'correction', $resultId, '1403/01/02', 'Correction test');
    $result = $db->one('SELECT * FROM laboratory_results WHERE id = ?', [$resultId]);
    $correction = $db->one('SELECT * FROM laboratory_results WHERE id = ?', [$correctionId]);
    if ($result['result_text'] !== 'Result private test' || $result['reported_on'] !== '2024-03-20' || (int) $correction['corrects_result_id'] !== $resultId || count($resultService->listForCase($id)) !== 2) throw new RuntimeException('Result or append-only correction incorrect');
    $reviews = new \Dayakesht\Services\LaboratoryResultReviewService();
    try { $reviews->review($id, $resultId, 'Review'); throw new RuntimeException('Review without permission accepted'); } catch (DomainException $e) { /* expected */ }
    $grant('lab_results.review');
    foreach (['', str_repeat('a', 501)] as $note) {
        try { $reviews->review($id, $resultId, $note); throw new RuntimeException('Invalid review accepted'); } catch (InvalidArgumentException $e) { /* expected */ }
    }
    try { $reviews->review($foreignCase, $resultId, 'Wrong case'); throw new RuntimeException('Cross-case review accepted'); } catch (InvalidArgumentException $e) { /* expected */ }
    $reviewId = $reviews->review($id, $resultId, 'Internal review test');
    try { $reviews->review($id, $resultId, 'Duplicate'); throw new RuntimeException('Duplicate review accepted'); } catch (InvalidArgumentException $e) { /* expected */ }
    $review = $db->one('SELECT * FROM laboratory_result_reviews WHERE id = ?', [$reviewId]);
    if ($review['note'] !== 'Internal review test' || (int) $review['created_by'] !== $user || count($reviews->listForCase($id)) !== 1 || (int) $db->value('SELECT COUNT(*) FROM laboratory_result_reviews WHERE result_id = ?', [$correctionId]) !== 0) throw new RuntimeException('Review details or correction independence incorrect');
    if ((int) $db->value('SELECT COUNT(*) FROM audit_logs WHERE entity_type = ? AND entity_id = ? AND action = ?', ['consultation', $id, 'review_lab_result']) !== 1) throw new RuntimeException('Review audit missing');
    if (count(array_filter($timeline->events($id), fn($e) => $e['kind'] === 'lab_result_review')) !== 1) throw new RuntimeException('Review timeline missing');
    if ((int) $db->value('SELECT COUNT(*) FROM audit_logs WHERE entity_type = ? AND entity_id = ? AND action = ?', ['consultation', $id, 'record_lab_result']) !== 2) throw new RuntimeException('Result audit missing or duplicated');
    if (count(array_filter($timeline->events($id), fn($e) => $e['kind'] === 'lab_result')) !== 2) throw new RuntimeException('Result timeline event missing');
    $db->execute('DELETE rp FROM role_permissions rp JOIN permissions p ON p.id = rp.permission_id WHERE rp.role_id = ? AND p.code = ?', [$role, 'lab_results.view']);
    if (count(array_filter($timeline->events($id), fn($e) => in_array($e['kind'], ['lab_result', 'lab_result_review'], true))) !== 0) throw new RuntimeException('Result or review timeline leaked');
    try { $reviews->listForCase($id); throw new RuntimeException('Revoked review access retained'); } catch (DomainException $e) { /* expected */ }
    try { $resultService->listForCase($id); throw new RuntimeException('Revoked result access retained'); } catch (DomainException $e) { /* expected */ }
    $grant('lab_results.view');
    for ($i = 0; $i < 26; $i++) {
        $db->insert('laboratory_requests', ['code' => 'LABSEARCH-' . $tag . '-' . $i, 'sample_id' => $sampleId, 'laboratory_party_id' => $lab, 'requested_tests' => 'Index secret', 'requested_on' => '2024-03-20', 'created_at' => now()]);
    }
    $labPageOne = $labService->search('LABSEARCH-' . $tag, 1);
    $labPageTwo = $labService->search('LABSEARCH-' . $tag, 2);
    if ($labPageOne['total'] !== 26 || $labPageOne['pages'] !== 2 || count($labPageOne['rows']) !== 25 || count($labPageTwo['rows']) !== 1 || $labService->search('LABSEARCH-' . $tag, 999)['page'] !== 2) throw new RuntimeException('Lab index pagination failed');
    if ($labService->search('LABSEARCH-' . $tag . '%')['total'] !== 0 || str_contains(json_encode($labPageOne, JSON_UNESCAPED_UNICODE), 'Index secret')) throw new RuntimeException('Lab index wildcard or data leak');
    for ($i = 0; $i < 26; $i++) {
        $db->insert('consultations', ['code' => 'SEARCH-' . $tag . '-' . $i, 'party_id' => $party, 'title' => 'Paged test', 'request_type' => 'other', 'source' => 'phone', 'description' => 'test', 'status' => 'new', 'priority' => 'normal', 'created_at' => now()]);
    }
    $pageOne = $service->listCases('SEARCH-' . $tag, 'new');
    $pageTwo = $service->listCases('SEARCH-' . $tag, 'new', 2);
    if ($pageOne['total'] !== 26 || $pageOne['pages'] !== 2 || count($pageOne['rows']) !== 25 || count($pageTwo['rows']) !== 1 || $service->listCases('SEARCH-' . $tag, 'new', 999)['page'] !== 2) throw new RuntimeException('Case pagination failed');
    if ($service->listCases('SEARCH-' . $tag . '%')['total'] !== 0 || $service->listCases('SEARCH-' . $tag, 'closed')['total'] !== 0) throw new RuntimeException('Case filter did not escape wildcard or status');
    try { $service->listCases('', 'bogus'); throw new RuntimeException('Invalid case filter accepted'); } catch (InvalidArgumentException $e) { /* expected */ }
    $followups = new \Dayakesht\Services\ConsultationFollowupService();
    try { $followups->create($id, 'Follow up', '1403/01/01', $user); throw new RuntimeException('Unauthorized followup accepted'); } catch (DomainException $e) { /* expected */ }
    try { $followups->search(); throw new RuntimeException('Unauthorized cross-user followup queue accepted'); } catch (DomainException $e) { /* expected */ }
    $grant('consultations.manage_followups');
    foreach ([['', '1403/01/01', $user], ['Follow up', '1402/12/30', $user], ['Follow up', '1403/01/01', 999999999]] as [$desc, $due, $assignee]) {
        try { $followups->create($id, $desc, $due, $assignee); throw new RuntimeException('Invalid followup accepted'); } catch (InvalidArgumentException $e) { /* expected */ }
    }
    $followupId = $followups->create($id, 'Follow up test', '۱۴۰۳/۰۱/۰۱', $user);
    $otherUser = $db->insert('users', ['name' => 'Another expert', 'username' => 'other_' . $tag, 'password_hash' => 'not-a-login-password', 'created_at' => now()]);
    $db->insert('user_roles', ['user_id' => $otherUser, 'role_id' => $role]);
    $otherFollowup = $followups->create($id, 'Another user followup', '1403/01/02', $otherUser);
    $mine = $followups->myOpenFollowups();
    if (count($mine) !== 1 || (int) $mine[0]['id'] !== $followupId) throw new RuntimeException('My followups leaked another user task');
    $followup = $db->one('SELECT * FROM consultation_followups WHERE id = ?', [$followupId]);
    if ($followup['status'] !== 'open' || $followup['due_on'] !== '2024-03-20' || (int) $followup['assigned_user_id'] !== $user) throw new RuntimeException('Followup details incorrect');
    $notifications = new \Dayakesht\Services\NotificationService();
    $db->update('consultation_followups', ['due_on' => today()], 'id = ?', [$followupId]);
    $db->update('consultation_followups', ['due_on' => date('Y-m-d', strtotime('+1 day'))], 'id = ?', [$otherFollowup]);
    if ($notifications->generateConsultationFollowupReminders() !== 0) throw new RuntimeException('Reminder sent without notification permission');
    $db->execute('INSERT IGNORE INTO permissions (code, name, module) VALUES (?, ?, ?)', ['notifications.view', 'Notifications', 'notifications']);
    $grant('notifications.view');
    if ($notifications->generateConsultationFollowupReminders() !== 1 || $notifications->generateConsultationFollowupReminders() !== 0) throw new RuntimeException('Due reminder absent or duplicated');
    if ((int) $db->value('SELECT COUNT(*) FROM notification_recipients r JOIN notifications n ON n.id = r.notification_id WHERE n.event_key = ? AND r.user_id = ?', ['consultation-followup-due:' . $followupId . ':' . today(), $user]) !== 1) throw new RuntimeException('Due reminder recipient incorrect');
    if ((int) $db->value('SELECT COUNT(*) FROM notification_recipients r JOIN notifications n ON n.id = r.notification_id WHERE n.event_key = ? AND r.user_id = ?', ['consultation-followup:' . $followupId, $user]) !== 1) throw new RuntimeException('Followup notification missing');
    try { $followups->finish($id + 99999999, $followupId, 'done'); throw new RuntimeException('Wrong case accepted'); } catch (InvalidArgumentException $e) { /* expected */ }
    try { $followups->finish($id, $followupId, 'open'); throw new RuntimeException('Invalid followup status accepted'); } catch (InvalidArgumentException $e) { /* expected */ }
    $followups->finish($id, $followupId, 'done');
    if ($followups->myOpenFollowups() !== []) throw new RuntimeException('Finished followup remains in open list');
    $db->update('consultation_followups', ['due_on' => today()], 'id = ?', [$otherFollowup]);
    $db->update('users', ['is_active' => 0], 'id = ?', [$otherUser]);
    if ($notifications->generateConsultationFollowupReminders() !== 0) throw new RuntimeException('Reminder sent to inactive user');
    $db->update('users', ['is_active' => 1], 'id = ?', [$otherUser]);
    $db->execute('DELETE rp FROM role_permissions rp JOIN permissions p ON p.id = rp.permission_id WHERE rp.role_id = ? AND p.code = ?', [$role, 'consultations.view']);
    if ($notifications->generateConsultationFollowupReminders() !== 0) throw new RuntimeException('Reminder sent without consultation access');
    $grant('consultations.view');
    $db->update('consultation_followups', ['due_on' => date('Y-m-d', strtotime('+1 day'))], 'id = ?', [$otherFollowup]);
    for ($i = 0; $i < 26; $i++) {
        $db->insert('consultation_followups', ['consultation_id' => $foreignCase, 'description' => 'Queue test', 'due_on' => '2099-01-01', 'assigned_user_id' => $otherUser, 'status' => $i % 2 ? 'done' : 'open', 'created_at' => now()]);
    }
    $queue1 = $followups->search('FOREIGN-' . $tag, '');
    $queue2 = $followups->search('FOREIGN-' . $tag, '', 2);
    if ($queue1['total'] !== 26 || $queue1['pages'] !== 2 || count($queue1['rows']) !== 25 || count($queue2['rows']) !== 1 || $followups->search('FOREIGN-' . $tag, 'open')['total'] !== 13 || $followups->search('FOREIGN-' . $tag, '', 999)['page'] !== 2) throw new RuntimeException('Followup queue pagination or status filter failed');
    if ($followups->search('FOREIGN-' . $tag . '%', '')['total'] !== 0) throw new RuntimeException('Followup queue wildcard not escaped');
    try { $followups->search('', 'invalid'); throw new RuntimeException('Invalid followup status filter accepted'); } catch (InvalidArgumentException $e) { /* expected */ }
    try { $followups->finish($id, $followupId, 'cancelled'); throw new RuntimeException('Final followup changed'); } catch (InvalidArgumentException $e) { /* expected */ }
    if ((int) $db->value('SELECT COUNT(*) FROM audit_logs WHERE entity_type = ? AND entity_id = ? AND action IN (?,?)', ['consultation', $id, 'create_followup', 'finish_followup']) !== 3) throw new RuntimeException('Followup audit missing or duplicated');
    $invalidUpdate = $update; $invalidUpdate['request_type'] = 'invalid';
    try { $service->updateDetails($id, $invalidUpdate); throw new RuntimeException('Invalid update accepted'); } catch (InvalidArgumentException $e) { /* expected */ }
    $service->updateDetails($id, $update);
    $updated = $db->one('SELECT * FROM consultations WHERE id = ?', [$id]);
    if ($updated['title'] !== 'Updated title' || (int) $updated['party_id'] !== $party || (int) $updated['farm_id'] !== $farm) throw new RuntimeException('Updated data or immutable relationships incorrect');
    try { $service->updateDetails($id, $update); throw new RuntimeException('Stale update accepted'); } catch (InvalidArgumentException $e) { /* expected */ }
    $update['version'] = ConsultationService::detailsVersion($updated);
    $service->updateDetails($id, $update);
    if ((int) $db->value('SELECT COUNT(*) FROM audit_logs WHERE entity_type = ? AND entity_id = ? AND action = ?', ['consultation', $id, 'update']) !== 1) throw new RuntimeException('Update audit missing or duplicated');
    foreach ([['invalid', 'text'], ['note', '   '], ['note', str_repeat('a', 20001)]] as [$type, $body]) {
        try { $service->addNote($id, $type, $body, false); throw new RuntimeException('Invalid note accepted'); } catch (InvalidArgumentException $e) { /* expected */ }
    }
    $service->addNote($id, 'recommendation', 'Public recommendation', false);
    try { $service->addNote($id, 'note', 'Private note', true); throw new RuntimeException('Unauthorized internal note was accepted'); } catch (DomainException $e) { /* expected */ }
    $grant('consultations.view_internal_notes');
    $service->addNote($id, 'note', 'Private note', true);
    if (count($service->notes($id)) !== 2) throw new RuntimeException('Authorized notes missing');
    $events = $timeline->events($id);
    if (count(array_filter($events, fn($e) => $e['kind'] === 'note')) !== 2) throw new RuntimeException('Authorized timeline note events missing');
    foreach ($events as $i => $event) {
        if ($i > 0 && $events[$i - 1]['created_at'] < $event['created_at']) throw new RuntimeException('Timeline is not chronological');
        if (str_contains(json_encode($event, JSON_UNESCAPED_UNICODE), 'Private note')) throw new RuntimeException('Timeline exposed note content');
    }
    $kinds = array_column($events, 'kind');
    foreach (['status', 'followup_created', 'followup_finished', 'details_updated'] as $kind) if (!in_array($kind, $kinds, true)) throw new RuntimeException('Missing timeline event: ' . $kind);
    $db->execute('DELETE rp FROM role_permissions rp JOIN permissions p ON p.id = rp.permission_id WHERE rp.role_id = ? AND p.code = ?', [$role, 'consultations.view_internal_notes']);
    if (count($service->notes($id)) !== 1 || $service->notes($id)[0]['body'] !== 'Public recommendation') throw new RuntimeException('Internal note leaked');
    $events = $timeline->events($id);
    $visibleNoteEvents = array_values(array_filter($events, fn($e) => $e['kind'] === 'note'));
    if (count($visibleNoteEvents) !== 1 || str_contains($visibleNoteEvents[0]['label'], '(داخلی)')) throw new RuntimeException('Internal note leaked in timeline');
    $service->assign($id, $user);
    $service->assign($id, $user);
    if ((int) $db->value('SELECT COUNT(*) FROM consultation_assignment_history WHERE consultation_id = ?', [$id]) !== 1) throw new RuntimeException('Assignment history duplicate');
    if ((int) $db->value('SELECT COUNT(*) FROM notification_recipients r JOIN notifications n ON n.id = r.notification_id WHERE n.entity_type = ? AND n.entity_id = ? AND r.user_id = ? AND n.type = ?', ['consultation', $id, $user, 'consultation_assigned']) !== 1) throw new RuntimeException('Assignment notification missing or duplicated');
    $service->changeStatus($id, 'reviewing', 'Review started');
    try { $service->changeStatus($id, 'closed'); throw new RuntimeException('Missing close permission was accepted'); } catch (DomainException $e) { /* expected */ }
    $grant('consultations.close');
    $service->changeStatus($id, 'resolved');
    try { $service->changeStatus($id, 'follow_up'); throw new RuntimeException('Missing reopen permission was accepted'); } catch (DomainException $e) { /* expected */ }
    $grant('consultations.reopen');
    $service->changeStatus($id, 'follow_up');
    $service->changeStatus($id, 'closed');
    $db->update('consultation_followups', ['due_on' => today()], 'id = ?', [$otherFollowup]);
    if ($notifications->generateConsultationFollowupReminders() !== 0) throw new RuntimeException('Reminder generated for final case or completed followup');
    try { $service->assign($id, null); throw new RuntimeException('Final case assignment was modified'); } catch (InvalidArgumentException $e) { /* expected */ }
    try { $followups->create($id, 'Closed case', '1403/01/01', $user); throw new RuntimeException('Followup on final case accepted'); } catch (InvalidArgumentException $e) { /* expected */ }
    try { $samples->create($id, 'plant', '', ''); throw new RuntimeException('Sample on final case accepted'); } catch (InvalidArgumentException $e) { /* expected */ }
    try { $labService->create($id, $sampleId, $lab, 'Test', '1403/01/01'); throw new RuntimeException('Lab request on final case accepted'); } catch (InvalidArgumentException $e) { /* expected */ }
    try { $resultService->create($id, $labRequestId, 'result', null, '1403/01/01', 'Closed case'); throw new RuntimeException('Lab result on final case accepted'); } catch (InvalidArgumentException $e) { /* expected */ }
    try { $reviews->review($id, $correctionId, 'Closed case'); throw new RuntimeException('Lab review on final case accepted'); } catch (InvalidArgumentException $e) { /* expected */ }
    if ((int) $db->value('SELECT COUNT(*) FROM laboratory_results WHERE laboratory_request_id = ?', [$labRequestId]) !== 2) throw new RuntimeException('Rejected lab result persisted');
    if ((int) $db->value('SELECT COUNT(*) FROM consultation_samples WHERE consultation_id = ?', [$id]) !== 2) throw new RuntimeException('Rejected sample persisted');
    try { $service->updateDetails($id, $update); throw new RuntimeException('Final case details were modified'); } catch (InvalidArgumentException $e) { /* expected */ }
    try { $service->addNote($id, 'follow_up', 'After closure', false); throw new RuntimeException('Note added to final case'); } catch (InvalidArgumentException $e) { /* expected */ }
    if ((int) $db->value('SELECT COUNT(*) FROM consultation_notes WHERE consultation_id = ?', [$id]) !== 2) throw new RuntimeException('Rejected note was persisted');
    if ((int) $db->value('SELECT COUNT(*) FROM audit_logs WHERE entity_type = ? AND entity_id = ? AND action = ?', ['consultation', $id, 'add_note']) !== 2) throw new RuntimeException('Note audit missing or rejected operation audited');
    if ((int) $db->value('SELECT COUNT(*) FROM consultation_status_history WHERE consultation_id = ?', [$id]) !== 5) throw new RuntimeException('Incorrect status history');
    if ($db->value('SELECT status FROM consultations WHERE id = ?', [$id]) !== 'closed') throw new RuntimeException('Status not updated');
    if ((int) $db->value('SELECT COUNT(*) FROM journal_entries') !== $journalBefore) throw new RuntimeException('Status change created financial journal');
    echo "PASS: consultation creation, ownership, status permissions, history, audit and no financial entries\n";
} finally {
    if ($pdo->inTransaction()) $pdo->rollBack();
}
