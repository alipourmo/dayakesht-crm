<?php
namespace Dayakesht\Controllers;

use Dayakesht\Core\App;
use Dayakesht\Core\Auth;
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
}
