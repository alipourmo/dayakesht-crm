<?php
declare(strict_types=1);
// Destructive test: test_db.php requires an explicitly marked disposable local DB.
require __DIR__ . '/test_db.php';

use Dayakesht\Services\BackupService;

$tag = bin2hex(random_bytes(8));
$original = 'backup-original-' . $tag;
$modified = 'backup-modified-' . $tag;
$party = $db->insert('parties', ['name' => $original, 'created_at' => now()]);
$backup = new BackupService();
$files = [];
try {
    $snapshot = $backup->create();
    $files[] = $snapshot;
    if (!is_file($snapshot) || filesize($snapshot) === 0) throw new RuntimeException('Backup file is empty');
    if ((fileperms($snapshot) & 0777) !== 0640) throw new RuntimeException('Backup file permissions incorrect');
    if (is_file(dirname($snapshot) . '/.' . basename($snapshot) . '.part')) throw new RuntimeException('Backup partial file left after success');
    if (!in_array($snapshot, $backup->files(), true) || $backup->pathFor(basename($snapshot)) !== realpath($snapshot)) throw new RuntimeException('Completed backup not listed or selectable');
    $unrelated = dirname($snapshot) . '/private-' . $tag . '.sql';
    $link = dirname($snapshot) . '/dayakesht-link-' . $tag . '.sql';
    $outside = dirname(dirname($snapshot)) . '/backup-test-private-' . $tag;
    $outsideLink = dirname($snapshot) . '/dayakesht-outside-' . $tag . '.sql';
    if (file_put_contents($unrelated, 'not a backup') === false || file_put_contents($outside, 'private') === false || !symlink($snapshot, $link) || !symlink($outside, $outsideLink)) throw new RuntimeException('Could not prepare backup path fixtures');
    foreach ([basename($unrelated), '../' . basename($snapshot), 'dayakesht-missing.sql', basename($link), basename($outsideLink), basename($snapshot) . "\0.sql"] as $invalid) {
        try { $backup->pathFor($invalid); throw new RuntimeException('Unexpected backup path accepted'); }
        catch (RuntimeException $e) { if ($e->getMessage() === 'Unexpected backup path accepted') throw $e; }
    }
    if (in_array($link, $backup->files(), true) || in_array($outsideLink, $backup->files(), true)) throw new RuntimeException('Symlink appeared in backup listing');
    $db->update('parties', ['name' => $modified], 'id = ?', [$party]);
    if ($db->value('SELECT name FROM parties WHERE id = ?', [$party]) !== $modified) throw new RuntimeException('Fixture update failed');
    // Restore drops tables. This is allowed only on the disposable CI database.
    $preRestore = $backup->restore($snapshot, 'بازیابی');
    $files[] = $preRestore;
    $row = $db->one('SELECT name, display_name FROM parties WHERE id = ?', [$party]);
    if (!$row || $row['name'] !== $original || $row['display_name'] !== $original) {
        throw new RuntimeException('Restore failed to recover data or generated column');
    }
    if ((int) $db->value('SELECT COUNT(*) FROM migrations') < 1) throw new RuntimeException('Migration history not restored');
    echo "PASS: database backup and restore recovered data, generated column and migration history\n";
    echo "PASS: restore created a pre-restore backup\n";

    // MySQL DDL is not transactional. Force a failure after an autocommitted
    // change to check that the warning is truthful and the session is restored.
    $broken = dirname($snapshot) . '/uploaded-broken-' . $tag . '.sql';
    $brokenSql = "-- DAYAKESHT BACKUP\nSET FOREIGN_KEY_CHECKS=0;\nUPDATE parties SET name='partial-restore-fixture' WHERE id=" . $party . ";\nTHIS IS INVALID SQL;\n";
    if (file_put_contents($broken, $brokenSql) === false) throw new RuntimeException('Could not create failing restore fixture');
    foreach ([1, 0] as $originalChecks) {
        $db->pdo()->exec('SET SESSION FOREIGN_KEY_CHECKS=' . $originalChecks);
        $before = $backup->files();
        $failure = null;
        try { $backup->restore($broken, 'بازیابی'); } catch (RuntimeException $e) { $failure = $e; }
        $created = array_values(array_diff($backup->files(), $before));
        foreach ($created as $createdFile) $files[] = $createdFile;
        if (!$failure || !str_contains($failure->getMessage(), 'ممکن است بخشی از داده‌ها تغییر کرده باشد') || count($created) !== 1 || !str_contains($failure->getMessage(), basename($created[0]))) throw new RuntimeException('Partial restore was not reported with its pre-restore backup');
        if ((int) $db->value('SELECT @@SESSION.FOREIGN_KEY_CHECKS') !== $originalChecks) throw new RuntimeException('Foreign key checks were not restored after failure');
        if ($db->value('SELECT name FROM parties WHERE id = ?', [$party]) !== 'partial-restore-fixture') throw new RuntimeException('Failed restore test did not demonstrate partial changes');
    }
    // Successful restore also returns a disabled original session to disabled,
    // despite the dump itself ending by enabling foreign key checks.
    $preRestoreDisabled = $backup->restore($snapshot, 'بازیابی');
    $files[] = $preRestoreDisabled;
    if ((int) $db->value('SELECT @@SESSION.FOREIGN_KEY_CHECKS') !== 0 || $db->value('SELECT name FROM parties WHERE id = ?', [$party]) !== $original) throw new RuntimeException('Successful restore did not retain previous check setting or restore data');
    $db->pdo()->exec('SET SESSION FOREIGN_KEY_CHECKS=1');
    echo "PASS: failed and successful restores preserve session foreign-key checks; partial failures are reported\n";
} finally {
    $db->pdo()->exec('SET SESSION FOREIGN_KEY_CHECKS=1');
    foreach ([$broken ?? null, $link ?? null, $outsideLink ?? null, $unrelated ?? null, $outside ?? null] as $fixture) {
        if ($fixture !== null && (is_link($fixture) || is_file($fixture))) unlink($fixture);
    }
    foreach ($files as $file) {
        if (is_file($file)) unlink($file);
    }
}
