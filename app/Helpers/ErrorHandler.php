<?php

namespace App\Helpers;

class ErrorHandler
{
    /*
    |--------------------------------------------------------------------------
    | Registrar errores
    |--------------------------------------------------------------------------
    */

    public static function registrarError(
        int $severity,
        string $message,
        string $file,
        int $line
    ): void {

        $fecha = date('Y-m-d H:i:s');

        $mensaje = sprintf(
            "[%s] ERROR [%d] %s en %s:%d%s",
            $fecha,
            $severity,
            $message,
            $file,
            $line,
            PHP_EOL
        );

        $rutaLog = __DIR__ . '/../../storage/logs/app.log';

        error_log($mensaje, 3, $rutaLog);
    }


    /*
    |--------------------------------------------------------------------------
    | Manejar errores PHP
    |--------------------------------------------------------------------------
    */

    public static function manejarError(
        int $severity,
        string $message,
        string $file,
        int $line
    ): bool {

        self::registrarError(
            $severity,
            $message,
            $file,
            $line
        );

        /*
        |--------------------------------------------------------------------------
        | En desarrollo mostramos el error
        |--------------------------------------------------------------------------
        */

        if (defined('APP_ENV') && APP_ENV === 'local') {

            return false;
        }

        /*
        |--------------------------------------------------------------------------
        | En producción no mostramos detalles
        |--------------------------------------------------------------------------
        */

        return true;
    }


    /*
    |--------------------------------------------------------------------------
    | Manejar excepciones no controladas
    |--------------------------------------------------------------------------
    */

    public static function manejarExcepcion(
        \Throwable $exception
    ): void {

        self::registrarError(
            $exception->getCode(),
            $exception->getMessage(),
            $exception->getFile(),
            $exception->getLine()
        );

        http_response_code(500);

        if (defined('APP_ENV') && APP_ENV === 'local') {

            echo '<h1>Error interno</h1>';

            echo '<pre>';
            echo htmlspecialchars(
                $exception->__toString(),
                ENT_QUOTES,
                'UTF-8'
            );
            echo '</pre>';

            return;
        }

        echo 'Ocurrió un error interno. Intente nuevamente.';
    }


    /*
    |--------------------------------------------------------------------------
    | Inicializar manejadores
    |--------------------------------------------------------------------------
    */

    public static function iniciar(): void
    {
        set_error_handler([
            self::class,
            'manejarError'
        ]);

        set_exception_handler([
            self::class,
            'manejarExcepcion'
        ]);
    }
}