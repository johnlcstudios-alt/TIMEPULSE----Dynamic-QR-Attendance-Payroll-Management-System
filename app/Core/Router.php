<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Minimal but complete HTTP router.
 *
 * Routes are registered as: [class, method] targets with optional middleware
 * strings ("auth", "guest", "csrf", "role:hr_admin", "permission:payroll.view",
 * "kiosk", "api").
 */
final class Router
{
    /** @var array<int, array{method:string,pattern:string,regex:string,target:array|\Closure,middleware:array<string>,name:?string}> */
    private array $routes = [];
    private array $groupStack = [];

    public function get(string $pattern, array|\Closure $target, array $middleware = []): self
    {
        return $this->add('GET', $pattern, $target, $middleware);
    }

    public function post(string $pattern, array|\Closure $target, array $middleware = []): self
    {
        return $this->add('POST', $pattern, $target, $middleware);
    }

    public function put(string $pattern, array|\Closure $target, array $middleware = []): self
    {
        return $this->add('PUT', $pattern, $target, $middleware);
    }

    public function patch(string $pattern, array|\Closure $target, array $middleware = []): self
    {
        return $this->add('PATCH', $pattern, $target, $middleware);
    }

    public function delete(string $pattern, array|\Closure $target, array $middleware = []): self
    {
        return $this->add('DELETE', $pattern, $target, $middleware);
    }

    public function group(array $attributes, callable $callback): void
    {
        $this->groupStack[] = $attributes;
        $callback($this);
        array_pop($this->groupStack);
    }

    private function add(string $method, string $pattern, array|\Closure $target, array $middleware): self
    {
        $groupPrefix = '';
        $groupMiddleware = [];
        foreach ($this->groupStack as $group) {
            $groupPrefix .= $group['prefix'] ?? '';
            $groupMiddleware = array_merge($groupMiddleware, $group['middleware'] ?? []);
        }

        $full = '/' . ltrim($groupPrefix . $pattern, '/');
        $full = rtrim($full, '/') ?: '/';

        // Convert {param} and {param:int} patterns to named regex groups.
        $regex = preg_replace('/\{(\w+):int\}/', '(?P<$1>\d+)', $full);
        $regex = (string)preg_replace('/\{(\w+)\}/', '(?P<$1>[^/]+)', (string)$regex);

        $this->routes[] = [
            'method' => $method,
            'pattern' => $full,
            'regex' => '#^' . $regex . '$#',
            'target' => $target,
            'middleware' => array_merge($groupMiddleware, $middleware),
            'name' => null,
        ];
        return $this;
    }

    public function name(string $name): void
    {
        if (!empty($this->routes)) {
            $this->routes[count($this->routes) - 1]['name'] = $name;
        }
    }

    public function routeNameToPath(string $name, array $params = []): ?string
    {
        foreach ($this->routes as $route) {
            if ($route['name'] === $name) {
                $path = $route['pattern'];
                foreach ($params as $key => $value) {
                    $path = str_replace(['{' . $key . ':int}', '{' . $key . '}'], (string)$value, $path);
                }
                return $path;
            }
        }
        return null;
    }

    public function match(Request $request): ?array
    {
        $method = $request->method();
        $path = $request->path();
        foreach ($this->routes as $route) {
            if ($route['method'] !== $method) {
                continue;
            }
            if (preg_match($route['regex'], $path, $m)) {
                $params = [];
                foreach ($m as $key => $value) {
                    if (!is_int($key)) {
                        $params[$key] = $value;
                    }
                }
                return ['route' => $route, 'params' => $params];
            }
        }
        return null;
    }

    public function hasRouteForMethod(string $path, string $method): bool
    {
        foreach ($this->routes as $route) {
            if ($route['method'] === $method && preg_match($route['regex'], $path)) {
                return true;
            }
        }
        return false;
    }

    public function allowedMethods(string $path): array
    {
        $methods = [];
        foreach ($this->routes as $route) {
            if (preg_match($route['regex'], $path)) {
                $methods[] = $route['method'];
            }
        }
        return array_unique($methods);
    }

    /** @return array<int, array> */
    public function all(): array
    {
        return $this->routes;
    }
}
