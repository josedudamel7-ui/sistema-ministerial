<?php

require_once __DIR__ . '/../config/database.php';


/*
|--------------------------------------------------------------------------
| Configuración del Rate Limiting
|--------------------------------------------------------------------------
*/

const LOGIN_MAX_INTENTOS = 5;
const LOGIN_VENTANA_MINUTOS = 10;
const LOGIN_BLOQUEO_MINUTOS = 10;


/*
|--------------------------------------------------------------------------
| Obtener IP del cliente
|--------------------------------------------------------------------------
*/

function obtenerIpCliente(): string
{
    return $_SERVER['REMOTE_ADDR'] ?? 'IP_DESCONOCIDA';
}


/*
|--------------------------------------------------------------------------
| Comprobar si una clave está actualmente bloqueada
|--------------------------------------------------------------------------
*/

function estaBloqueado(string $tipoClave, string $clave): bool
{
    global $conexion;

    $sql = "
        SELECT bloqueado_hasta
        FROM login_rate_limits
        WHERE tipo_clave = :tipo_clave
          AND clave = :clave
        LIMIT 1
    ";

    $stmt = $conexion->prepare($sql);

    $stmt->execute([
        ':tipo_clave' => $tipoClave,
        ':clave' => $clave
    ]);

    $registro = $stmt->fetch();

    if (!$registro) {
        return false;
    }

    /*
    |--------------------------------------------------------------------------
    | No existe bloqueo
    |--------------------------------------------------------------------------
    */

    if ($registro['bloqueado_hasta'] === null) {
        return false;
    }

    /*
    |--------------------------------------------------------------------------
    | Comprobar directamente con MySQL
    |--------------------------------------------------------------------------
    */

    $sqlBloqueo = "
        SELECT
            CASE
                WHEN bloqueado_hasta > NOW() THEN 1
                ELSE 0
            END AS bloqueado
        FROM login_rate_limits
        WHERE tipo_clave = :tipo_clave
          AND clave = :clave
        LIMIT 1
    ";

    $stmtBloqueo = $conexion->prepare($sqlBloqueo);

    $stmtBloqueo->execute([
        ':tipo_clave' => $tipoClave,
        ':clave' => $clave
    ]);

    $resultado = $stmtBloqueo->fetch();

    if ((int) $resultado['bloqueado'] === 1) {
        return true;
    }

    /*
    |--------------------------------------------------------------------------
    | El bloqueo terminó
    |--------------------------------------------------------------------------
    */

    $limpiar = $conexion->prepare("
        UPDATE login_rate_limits
        SET
            intentos = 0,
            ventana_inicio = NOW(),
            ultimo_intento = NOW(),
            bloqueado_hasta = NULL
        WHERE tipo_clave = :tipo_clave
          AND clave = :clave
    ");

    $limpiar->execute([
        ':tipo_clave' => $tipoClave,
        ':clave' => $clave
    ]);

    return false;
}


/*
|--------------------------------------------------------------------------
| Registrar intento fallido
|--------------------------------------------------------------------------
|
| La lógica de ventana se maneja directamente en MySQL.
|--------------------------------------------------------------------------
*/

function registrarIntentoFallido(
    string $tipoClave,
    string $clave
): void {

    global $conexion;

    $sql = "
        INSERT INTO login_rate_limits
        (
            tipo_clave,
            clave,
            intentos,
            ventana_inicio,
            ultimo_intento,
            bloqueado_hasta
        )
        VALUES
        (
            :tipo_clave,
            :clave,
            1,
            NOW(),
            NOW(),
            NULL
        )

        ON DUPLICATE KEY UPDATE

            intentos = CASE

                /*
                |--------------------------------------------------------------------------
                | La ventana de 10 minutos ya terminó:
                | comenzar nuevamente desde 1.
                |--------------------------------------------------------------------------
                */

                WHEN ventana_inicio <=
                    DATE_SUB(NOW(), INTERVAL 10 MINUTE)

                THEN 1

                /*
                |--------------------------------------------------------------------------
                | La ventana sigue activa:
                | aumentar contador.
                |--------------------------------------------------------------------------
                */

                ELSE intentos + 1

            END,

            ventana_inicio = CASE

                WHEN ventana_inicio <=
                    DATE_SUB(NOW(), INTERVAL 10 MINUTE)

                THEN NOW()

                ELSE ventana_inicio

            END,

            ultimo_intento = NOW(),

            bloqueado_hasta = CASE

                /*
                |--------------------------------------------------------------------------
                | Si se llega al quinto intento,
                | bloquear durante 10 minutos.
                |--------------------------------------------------------------------------
                */

                WHEN ventana_inicio > 
                    DATE_SUB(NOW(), INTERVAL 10 MINUTE)
                    AND intentos + 1 >= 5

                THEN DATE_ADD(
                    NOW(),
                    INTERVAL 10 MINUTE
                )

                ELSE bloqueado_hasta

            END
    ";

    $stmt = $conexion->prepare($sql);

    $stmt->execute([
        ':tipo_clave' => $tipoClave,
        ':clave' => $clave
    ]);
}


/*
|--------------------------------------------------------------------------
| Limpiar intentos tras login correcto
|--------------------------------------------------------------------------
*/

function limpiarRateLimit(
    string $tipoClave,
    string $clave
): void {

    global $conexion;

    $sql = "
        DELETE FROM login_rate_limits
        WHERE tipo_clave = :tipo_clave
          AND clave = :clave
    ";

    $stmt = $conexion->prepare($sql);

    $stmt->execute([
        ':tipo_clave' => $tipoClave,
        ':clave' => $clave
    ]);
}