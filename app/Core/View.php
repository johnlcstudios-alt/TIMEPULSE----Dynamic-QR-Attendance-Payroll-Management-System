<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Lightweight PHP view renderer with layouts and sections.
 * Views are plain PHP templates; always escape output with e().
 */
final class View
{
    private static array $shared = [];

    public static function share(string $key, mixed $value): void
    {
        self::$shared[$key] = $value;
    }

    public static function shared(): array
    {
        return self::$shared;
    }

    /**
     * Render a view to a string.
     *
     * @param array $data Variables extracted into the template scope.
     */
    public static function render(string $view, array $data = [], ?string $layout = null): string
    {
        $content = self::renderPartial($view, $data);

        if ($layout !== null) {
            return self::renderPartial($layout, array_merge($data, ['content' => $content]));
        }
        return $content;
    }

    public static function renderPartial(string $view, array $data = []): string
    {
        $file = BASE_PATH . '/resources/views/' . str_replace('.', '/', $view) . '.php';
        if (!is_file($file)) {
            throw new \RuntimeException("View not found: {$view} ({$file})");
        }
        extract(array_merge(self::$shared, $data), EXTR_SKIP);
        ob_start();
        try {
            include $file;
        } catch (\Throwable $e) {
            ob_end_clean();
            throw $e;
        }
        return (string)ob_get_clean();
    }

    /**
     * Render an email template (resources/views/email/*).
     */
    public static function email(string $template, array $data = []): string
    {
        return self::renderPartial('email.' . $template, $data);
    }

    /**
     * Render an error page (used by the exception handler).
     */
    public static function error(int $code, string $title, string $message): string
    {
        $portal = \App\Core\Portal::current();
        $layoutFile = BASE_PATH . '/resources/views/layouts/' . $portal . '.php';
        if (is_file($layoutFile)) {
            try {
                return self::render('errors.generic', ['code' => $code, 'title' => $title, 'message' => $message], 'layouts.' . $portal);
            } catch (\Throwable) {
                // fall through to standalone page
            }
        }
        return self::render('errors.standalone', ['code' => $code, 'title' => $title, 'message' => $message]);
    }
}
