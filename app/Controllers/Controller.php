<?php
namespace Dayakesht\Controllers;

use Dayakesht\Core\App;
use Dayakesht\Core\Auth;
use Dayakesht\Core\Jalali;
use Dayakesht\Core\View;

abstract class Controller
{
    protected function view(string $view, array $data = [], ?string $layout = 'app'): void
    {
        View::render($view, $data + ['currentUser' => Auth::user()], $layout);
    }

    protected function db(): \Dayakesht\Core\Database
    {
        return App::db();
    }

    protected function back(string $fallback = '/'): never
    {
        $referer = (string) ($_SERVER['HTTP_REFERER'] ?? '');
        $base = rtrim((string) config('app.url'), '/');
        if ($referer !== '' && $base !== '' && str_starts_with($referer, $base)) {
            $path = parse_url($referer, PHP_URL_PATH) ?: '/';
            $query = parse_url($referer, PHP_URL_QUERY);
            header('Location: ' . $path . ($query ? '?' . $query : ''));
            exit;
        }
        if ($referer !== '' && !str_starts_with($referer, 'http')) {
            header('Location: ' . $referer);
            exit;
        }
        header('Location: ' . url($fallback));
        exit;
    }

    protected function success(string $message, string $path): never
    {
        flash('success', $message);
        redirect($path);
    }

    protected function fail(string $message, string $path): never
    {
        flash('error', $message);
        $_SESSION['_old'] = $_POST;
        redirect($path);
    }

    protected function validate(array $data, array $rules): array
    {
        $errors = [];
        foreach ($rules as $field => $ruleSet) {
            $value = $data[$field] ?? null;
            foreach (explode('|', $ruleSet) as $rule) {
                [$name, $parameter] = array_pad(explode(':', $rule, 2), 2, null);
                if ($name === 'required' && ($value === null || $value === '' || $value === [])) {
                    $errors[$field] = 'این فیلد الزامی است.';
                    break;
                }
                if ($value === null || $value === '') {
                    continue;
                }
                if ($name === 'numeric' && !is_numeric(en_number((string) $value))) {
                    $errors[$field] = 'مقدار عددی معتبر وارد کنید.';
                } elseif ($name === 'min' && (float) en_number((string) $value) < (float) $parameter) {
                    $errors[$field] = 'مقدار کمتر از حد مجاز است.';
                } elseif ($name === 'max' && mb_strlen((string) $value) > (int) $parameter) {
                    $errors[$field] = 'طول مقدار بیش از حد مجاز است.';
                } elseif ($name === 'email' && !filter_var($value, FILTER_VALIDATE_EMAIL)) {
                    $errors[$field] = 'ایمیل معتبر وارد کنید.';
                }
            }
        }
        if ($errors) {
            $_SESSION['_old'] = $data;
            $_SESSION['_errors'] = $errors;
            $this->back();
        }
        return $data;
    }

    protected function errors(): array
    {
        $errors = $_SESSION['_errors'] ?? [];
        unset($_SESSION['_errors']);
        return $errors;
    }

    protected function paymentDate(mixed $value, string $label, bool $required): ?string
    {
        if (!is_string($value)) throw new \InvalidArgumentException("$label شمسی معتبر نیست.");
        if (trim($value) === '' && !$required) return null;
        $parsed = Jalali::parse($value);
        if (!$parsed || !preg_match('/^\d{4}-\d{2}-\d{2} /', $parsed) || (int) substr($parsed, 0, 4) < 1000) throw new \InvalidArgumentException("$label شمسی معتبر نیست.");
        return substr($parsed, 0, 10);
    }

    protected function paymentMoney(mixed $value, string $label, bool $required): int
    {
        if (!is_string($value)) throw new \InvalidArgumentException("$label معتبر نیست.");
        if (trim($value) === '') {
            if ($required) throw new \InvalidArgumentException("$label الزامی است.");
            return 0;
        }
        $normalized = str_replace(',', '', en_number($value));
        if ($normalized === '' || !is_numeric($normalized) || str_starts_with($normalized, '-')) throw new \InvalidArgumentException("$label معتبر نیست.");
        $rials = to_rial($value);
        // Non-zero allocations below half a rial must not disappear silently.
        $mantissa = preg_split('/[eE]/', $normalized, 2)[0];
        if ($rials === 0 && preg_match('/[1-9]/', $mantissa)) throw new \InvalidArgumentException("$label کمتر از حد قابل ثبت است.");
        if ($required && $rials <= 0) throw new \InvalidArgumentException("$label باید بیشتر از صفر باشد.");
        return $rials;
    }

    protected function claimRequest(string $route): string|false
    {
        $key = $_POST['request_key'] ?? null;
        if (!is_string($key) || !preg_match('/\A[a-f0-9]{40}\z/D', $key)) throw new \InvalidArgumentException('شناسه درخواست معتبر نیست؛ فرم جدید را باز کنید.');
        try {
            $this->db()->insert('idempotency_keys', ['user_id' => Auth::id(), 'request_key' => $key, 'route' => $route, 'created_at' => now()]);
            return $key;
        } catch (\PDOException $e) {
            if (($e->errorInfo[1] ?? null) === 1062) return false;
            throw $e;
        }
    }
}
