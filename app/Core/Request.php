<?php

declare(strict_types=1);

namespace App\Core;

/**
 * HTTP request abstraction.
 */
final class Request
{
    public array $query;
    public array $post;
    public array $files;
    public array $server;
    private ?array $jsonCache = null;
    private bool $jsonParsed = false;
    /** @var array<string,string> Route parameters bound by the router. */
    public array $route = [];

    public function __construct()
    {
        $this->query = $_GET;
        $this->post = $_POST;
        $this->files = $_FILES;
        $this->server = $_SERVER;
    }

    public function method(): string
    {
        $method = strtoupper($this->server['REQUEST_METHOD'] ?? 'GET');
        // Method override via _method field for HTML forms.
        if ($method === 'POST') {
            $override = strtoupper((string)($this->post['_method'] ?? ''));
            if (in_array($override, ['PUT', 'PATCH', 'DELETE'], true)) {
                return $override;
            }
        }
        return $method;
    }

    public function path(): string
    {
        $uri = $this->server['REQUEST_URI'] ?? '/';
        $path = parse_url($uri, PHP_URL_PATH) ?: '/';
        // Strip the base directory prefix (e.g. /TIMEPULSE/public).
        $base = base_url();
        if ($base !== '' && str_starts_with($path, $base)) {
            $path = substr($path, strlen($base));
        }
        $path = '/' . ltrim($path, '/');
        if (str_ends_with($path, '/index.php')) {
            $path = substr($path, 0, -10);
            if ($path === '') {
                $path = '/';
            }
        }
        return $path === '' ? '/' : (rtrim($path, '/') ?: '/');
    }

    public function input(string $key, mixed $default = null): mixed
    {
        if (array_key_exists($key, $this->post)) {
            return $this->post[$key];
        }
        if (array_key_exists($key, $this->query)) {
            return $this->query[$key];
        }
        return $default;
    }

    public function string(string $key, string $default = ''): string
    {
        $v = $this->input($key, $default);
        return is_scalar($v) ? trim((string)$v) : $default;
    }

    public function int(string $key, int $default = 0): int
    {
        $v = $this->input($key);
        return is_numeric($v) ? (int)$v : $default;
    }

    public function float(string $key, float $default = 0.0): float
    {
        $v = $this->input($key);
        return is_numeric($v) ? (float)$v : $default;
    }

    public function bool(string $key, bool $default = false): bool
    {
        $v = $this->input($key, $default);
        if (is_bool($v)) {
            return $v;
        }
        return in_array($v, [1, '1', 'true', 'on', 'yes'], true);
    }

    public function all(): array
    {
        return array_merge($this->query, $this->post, $this->json() ?? []);
    }

    public function only(array $keys): array
    {
        $all = $this->all();
        $out = [];
        foreach ($keys as $key) {
            $out[$key] = $all[$key] ?? null;
        }
        return $out;
    }

    public function json(): ?array
    {
        if (!$this->jsonParsed) {
            $this->jsonParsed = true;
            $contentType = $this->server['CONTENT_TYPE'] ?? '';
            if (str_contains($contentType, 'application/json')) {
                $raw = file_get_contents('php://input');
                $decoded = json_decode((string)$raw, true);
                $this->jsonCache = is_array($decoded) ? $decoded : null;
            }
        }
        return $this->jsonCache;
    }

    public function isJson(): bool
    {
        return str_contains($this->server['CONTENT_TYPE'] ?? '', 'application/json')
            || str_contains($this->server['HTTP_ACCEPT'] ?? '', 'application/json');
    }

    public function wantsJson(): bool
    {
        if ($this->isJson()) {
            return true;
        }
        $accept = $this->server['HTTP_ACCEPT'] ?? '';
        return str_contains($accept, 'application/json') || str_contains($accept, '/json');
    }

    public function ip(): string
    {
        return $this->server['REMOTE_ADDR'] ?? '0.0.0.0';
    }

    public function userAgent(): string
    {
        return substr((string)($this->server['HTTP_USER_AGENT'] ?? ''), 0, 255);
    }

    public function file(string $key): ?array
    {
        $f = $this->files[$key] ?? null;
        if (is_array($f) && ($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            return $f;
        }
        return null;
    }

    public function fullUrl(): string
    {
        $scheme = (!empty($this->server['HTTPS']) && $this->server['HTTPS'] !== 'off') ? 'https' : 'http';
        $host = $this->server['HTTP_HOST'] ?? 'localhost';
        return $scheme . '://' . $host . $this->server['REQUEST_URI'];
    }

    public function csrfToken(): ?string
    {
        $token = $this->post['_token'] ?? $this->server['HTTP_X_CSRF_TOKEN'] ?? null;
        return is_string($token) ? $token : null;
    }
}
