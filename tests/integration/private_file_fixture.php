<?php
declare(strict_types=1);
require __DIR__ . '/test_db.php';
if (getenv('GITHUB_ACTIONS') !== 'true') { fwrite(STDERR, "Refusing: disposable CI only.\n"); exit(2); }
$rows = $db->select("SELECT a.stored_name FROM attachments a JOIN consultations c ON c.id = a.entity_id WHERE a.entity_type = 'consultation' AND c.code LIKE 'HTTP-new-%' AND a.original_name = 'valid.png'");
if (count($rows) !== 1 || !preg_match('/\A[0-9]{4}\/[0-9]{2}\/[a-f0-9]{40}\.png\z/D', $rows[0]['stored_name'])) throw new RuntimeException('Expected disposable uploaded PNG not found');
echo json_encode($rows[0], JSON_THROW_ON_ERROR);
