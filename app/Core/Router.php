<?php
namespace Dayakesht\Core;

use RuntimeException;

final class Router
{
    private array $routes = [];

    public function add(string $method, string $path, array|callable $action, ?string $permission = null, bool $auth = true): void
    {
        $this->routes[] = compact('method', 'path', 'action', 'permission', 'auth');
    }

    public function get(string $path, array|callable $action, ?string $permission = null, bool $auth = true): void
    {
        $this->add('GET', $path, $action, $permission, $auth);
    }

    public function post(string $path, array|callable $action, ?string $permission = null, bool $auth = true): void
    {
        $this->add('POST', $path, $action, $permission, $auth);
    }

    public function dispatch(Request $request): void
    {
        $path = $request->path();
        $method = $request->method();
        foreach ($this->routes as $route) {
            if ($route['method'] !== $method) {
                continue;
            }
            $pattern = preg_replace('#\{([a-zA-Z_]+)\}#', '(?P<$1>[^/]+)', $route['path']);
            if (!preg_match('#^' . $pattern . '$#u', $path, $matches)) {
                continue;
            }
            if ($route['auth'] && !Auth::check()) {
                flash('error', 'برای ادامه ابتدا وارد شوید.');
                redirect('login');
            }
            if ($route['permission'] && !Auth::can($route['permission'])) {
                http_response_code(403);
                View::render('errors/403', ['title' => 'عدم دسترسی']);
                return;
            }
            if (!in_array($method, ['GET', 'HEAD'], true) && !Csrf::verify()) {
                http_response_code(419);
                View::render('errors/419', ['title' => 'نشست منقضی شده']);
                return;
            }
            $params = array_filter($matches, 'is_string', ARRAY_FILTER_USE_KEY);
            $request->setRouteParams($params);
            $action = $route['action'];
            if (is_callable($action)) {
                $action($request);
                return;
            }
            [$class, $methodName] = $action;
            $controller = new $class();
            $controller->{$methodName}(...array_values($params));
            return;
        }
        http_response_code(404);
        View::render('errors/404', ['title' => 'صفحه یافت نشد']);
    }
}
