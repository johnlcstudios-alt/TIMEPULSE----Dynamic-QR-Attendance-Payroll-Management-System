<?php

declare(strict_types=1);

namespace App\Core;

/**
 * HTTP response abstraction with JSON, redirect and download helpers.
 */
final class Response
{
    public function __construct(
        public int $status = 200,
        public string $body = '',
        public array $headers = []
    ) {
    }

    public static function json(mixed $data, int $status = 200): self
    {
        $payload = json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        return new self($status, $payload === false ? '{}' : $payload, ['Content-Type: application/json; charset=utf-8']);
    }

    public static function api(bool $success, string $message = '', mixed $data = null, mixed $errors = null, int $status = 200): self
    {
        $body = ['success' => $success, 'message' => $message];
        if ($data !== null) {
            $body['data'] = $data;
        }
        if ($errors !== null) {
            $body['errors'] = $errors;
        }
        return self::json($body, $status);
    }

    public static function html(string $body, int $status = 200): self
    {
        return new self($status, $body, ['Content-Type: text/html; charset=utf-8']);
    }

    public static function redirect(string $to, int $status = 302): self
    {
        return new self($status, '', ['Location: ' . $to]);
    }

    public static function download(string $content, string $filename, string $mime = 'application/octet-stream'): self
    {
        return new self(200, $content, [
            'Content-Type: ' . $mime,
            'Content-Disposition: attachment; filename="' . str_replace('"', '', $filename) . '"',
            'Content-Length: ' . strlen($content),
            'Cache-Control: private, max-age=0, must-revalidate',
        ]);
    }

    public static function noContent(): self
    {
        return new self(204, '');
    }

    public function send(): void
    {
        http_response_code($this->status);
        foreach ($this->headers as $header) {
            header($header);
        }
        // Security headers on every response.
        if (!headers_sent()) {
            header('X-Content-Type-Options: nosniff');
            header('X-Frame-Options: SAMEORIGIN');
            header('Referrer-Policy: same-origin');
        }
        echo $this->body;
    }
}
