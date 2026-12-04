<?php

declare(strict_types=1);

namespace App\Services;

use PDO;
use RuntimeException;
use Throwable;

/**
 * Gestiona solicitudes públicas de acceso y su resolución administrativa.
 * Reutiliza la tabla solicitudes_usuarios ya existente en la BD.
 */
class SolicitudUsuarioService
{
    private PDO $conexion;

    public function __construct(PDO $conexion)
    {
        $this->conexion = $conexion;
    }

    public function obtenerRolesSolicitables(): array
    {
        $stmt = $this->conexion->query(
            "SELECT id_rol, nombre, descripcion
             FROM roles
             WHERE activo = 1 AND id_rol IN (2, 3, 4, 5)
             ORDER BY id_rol"
        );

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function obtenerEstadosActivos(): array
    {
        $stmt = $this->conexion->query(
            "SELECT e.id_estado, e.nombre, e.id_region, r.nombre AS region_nombre
             FROM estados e
             INNER JOIN regiones r ON r.id_region = e.id_region
             WHERE e.activo = 1 AND r.activo = 1
             ORDER BY r.nombre, e.nombre"
        );

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Registra la petición sin crear ni activar una cuenta.
     */
    public function crearSolicitud(array $datos): int
    {
        $cedula = trim((string) ($datos['cedula'] ?? ''));
        $nombre = trim((string) ($datos['nombre'] ?? ''));
        $apellido = trim((string) ($datos['apellido'] ?? ''));
        $correo = strtolower(trim((string) ($datos['correo'] ?? '')));
        $telefono = trim((string) ($datos['telefono'] ?? ''));
        $usuario = trim((string) ($datos['usuario_solicitado'] ?? ''));
        $password = (string) ($datos['password'] ?? '');
        $confirmacion = (string) ($datos['password_confirmacion'] ?? '');
        $pregunta1 = trim((string) ($datos['pregunta_1'] ?? ''));
        $respuesta1 = trim((string) ($datos['respuesta_1'] ?? ''));
        $pregunta2 = trim((string) ($datos['pregunta_2'] ?? ''));
        $respuesta2 = trim((string) ($datos['respuesta_2'] ?? ''));
        $pais = trim((string) ($datos['pais'] ?? 'Venezuela'));
        $municipio = trim((string) ($datos['municipio'] ?? ''));
        $idRol = filter_var($datos['id_rol_solicitado'] ?? null, FILTER_VALIDATE_INT);
        $idEstadoRaw = $datos['id_estado'] ?? '';
        $idEstado = $idEstadoRaw === '' ? null : filter_var($idEstadoRaw, FILTER_VALIDATE_INT);

        if ($cedula === '' || $nombre === '' || $apellido === '' || $correo === '' || $usuario === '' || $password === '' || $confirmacion === '' || $pregunta1 === '' || $respuesta1 === '' || $pregunta2 === '' || $respuesta2 === '') {
            throw new RuntimeException('Completa todos los campos obligatorios.');
        }

        if (!preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{2,49}$/', $usuario)) {
            throw new RuntimeException('El usuario debe tener entre 3 y 50 caracteres y solo puede contener letras, números, puntos, guiones o guiones bajos.');
        }

        if (!filter_var($correo, FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException('Ingresa un correo electrónico válido.');
        }

        if ($this->longitud($cedula) > 20 || $this->longitud($nombre) > 100 || $this->longitud($apellido) > 100 || $this->longitud($correo) > 150 || $this->longitud($usuario) > 50) {
            throw new RuntimeException('Uno de los campos supera la longitud permitida. Verifica los datos ingresados.');
        }

        if ($this->longitud($password) < 10) {
            throw new RuntimeException('La contraseña debe tener al menos 10 caracteres.');
        }
        if (strlen($password) > 128) {
            throw new RuntimeException('La contraseña no puede superar 128 bytes.');
        }

        if ($password !== $confirmacion) {
            throw new RuntimeException('Las contraseñas no coinciden.');
        }

        $preguntasPermitidas = [
            '¿Cómo se llamaba tu primera mascota?',
            '¿En qué ciudad naciste?',
            '¿Cuál era el apodo que tenías de niño/a?',
            '¿Cómo se llamaba tu primera escuela?',
            '¿Cuál fue tu primer empleo?',
            '¿Cuál es el nombre de una calle donde viviste durante tu infancia?',
            '¿Cuál es tu libro favorito?',
            '¿Cuál es el segundo nombre de una persona importante para ti?',
        ];
        if (!in_array($pregunta1, $preguntasPermitidas, true) || !in_array($pregunta2, $preguntasPermitidas, true)) {
            throw new RuntimeException('Selecciona dos preguntas de seguridad válidas.');
        }
        if ($pregunta1 === $pregunta2) {
            throw new RuntimeException('Debes seleccionar dos preguntas de seguridad diferentes.');
        }
        if ($this->longitud($respuesta1) < 3 || $this->longitud($respuesta2) < 3 || strlen($respuesta1) > 255 || strlen($respuesta2) > 255) {
            throw new RuntimeException('Cada respuesta de seguridad debe tener al menos 3 caracteres y no superar 255 bytes.');
        }

        if (!is_int($idRol) || !in_array($idRol, [2, 3, 4, 5], true)) {
            throw new RuntimeException('Selecciona un nivel válido para la solicitud.');
        }

        if ($idEstado !== null && !is_int($idEstado)) {
            throw new RuntimeException('Selecciona un estado válido.');
        }

        // El esquema existente no almacena una región en la solicitud.
        // Para regional, estadal y subcoordinación se selecciona un estado;
        // al aprobar, la región se obtiene desde la tabla estados.
        if (in_array($idRol, [3, 4, 5], true) && $idEstado === null) {
            throw new RuntimeException('Para el nivel solicitado debes indicar el estado de adscripción.');
        }

        if ($idRol === 2) {
            $idEstado = null;
        }

        if ($pais === '') {
            $pais = 'Venezuela';
        }

        if ($idEstado !== null) {
            $stmtEstado = $this->conexion->prepare(
                'SELECT id_estado FROM estados WHERE id_estado = :id AND activo = 1 LIMIT 1'
            );
            $stmtEstado->execute([':id' => $idEstado]);
            if (!$stmtEstado->fetchColumn()) {
                throw new RuntimeException('El estado seleccionado no está disponible.');
            }
        }

        $stmtRol = $this->conexion->prepare(
            'SELECT id_rol FROM roles WHERE id_rol = :id AND activo = 1 AND id_rol IN (2,3,4,5) LIMIT 1'
        );
        $stmtRol->execute([':id' => $idRol]);
        if (!$stmtRol->fetchColumn()) {
            throw new RuntimeException('El nivel seleccionado no está disponible.');
        }

        // No aceptar solicitudes que correspondan a una cuenta ya creada.
        $existente = $this->conexion->prepare(
            'SELECT id_usuario FROM usuarios
             WHERE cedula = :cedula OR correo = :correo OR usuario_login = :usuario
             LIMIT 1'
        );
        $existente->execute([
            ':cedula' => $cedula,
            ':correo' => $correo,
            ':usuario' => $usuario,
        ]);
        if ($existente->fetchColumn()) {
            throw new RuntimeException('Ya existe una cuenta con esa cédula, correo o nombre de usuario. Verifica los datos o contacta al administrador.');
        }

        // Evitar que haya varias solicitudes pendientes con los mismos datos.
        $pendiente = $this->conexion->prepare(
            "SELECT id_solicitud FROM solicitudes_usuarios
             WHERE estado_solicitud = 'PENDIENTE'
               AND (cedula = :cedula OR correo = :correo OR usuario_solicitado = :usuario)
             LIMIT 1"
        );
        $pendiente->execute([
            ':cedula' => $cedula,
            ':correo' => $correo,
            ':usuario' => $usuario,
        ]);
        if ($pendiente->fetchColumn()) {
            throw new RuntimeException('Ya existe una solicitud pendiente con alguno de esos datos. El administrador debe revisarla antes de enviar otra.');
        }

        $stmt = $this->conexion->prepare(
            "INSERT INTO solicitudes_usuarios
                (cedula, nombre, apellido, correo, telefono, usuario_solicitado,
                 password_hash, estado_solicitud, id_rol_solicitado, id_estado,
                 pais, municipio, pregunta_1, respuesta_1, pregunta_2, respuesta_2)
             VALUES
                (:cedula, :nombre, :apellido, :correo, :telefono, :usuario,
                 :password_hash, 'PENDIENTE', :id_rol, :id_estado, :pais, :municipio,
                 :pregunta_1, :respuesta_1, :pregunta_2, :respuesta_2)"
        );

        $stmt->execute([
            ':cedula' => $cedula,
            ':nombre' => $nombre,
            ':apellido' => $apellido,
            ':correo' => $correo,
            ':telefono' => $telefono !== '' ? $telefono : null,
            ':usuario' => $usuario,
            ':password_hash' => password_hash($password, PASSWORD_DEFAULT),
            ':id_rol' => $idRol,
            ':id_estado' => $idEstado,
            ':pais' => $pais,
            ':municipio' => $municipio !== '' ? $municipio : null,
            ':pregunta_1' => $pregunta1,
            ':respuesta_1' => password_hash(hash('sha256', $this->normalizarRespuestaSeguridad($respuesta1)), PASSWORD_DEFAULT),
            ':pregunta_2' => $pregunta2,
            ':respuesta_2' => password_hash(hash('sha256', $this->normalizarRespuestaSeguridad($respuesta2)), PASSWORD_DEFAULT),
        ]);

        return (int) $this->conexion->lastInsertId();
    }

    /** Solicitudes pendientes primero y luego las decisiones recientes. */
    public function listarSolicitudes(int $limite = 200): array
    {
        $limite = max(1, min($limite, 500));
        $sql = "SELECT
                    s.id_solicitud,
                    s.cedula,
                    s.nombre,
                    s.apellido,
                    s.correo,
                    s.telefono,
                    s.usuario_solicitado,
                    s.fecha_solicitud,
                    s.estado_solicitud,
                    s.fecha_respuesta,
                    s.motivo_rechazo,
                    s.pais,
                    s.municipio,
                    rol.nombre AS rol_solicitado,
                    e.nombre AS estado_nombre,
                    reg.nombre AS region_nombre,
                    CONCAT(COALESCE(admin.nombre, ''), ' ', COALESCE(admin.apellido, '')) AS respondido_por
                FROM solicitudes_usuarios s
                INNER JOIN roles rol ON rol.id_rol = s.id_rol_solicitado
                LEFT JOIN estados e ON e.id_estado = s.id_estado
                LEFT JOIN regiones reg ON reg.id_region = e.id_region
                LEFT JOIN usuarios admin ON admin.id_usuario = s.id_usuario_responde
                ORDER BY
                    CASE s.estado_solicitud WHEN 'PENDIENTE' THEN 0 WHEN 'APROBADA' THEN 1 ELSE 2 END,
                    s.fecha_solicitud DESC,
                    s.id_solicitud DESC
                LIMIT {$limite}";

        return $this->conexion->query($sql)->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Aprueba o rechaza una solicitud pendiente dentro de una transacción. */
    public function resolverSolicitud(int $idSolicitud, int $idAdministrador, string $decision, string $motivo = ''): void
    {
        if ($idSolicitud <= 0 || $idAdministrador <= 0) {
            throw new RuntimeException('La solicitud indicada no es válida.');
        }

        $decision = strtoupper(trim($decision));
        if (!in_array($decision, ['APROBAR', 'RECHAZAR'], true)) {
            throw new RuntimeException('La decisión solicitada no es válida.');
        }

        $motivo = trim($motivo);
        if ($decision === 'RECHAZAR' && $motivo === '') {
            throw new RuntimeException('Escribe el motivo del rechazo para dejar constancia de la decisión.');
        }
        if ($this->longitud($motivo) > 500) {
            throw new RuntimeException('El motivo del rechazo no puede superar 500 caracteres.');
        }

        $this->conexion->beginTransaction();

        try {
            $stmt = $this->conexion->prepare(
                'SELECT * FROM solicitudes_usuarios WHERE id_solicitud = :id FOR UPDATE'
            );
            $stmt->execute([':id' => $idSolicitud]);
            $solicitud = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$solicitud) {
                throw new RuntimeException('No se encontró la solicitud seleccionada.');
            }
            if ($solicitud['estado_solicitud'] !== 'PENDIENTE') {
                throw new RuntimeException('Esta solicitud ya fue atendida. Actualiza la página para ver su estado.');
            }

            if ($decision === 'APROBAR' && (
                trim((string) ($solicitud['pregunta_1'] ?? '')) === '' ||
                trim((string) ($solicitud['pregunta_2'] ?? '')) === '' ||
                empty($solicitud['respuesta_1']) || empty($solicitud['respuesta_2'])
            )) {
                throw new RuntimeException('Esta solicitud no tiene las dos preguntas de seguridad completas. Pide al solicitante que registre una nueva solicitud con esos datos antes de aprobarla.');
            }

            if ($decision === 'RECHAZAR') {
                // Ya no se necesita conservar la contraseña de una solicitud rechazada.
                $hashDesechado = password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT);
                $actualizar = $this->conexion->prepare(
                    "UPDATE solicitudes_usuarios
                     SET estado_solicitud = 'RECHAZADA', fecha_respuesta = NOW(),
                         id_usuario_responde = :admin, motivo_rechazo = :motivo,
                         password_hash = :hash_desechado, respuesta_1 = NULL, respuesta_2 = NULL
                     WHERE id_solicitud = :id AND estado_solicitud = 'PENDIENTE'"
                );
                $actualizar->execute([
                    ':admin' => $idAdministrador,
                    ':motivo' => $motivo,
                    ':hash_desechado' => $hashDesechado,
                    ':id' => $idSolicitud,
                ]);

                $this->registrarAuditoria(
                    $idAdministrador,
                    $idSolicitud,
                    'RECHAZAR_SOLICITUD',
                    ['estado_solicitud' => 'PENDIENTE'],
                    ['estado_solicitud' => 'RECHAZADA', 'motivo_rechazo' => $motivo],
                    'Rechazo de solicitud de usuario.'
                );

                $this->conexion->commit();
                return;
            }

            $idRol = (int) $solicitud['id_rol_solicitado'];
            if (!in_array($idRol, [2, 3, 4, 5], true)) {
                throw new RuntimeException('El rol solicitado no puede aprobarse.');
            }

            // Comprobar nuevamente, antes de insertar, para dar un mensaje entendible.
            $duplicado = $this->conexion->prepare(
                'SELECT id_usuario FROM usuarios
                 WHERE cedula = :cedula OR correo = :correo OR usuario_login = :usuario
                 LIMIT 1'
            );
            $duplicado->execute([
                ':cedula' => $solicitud['cedula'],
                ':correo' => $solicitud['correo'],
                ':usuario' => $solicitud['usuario_solicitado'],
            ]);
            if ($duplicado->fetchColumn()) {
                throw new RuntimeException('No se puede aprobar: ya existe una cuenta con la cédula, el correo o el usuario solicitados.');
            }

            $idEstado = $solicitud['id_estado'] !== null ? (int) $solicitud['id_estado'] : null;
            $idRegionAsignacion = null;
            $idEstadoAsignacion = null;

            if ($idRol === 3) {
                if ($idEstado === null) {
                    throw new RuntimeException('La solicitud regional no tiene un estado de referencia para determinar la región. Recházala o corrige los datos de la solicitud.');
                }
                $stmtRegion = $this->conexion->prepare(
                    'SELECT id_region FROM estados WHERE id_estado = :estado AND activo = 1 LIMIT 1'
                );
                $stmtRegion->execute([':estado' => $idEstado]);
                $region = $stmtRegion->fetchColumn();
                if (!$region) {
                    throw new RuntimeException('El estado asociado a la solicitud no está disponible.');
                }
                $idRegionAsignacion = (int) $region;
            } elseif ($idRol === 4 || $idRol === 5) {
                if ($idEstado === null) {
                    throw new RuntimeException('La solicitud debe tener un estado para asignar el acceso.');
                }
                $stmtEstado = $this->conexion->prepare(
                    'SELECT id_estado FROM estados WHERE id_estado = :estado AND activo = 1 LIMIT 1'
                );
                $stmtEstado->execute([':estado' => $idEstado]);
                if (!$stmtEstado->fetchColumn()) {
                    throw new RuntimeException('El estado asociado a la solicitud no está disponible.');
                }
                $idEstadoAsignacion = $idEstado;
            }
            // El rol nacional (2) no requiere región ni estado.

            $insertarUsuario = $this->conexion->prepare(
                "INSERT INTO usuarios
                    (cedula, nombre, apellido, correo, usuario_login, password_hash, estado_usuario,
                     pregunta_1, respuesta_1, pregunta_2, respuesta_2)
                 VALUES
                    (:cedula, :nombre, :apellido, :correo, :usuario, :password_hash, 'ACTIVO',
                     :pregunta_1, :respuesta_1, :pregunta_2, :respuesta_2)"
            );
            $insertarUsuario->execute([
                ':cedula' => $solicitud['cedula'],
                ':nombre' => $solicitud['nombre'],
                ':apellido' => $solicitud['apellido'],
                ':correo' => $solicitud['correo'],
                ':usuario' => $solicitud['usuario_solicitado'],
                ':password_hash' => $solicitud['password_hash'],
                ':pregunta_1' => $solicitud['pregunta_1'],
                ':respuesta_1' => $solicitud['respuesta_1'],
                ':pregunta_2' => $solicitud['pregunta_2'],
                ':respuesta_2' => $solicitud['respuesta_2'],
            ]);
            $idUsuarioNuevo = (int) $this->conexion->lastInsertId();

            $insertarAsignacion = $this->conexion->prepare(
                'INSERT INTO asignaciones_usuarios
                    (id_usuario, id_rol, id_region, id_estado, fecha_inicio, fecha_fin, activo)
                 VALUES (:usuario, :rol, :region, :estado, CURDATE(), NULL, 1)'
            );
            $insertarAsignacion->execute([
                ':usuario' => $idUsuarioNuevo,
                ':rol' => $idRol,
                ':region' => $idRegionAsignacion,
                ':estado' => $idEstadoAsignacion,
            ]);

            // La clave ya se copió a usuarios; elimina el segundo ejemplar.
            $hashDesechado = password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT);
            $actualizar = $this->conexion->prepare(
                "UPDATE solicitudes_usuarios
                 SET estado_solicitud = 'APROBADA', fecha_respuesta = NOW(),
                     id_usuario_responde = :admin, motivo_rechazo = NULL,
                     password_hash = :hash_desechado, respuesta_1 = NULL, respuesta_2 = NULL
                 WHERE id_solicitud = :id AND estado_solicitud = 'PENDIENTE'"
            );
            $actualizar->execute([
                ':admin' => $idAdministrador,
                ':hash_desechado' => $hashDesechado,
                ':id' => $idSolicitud,
            ]);

            $this->registrarAuditoria(
                $idAdministrador,
                $idSolicitud,
                'APROBAR_SOLICITUD',
                ['estado_solicitud' => 'PENDIENTE'],
                [
                    'estado_solicitud' => 'APROBADA',
                    'id_usuario_creado' => $idUsuarioNuevo,
                    'id_rol' => $idRol,
                    'id_region' => $idRegionAsignacion,
                    'id_estado' => $idEstadoAsignacion,
                ],
                'Solicitud aprobada y cuenta creada con asignación activa.'
            );

            $this->conexion->commit();
        } catch (Throwable $e) {
            if ($this->conexion->inTransaction()) {
                $this->conexion->rollBack();
            }
            throw $e;
        }
    }

    /** Normaliza respuestas para que mayúsculas, espacios y tildes no causen bloqueos. */
    private function normalizarRespuestaSeguridad(string $valor): string
    {
        $valor = preg_replace('/\s+/u', ' ', trim($valor)) ?? trim($valor);
        $valor = function_exists('mb_strtolower') ? mb_strtolower($valor, 'UTF-8') : strtolower($valor);
        if (function_exists('iconv')) {
            $sinTildes = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $valor);
            if ($sinTildes !== false) {
                $valor = $sinTildes;
            }
        }
        return $valor;
    }

    private function longitud(string $valor): int
    {
        return function_exists('mb_strlen')
            ? mb_strlen($valor, 'UTF-8')
            : strlen($valor);
    }

    private function registrarAuditoria(
        int $idAdministrador,
        int $idSolicitud,
        string $accion,
        array $anterior,
        array $nuevo,
        string $detalle
    ): void {
        $stmt = $this->conexion->prepare(
            'INSERT INTO auditoria
                (id_usuario, accion, tabla_afectada, id_registro_afectado,
                 valor_anterior, valor_nuevo, detalle)
             VALUES (:usuario, :accion, :tabla, :registro, :anterior, :nuevo, :detalle)'
        );
        $stmt->execute([
            ':usuario' => $idAdministrador,
            ':accion' => $accion,
            ':tabla' => 'solicitudes_usuarios',
            ':registro' => $idSolicitud,
            ':anterior' => json_encode($anterior, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            ':nuevo' => json_encode($nuevo, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            ':detalle' => $detalle,
        ]);
    }
}
