<?php
declare(strict_types=1);
$root = dirname(__DIR__);
$envFile = $root . '/.env';
$lockFile = $root . '/storage/.installed';
function h(mixed $v): string { return htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
if (is_file($lockFile) || is_file($envFile)) {
    http_response_code(403);
    exit('<!doctype html><html lang="fa" dir="rtl"><meta charset="utf-8"><title>نصب قفل است</title><body style="font-family:Tahoma;padding:40px"><h2>نصب قفل است</h2><p>برای راهنمایی با مسئول سامانه تماس بگیرید؛ فایل تنظیمات و قفل نصب را حذف نکنید.</p><a href="index.php">ورود به سامانه</a></body></html>');
}
// A public web installer must never be exposed simply because configuration is
// absent. Explicitly enable it only in the server environment during a bounded,
// access-restricted installation window. Existing locks always take precedence.
if (getenv('DAYAKESHT_INSTALL_ENABLED') !== '1') {
    http_response_code(403);
    exit('<!doctype html><html lang="fa" dir="rtl"><meta charset="utf-8"><title>نصب غیرفعال است</title><body style="font-family:Tahoma;padding:40px"><h2>نصب غیرفعال است</h2><p>با مسئول سامانه تماس بگیرید.</p></body></html>');
}
$secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
session_name('dayakesht_install');
session_set_cookie_params(['httponly'=>true,'secure'=>$secure,'samesite'=>'Strict','path'=>'/']);
session_start();
if (empty($_SESSION['install_token'])) $_SESSION['install_token'] = bin2hex(random_bytes(32));
$error = null;
$envWritten = false;
$defaults = ['db_host'=>'127.0.0.1','db_port'=>'3306','db_name'=>'dayakesht_panel','db_user'=>'dayakesht_user','admin_username'=>'admin','admin_name'=>'مدیر سامانه'];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!hash_equals($_SESSION['install_token'], (string)($_POST['_token'] ?? ''))) throw new RuntimeException('توکن امنیتی نصب معتبر نیست.');
        foreach ($defaults as $key => $value) $defaults[$key] = trim((string)($_POST[$key] ?? $value));
        $password = (string)($_POST['admin_password'] ?? '');
        if (strlen($password) < 12) throw new RuntimeException('رمز مدیر باید دست‌کم ۱۲ نویسه باشد.');
        if (!preg_match('/^[a-zA-Z0-9_]+$/', $defaults['db_name'])) throw new RuntimeException('نام دیتابیس فقط می‌تواند حروف انگلیسی، عدد و زیرخط داشته باشد.');
        $dsn = "mysql:host={$defaults['db_host']};port={$defaults['db_port']};dbname={$defaults['db_name']};charset=utf8mb4";
        $pdo = new PDO($dsn, $defaults['db_user'], (string)($_POST['db_password'] ?? ''), [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
        $pdo->query('SELECT 1');
        $appUrl = trim((string)($_POST['app_url'] ?? ''));
        if (!filter_var($appUrl, FILTER_VALIDATE_URL)) throw new RuntimeException('آدرس سامانه معتبر نیست.');
        $appUrl = rtrim($appUrl, '/');
        $env = "APP_NAME=\"دایا‌کشت\"\nAPP_ENV=production\nAPP_DEBUG=false\nAPP_URL={$appUrl}\nAPP_TIMEZONE=Asia/Tehran\nAPP_KEY=" . bin2hex(random_bytes(32)) . "\nAPP_FORCE_HTTPS=" . ($secure?'true':'false') . "\n\nDB_HOST={$defaults['db_host']}\nDB_PORT={$defaults['db_port']}\nDB_DATABASE={$defaults['db_name']}\nDB_USERNAME={$defaults['db_user']}\nDB_PASSWORD=" . str_replace(["\r","\n"], '', (string)($_POST['db_password'] ?? '')) . "\nDB_CHARSET=utf8mb4\n\nSESSION_NAME=dayakesht_session\nSESSION_LIFETIME=7200\nMONEY_STORAGE=RIAL\nMONEY_DISPLAY=TOMAN\n";
        if (file_put_contents($envFile, $env, LOCK_EX) === false) throw new RuntimeException('نوشتن فایل .env ممکن نیست؛ سطح دسترسی پوشه را بررسی کنید.');
        chmod($envFile, 0640);
        $envWritten = true;
        require $root . '/bootstrap/app.php';
        $db = \Dayakesht\Core\App::db();
        $db->execute('CREATE TABLE IF NOT EXISTS migrations (migration VARCHAR(190) PRIMARY KEY, executed_at DATETIME NOT NULL) ENGINE=InnoDB');
        $files = glob($root . '/database/migrations/*.sql') ?: [];
        sort($files);
        foreach ($files as $file) {
            $sql = file_get_contents($file);
            foreach (preg_split('/;\s*(?:\r?\n|$)/', $sql) as $statement) {
                $statement = trim((string) preg_replace('/^--.*$/m', '', $statement));
                if ($statement !== '') $db->pdo()->exec($statement);
            }
            $db->insert('migrations', ['migration'=>basename($file),'executed_at'=>date('Y-m-d H:i:s')]);
        }
        require $root . '/database/seeds/seed.php';
        seed_base($db, ['name'=>$defaults['admin_name'],'username'=>$defaults['admin_username'],'email'=>trim((string)($_POST['admin_email'] ?? '')),'password'=>$password]);
        file_put_contents($lockFile, date('c'));
        $_SESSION['install_done'] = true;
        header('Location: index.php?installed=1');
        exit;
    } catch (Throwable $e) {
        if (!empty($envWritten) && !is_file($lockFile) && is_file($envFile)) unlink($envFile);
        $error = $e->getMessage();
    }
}
?><!doctype html><html lang="fa" dir="rtl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>نصب دایا‌کشت</title><link href="https://fonts.googleapis.com/css2?family=Vazirmatn:wght@400;600;800&display=swap" rel="stylesheet"><link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.rtl.min.css"><style>body{font-family:Vazirmatn,Tahoma;background:#f4f7f5}.install{max-width:850px;margin:40px auto}.brand{color:#0D4741}.btn-primary{background:#0D4741;border-color:#0D4741}</style></head><body><div class="install card shadow-sm"><div class="card-body p-4"><h1 class="h4 brand">نصب سامانه مدیریت دایا‌کشت</h1><p class="text-muted">پیش از نصب، دیتابیس MySQL خالی و کاربر دیتابیس را در cPanel بسازید. DocumentRoot باید به پوشه public اشاره کند.</p><?php if ($error): ?><div class="alert alert-danger"><?= h($error) ?></div><?php endif; ?><form method="post"><input type="hidden" name="_token" value="<?= h($_SESSION['install_token']) ?>"><h2 class="h6 mt-4">اتصال پایگاه داده</h2><div class="row g-3"><div class="col-md-4"><label class="form-label">هاست</label><input class="form-control" name="db_host" value="<?= h($defaults['db_host']) ?>" required></div><div class="col-md-2"><label class="form-label">پورت</label><input class="form-control" name="db_port" value="<?= h($defaults['db_port']) ?>" required></div><div class="col-md-3"><label class="form-label">نام دیتابیس</label><input class="form-control" name="db_name" value="<?= h($defaults['db_name']) ?>" required></div><div class="col-md-3"><label class="form-label">کاربر دیتابیس</label><input class="form-control" name="db_user" value="<?= h($defaults['db_user']) ?>" required></div><div class="col-md-6"><label class="form-label">رمز دیتابیس</label><input class="form-control" type="password" name="db_password"></div><div class="col-md-6"><label class="form-label">آدرس سامانه</label><input class="form-control" dir="ltr" name="app_url" value="https://panel.dayakesht.ir" required></div></div><h2 class="h6 mt-4">مدیر کل</h2><div class="row g-3"><div class="col-md-4"><label class="form-label">نام</label><input class="form-control" name="admin_name" value="<?= h($defaults['admin_name']) ?>" required></div><div class="col-md-4"><label class="form-label">نام کاربری</label><input class="form-control" name="admin_username" value="<?= h($defaults['admin_username']) ?>" required></div><div class="col-md-4"><label class="form-label">ایمیل</label><input class="form-control" type="email" name="admin_email"></div><div class="col-md-6"><label class="form-label">رمز عبور (حداقل ۱۲ نویسه)</label><input class="form-control" type="password" name="admin_password" minlength="12" required></div></div><button class="btn btn-primary btn-lg mt-4">نصب و ایجاد ساختار دیتابیس</button></form></div></div></body></html>
