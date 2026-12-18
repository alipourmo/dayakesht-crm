<?php
declare(strict_types=1);
require __DIR__ . '/test_db.php';
if (getenv('GITHUB_ACTIONS') !== 'true') throw new RuntimeException('Disposable CI only');
$service = new \Dayakesht\Services\NotificationService();
if (($argv[1] ?? '') === 'worker') {
    // Establish a stale snapshot before the other worker commits.
    $db->pdo()->beginTransaction();
    $db->value('SELECT COUNT(*) FROM notifications');
    echo "READY\n"; flush();
    if (trim((string) fgets(STDIN)) !== 'GO') throw new RuntimeException('Worker not released');
    try {
        $service->generateCheckReminders();
        $db->pdo()->commit();
        echo "OK\n";
    } catch (Throwable $e) {
        if ($db->pdo()->inTransaction()) $db->pdo()->rollBack();
        throw $e;
    }
    exit;
}
$party = $db->insert('parties', ['name' => 'Reminder race test', 'created_at' => now()]);
$date = today();
$check = $db->insert('checks', ['type' => 'received', 'number' => 'race-' . bin2hex(random_bytes(6)), 'amount' => 1000, 'due_date' => $date, 'party_id' => $party, 'status' => 'registered', 'created_at' => now()]);
$key = "check-reminder:$check:$date:0";
$workers = [];
try {
    // The default day list includes zero in the unseeded isolated CI database.
    for ($i = 0; $i < 2; $i++) {
        $process = proc_open([PHP_BINARY, __FILE__, 'worker'], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        if (!is_resource($process)) throw new RuntimeException('Worker start failed');
        stream_set_timeout($pipes[1], 40);
        $workers[] = ['proc' => $process, 'pipes' => $pipes];
    }
    foreach ($workers as $worker) if (trim((string) fgets($worker['pipes'][1])) !== 'READY') throw new RuntimeException('Worker not ready');
    // Commit one worker while the other retains its old snapshot.
    foreach ($workers as &$worker) {
        fwrite($worker['pipes'][0], "GO\n"); fclose($worker['pipes'][0]);
        $out = trim((string) stream_get_contents($worker['pipes'][1]));
        $err = stream_get_contents($worker['pipes'][2]);
        fclose($worker['pipes'][1]); fclose($worker['pipes'][2]);
        $exit = proc_close($worker['proc']); $worker['proc'] = null;
        if ($exit !== 0 || $out !== 'OK') throw new RuntimeException("Reminder worker failed: $out $err");
    }
    unset($worker);
    if ((int) $db->value('SELECT COUNT(*) FROM notifications WHERE event_key=?', [$key]) !== 1) throw new RuntimeException('Stale reminder duplicated or missing');
    if ((int) $db->value('SELECT COUNT(*) FROM notification_logs l JOIN notifications n ON n.id=l.notification_id WHERE n.event_key=?', [$key]) !== 1) throw new RuntimeException('Reminder log missing or duplicated');
    echo "PASS: stale reminder snapshot produces one complete notification\n";
} finally {
    foreach ($workers as $worker) if (is_resource($worker['proc'])) { proc_terminate($worker['proc']); proc_close($worker['proc']); }
    $db->execute('DELETE FROM notifications WHERE event_key=?', [$key]);
    $db->execute('DELETE FROM checks WHERE id=?', [$check]);
    $db->execute('DELETE FROM parties WHERE id=?', [$party]);
}
