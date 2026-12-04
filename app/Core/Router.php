<?php

namespace App\Core;

class Router
{
    private array $routes = [];

    public function get(string $path, callable $handler): void
    {
        $this->addRoute('GET', $path, $handler);
    }

    public function post(string $path, callable $handler): void
    {
        $this->addRoute('POST', $path, $handler);
    }

    private function addRoute(
        string $method,
        string $path,
        callable $handler
    ): void {
        $this->routes[$method][$path] = $handler;
    }

    public function dispatch(
        string $method,
        string $requestUri
    ): void {
        $path = parse_url($requestUri, PHP_URL_PATH) ?: '/';

        if ($path !== '/') {
            $path = rtrim($path, '/');
        }

        $method = strtoupper($method);

        /*
        |--------------------------------------------------------------------------
        | Buscar la ruta y su método HTTP
        |--------------------------------------------------------------------------
        */

        if (isset($this->routes[$method][$path])) {
            $handler = $this->routes[$method][$path];
            $handler();
            return;
        }

        /*
        |--------------------------------------------------------------------------
        | La ruta existe, pero utiliza otro método HTTP
        |--------------------------------------------------------------------------
        */

        foreach ($this->routes as $metodoRegistrado => $rutas) {
            if (isset($rutas[$path])) {
                header('Allow: ' . implode(', ', array_keys(
                    array_filter(
                        $this->routes,
                        static fn(array $metodoRutas): bool =>
                            isset($metodoRutas[$path])
                    )
                )));

                http_response_code(405);
                echo 'Método HTTP no permitido.';
                return;
            }
        }

        /*
        |--------------------------------------------------------------------------
        | Ruta inexistente
        |--------------------------------------------------------------------------
        */

        http_response_code(404);
        echo 'La página solicitada no existe.';
    }
}