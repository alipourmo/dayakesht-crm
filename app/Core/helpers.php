<?php
use Dayakesht\Core\Jalali;

function env(string $key, mixed $default = null): mixed
{
    $value = $_ENV[$key] ?? getenv($key);
    return $value === false || $value === null ? $default : $value;
}

function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function config(string $key, mixed $default = null): mixed
{
    return \Dayakesht\Core\App::config($key, $default);
}

function url(string $path = ''): string
{
    $base = rtrim((string) config('app.url'), '/');
    return $base . '/' . ltrim($path, '/');
}

function asset(string $path): string
{
    return url('assets/' . ltrim($path, '/'));
}

function redirect(string $path): never
{
    header('Location: ' . url($path));
    exit;
}

function flash(string $key, ?string $value = null): ?string
{
    if ($value !== null) {
        $_SESSION['_flash'][$key] = $value;
        return null;
    }
    $value = $_SESSION['_flash'][$key] ?? null;
    unset($_SESSION['_flash'][$key]);
    return $value;
}

function old(string $key, mixed $default = ''): mixed
{
    return $_SESSION['_old'][$key] ?? $default;
}

function csrf_token(): string
{
    return \Dayakesht\Core\Csrf::token();
}

function csrf_field(): string
{
    return '<input type="hidden" name="_token" value="' . e(csrf_token()) . '">';
}

function method_field(string $method): string
{
    return '<input type="hidden" name="_method" value="' . e($method) . '">';
}

function fa_number(mixed $value): string
{
    return strtr((string) $value, ['0' => '۰', '1' => '۱', '2' => '۲', '3' => '۳', '4' => '۴', '5' => '۵', '6' => '۶', '7' => '۷', '8' => '۸', '9' => '۹']);
}

function en_number(string $value): string
{
    return strtr(str_replace(['٬', '،', ' '], ['', '', ''], trim($value)), [
        '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
        '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
        '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
        '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
    ]);
}

function money(int|string|null $rials, bool $withUnit = true): string
{
    // Format the integer digits as strings: number_format converts to float and
    // would lose precision for large balances.
    $parts = explode('.', money_input($rials), 2);
    $formatted = preg_replace('/\B(?=(?:\d{3})+(?!\d))/', '،', $parts[0]);
    if (isset($parts[1])) $formatted .= '.' . $parts[1];
    return $withUnit ? $formatted . ' تومان' : $formatted;
}

function money_input(int|string|null $rials): string
{
    $value = (string) (int) ($rials ?? 0);
    $negative = str_starts_with($value, '-');
    $digits = $negative ? substr($value, 1) : $value;
    $whole = strlen($digits) > 1 ? substr($digits, 0, -1) : '0';
    $fraction = substr($digits, -1);
    return ($negative ? '-' : '') . $whole . ($fraction === '0' ? '' : '.' . $fraction);
}

function to_rial(mixed $toman): int
{
    $normalized = en_number((string) $toman);
    $normalized = str_replace([',', '٬'], '', $normalized);
    if ($normalized === '' || !is_numeric($normalized)) {
        return 0;
    }
    // Preserve the existing half-away-from-zero rule without a float round-trip.
    // Overflow is rejected rather than silently producing a wrong ledger amount.
    return \Dayakesht\Services\ExactRialMath::tomanToRialsRounded($normalized);
}

function jalali_date(?string $dateTime, bool $withTime = false): string
{
    if (!$dateTime) {
        return '—';
    }
    try {
        $date = new DateTimeImmutable($dateTime, new DateTimeZone(config('app.timezone', 'Asia/Tehran')));
        return Jalali::format($date, $withTime);
    } catch (Throwable) {
        return '—';
    }
}

function now(): string
{
    return (new DateTimeImmutable('now', new DateTimeZone(config('app.timezone', 'Asia/Tehran'))))->format('Y-m-d H:i:s');
}

function today(): string
{
    return substr(now(), 0, 10);
}

function date_only(?string $dateTime): ?string
{
    return $dateTime ? substr($dateTime, 0, 10) : null;
}

function status_badge(string $status): string
{
    $map = [
        'draft' => ['secondary', 'پیش‌نویس'], 'issued' => ['primary', 'صادر شده'],
        'partial' => ['warning', 'پرداخت جزئی'], 'paid' => ['success', 'تسویه شده'],
        'cancelled' => ['danger', 'لغو شده'], 'posted' => ['success', 'قطعی'],
        'active' => ['success', 'فعال'], 'inactive' => ['secondary', 'غیرفعال'],
        'pending' => ['warning', 'در انتظار'], 'cleared' => ['success', 'وصول شده'],
        'bounced' => ['danger', 'برگشتی'], 'registered' => ['info', 'ثبت شده'],
        'calculated' => ['info', 'محاسبه شده'], 'eligible' => ['primary', 'واجد پرداخت'],
        'approved' => ['warning', 'تأیید شده'], 'reversed' => ['dark', 'معکوس'], 'void' => ['danger', 'باطل'], 'transferred' => ['info', 'انتقال شده'], 'returned' => ['dark', 'عودت شده'],
    ];
    [$class, $label] = $map[$status] ?? ['secondary', $status];
    return '<span class="badge text-bg-' . $class . '">' . e($label) . '</span>';
}

function selected(mixed $a, mixed $b): string
{
    return (string) $a === (string) $b ? 'selected' : '';
}

function checked(mixed $a): string
{
    return $a ? 'checked' : '';
}

function paginate_meta(int $total, int $page, int $perPage): array
{
    $pages = max(1, (int) ceil($total / $perPage));
    $page = min(max(1, $page), $pages);
    return ['page' => $page, 'pages' => $pages, 'offset' => ($page - 1) * $perPage, 'limit' => $perPage, 'total' => $total];
}

function pagination(array $meta, string $path): string
{
    if ($meta['pages'] <= 1) {
        return '';
    }
    $html = '<nav><ul class="pagination pagination-sm mb-0">';
    for ($i = 1; $i <= $meta['pages']; $i++) {
        $active = $i === $meta['page'] ? ' active' : '';
        $query = $_GET;
        $query['page'] = $i;
        $html .= '<li class="page-item' . $active . '"><a class="page-link" href="' . e(url($path) . '?' . http_build_query($query)) . '">' . fa_number($i) . '</a></li>';
    }
    return $html . '</ul></nav>';
}
