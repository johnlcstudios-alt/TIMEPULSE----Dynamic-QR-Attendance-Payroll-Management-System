<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Application kernel: boots environment, loads routes, runs the middleware
 * pipeline and dispatches to controllers.
 */
final class Application
{
    private Router $router;

    public function __construct(private readonly string $basePath)
    {
        Env::load($basePath);
        define('BASE_PATH', $this->basePath);
        error_reporting(Env::bool('APP_DEBUG', false) ? E_ALL : E_ALL & ~E_DEPRECATED & ~E_NOTICE);
        ini_set('display_errors', Env::bool('APP_DEBUG', false) ? '1' : '0');
        ini_set('log_errors', '1');
        $logDir = $basePath . '/storage/logs';
        if (!is_dir($logDir)) {
            @mkdir($logDir, 0775, true);
        }
        ini_set('error_log', $logDir . '/php-error.log');
        date_default_timezone_set('UTC');

        $this->router = new Router();
        // BASE_PATH may already be defined by public/index.php; ensure helpers work.
        if (!defined('BASE_PATH')) {
            define('BASE_PATH', $basePath);
        }
    }

    public function run(): void
    {
        $request = new Request();
        Session::start();

        // Load route definitions.
        foreach (['web', 'api', 'kiosk'] as $group) {
            $file = $this->basePath . '/routes/' . $group . '.php';
            if (is_file($file)) {
                $register = require $file;
                $register($this->router);
            }
        }

        $match = $this->router->match($request);

        try {
            if ($match === null) {
                if ($this->router->allowedMethods($request->path()) !== []) {
                    throw new Exceptions\MethodNotAllowedException();
                }
                throw new Exceptions\NotFoundException();
            }

            $params = $match['params'];
            $route = $match['route'];

            // Bind route params onto the request.
            $request->route = $params;

            // Run middleware pipeline.
            $response = $this->runMiddleware($route['middleware'], $request, function () use ($route, $request, $params) {
                return $this->invoke($route['target'], $request, $params);
            });
        } catch (Exceptions\NotFoundException $e) {
            $response = new Response(404, View::error(404, 'Page Not Found', 'The page you are looking for could not be found.'));
        } catch (Exceptions\MethodNotAllowedException $e) {
            $response = new Response(405, View::error(405, 'Method Not Allowed', 'The HTTP method is not allowed for this endpoint.'));
        } catch (Exceptions\AuthException $e) {
            $response = $this->authErrorResponse($e, $request);
        } catch (Exceptions\ForbiddenException $e) {
            $response = new Response(403, View::error(403, 'Access Denied', $e->getMessage() ?: 'You do not have permission to perform this action.'));
        } catch (Exceptions\ValidationException $e) {
            if ($request->wantsJson()) {
                $response = Response::api(false, $e->getMessage(), null, $e->errors, 422);
            } else {
                Session::flash('errors', $e->errors);
                Session::flash('error', $e->getMessage() ?: 'Please review the highlighted fields.');
                Session::set('_old_input', $request->post);
                $back = $request->server['HTTP_REFERER'] ?? '/';
                $response = Response::redirect($back);
            }
        } catch (Exceptions\AppException $e) {
            if ($request->wantsJson()) {
                $response = Response::api(false, $e->getMessage(), null, null, 400);
            } else {
                Session::flash('error', $e->getMessage());
                $back = $request->server['HTTP_REFERER'] ?? '/';
                $response = Response::redirect($back);
            }
        } catch (\Throwable $e) {
            Logger::error($e->getMessage(), ['file' => $e->getFile() . ':' . $e->getLine(), 'trace' => substr($e->getTraceAsString(), 0, 2000)]);
            if ($request->wantsJson()) {
                $response = Response::api(false, 'An unexpected server error occurred.', null, null, 500);
            } else {
                $debug = Env::bool('APP_DEBUG', false) ? ($e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine()) : '';
                $response = new Response(500, View::error(500, 'Server Error', $debug !== '' ? $debug : 'An unexpected error occurred. Our team has been notified.'));
            }
        }

        $response->send();
    }

    private function runMiddleware(array $middleware, Request $request, callable $next): Response
    {
        $pipeline = array_reduce(
            array_reverse($middleware),
            function (callable $next, string $middlewareName) use ($request) {
                return function () use ($next, $middlewareName, $request) {
                    return Middleware\MiddlewareDispatcher::handle($middlewareName, $request, $next);
                };
            },
            $next
        );
        return $pipeline();
    }

    private function invoke(array|\Closure $target, Request $request, array $params): Response
    {
        if ($target instanceof \Closure) {
            return $target($request);
        }
        [$class, $method] = $target;
        if (!class_exists($class)) {
            throw new \RuntimeException("Controller class {$class} not found.");
        }
        $controller = new $class();
        if (!method_exists($controller, $method)) {
            throw new \RuntimeException("Method {$method} not found on {$class}.");
        }
        return $controller->{$method}($request);
    }

    private function authErrorResponse(Exceptions\AuthException $e, Request $request): Response
    {
        if ($request->wantsJson()) {
            return Response::api(false, $e->getMessage() ?: 'Authentication required.', null, null, 401);
        }
        Session::set('_intended', $request->server['REQUEST_URI'] ?? '/');
        Session::flash('error', $e->getMessage() ?: 'Please sign in to continue.');
        if ($e->loginUrl !== null) {
            return Response::redirect($e->loginUrl);
        }
        return Response::redirect(url('/login'));
    }
}
