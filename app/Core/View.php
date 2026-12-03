<?php
namespace Dayakesht\Core;

final class View
{
    public static function render(string $view, array $data = [], ?string $layout = 'app'): void
    {
        extract($data, EXTR_SKIP);
        $viewFile = dirname(__DIR__) . '/Views/' . $view . '.php';
        if (!is_file($viewFile)) {
            throw new \RuntimeException('View not found: ' . $view);
        }
        ob_start();
        require $viewFile;
        $content = ob_get_clean();
        if ($layout === null) {
            echo $content;
            return;
        }
        require dirname(__DIR__) . '/Views/layouts/' . $layout . '.php';
    }
}
