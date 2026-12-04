<?php

declare(strict_types=1);

namespace MiniPost\Http;

/**
 * 小さなルーター。パスの {name} 部分は数値 ID のみ受け付ける。
 */
final class Router
{
    /** @var list<array{string,string,callable}> */
    private array $routes = [];

    public function get(string $pattern, callable $handler): void
    {
        $this->routes[] = ['GET', $pattern, $handler];
    }

    public function post(string $pattern, callable $handler): void
    {
        $this->routes[] = ['POST', $pattern, $handler];
    }

    /** @return Response|null 一致するルートが無ければ null */
    public function dispatch(Request $request): ?Response
    {
        foreach ($this->routes as [$method, $pattern, $handler]) {
            if ($method !== $request->method) {
                continue;
            }
            $regex = '#^' . preg_replace('#\{(\w+)\}#', '(?P<$1>\d+)', $pattern) . '$#';
            if (preg_match($regex, $request->path, $m) === 1) {
                $params = array_map('intval', array_filter($m, 'is_string', ARRAY_FILTER_USE_KEY));
                return $handler($request, $params);
            }
        }
        return null;
    }
}
