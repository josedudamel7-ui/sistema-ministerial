<?php

declare(strict_types=1);

// Datos de presentación que no forman parte de la consulta de revisión.
$mesesVista = [
    1 => 'Enero',
    2 => 'Febrero',
    3 => 'Marzo',
    4 => 'Abril',
    5 => 'Mayo',
    6 => 'Junio',
    7 => 'Julio',
    8 => 'Agosto',
    9 => 'Septiembre',
    10 => 'Octubre',
    11 => 'Noviembre',
    12 => 'Diciembre',
];

$nombrePeriodo = static function (array $datosPeriodo) use ($mesesVista): string {
    $numeroMes = (int) ($datosPeriodo['mes'] ?? 0);
    $mes = $mesesVista[$numeroMes] ?? (string) ($datosPeriodo['mes'] ?? 'Período');
    $anio = trim((string) ($datosPeriodo['anio'] ?? ''));

    return trim($mes . ' ' . $anio);
};

$nombreUsuarioVista = trim(
    (string) ($_SESSION['nombre'] ?? '') . ' ' . (string) ($_SESSION['apellido'] ?? '')
);
if ($nombreUsuarioVista === '') {
    $nombreUsuarioVista = (string) ($_SESSION['usuario_login'] ?? 'Usuario');
}
$rolUsuarioVista = (string) ($_SESSION['nombre_rol'] ?? 'Usuario');

$inicialesUsuarioVista = '';
foreach (preg_split('/\\s+/', trim($nombreUsuarioVista)) ?: [] as $parteNombreVista) {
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

$claseMensaje = match ($tipoMensaje ?? 'info') {
    'exito' => 'exito',
    'error' => 'error',
    default => 'info',
};

$etiquetasRevision = [
    'SIN_INICIAR' => 'SIN INICIAR',
    'EN_REVISION' => 'EN REVISIÓN',
    'REVISADO' => 'REVISADO',
];

?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Revisión de informes | Sistema de Informes Ministeriales</title>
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
    </style>
</head>
<body>
<div class="app">
    <aside class="sidebar" id="sidebar" aria-label="Menú principal">
        <div class="brand"><div class="brand-mark"><?php if ($logoBuenasNuevasVista !== null): ?><img src="<?= $escapar($logoBuenasNuevasVista) ?>" alt="Logo de Buenas Nuevas Global"><?php else: ?><span style="color:#382080;font-weight:700">BN</span><?php endif; ?></div><div><p class="brand-name">BUENAS NUEVAS</p><p class="brand-subtitle">Sistema de Informes Ministeriales</p></div></div>
        <div class="nav-title">Menú principal</div>
        <nav class="nav-menu"><a class="nav-link" href="/dashboard"><span class="nav-icon"><svg viewBox="0 0 24 24"><path d="m3 10 9-7 9 7M5 9v11h14V9M9 20v-6h6v6"/></svg></span>Inicio</a><a class="nav-link" href="/dashboard#mi-informacion"><span class="nav-icon"><svg viewBox="0 0 24 24"><circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/></svg></span>Mi información</a><a class="nav-link active" href="/informes"><span class="nav-icon"><svg viewBox="0 0 24 24"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8Z M14 2v6h6M8 13h8M8 17h8"/></svg></span>Informes ministeriales</a></nav>
        <div class="sidebar-spacer"></div><div class="sidebar-note"><strong>Acceso seguro</strong>Tu sesión y tus permisos se gestionan de acuerdo con tu rol.</div>
        <div class="sidebar-footer"><form class="logout-form" action="/logout" method="POST"><?= csrfField() ?><button class="nav-link logout-button" type="submit"><span class="nav-icon"><svg viewBox="0 0 24 24"><path d="M10 17l5-5-5-5M15 12H3M12 3h6a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-6"/></svg></span>Cerrar sesión</button></form></div>
    </aside>
    <button class="mobile-overlay" id="mobileOverlay" type="button" aria-label="Cerrar menú"></button>
    <main class="main">
        <header class="topbar"><div class="topbar-left"><button class="menu-toggle" id="menuToggle" type="button" aria-label="Abrir menú" aria-expanded="false" aria-controls="sidebar">☰</button><div><h1 class="page-title">Revisión de informes</h1><span class="page-kicker">Sistema de Informes Ministeriales · Informe 1</span></div></div><div class="topbar-user"><div class="avatar"><?= $escapar($inicialesUsuarioVista) ?></div><div class="user-copy"><span class="user-mini-name"><?= $escapar($nombreUsuarioVista) ?></span><span class="user-mini-role"><?= $escapar($rolUsuarioVista) ?></span></div></div></header>
        <div class="content">
            <div class="page-hero"><div><h2>Revisión de informes de subcoordinadores</h2><p>Estado: <?= $escapar($asignacion->nombreEstado ?? '') ?> · Revisa, corrige y valida los informes recibidos.</p></div></div>
    <?php if ($mensaje !== null): ?>
        <div class="mensaje <?= $escapar($claseMensaje) ?>" role="status"><?= $escapar($mensaje) ?></div>
    <?php endif; ?>

    <section class="panel">
        <h2>Informes que le corresponden a tu estado</h2>
        <p class="descripcion">
            Cada subcoordinador aparece identificado con su propio informe. Abre cada uno, corrige los valores
            que sea necesario (explicando el motivo) y márcalo como revisado. Los valores originales del
            subcoordinador nunca se modifican.
        </p>

        <form method="get" action="/informes/revision-informe-1" class="filtro">
            <label for="id_periodo"><strong>Período:</strong></label>
            <select name="id_periodo" id="id_periodo" onchange="this.form.submit()">
                <?php foreach ($periodos as $p): ?>
                    <option value="<?= (int) $p['id_periodo'] ?>" <?= (int) $p['id_periodo'] === (int) $periodo['id_periodo'] ? 'selected' : '' ?>>
                        <?= $escapar($nombrePeriodo($p)) ?> (<?= $escapar($p['estado_periodo']) ?>)
                    </option>
                <?php endforeach; ?>
            </select>
            <noscript><button class="boton boton-secundario" type="submit">Ver</button></noscript>
        </form>

        <div class="resumen">
            <div><strong><?= (int) $resumen['total'] ?></strong>Subcoordinadores</div>
            <div><strong><?= (int) $resumen['enviadas'] ?></strong>Informes enviados</div>
            <div><strong><?= (int) $resumen['revisadas'] ?></strong>Informes revisados</div>
        </div>

        <?php if ($resumen['listo_para_consolidar']): ?>
            <div class="mensaje exito" style="margin-top:16px">
                Todos los informes de tus subcoordinadores fueron enviados y revisados.
                Ya puedes crear tu consolidado desde
                <a href="/informes?id_periodo=<?= (int) $periodo['id_periodo'] ?>">Gestión de informes</a>.
            </div>
        <?php endif; ?>
    </section>

    <section class="panel">
        <?php if ($fuentes === []): ?>
            <div class="vacio">
                No hay subcoordinadores activos asignados a tu estado.
            </div>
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
                    <?php foreach ($fuentes as $f): ?>
                        <?php
                        $claveRevision = strtolower((string) $f['estado_revision']);
                        $etiqueta = $etiquetasRevision[$f['estado_revision']] ?? (string) $f['estado_revision'];
                        ?>
                        <tr>
                            <td>
                                <strong><?= $escapar($f['autor']) ?></strong>
                                <div class="descripcion"><?= $escapar($f['nombre_estado']) ?></div>
                            </td>
                            <td>
                                <?php if ($f['id_informe'] !== null): ?>
                                    #<?= (int) $f['id_informe'] ?>
                                <?php else: ?>
                                    <span class="descripcion">No ha creado su informe</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($f['enviado']): ?>
                                    <span class="estado revisado">ENVIADO</span>
                                    <?php if (!empty($f['fecha_envio'])): ?>
                                        <div class="descripcion"><?= $escapar($f['fecha_envio']) ?></div>
                                    <?php endif; ?>
                                <?php elseif ($f['estado_informe'] !== null): ?>
                                    <span class="estado no_enviado"><?= $escapar($f['estado_informe']) ?></span>
                                    <div class="descripcion">Aún no lo ha enviado</div>
                                <?php else: ?>
                                    <span class="estado no_enviado">SIN INFORME</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($f['enviado']): ?>
                                    <span class="estado <?= $escapar($claveRevision) ?>"><?= $escapar($etiqueta) ?></span>
                                <?php else: ?>
                                    <span class="descripcion">—</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($f['enviado'] && $f['estado_revision'] !== 'SIN_INICIAR'): ?>
                                    <span class="<?= $f['total_modificados'] > 0 ? 'modificados' : '' ?>">
                                        <?= (int) $f['total_modificados'] ?>
                                    </span>
                                <?php else: ?>
                                    <span class="descripcion">—</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($f['enviado']): ?>
                                    <a class="boton" href="/informes/revision-informe-1/detalle?id=<?= (int) $f['id_informe'] ?>">
                                        <?= $f['estado_revision'] === 'SIN_INICIAR' ? 'Revisar' : 'Abrir' ?>
                                    </a>
                                <?php else: ?>
                                    <span class="descripcion">Esperando envío</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>

    <div class="bottom-navigation">
        <a class="button button-secondary" href="/informes">← Volver a gestión de informes</a>
        <a class="button button-outline" href="/dashboard">Panel principal</a>
    </div>
        </div>
    </main>
</div>
<script>
(function(){const t=document.getElementById('menuToggle'),o=document.getElementById('mobileOverlay');function closeMenu(){document.body.classList.remove('sidebar-open');if(t)t.setAttribute('aria-expanded','false');}if(t)t.addEventListener('click',function(){const open=document.body.classList.toggle('sidebar-open');t.setAttribute('aria-expanded',open?'true':'false');});if(o)o.addEventListener('click',closeMenu);window.addEventListener('resize',function(){if(window.innerWidth>820)closeMenu();});})();
</script>
</body>
</html>
