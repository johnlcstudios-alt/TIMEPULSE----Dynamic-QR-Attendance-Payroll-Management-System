<?php

declare(strict_types=1);

namespace App\Core;

use App\Core\Exceptions\NotFoundException;
use App\Core\Exceptions\ValidationException;

/**
 * Base controller: view rendering, JSON responses, tenant-scoped lookups.
 */
abstract class Controller
{
    protected function view(string $template, array $data = [], ?string $layout = null): Response
    {
        $portal = Portal::current();
        $layout = $layout ?? ($portal === 'kiosk' ? 'layouts.kiosk' : 'layouts.portal');
        $html = View::render($template, $data, $layout);
        return Response::html($html);
    }

    protected function json(mixed $data, int $status = 200): Response
    {
        return Response::json($data, $status);
    }

    protected function apiSuccess(string $message = '', mixed $data = null, int $status = 200): Response
    {
        return Response::api(true, $message, $data, null, $status);
    }

    protected function apiError(string $message, mixed $errors = null, int $status = 400): Response
    {
        return Response::api(false, $message, null, $errors, $status);
    }

    protected function redirect(string $to): Response
    {
        return Response::redirect(url($to));
    }

    protected function back(): Response
    {
        $referer = $_SERVER['HTTP_REFERER'] ?? '/';
        return Response::redirect($referer);
    }

    protected function withSuccess(string $message, string $to): Response
    {
        Session::flash('success', $message);
        return Response::redirect(url($to));
    }

    protected function withError(string $message, string $to): Response
    {
        Session::flash('error', $message);
        return Response::redirect(url($to));
    }

    /**
     * Validate input or throw ValidationException (handled globally).
     */
    protected function validate(Request $request, array $rules, array $labels = []): array
    {
        $data = $request->all();
        $validator = Validator::make($data, $rules, $labels);
        if ($validator->fails()) {
            throw new ValidationException($validator->errors(), $validator->firstError() ?? 'Validation failed.');
        }
        return $data;
    }

    /** Tenant-owned fetch helper. */
    protected function findOwned(string $table, int $id, string $what = 'resource'): array
    {
        return TenantContext::findOwned($table, $id, $what);
    }

    /** Org id, requiring an authenticated organization context. */
    protected function orgId(): int
    {
        return TenantContext::requireOrganizationId();
    }

    protected function notFound(string $what = 'resource'): never
    {
        throw new NotFoundException(ucfirst($what) . ' not found.');
    }
}
