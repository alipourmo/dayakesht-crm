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
} finally {
    foreach ([$link ?? null, $outsideLink ?? null, $unrelated ?? null, $outside ?? null] as $fixture) {
        if ($fixture !== null && (is_link($fixture) || is_file($fixture))) unlink($fixture);
    }
    foreach ($files as $file) {
        if (is_file($file)) unlink($file);
    }
}
