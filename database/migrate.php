<?php
require dirname(__DIR__) . '/bootstrap/cli.php';

use Dayakesht\Core\App;

$db = App::db();
$db->execute('CREATE TABLE IF NOT EXISTS migrations (migration VARCHAR(190) PRIMARY KEY, executed_at DATETIME NOT NULL) ENGINE=InnoDB');
$files = glob(dirname(__DIR__) . '/database/migrations/*.sql') ?: [];
sort($files);
foreach ($files as $file) {
    $name = basename($file);
    if ($db->value('SELECT migration FROM migrations WHERE migration = ?', [$name])) {
        continue;
    }
    $sql = file_get_contents($file);
    foreach (preg_split('/;\s*(?:\r?\n|$)/', $sql) as $statement) {
        $statement = trim((string) preg_replace('/^--.*$/m', '', $statement));
        if ($statement !== '') {
            $db->pdo()->exec($statement);
        }
    }
    $db->insert('migrations', ['migration' => $name, 'executed_at' => date('Y-m-d H:i:s')]);
    echo "Executed: $name\n";
}
$admin = null;
if (PHP_SAPI === 'cli') {
    $options = getopt('', ['admin-name::', 'admin-username::', 'admin-email::', 'admin-password::']);
    if (!empty($options['admin-password'])) {
        if (strlen($options['admin-password']) < 12) {
            fwrite(STDERR, "Admin password must be at least 12 characters.\n");
            exit(1);
        }
        $admin = [
            'name' => $options['admin-name'] ?? 'مدیر سامانه',
            'username' => $options['admin-username'] ?? 'admin',
            'email' => $options['admin-email'] ?? '',
            'password' => $options['admin-password'],
        ];
    }
}
require __DIR__ . '/seeds/seed.php';
seed_base($db, $admin);
echo "Seed completed.\n";
