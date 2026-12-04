<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Services\RevisionInforme1Service;
use DomainException;
use InvalidArgumentException;
use PDO;
use Throwable;

/**
 * Pantallas y acciones de la revisión estadal del Informe 1.
 *
 * Todas las reglas de autorización viven en RevisionInforme1Service;
 * aquí solo se leen los datos de la petición y se muestran las vistas.
 */
final class RevisionInforme1Controller
{
    private const URL_LISTA = '/informes/revision-informe-1';
    private const URL_DETALLE = '/informes/revision-informe-1/detalle';

    private RevisionInforme1Service $servicio;

    public function __construct(PDO $conexion)
    {
        $this->servicio = new RevisionInforme1Service($conexion);
    }

    /** GET: lista de informes de subcoordinadores del estado. */
    public function listar(): void
    {
        $idUsuario = $this->usuarioAutenticadoId();

        $idPeriodo = null;

        if (isset($_GET['id_periodo']) && $_GET['id_periodo'] !== '') {
            $filtrado = filter_var($_GET['id_periodo'], FILTER_VALIDATE_INT);

            if ($filtrado === false || $filtrado < 1) {
                http_response_code(400);
                echo 'El período solicitado no es válido.';
                return;
            }

            $idPeriodo = (int) $filtrado;
        }

        try {
            $datos = $this->servicio->obtenerListado($idUsuario, $idPeriodo);
        } catch (DomainException $error) {
            $this->responderError(403, $error->getMessage());
            return;
        } catch (InvalidArgumentException $error) {
            $this->responderError(400, $error->getMessage());
            return;
        } catch (Throwable $error) {
            error_log('[RevisionInforme1Controller::listar] ' . $error->getMessage());
            $this->responderError(500, 'Ocurrió un error al cargar la revisión de informes.');
            return;
        }

        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

        extract($datos, EXTR_SKIP);
        [$mensaje, $tipoMensaje, $escapar] = $this->prepararVista();

        require __DIR__ . '/../../views/informes/revision_i1_lista.php';
    }

    /** GET: revisión de un informe de subcoordinador. */
    public function detalle(): void
    {
        $idUsuario = $this->usuarioAutenticadoId();
        $idInformeOrigen = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);

        if ($idInformeOrigen === false || $idInformeOrigen === null || $idInformeOrigen < 1) {
            http_response_code(400);
            echo 'El identificador del informe no es válido.';
            return;
        }

        try {
            $datos = $this->servicio->obtenerDetalleFuente($idUsuario, (int) $idInformeOrigen);
        } catch (DomainException $error) {
            $this->responderError(403, $error->getMessage());
            return;
        } catch (InvalidArgumentException $error) {
            $this->responderError(400, $error->getMessage());
            return;
        } catch (Throwable $error) {
            error_log('[RevisionInforme1Controller::detalle] ' . $error->getMessage());
            $this->responderError(500, 'Ocurrió un error al cargar la revisión del informe.');
            return;
        }

        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

        require_once __DIR__ . '/../../auth/csrf.php';

        extract($datos, EXTR_SKIP);
        [$mensaje, $tipoMensaje, $escapar] = $this->prepararVista();

        require __DIR__ . '/../../views/informes/revision_i1_detalle.php';
    }

    /** POST: inicia la revisión de un informe. */
    public function iniciar(): void
    {
        $idUsuario = $this->usuarioAutenticadoId();

        if (!$this->validarPostYCsrf()) {
            return;
        }

        $idInformeOrigen = $this->idInformeOrigenPost();

        try {
            $this->servicio->iniciarRevision($idUsuario, $idInformeOrigen);

            $this->redirigirConMensaje(
                $this->urlDetalle($idInformeOrigen),
                'exito',
                'Revisión iniciada. Los valores del subcoordinador quedaron como punto de partida; modifica solo lo que sea necesario.'
            );
        } catch (DomainException | InvalidArgumentException $error) {
            $this->redirigirConMensaje(
                $this->urlDetalle($idInformeOrigen),
                'error',
                $error->getMessage()
            );
        } catch (Throwable $error) {
            error_log('[RevisionInforme1Controller::iniciar] ' . $error->getMessage());
            $this->redirigirConMensaje(
                $this->urlDetalle($idInformeOrigen),
                'error',
                'Ocurrió un error al iniciar la revisión. Revisa el registro de errores.'
            );
        }
    }

    /** POST: guarda los valores revisados. */
    public function guardar(): void
    {
        $idUsuario = $this->usuarioAutenticadoId();

        if (!$this->validarPostYCsrf()) {
            return;
        }

        $idInformeOrigen = $this->idInformeOrigenPost();

        try {
            $cambios = $this->servicio->guardarRevision(
                $idUsuario,
                $idInformeOrigen,
                $_POST['valores'] ?? null,
                $_POST['motivos'] ?? []
            );

            $this->redirigirConMensaje(
                $this->urlDetalle($idInformeOrigen),
                'exito',
                $cambios > 0
                    ? sprintf('Revisión guardada: %d indicador(es) actualizado(s).', $cambios)
                    : 'No había cambios nuevos que guardar.'
            );
        } catch (DomainException | InvalidArgumentException $error) {
            $this->redirigirConMensaje(
                $this->urlDetalle($idInformeOrigen),
                'error',
                $error->getMessage()
            );
        } catch (Throwable $error) {
            error_log('[RevisionInforme1Controller::guardar] ' . $error->getMessage());
            $this->redirigirConMensaje(
                $this->urlDetalle($idInformeOrigen),
                'error',
                'Ocurrió un error al guardar la revisión. Revisa el registro de errores.'
            );
        }
    }

    /** POST: marca la revisión como revisada. */
    public function marcarRevisado(): void
    {
        $idUsuario = $this->usuarioAutenticadoId();

        if (!$this->validarPostYCsrf()) {
            return;
        }

        $idInformeOrigen = $this->idInformeOrigenPost();

        try {
            $this->servicio->marcarRevisado($idUsuario, $idInformeOrigen);

            $this->redirigirConMensaje(
                $this->urlDetalle($idInformeOrigen),
                'exito',
                'El informe quedó marcado como revisado.'
            );
        } catch (DomainException | InvalidArgumentException $error) {
            $this->redirigirConMensaje(
                $this->urlDetalle($idInformeOrigen),
                'error',
                $error->getMessage()
            );
        } catch (Throwable $error) {
            error_log('[RevisionInforme1Controller::marcarRevisado] ' . $error->getMessage());
            $this->redirigirConMensaje(
                $this->urlDetalle($idInformeOrigen),
                'error',
                'Ocurrió un error al marcar la revisión. Revisa el registro de errores.'
            );
        }
    }

    /** POST: reabre una revisión ya marcada como revisada. */
    public function reabrir(): void
    {
        $idUsuario = $this->usuarioAutenticadoId();

        if (!$this->validarPostYCsrf()) {
            return;
        }

        $idInformeOrigen = $this->idInformeOrigenPost();

        try {
            $this->servicio->reabrirRevision($idUsuario, $idInformeOrigen);

            $this->redirigirConMensaje(
                $this->urlDetalle($idInformeOrigen),
                'exito',
                'La revisión fue reabierta. Ya puedes modificar los valores.'
            );
        } catch (DomainException | InvalidArgumentException $error) {
            $this->redirigirConMensaje(
                $this->urlDetalle($idInformeOrigen),
                'error',
                $error->getMessage()
            );
        } catch (Throwable $error) {
            error_log('[RevisionInforme1Controller::reabrir] ' . $error->getMessage());
            $this->redirigirConMensaje(
                $this->urlDetalle($idInformeOrigen),
                'error',
                'Ocurrió un error al reabrir la revisión. Revisa el registro de errores.'
            );
        }
    }

    /* ------------------------------------------------------------------
     * Auxiliares
     * ---------------------------------------------------------------- */

    private function usuarioAutenticadoId(): int
    {
        require_once __DIR__ . '/../../auth/auth.php';
        \requireLogin();

        $idUsuario = filter_var($_SESSION['id_usuario'] ?? null, FILTER_VALIDATE_INT);

        if ($idUsuario === false || $idUsuario === null || $idUsuario < 1) {
            header('Location: /login', true, 303);
            exit;
        }

        return (int) $idUsuario;
    }

    private function validarPostYCsrf(): bool
    {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            http_response_code(405);
            header('Allow: POST');
            echo 'Método no permitido.';
            return false;
        }

        require_once __DIR__ . '/../../auth/csrf.php';

        $token = $_POST['csrf_token'] ?? '';

        if (!is_string($token) || !\verifyCsrfToken($token)) {
            http_response_code(403);
            echo 'La solicitud no es válida o ha expirado. Recarga la página.';
            return false;
        }

        return true;
    }

    /** Lee id_informe_origen del POST; si no es válido, vuelve a la lista. */
    private function idInformeOrigenPost(): int
    {
        $id = filter_var($_POST['id_informe_origen'] ?? null, FILTER_VALIDATE_INT);

        if ($id === false || $id === null || $id < 1) {
            $this->redirigirConMensaje(
                self::URL_LISTA,
                'error',
                'El identificador del informe no es válido.'
            );
        }

        return (int) $id;
    }

    private function urlDetalle(int $idInformeOrigen): string
    {
        return self::URL_DETALLE . '?id=' . $idInformeOrigen;
    }

    /** @return array{0: ?string, 1: string, 2: callable} */
    private function prepararVista(): array
    {
        $mensaje = $_SESSION['flash_informe_mensaje'] ?? null;
        $tipoMensaje = $_SESSION['flash_informe_tipo'] ?? 'info';

        unset($_SESSION['flash_informe_mensaje'], $_SESSION['flash_informe_tipo']);

        $escapar = static function (mixed $valor): string {
            return htmlspecialchars(
                (string) ($valor ?? ''),
                ENT_QUOTES | ENT_SUBSTITUTE,
                'UTF-8'
            );
        };

        return [$mensaje, (string) $tipoMensaje, $escapar];
    }

    private function responderError(int $codigo, string $mensaje): void
    {
        http_response_code($codigo);

        echo htmlspecialchars($mensaje, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    private function redirigirConMensaje(
        string $url,
        string $tipo,
        string $mensaje
    ): never {
        $_SESSION['flash_informe_tipo'] = $tipo;
        $_SESSION['flash_informe_mensaje'] = $mensaje;

        header('Location: ' . $url, true, 303);
        exit;
    }
}
