<?php
namespace Dayakesht\Controllers;

use Dayakesht\Core\App;
use Dayakesht\Core\Auth;
use Dayakesht\Core\Csrf;
use Dayakesht\Services\AuditService;

final class AuthController extends Controller
{
    public function showLogin(): void
    {
        if (Auth::check()) redirect('/');
        $this->view('auth/login', ['title' => 'ورود به سامانه'], null);
    }

    public function login(): void
    {
        $db = App::db();
        $username = trim((string) ($_POST['username'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');
        $ip = substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);
        if ($username === '' || $password === '') {
            $this->fail('نام کاربری و رمز عبور را وارد کنید.', 'login');
        }
        $recentFailures = (int) $db->value('SELECT COUNT(*) FROM login_attempts WHERE username=? AND ip_address=? AND successful=0 AND attempted_at >= DATE_SUB(NOW(), INTERVAL 15 MINUTE)', [$username, $ip]);
        if ($recentFailures >= 5) {
            $this->fail('به دلیل تلاش‌های ناموفق زیاد، ۱۵ دقیقه بعد دوباره تلاش کنید.', 'login');
        }
        if (!Auth::attempt($username, $password, $ip)) {
            $db->insert('login_attempts', ['username' => $username, 'ip_address' => $ip, 'successful' => 0, 'attempted_at' => now()]);
            $this->fail('نام کاربری یا رمز عبور اشتباه است.', 'login');
        }
        $db->insert('login_attempts', ['username' => $username, 'ip_address' => $ip, 'successful' => 1, 'attempted_at' => now()]);
        Csrf::rotate();
        (new AuditService())->log('login', 'user', Auth::id(), null, null, 'ورود به سامانه');
        unset($_SESSION['_old']);
        redirect('/');
    }

    public function logout(): void
    {
        (new AuditService())->log('logout', 'user', Auth::id(), null, null, 'خروج از سامانه');
        Auth::logout();
        redirect('login');
    }
}
