<?php

declare(strict_types=1);

require_once __DIR__ . '/../../auth/csrf.php';

$escapar = static fn(mixed $v): string => htmlspecialchars((string) ($v ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$mesesVista = [
    1 => 'Enero', 2 => 'Febrero', 3 => 'Marzo', 4 => 'Abril',
    5 => 'Mayo', 6 => 'Junio', 7 => 'Julio', 8 => 'Agosto',
    9 => 'Septiembre', 10 => 'Octubre', 11 => 'Noviembre', 12 => 'Diciembre',
];
$nombrePeriodo = static function (array $p) use ($mesesVista): string {
    $mes = $mesesVista[(int) ($p['mes'] ?? 0)] ?? (string) ($p['mes'] ?? 'Período');
    return trim($mes . ' ' . (string) ($p['anio'] ?? ''));
};

$ctx = is_array($datos['contexto'] ?? null) ? $datos['contexto'] : [];
$periodos = is_array($datos['periodos'] ?? null) ? $datos['periodos'] : [];
$periodo = is_array($datos['periodo_seleccionado'] ?? null) ? $datos['periodo_seleccionado'] : null;
$informes = is_array($datos['informes'] ?? null) ? $datos['informes'] : [];
$seguimientoSubcoordinadores = is_array($datos['seguimiento_subcoordinadores'] ?? null) ? $datos['seguimiento_subcoordinadores'] : [];
$idInformeConsolidacion = (int) ($datos['id_informe_consolidacion'] ?? 0);
$estadoInformeConsolidacion = strtoupper((string) ($datos['estado_informe_consolidacion'] ?? ''));
$mensajeSeguimientoSubcoordinadores = $datos['mensaje_seguimiento_subcoordinadores'] ?? null;
$rol = (int) ($ctx['id_rol'] ?? 0);
$disponibilidad = is_array($datos['disponibilidad'] ?? null) ? $datos['disponibilidad'] : null;
$claseMensaje = match ($tipoMensaje ?? 'info') {
    'exito' => 'exito',
    'error' => 'error',
    default => 'info',
};

$nombreUsuarioVista = trim((string) ($ctx['nombre_usuario'] ?? '') . ' ' . (string) ($ctx['apellido_usuario'] ?? ''));
if ($nombreUsuarioVista === '') {
    $nombreUsuarioVista = trim((string) ($_SESSION['nombre'] ?? '') . ' ' . (string) ($_SESSION['apellido'] ?? ''));
}
if ($nombreUsuarioVista === '') {
    $nombreUsuarioVista = (string) ($_SESSION['usuario_login'] ?? 'Usuario');
}
$rolUsuarioVista = (string) ($ctx['nombre_rol'] ?? $_SESSION['nombre_rol'] ?? 'Usuario');
$inicialesUsuarioVista = '';
foreach (preg_split('/\s+/', trim($nombreUsuarioVista)) ?: [] as $parteNombreVista) {
    if ($parteNombreVista === '') {
        continue;
    }
    $inicialesUsuarioVista .= function_exists('mb_substr')
        ? mb_strtoupper(mb_substr($parteNombreVista, 0, 1, 'UTF-8'), 'UTF-8')
        : strtoupper(substr($parteNombreVista, 0, 1));
    if (strlen($inicialesUsuarioVista) >= 2) {
        break;
    }
}
$inicialesUsuarioVista = $inicialesUsuarioVista !== '' ? $inicialesUsuarioVista : 'U';

$rutaLogoBuenasNuevas = __DIR__ . '/../../resources/good_news_global.jpg';
$logoBuenasNuevasVista = is_file($rutaLogoBuenasNuevas)
    ? 'data:image/jpeg;base64,' . base64_encode((string) file_get_contents($rutaLogoBuenasNuevas))
    : null;

$totalInformes = count($informes);
$totalEnviados = count(array_filter($informes, static fn(array $i): bool => strtoupper((string) ($i['estado_informe'] ?? '')) === 'ENVIADO'));
$totalPendientes = max(0, $totalInformes - $totalEnviados);
$territorioVista = trim((string) ($ctx['nombre_estado'] ?? '') . ((string) ($ctx['nombre_estado'] ?? '') !== '' && (string) ($ctx['nombre_region'] ?? '') !== '' ? ' · ' : '') . (string) ($ctx['nombre_region'] ?? ''));
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Finanzas | Sistema de Informes Ministeriales</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
:root{--fondo:#f3f5fb;--panel:#fff;--texto:#17213c;--suave:#68738c;--borde:#e1e6f0;--primario:#382080;--primario-oscuro:#25135c;--primario-claro:#eeeaff;--verde:#117a51;--fuente:"Outfit",system-ui,-apple-system,"Segoe UI",sans-serif;--sombra:0 12px 35px rgba(26,23,72,.07)}
        *{box-sizing:border-box}body{margin:0;min-height:100vh;background:var(--fondo);color:var(--texto);font:400 14px/1.55 var(--fuente)}a{color:var(--primario)}button,select{font:inherit}
        .sidebar{position:fixed;z-index:30;inset:0 auto 0 0;width:264px;display:flex;flex-direction:column;padding:25px 16px 18px;overflow-y:auto;overflow-x:hidden;background:linear-gradient(180deg,#382080 0%,#302070 58%,#25135c 100%);border-radius:0 0 28px 0;box-shadow:10px 0 35px rgba(30,17,82,.10);color:#fff}.brand{display:flex;align-items:center;gap:12px;padding:0 11px 25px;border-bottom:1px solid rgba(255,255,255,.16)}.brand-mark{width:48px;height:48px;flex:0 0 48px;display:grid;place-items:center;overflow:hidden;border-radius:13px;background:#fff}.brand-mark img{width:100%;height:100%;object-fit:contain}.brand-name{margin:0;font-size:14px;font-weight:700;letter-spacing:.055em}.brand-subtitle{margin:4px 0 0;color:rgba(255,255,255,.72);font-size:11px}.nav-title{padding:24px 13px 9px;color:rgba(255,255,255,.56);font-size:10px;font-weight:700;letter-spacing:.14em;text-transform:uppercase}.nav-menu{display:grid;gap:6px}.nav-link{display:flex;align-items:center;gap:13px;min-height:47px;padding:11px 13px;border-radius:13px;color:rgba(255,255,255,.84);text-decoration:none}.nav-link:hover{background:rgba(255,255,255,.1);color:#fff}.nav-link.active{background:#fff;color:var(--primario-oscuro);font-weight:600}.nav-icon{width:20px;height:20px;display:inline-grid;place-items:center}.nav-icon svg{width:20px;height:20px;fill:none;stroke:currentColor;stroke-width:1.75;stroke-linecap:round;stroke-linejoin:round}.sidebar-spacer{flex:1;min-height:25px}.sidebar-note{padding:13px 12px;border:1px solid rgba(255,255,255,.14);border-radius:14px;color:rgba(255,255,255,.76);font-size:11px}.sidebar-note strong{display:block;color:#fff}.sidebar-footer{margin-top:14px;padding-top:13px;border-top:1px solid rgba(255,255,255,.16)}.logout-form{margin:0}.logout-button{width:100%;border:0;background:transparent;color:#fff;font:inherit;text-align:left;cursor:pointer}
        .mobile-overlay{display:none}.main{min-height:100vh;margin-left:264px;padding:0 30px 35px}.topbar{position:sticky;top:0;z-index:15;display:flex;align-items:center;justify-content:space-between;gap:20px;min-height:82px;margin:0 -30px 28px;padding:16px 30px;background:rgba(255,255,255,.94);border-bottom:1px solid rgba(225,230,240,.85);backdrop-filter:blur(14px)}.topbar-left{display:flex;align-items:center;gap:14px}.menu-toggle{display:none;width:40px;height:40px;place-items:center;border:1px solid var(--borde);border-radius:12px;background:#fff;color:var(--primario)}.page-title{margin:0;font-size:25px;font-weight:600;letter-spacing:-.035em}.page-kicker{display:block;margin-top:4px;color:var(--suave);font-size:12px}.topbar-user{display:flex;align-items:center;gap:10px}.avatar{display:grid;place-items:center;width:42px;height:42px;border-radius:50%;color:#fff;background:linear-gradient(145deg,#5d48b0,#2a8bf2);font-size:13px;font-weight:700}.user-mini-name{display:block;font-size:13px;font-weight:600}.user-mini-role{display:block;color:var(--suave);font-size:11px}.content{width:min(100%,1360px);margin:0 auto}.page-hero{margin-bottom:20px}.page-hero h2{margin:0;font-size:26px;font-weight:600;letter-spacing:-.035em}.page-hero p{margin:5px 0 0;color:var(--suave);font-size:13px}
        .panel{min-width:0;padding:24px;margin-bottom:18px;border:1px solid var(--borde);border-radius:18px;background:#fff;box-shadow:0 5px 22px rgba(22,31,66,.025)}h2{margin:0 0 8px;font-size:18px;font-weight:600}.descripcion{color:var(--suave);font-size:13px;line-height:1.65}.mensaje{padding:13px 16px;margin-bottom:18px;border:1px solid transparent;border-radius:13px;font-size:13px;line-height:1.5}.mensaje.exito{background:#e9f7ef;color:#176338;border-color:#ccebd8}.mensaje.error{background:#fff0f0;color:#922b2b;border-color:#f4d1d1}.mensaje.info{background:#f1efff;color:#51409a;border-color:#ded8ff}.button,.boton{display:inline-flex;align-items:center;justify-content:center;gap:7px;min-height:39px;padding:9px 14px;border:1px solid var(--primario);border-radius:10px;background:var(--primario);color:#fff;font-size:12px;font-weight:600;text-decoration:none;cursor:pointer}.button:hover,.boton:hover{background:var(--primario-oscuro)}.button-secondary,.boton-secundario,.button-outline{background:#fff;color:var(--primario);border-color:#dcd5f6}.button-secondary:hover,.boton-secundario:hover,.button-outline:hover{background:#f8f6ff;color:var(--primario-oscuro)}.vacio{padding:17px;border:1px dashed #d8ddec;border-radius:12px;background:#fafbfe;color:var(--suave);line-height:1.6}.tabla-contenedor{width:100%;overflow-x:auto;border:1px solid var(--borde);border-radius:13px}table{width:100%;min-width:820px;border-collapse:separate;border-spacing:0}th,td{padding:13px 12px;border-bottom:1px solid #edf0f6;text-align:left;vertical-align:middle}th{background:#f7f6fc;color:#514b70;font-size:12px;font-weight:600;white-space:nowrap}td{font-size:13px}tbody tr:last-child td{border-bottom:0}tbody tr:hover{background:#fbfaff}.estado{display:inline-flex;align-items:center;padding:6px 11px;border-radius:99px;background:#eeeaff;color:#51409a;font-size:11px;font-weight:700}.estado.revisado{background:#e6f6ee;color:#117a51}.estado.en_revision{background:#fff4dc;color:#8c6513}.estado.sin_iniciar{background:#eceff3;color:#5a6577}.estado.no_enviado{background:#fde8e8;color:#922b2b}.resumen{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:14px;margin:18px 0 4px}.resumen div{padding:16px;border:1px solid var(--borde);border-radius:14px;background:#fafbfe;color:var(--suave);font-size:12px}.resumen strong{display:block;margin-bottom:5px;color:var(--primario);font-size:25px;font-weight:600}.filtro{display:flex;gap:10px;align-items:center;flex-wrap:wrap;margin:16px 0 6px}.filtro select{min-width:190px;padding:10px 12px;border:1px solid #d9ddeb;border-radius:10px;background:#fff;color:var(--texto)}.modificados{color:#8c6513;font-weight:700}.bottom-navigation{display:flex;justify-content:flex-start;gap:10px;flex-wrap:wrap;margin:22px 0 8px}
        @media(max-width:820px){.sidebar{width:275px;transform:translateX(-105%);transition:transform .22s ease;border-radius:0 22px 22px 0}.sidebar-open .sidebar{transform:translateX(0)}.mobile-overlay{position:fixed;z-index:25;inset:0;display:block;width:100%;height:100%;padding:0;border:0;background:rgba(18,15,45,.42);opacity:0;pointer-events:none}.sidebar-open .mobile-overlay{opacity:1;pointer-events:auto}.main{margin-left:0;padding:0 18px 28px}.topbar{min-height:72px;gap:10px;margin-right:-18px;margin-left:-18px;margin-bottom:18px;padding:12px 18px}.menu-toggle{display:grid}.topbar-user .user-copy{display:none}.panel{padding:18px}.page-hero h2{font-size:22px}}
        @media(max-width:560px){.resumen{grid-template-columns:1fr}.panel{padding:16px}.bottom-navigation{flex-direction:column}.bottom-navigation .button{width:100%}.page-title{font-size:19px}}
        .estado.enviado,.estado.revisado{background:#e6f6ee;color:#117a51}
        .estado.borrador,.estado.pendiente,.estado.no_enviado{background:#fde8e8;color:#922b2b}
        .tabla-detalle{display:block;margin-top:3px;color:var(--suave);font-size:12px}
        .panel-acciones{display:flex;align-items:center;gap:10px;flex-wrap:wrap;margin-top:16px}
        .panel-acciones form{margin:0}
        .datos-secundarios{display:block;margin-top:3px;color:var(--suave);font-size:11px;line-height:1.45}
        .estado-periodo{display:flex;align-items:center;gap:9px;flex-wrap:wrap;margin-top:13px;color:var(--suave);font-size:13px}
        @media(max-width:560px){.panel-acciones .boton,.panel-acciones .button{width:100%}}

    </style>
</head>
<body>
<div class="app">
    <aside class="sidebar" id="sidebar" aria-label="Menú principal">
        <div class="brand">
            <div class="brand-mark">
                <?php if ($logoBuenasNuevasVista !== null): ?><img src="<?= $escapar($logoBuenasNuevasVista) ?>" alt="Logo de Buenas Nuevas Global"><?php else: ?><span style="color:#382080;font-weight:700">BN</span><?php endif; ?>
            </div>
            <div><p class="brand-name">BUENAS NUEVAS</p><p class="brand-subtitle">Sistema de Informes Ministeriales</p></div>
        </div>
        <div class="nav-title">Menú principal</div>
        <nav class="nav-menu">
            <a class="nav-link" href="/dashboard"><span class="nav-icon"><svg viewBox="0 0 24 24"><path d="m3 10 9-7 9 7M5 9v11h14V9M9 20v-6h6v6"/></svg></span>Inicio</a>
            <a class="nav-link" href="/dashboard#mi-informacion"><span class="nav-icon"><svg viewBox="0 0 24 24"><circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/></svg></span>Mi información</a>
            <a class="nav-link active" href="/informes"><span class="nav-icon"><svg viewBox="0 0 24 24"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8Z M14 2v6h6M8 13h8M8 17h8"/></svg></span>Informes ministeriales</a>
        </nav>
        <div class="sidebar-spacer"></div>
        <div class="sidebar-note"><strong>Acceso seguro</strong>Tu sesión y tus permisos se gestionan de acuerdo con tu rol.</div>
        <div class="sidebar-footer">
            <form class="logout-form" action="/logout" method="POST">
                <?= csrfField() ?>
                <button class="nav-link logout-button" type="submit"><span class="nav-icon"><svg viewBox="0 0 24 24"><path d="M10 17l5-5-5-5M15 12H3M12 3h6a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-6"/></svg></span>Cerrar sesión</button>
            </form>
        </div>
    </aside>
    <button class="mobile-overlay" id="mobileOverlay" type="button" aria-label="Cerrar menú"></button>

    <main class="main">
        <header class="topbar">
            <div class="topbar-left">
                <button class="menu-toggle" id="menuToggle" type="button" aria-label="Abrir menú" aria-expanded="false" aria-controls="sidebar">☰</button>
                <div><h1 class="page-title"><?= $rol === 4 ? 'Revisión de informes' : 'Finanzas' ?></h1><span class="page-kicker">Sistema de Informes Ministeriales · Informe 3</span></div>
            </div>
            <div class="topbar-user"><div class="avatar"><?= $escapar($inicialesUsuarioVista) ?></div><div class="user-copy"><span class="user-mini-name"><?= $escapar($nombreUsuarioVista) ?></span><span class="user-mini-role"><?= $escapar($rolUsuarioVista) ?></span></div></div>
        </header>


        <div class="content">
            <?php if ($rol === 4): ?>
                <div class="page-hero">
                    <h2>Revisión de informes de subcoordinadores</h2>
                    <p>Estado: <?= $escapar($ctx['nombre_estado'] ?? '—') ?> · Revisa, corrige y valida los informes financieros recibidos.</p>
                </div>

                <?php if (($mensaje ?? null) !== null): ?>
                    <div class="mensaje <?= $escapar($claseMensaje) ?>" role="status"><?= $escapar($mensaje) ?></div>
                <?php endif; ?>

                <section class="panel">
                    <h2>Informes que le corresponden a tu estado</h2>
                    <p class="descripcion">
                        Cada subcoordinador aparece identificado con su propio Informe 3. Consulta quiénes todavía no lo han creado,
                        quiénes deben enviarlo y cuáles ya fueron recibidos. Cuando todos estén enviados, podrás crear la consolidación
                        y revisar cada informe, conservando la trazabilidad de las correcciones.
                    </p>

                    <form method="get" action="/informes/finanzas" class="filtro">
                        <label for="id_periodo"><strong>Período:</strong></label>
                        <select name="id_periodo" id="id_periodo" onchange="this.form.submit()" required>
                            <?php foreach ($periodos as $p): ?>
                                <option value="<?= (int) ($p['id_periodo'] ?? 0) ?>" <?= (int) ($p['id_periodo'] ?? 0) === (int) ($datos['id_periodo_seleccionado'] ?? 0) ? 'selected' : '' ?>>
                                    <?= $escapar($nombrePeriodo($p)) ?> (<?= $escapar($p['estado_periodo'] ?? '') ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <noscript><button class="boton boton-secundario" type="submit">Consultar</button></noscript>
                    </form>

                    <?php
                    $totalSubcoordinadores = count($seguimientoSubcoordinadores);
                    $totalSubEnviados = count(array_filter(
                        $seguimientoSubcoordinadores,
                        static fn(array $s): bool => strtoupper((string) ($s['estado_informe'] ?? '')) === 'ENVIADO'
                    ));
                    $totalSubRevisados = count(array_filter(
                        $seguimientoSubcoordinadores,
                        static fn(array $s): bool => strtoupper((string) ($s['estado_revision'] ?? '')) === 'REVISADO'
                    ));
                    $totalFaltantes = max(0, $totalSubcoordinadores - $totalSubEnviados);
                    ?>
                    <div class="resumen">
                        <div><strong><?= $totalSubcoordinadores ?></strong>Subcoordinadores</div>
                        <div><strong><?= $totalSubEnviados ?></strong>Informes enviados</div>
                        <div><strong><?= $totalSubRevisados ?></strong>Informes revisados</div>
                    </div>
                </section>

                <section class="panel">
                    <?php if ($periodo === null): ?>
                        <div class="vacio">Selecciona un período para consultar los informes de los subcoordinadores.</div>
                    <?php elseif ($mensajeSeguimientoSubcoordinadores !== null): ?>
                        <div class="vacio"><?= $escapar($mensajeSeguimientoSubcoordinadores) ?></div>
                    <?php elseif ($seguimientoSubcoordinadores === []): ?>
                        <div class="vacio">No hay subcoordinadores activos asignados a tu estado para este período.</div>
                    <?php else: ?>
                        <div class="tabla-contenedor">
                            <table>
                                <thead>
                                <tr>
                                    <th>Subcoordinador</th>
                                    <th>Informe</th>
                                    <th>Estado del informe</th>
                                    <th>Revisión</th>
                                    <th>Valores modificados</th>
                                    <th>Acción</th>
                                </tr>
                                </thead>
                                <tbody>
                                <?php foreach ($seguimientoSubcoordinadores as $sub): ?>
                                    <?php
                                    $idInformeOrigen = (int) ($sub['id_informe'] ?? 0);
                                    $estadoSubInforme = strtoupper((string) ($sub['estado_informe'] ?? ''));
                                    $estadoRevisionSub = strtoupper((string) ($sub['estado_revision'] ?? ''));
                                    $claseEstadoSub = $estadoSubInforme === 'ENVIADO'
                                        ? 'enviado'
                                        : ($estadoSubInforme === 'BORRADOR' ? 'borrador' : 'no_enviado');
                                    $paisEquipoSub = trim((string) ($sub['pais_equipo'] ?? ''));
                                    $nombreCentroSub = trim((string) ($sub['nombre_centro'] ?? ''));
                                    $totalModificadosSub = isset($sub['total_modificados']) ? (int) $sub['total_modificados'] : null;
                                    ?>
                                    <tr>
                                        <td>
                                            <strong><?= $escapar($sub['nombre_subcoordinador'] ?? 'Subcoordinador') ?></strong>
                                            <div class="descripcion"><?= $escapar($ctx['nombre_estado'] ?? '—') ?></div>
                                            <?php if ($paisEquipoSub !== '' || $nombreCentroSub !== ''): ?>
                                                <span class="datos-secundarios">
                                                    <?= $paisEquipoSub !== '' ? $escapar($paisEquipoSub) : '' ?>
                                                    <?= ($paisEquipoSub !== '' && $nombreCentroSub !== '') ? ' · ' : '' ?>
                                                    <?= $nombreCentroSub !== '' ? $escapar($nombreCentroSub) : '' ?>
                                                </span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if ($idInformeOrigen > 0): ?>
                                                <strong>#<?= $idInformeOrigen ?></strong>
                                            <?php else: ?>
                                                <span class="descripcion">No ha creado su informe</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if ($estadoSubInforme !== ''): ?>
                                                <span class="estado <?= $claseEstadoSub ?>"><?= $escapar($estadoSubInforme) ?></span>
                                                <?php if ($estadoSubInforme === 'ENVIADO' && !empty($sub['fecha_envio'])): ?>
                                                    <div class="descripcion"><?= $escapar($sub['fecha_envio']) ?></div>
                                                <?php elseif ($estadoSubInforme === 'BORRADOR'): ?>
                                                    <div class="descripcion">Aún no lo ha enviado</div>
                                                <?php endif; ?>
                                            <?php else: ?>
                                                <span class="estado no_enviado">SIN INFORME</span>
                                                <div class="descripcion">Aún no ha creado su informe</div>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if ($estadoSubInforme !== 'ENVIADO'): ?>
                                                <span class="descripcion">—</span>
                                            <?php elseif ($idInformeConsolidacion < 1): ?>
                                                <span class="descripcion">Pendiente de consolidación</span>
                                            <?php elseif ($estadoRevisionSub === 'REVISADO'): ?>
                                                <span class="estado revisado">REVISADO</span>
                                            <?php else: ?>
                                                <span class="estado en_revision">PENDIENTE</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if ($estadoSubInforme === 'ENVIADO' && $idInformeConsolidacion > 0 && $estadoRevisionSub !== ''): ?>
                                                <strong><?= $totalModificadosSub !== null ? $totalModificadosSub : 0 ?></strong>
                                            <?php else: ?>
                                                <span class="descripcion">—</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if ($estadoSubInforme === 'ENVIADO' && $idInformeConsolidacion > 0): ?>
                                                <a class="boton boton-secundario" href="/informes/finanzas/detalle?id_informe=<?= $idInformeConsolidacion ?>#revision-origen-<?= $idInformeOrigen ?>">
                                                    <?= $estadoRevisionSub === 'REVISADO' ? 'Ver revisión' : 'Revisar' ?>
                                                </a>
                                            <?php elseif ($estadoSubInforme === 'ENVIADO'): ?>
                                                <span class="descripcion">Esperando consolidación</span>
                                            <?php elseif ($estadoSubInforme === 'BORRADOR'): ?>
                                                <span class="descripcion">Esperando envío</span>
                                            <?php else: ?>
                                                <span class="descripcion">Esperando creación</span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>

                        <div class="panel-acciones">
                            <?php if ($idInformeConsolidacion > 0): ?>
                                <a class="boton" href="/informes/finanzas/detalle?id_informe=<?= $idInformeConsolidacion ?>">
                                    <?= $estadoInformeConsolidacion === 'ENVIADO' ? 'Ver consolidación' : 'Abrir consolidación y revisar informes' ?>
                                </a>
                            <?php elseif (!empty($datos['puede_crear_consolidacion'])): ?>
                                <form method="post" action="/informes/finanzas/consolidar">
                                    <?= csrfField() ?>
                                    <input type="hidden" name="id_periodo" value="<?= (int) $periodo['id_periodo'] ?>">
                                    <button class="boton" type="submit">Crear consolidación y comenzar revisión</button>
                                </form>
                            <?php elseif ($totalFaltantes > 0): ?>
                                <span class="descripcion">Faltan <?= $totalFaltantes ?> informe(s) por enviar. La consolidación se habilitará cuando todos estén enviados.</span>
                            <?php elseif (($periodo['estado_periodo'] ?? '') !== 'ABIERTO'): ?>
                                <span class="descripcion">Todos los informes fueron enviados, pero el período no está abierto para crear la consolidación.</span>
                            <?php else: ?>
                                <span class="descripcion"><?= $escapar($disponibilidad['mensaje'] ?? 'Todos los informes están enviados; revisa los requisitos para habilitar la consolidación.') ?></span>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                </section>

                <div class="bottom-navigation">
                    <a class="button button-secondary" href="/informes">← Volver a gestión de informes</a>
                    <a class="button button-outline" href="/dashboard">Panel principal</a>
                </div>
            <?php else: ?>
            <div class="page-hero">
                <h2>Informe 3: Finanzas</h2>
                <p>Consulta los informes financieros de tu asignación, revisa su estado y gestiona la consolidación del período.</p>
            </div>

            <?php if (($mensaje ?? null) !== null): ?>
                <div class="mensaje <?= $escapar($claseMensaje) ?>" role="status"><?= $escapar($mensaje) ?></div>
            <?php endif; ?>

            <section class="panel">
                <h2>Informes que corresponden a tu asignación</h2>
                <p class="descripcion">
                    Sesión: <strong><?= $escapar($nombreUsuarioVista) ?></strong>
                    · Rol: <strong><?= $escapar($rolUsuarioVista) ?></strong>
                    <?php if ($territorioVista !== ''): ?> · <?= $escapar($territorioVista) ?><?php endif; ?>
                </p>

                <form method="get" action="/informes/finanzas" class="filtro">
                    <label for="id_periodo">Período:</label>
                    <select name="id_periodo" id="id_periodo" required>
                        <?php foreach ($periodos as $p): ?>
                            <option value="<?= (int) ($p['id_periodo'] ?? 0) ?>" <?= (int) ($p['id_periodo'] ?? 0) === (int) ($datos['id_periodo_seleccionado'] ?? 0) ? 'selected' : '' ?>>
                                <?= $escapar($nombrePeriodo($p)) ?> (<?= $escapar($p['estado_periodo'] ?? '') ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <button class="button button-secondary" type="submit">Consultar período</button>
                </form>

                <?php if ($periodo !== null): ?>
                    <div class="estado-periodo">
                        <span>Período seleccionado: <strong><?= $escapar($nombrePeriodo($periodo)) ?></strong></span>
                        <span class="estado <?= strtoupper((string) ($periodo['estado_periodo'] ?? '')) === 'ABIERTO' ? 'abierto' : 'cerrado' ?>"><?= $escapar($periodo['estado_periodo'] ?? '') ?></span>
                    </div>
                <?php else: ?>
                    <div class="vacio" style="margin-top:15px">Selecciona un período disponible para consultar los informes.</div>
                <?php endif; ?>

                <div class="resumen">
                    <?php if ($rol === 4): ?>
                        <?php
                        $totalSubcoordinadores = count($seguimientoSubcoordinadores);
                        $totalSubEnviados = count(array_filter($seguimientoSubcoordinadores, static fn(array $s): bool => strtoupper((string)($s['estado_informe'] ?? '')) === 'ENVIADO'));
                        $totalSubRevisados = count(array_filter($seguimientoSubcoordinadores, static fn(array $s): bool => strtoupper((string)($s['estado_revision'] ?? '')) === 'REVISADO'));
                        ?>
                        <div class="resumen-card"><strong><?= $totalSubcoordinadores ?></strong>Subcoordinadores asignados</div>
                        <div class="resumen-card"><strong><?= $totalSubEnviados ?></strong>Informes enviados</div>
                        <div class="resumen-card"><strong><?= $totalSubRevisados ?></strong>Informes revisados</div>
                    <?php else: ?>
                        <div class="resumen-card"><strong><?= $totalInformes ?></strong>Informes registrados</div>
                        <div class="resumen-card"><strong><?= $totalEnviados ?></strong>Informes enviados</div>
                        <div class="resumen-card"><strong><?= $totalPendientes ?></strong>Borradores pendientes de envío</div>
                    <?php endif; ?>
                </div>
            </section>

            <?php if ($rol === 4): ?>
                <section class="panel" id="seguimiento-informe-3">
                    <h2>Seguimiento de informes de subcoordinadores</h2>
                    <p class="descripcion">Aquí puedes verificar quiénes todavía no han creado o enviado su Informe 3. Cuando todos los subcoordinadores del estado lo hayan enviado, podrás crear la consolidación y revisar cada informe recibido desde su detalle, conservando la trazabilidad de los datos originales.</p>

                    <?php if ($periodo === null): ?>
                        <div class="vacio">Selecciona un período para consultar los informes de los subcoordinadores.</div>
                    <?php elseif ($mensajeSeguimientoSubcoordinadores !== null): ?>
                        <div class="vacio"><?= $escapar($mensajeSeguimientoSubcoordinadores) ?></div>
                    <?php elseif ($seguimientoSubcoordinadores === []): ?>
                        <div class="vacio">No hay subcoordinadores activos asignados a tu estado para este período.</div>
                    <?php else: ?>
                        <div class="tabla-contenedor">
                            <table>
                                <thead>
                                    <tr>
                                        <th>Subcoordinador</th>
                                        <th>Informe</th>
                                        <th>País / Equipo</th>
                                        <th>Nombre del centro</th>
                                        <th>Estado del informe</th>
                                        <th>Revisión</th>
                                        <th>Acción</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($seguimientoSubcoordinadores as $sub): ?>
                                        <?php
                                        $idInformeOrigen = (int)($sub['id_informe'] ?? 0);
                                        $estadoSubInforme = strtoupper((string)($sub['estado_informe'] ?? ''));
                                        $estadoRevisionSub = strtoupper((string)($sub['estado_revision'] ?? ''));
                                        $claseEstadoSub = $estadoSubInforme === 'ENVIADO' ? 'enviado' : ($estadoSubInforme === 'BORRADOR' ? 'borrador' : 'pendiente');
                                        ?>
                                        <tr>
                                            <td><strong><?= $escapar($sub['nombre_subcoordinador'] ?? 'Subcoordinador') ?></strong></td>
                                            <td><?= $idInformeOrigen > 0 ? '<strong>#' . $idInformeOrigen . '</strong>' : '—' ?></td>
                                            <td><?= $escapar($sub['pais_equipo'] ?? '—') ?></td>
                                            <td><?= $escapar($sub['nombre_centro'] ?? '—') ?></td>
                                            <td>
                                                <?php if ($estadoSubInforme !== ''): ?>
                                                    <span class="estado <?= $claseEstadoSub ?>"><?= $escapar($estadoSubInforme) ?></span>
                                                    <?php if ($estadoSubInforme === 'ENVIADO' && !empty($sub['fecha_envio'])): ?><span class="tabla-detalle"><?= $escapar($sub['fecha_envio']) ?></span><?php endif; ?>
                                                <?php else: ?>
                                                    <span class="estado pendiente">SIN INFORME</span>
                                                    <span class="tabla-detalle">Aún no ha creado su informe</span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <?php if ($estadoSubInforme !== 'ENVIADO'): ?>
                                                    <span class="tabla-detalle">No disponible todavía</span>
                                                <?php elseif ($idInformeConsolidacion < 1): ?>
                                                    <span class="estado pendiente">PENDIENTE</span>
                                                    <span class="tabla-detalle">A la espera de la consolidación</span>
                                                <?php elseif ($estadoRevisionSub === 'REVISADO'): ?>
                                                    <span class="estado enviado">REVISADO</span>
                                                <?php elseif ($estadoRevisionSub === 'PENDIENTE'): ?>
                                                    <span class="estado pendiente">PENDIENTE</span>
                                                <?php else: ?>
                                                    <span class="estado pendiente">NO INCORPORADO</span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <?php if ($estadoSubInforme === 'ENVIADO' && $idInformeConsolidacion > 0 && $estadoRevisionSub !== ''): ?>
                                                    <a class="boton boton-secundario" href="/informes/finanzas/detalle?id_informe=<?= $idInformeConsolidacion ?>#revision-origen-<?= $idInformeOrigen ?>"><?= $estadoInformeConsolidacion === 'ENVIADO' ? 'Ver revisión' : 'Revisar informe' ?></a>
                                                <?php elseif ($estadoSubInforme === 'ENVIADO' && $idInformeConsolidacion > 0): ?>
                                                    <a class="boton boton-secundario" href="/informes/finanzas/detalle?id_informe=<?= $idInformeConsolidacion ?>">Ver consolidación</a>
                                                <?php elseif ($estadoSubInforme === 'ENVIADO'): ?>
                                                    <span class="tabla-detalle">Listo para revisión cuando se cree la consolidación</span>
                                                <?php elseif ($estadoSubInforme === 'BORRADOR'): ?>
                                                    <span class="tabla-detalle">En espera de envío</span>
                                                <?php else: ?>
                                                    <span class="tabla-detalle">Pendiente de creación</span>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>

                        <div class="panel-acciones">
                            <?php if ($idInformeConsolidacion > 0): ?>
                                <a class="boton" href="/informes/finanzas/detalle?id_informe=<?= $idInformeConsolidacion ?>"><?= $estadoInformeConsolidacion === 'ENVIADO' ? 'Ver consolidación' : 'Abrir consolidación y revisar informes' ?></a>
                            <?php elseif (!empty($datos['puede_crear_consolidacion'])): ?>
                                <form method="post" action="/informes/finanzas/consolidar">
                                    <?= csrfField() ?>
                                    <input type="hidden" name="id_periodo" value="<?= (int)$periodo['id_periodo'] ?>">
                                    <button class="boton" type="submit">Crear consolidación y comenzar revisión</button>
                                </form>
                            <?php else: ?>
                                <?php $totalFaltantes = count(array_filter($seguimientoSubcoordinadores, static fn(array $s): bool => strtoupper((string)($s['estado_informe'] ?? '')) !== 'ENVIADO')); ?>
                                <?php if ($totalFaltantes > 0): ?>
                                    <span class="descripcion">Faltan <?= $totalFaltantes ?> informe(s) por enviar. La consolidación se habilitará cuando todos estén enviados.</span>
                                <?php elseif (($periodo['estado_periodo'] ?? '') !== 'ABIERTO'): ?>
                                    <span class="descripcion">Todos los informes fueron enviados, pero el período no está abierto para crear la consolidación.</span>
                                <?php else: ?>
                                    <span class="descripcion"><?= $escapar($disponibilidad['mensaje'] ?? 'Todos los informes están enviados; revisa los requisitos para habilitar la consolidación.') ?></span>
                                <?php endif; ?>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                </section>
            <?php endif; ?>

            <?php if ($periodo !== null && $rol === 5 && !empty($datos['puede_crear_inicial'])): ?>
                <section class="panel">
                    <h2>Crear informe mensual</h2>
                    <p class="descripcion">Inicia el borrador correspondiente al período seleccionado. Podrás completar los datos generales y registrar los aportes y el uso de fondos de las cuatro fuentes al continuar.</p>
                    <form method="post" action="/informes/finanzas/crear">
                        <?= csrfField() ?>
                        <input type="hidden" name="id_periodo" value="<?= (int) $periodo['id_periodo'] ?>">
                        <div class="fila">
                            <div class="campo"><label for="nombre_centro">Nombre del centro *</label><input id="nombre_centro" name="nombre_centro" maxlength="150" required autocomplete="organization"></div>
                            <div class="campo"><label for="pais_equipo">País/Equipo</label><input id="pais_equipo" name="pais_equipo" maxlength="100" placeholder="País o equipo responsable"></div>
                        </div>
                        <div class="panel-acciones"><button class="boton" type="submit">Crear borrador de Finanzas</button></div>
                    </form>
                </section>
            <?php endif; ?>

            <?php if ($periodo !== null && in_array($rol, [2, 3], true) && empty($informes) && !empty($datos['puede_crear_consolidacion'])): ?>
                <section class="panel">
                    <h2>Crear consolidación del nivel</h2>
                    <p class="descripcion">La consolidación importa los informes enviados del territorio que te corresponde. Cada informe de origen se revisa individualmente; las correcciones se registran con su motivo y no alteran la versión original.</p>
                    <form method="post" action="/informes/finanzas/consolidar">
                        <?= csrfField() ?>
                        <input type="hidden" name="id_periodo" value="<?= (int) $periodo['id_periodo'] ?>">
                        <div class="campo"><label for="pais_equipo_consolidado">País/Equipo (opcional)</label><input id="pais_equipo_consolidado" name="pais_equipo" maxlength="100" placeholder="País o equipo responsable"></div>
                        <div class="panel-acciones"><button class="boton" type="submit">Crear borrador de consolidación</button></div>
                    </form>
                </section>
            <?php elseif ($periodo !== null && in_array($rol, [2, 3], true) && empty($informes) && $disponibilidad !== null): ?>
                <section class="panel">
                    <h2>Disponibilidad de consolidación</h2>
                    <p class="descripcion"><?= $escapar($disponibilidad['mensaje'] ?? 'La consolidación aún no está disponible.') ?></p>
                    <?php if (isset($disponibilidad['total_requeridos'])): ?>
                        <div class="estado-periodo">Informes enviados: <strong><?= (int) ($disponibilidad['total_enviados'] ?? 0) ?> de <?= (int) ($disponibilidad['total_requeridos'] ?? 0) ?></strong>.</div>
                    <?php endif; ?>
                    <?php if (!empty($disponibilidad['pendientes']) && is_array($disponibilidad['pendientes'])): ?>
                        <ul class="pendientes-lista">
                            <?php foreach ($disponibilidad['pendientes'] as $pendiente): ?>
                                <li><?= $escapar($pendiente['nombre_region'] ?? $pendiente['nombre_estado'] ?? $pendiente['autor'] ?? 'Unidad pendiente') ?>: <?= $escapar($pendiente['motivo'] ?? 'Informe pendiente') ?></li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                </section>
            <?php endif; ?>

            <section class="panel">
                <h2><?= $rol === 4 ? 'Consolidación de Finanzas del estado' : 'Informes de Finanzas del período' ?></h2>
                <p class="descripcion"><?= $rol === 4 ? 'Aquí se muestra la consolidación del estado una vez creada. Desde su detalle podrás revisar individualmente los informes recibidos.' : 'Consulta el estado de cada informe y accede a su detalle o documento PDF.' ?></p>
                <?php if ($informes === []): ?>
                    <div class="vacio"><?= $rol === 4 ? 'La consolidación del estado todavía no ha sido creada. Consulta el seguimiento de subcoordinadores para verificar los envíos y crearla cuando todos estén listos.' : 'No hay un Informe 3 creado para tu asignación en este período.' ?></div>
                <?php else: ?>
                    <div class="tabla-contenedor">
                        <table>
                            <thead><tr><th>Informe</th><th>Centro / consolidación</th><th>Estado</th><th>Creación</th><th>Acciones</th></tr></thead>
                            <tbody>
                            <?php foreach ($informes as $inf): ?>
                                <?php
                                $estadoInforme = strtoupper((string) ($inf['estado_informe'] ?? ''));
                                $claseEstadoInforme = $estadoInforme === 'ENVIADO' ? 'enviado' : ($estadoInforme === 'BORRADOR' ? 'borrador' : 'pendiente');
                                ?>
                                <tr>
                                    <td><strong>#<?= (int) ($inf['id_informe'] ?? 0) ?></strong></td>
                                    <td>
                                        <?= $escapar($inf['nombre_centro'] ?? '—') ?>
                                        <?php if (!empty($inf['pais_equipo'])): ?><span class="tabla-detalle"><?= $escapar($inf['pais_equipo']) ?></span><?php endif; ?>
                                    </td>
                                    <td><span class="estado <?= $claseEstadoInforme ?>"><?= $escapar($inf['estado_informe'] ?? 'SIN ESTADO') ?></span></td>
                                    <td><?= $escapar($inf['fecha_creacion'] ?? '') ?></td>
                                    <td>
                                        <div class="acciones">
                                            <a class="boton" href="/informes/finanzas/detalle?id_informe=<?= (int) ($inf['id_informe'] ?? 0) ?>">Abrir / revisar</a>
                                            <a class="boton boton-secundario" target="_blank" rel="noopener" href="/informes/finanzas/pdf?id_informe=<?= (int) ($inf['id_informe'] ?? 0) ?>">Ver PDF</a>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <?php if ($periodo !== null && ($periodo['estado_periodo'] ?? '') !== 'ABIERTO'): ?>
                        <p class="ayuda">El período está cerrado; no se pueden guardar, revisar, reabrir ni enviar informes.</p>
                    <?php endif; ?>
                <?php endif; ?>
            </section>

            <p class="ayuda">Las versiones enviadas quedan bloqueadas en su nivel. Los siguientes niveles trabajan con una copia y conservan la procedencia y el historial de cada corrección.</p>

            <div class="bottom-navigation">
                <a class="button button-secondary" href="/informes">← Volver a gestión de informes</a>
                <a class="button button-outline" href="/dashboard">Panel principal</a>
            </div>
            <?php endif; ?>
        </div>
    </main>
</div>
<script>
(function () {
    const toggle = document.getElementById('menuToggle');
    const overlay = document.getElementById('mobileOverlay');
    function closeMenu() {
        document.body.classList.remove('sidebar-open');
        if (toggle) toggle.setAttribute('aria-expanded', 'false');
    }
    if (toggle) {
        toggle.addEventListener('click', function () {
            const opened = document.body.classList.toggle('sidebar-open');
            toggle.setAttribute('aria-expanded', opened ? 'true' : 'false');
        });
    }
    if (overlay) overlay.addEventListener('click', closeMenu);
    window.addEventListener('resize', function () {
        if (window.innerWidth > 820) closeMenu();
    });
})();
</script>
</body>
</html>
