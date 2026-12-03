<?php
declare(strict_types=1);
use Dayakesht\Core\App;
use Dayakesht\Core\Auth;
use Dayakesht\Core\Request;
use Dayakesht\Core\Router;
use Dayakesht\Core\View;
use Dayakesht\Middleware\SecurityHeaders;
$basePath = dirname(__DIR__);
if (!is_file($basePath . '/.env') && is_file(__DIR__ . '/install.php')) {
    header('Location: install.php');
    exit;
}
ini_set('display_errors', '0');
try {
    require $basePath . '/bootstrap/app.php';
} catch (Throwable $e) {
    error_log('[' . date('c') . '] Bootstrap: ' . $e->getMessage() . "\n", 3, $basePath . '/storage/logs/app.log');
    http_response_code(500);
    echo '<!doctype html><html lang="fa" dir="rtl"><meta charset="utf-8"><title>خطای راه‌اندازی</title><body style="font-family:Tahoma;padding:40px"><h2>سامانه راه‌اندازی نشد</h2><p>اتصال به پایگاه داده یا بارگذاری تنظیمات ناموفق بود. تنظیمات .env و دسترسی‌های هاست را بررسی کنید.</p></body></html>';
    exit;
}
if (isset($_GET['installed'])) {
    flash('success', 'نصب با موفقیت انجام شد. با حساب مدیر وارد شوید.');
}


SecurityHeaders::send();
if (config('app.force_https')) {
    $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    if (!$secure && PHP_SAPI !== 'cli') {
        header('Location: https://' . ($_SERVER['HTTP_HOST'] ?? 'panel.dayakesht.ir') . ($_SERVER['REQUEST_URI'] ?? '/'), true, 301);
        exit;
    }
}
if (Auth::check()) {
    $lifetime = (int) env('SESSION_LIFETIME', 7200);
    if (isset($_SESSION['last_activity']) && time() - $_SESSION['last_activity'] > $lifetime) {
        Auth::logout();
        session_start();
        flash('error', 'نشست شما به پایان رسید؛ دوباره وارد شوید.');
        redirect('login');
    }
    $_SESSION['last_activity'] = time();
}
$router = new Router();
require $basePath . '/routes/web.php';
try {
    $router->dispatch(new Request());
} catch (Throwable $e) {
    if (App::db()->pdo()->inTransaction()) {
        App::db()->pdo()->rollBack();
    }
    $errorId = date('Ymd-His') . '-' . bin2hex(random_bytes(3));
    $line = sprintf("[%s] %s | %s in %s:%d\n%s\n", $errorId, $e->getMessage(), get_class($e), $e->getFile(), $e->getLine(), $e->getTraceAsString());
    error_log($line, 3, $basePath . '/storage/logs/app.log');
    http_response_code(500);
    if (config('app.debug')) {
        echo '<pre dir="ltr">' . htmlspecialchars($line, ENT_QUOTES, 'UTF-8') . '</pre>';
    } else {
        View::render('errors/500', ['title' => 'خطا'], null);
    }
}
