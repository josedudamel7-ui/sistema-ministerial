<?php
require_once __DIR__ . '/../../auth/csrf.php';
$escapar = static fn(mixed $v): string => htmlspecialchars((string)($v ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$numero = static fn(string|int|float|null $v): string => number_format((float)($v ?? 0), 2, ',', '.');
$informe = $datos['informe'];
$ctx = $datos['contexto'];
$secciones = $datos['secciones'];
$revisiones = $datos['revisiones'];
$revisionesPorOrigen = $datos['revisiones_por_origen'];
$rol = (int)$ctx['id_rol'];
$idInforme = (int)$informe['id_informe'];
$esBorrador = ($informe['estado_informe'] ?? '') === 'BORRADOR';
$puedeEditarInicial = $esBorrador && $rol === 5;
$hayRevisionPendiente = false;
foreach ($revisiones as $revision) if (($revision['estado_revision'] ?? '') === 'PENDIENTE') $hayRevisionPendiente = true;
$puedeEditarRevision = $esBorrador && in_array($rol, [2,3,4], true) && $hayRevisionPendiente;
$puedeEditar = $puedeEditarInicial || $puedeEditarRevision;
$claseMensaje = match ($tipoMensaje ?? 'info') {'exito'=>'exito','error'=>'error',default=>'info'};
$nombreMes = [1=>'Enero',2=>'Febrero',3=>'Marzo',4=>'Abril',5=>'Mayo',6=>'Junio',7=>'Julio',8=>'Agosto',9=>'Septiembre',10=>'Octubre',11=>'Noviembre',12=>'Diciembre'][(int)($informe['mes'] ?? 0)] ?? (string)($informe['mes'] ?? '');
$nombreCampo = ['fecha_recepcion'=>'Fecha de recepción','nombre_aportante'=>'Nombre del aportante','monto'=>'Monto','descripcion'=>'Descripción del gasto'];
$nombreUsuarioVista = trim((string)($ctx['nombre_usuario'] ?? '') . ' ' . (string)($ctx['apellido_usuario'] ?? ''));
$nombreUsuarioVista = $nombreUsuarioVista !== '' ? $nombreUsuarioVista : 'Usuario';
$rolUsuarioVista = (string)($ctx['nombre_rol'] ?? 'Usuario');
$inicialesUsuarioVista = '';
foreach (preg_split('/\s+/', trim($nombreUsuarioVista)) ?: [] as $parteNombreVista) {
    if ($parteNombreVista !== '') {
        $inicialesUsuarioVista .= function_exists('mb_substr')
            ? mb_strtoupper(mb_substr($parteNombreVista, 0, 1, 'UTF-8'), 'UTF-8')
            : strtoupper(substr($parteNombreVista, 0, 1));
    }
    if (strlen($inicialesUsuarioVista) >= 2) { break; }
}
$inicialesUsuarioVista = $inicialesUsuarioVista !== '' ? $inicialesUsuarioVista : 'U';
$rutaLogoBuenasNuevas = __DIR__ . '/../../resources/good_news_global.jpg';
$logoBuenasNuevasVista = is_file($rutaLogoBuenasNuevas)
    ? 'data:image/jpeg;base64,' . base64_encode((string)file_get_contents($rutaLogoBuenasNuevas))
    : null;
?>
<!DOCTYPE html>
<html lang="es"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><title>Informe 3 · #<?= $idInforme ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600;700&display=swap" rel="stylesheet">
<style>
:root{--fondo:#f3f5fb;--panel:#fff;--texto:#17213c;--suave:#68738c;--borde:#e1e6f0;--primario:#382080;--primario-oscuro:#25135c;--primario-claro:#eeeaff;--verde:#117a51;--dorado:#edc66c;--fuente:"Outfit",system-ui,-apple-system,"Segoe UI",sans-serif;--sombra:0 12px 35px rgba(26,23,72,.07)}
*{box-sizing:border-box}html{scroll-behavior:smooth}body{margin:0;min-height:100vh;background:var(--fondo);color:var(--texto);font:400 14px/1.55 var(--fuente)}button,input,textarea{font:inherit}a{color:var(--primario)}
.sidebar{position:fixed;z-index:30;inset:0 auto 0 0;width:264px;display:flex;flex-direction:column;padding:25px 16px 18px;overflow-x:hidden;overflow-y:auto;overscroll-behavior-y:contain;-webkit-overflow-scrolling:touch;scrollbar-width:thin;scrollbar-color:rgba(255,255,255,.42) transparent;color:#fff;background:linear-gradient(180deg,#382080 0%,#302070 58%,#25135c 100%);border-radius:0 0 28px 0;box-shadow:10px 0 35px rgba(30,17,82,.10)}
.sidebar>*{flex-shrink:0}.sidebar::-webkit-scrollbar{width:7px}.sidebar::-webkit-scrollbar-thumb{background:rgba(255,255,255,.34);border:2px solid transparent;border-radius:99px;background-clip:padding-box}.brand{display:flex;align-items:center;gap:12px;padding:0 11px 25px;border-bottom:1px solid rgba(255,255,255,.16)}.brand-mark{width:48px;height:48px;flex:0 0 48px;display:grid;place-items:center;overflow:hidden;border-radius:13px;background:#fff}.brand-mark img{width:100%;height:100%;object-fit:contain}.brand-name{margin:0;font-size:14px;font-weight:700;letter-spacing:.055em}.brand-subtitle{margin:4px 0 0;color:rgba(255,255,255,.72);font-size:11px;line-height:1.35}.nav-title{padding:24px 13px 9px;color:rgba(255,255,255,.56);font-size:10px;font-weight:700;letter-spacing:.14em;text-transform:uppercase}.nav-menu{display:grid;gap:6px}.nav-link{display:flex;align-items:center;gap:13px;width:100%;min-height:47px;padding:11px 13px;border:0;border-radius:13px;background:transparent;color:rgba(255,255,255,.84);font:500 14px/1.25 var(--fuente);text-align:left;text-decoration:none;cursor:pointer;transition:background .18s,color .18s}.nav-link:hover{background:rgba(255,255,255,.10);color:#fff}.nav-link.active{color:var(--primario-oscuro);background:#fff;font-weight:600}.nav-icon{width:20px;height:20px;display:inline-grid;place-items:center;flex:0 0 20px}.nav-icon svg{width:20px;height:20px;fill:none;stroke:currentColor;stroke-width:1.75;stroke-linecap:round;stroke-linejoin:round}.sidebar-spacer{flex:1;min-height:25px}.sidebar-note{display:flex;gap:10px;align-items:flex-start;padding:13px 12px;border:1px solid rgba(255,255,255,.14);border-radius:14px;color:rgba(255,255,255,.76);font-size:11px;line-height:1.45}.sidebar-note strong{display:block;color:#fff;font-size:12px;margin-bottom:3px}.sidebar-footer{margin-top:14px;padding-top:13px;border-top:1px solid rgba(255,255,255,.16)}.logout-form{margin:0}.logout-button{color:rgba(255,255,255,.9)}
.mobile-overlay{display:none}.main{min-height:100vh;margin-left:264px;padding:0 30px 35px}.topbar{position:sticky;top:0;z-index:15;display:flex;align-items:center;justify-content:space-between;gap:20px;min-height:82px;margin:0 -30px 28px;padding:16px 30px;background:rgba(255,255,255,.94);border-bottom:1px solid rgba(225,230,240,.85);backdrop-filter:blur(14px)}.topbar-left{display:flex;align-items:center;gap:14px;min-width:0}.menu-toggle{display:none;width:40px;height:40px;place-items:center;border:1px solid var(--borde);border-radius:12px;background:#fff;color:var(--primario);cursor:pointer}.page-title{margin:0;font-size:clamp(20px,2vw,26px);line-height:1.2;font-weight:600;letter-spacing:-.035em}.page-kicker{display:block;margin-top:4px;color:var(--suave);font-size:12px}.topbar-user{display:flex;align-items:center;gap:10px}.avatar{display:grid;place-items:center;width:42px;height:42px;flex:0 0 42px;border:2px solid #fff;border-radius:50%;color:#fff;background:linear-gradient(145deg,#5d48b0,#2a8bf2);box-shadow:0 0 0 1px #e5e3f4;font-size:13px;font-weight:700}.user-mini-name{display:block;max-width:210px;overflow:hidden;color:var(--texto);font-size:13px;font-weight:600;text-overflow:ellipsis;white-space:nowrap}.user-mini-role{display:block;margin-top:1px;color:var(--suave);font-size:11px}
.content{width:min(100%,1360px);margin:0 auto}.page-hero{display:flex;align-items:flex-start;justify-content:space-between;gap:18px;margin-bottom:18px}.page-hero h2{margin:0;font-size:clamp(22px,2.3vw,29px);font-weight:600;letter-spacing:-.035em}.page-hero p{margin:5px 0 0;color:var(--suave);font-size:13px}.informe-chip{display:inline-flex;align-items:center;min-height:34px;padding:7px 12px;border:1px solid #e5e0f5;border-radius:999px;background:#f5f2ff;color:var(--primario);font-size:12px;font-weight:700;white-space:nowrap}.navegacion{display:flex;flex-wrap:wrap;gap:16px;margin-bottom:17px}.navegacion a{display:inline-flex;align-items:center;gap:7px;color:var(--primario);font-size:13px;font-weight:600;text-decoration:none}.navegacion a:hover{text-decoration:underline}
.panel{min-width:0;padding:24px;margin-bottom:18px;border:1px solid var(--borde);border-radius:18px;background:var(--panel);box-shadow:0 5px 22px rgba(22,31,66,.025)}.panel h2{margin:0 0 8px;color:var(--texto);font-size:18px;font-weight:600;letter-spacing:-.02em}.panel h3{margin:19px 0 8px;color:var(--primario-oscuro);font-size:15px;font-weight:600}.fuente{margin:18px 0;padding:22px;border-color:#e5e1f2;border-radius:16px;background:linear-gradient(180deg,#fff 0%,#fdfcff 100%)}.fuente>h2{padding-bottom:12px;border-bottom:1px solid #eeeaf7;color:var(--primario)}
.meta{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:13px;margin-top:19px}.meta>div{min-width:0;padding:14px 15px;border:1px solid var(--borde);border-radius:13px;background:#fafbfe}.meta small{display:block;margin-bottom:6px;color:var(--suave);font-size:11px}.dato{font-size:14px;font-weight:600;overflow-wrap:anywhere}.pie-acciones{display:flex;justify-content:space-between;align-items:center;gap:14px;flex-wrap:wrap;margin-top:16px}.ayuda{margin:8px 0;color:var(--suave);font-size:12px;line-height:1.65}.estado{display:inline-flex;align-items:center;justify-content:center;padding:6px 11px;border-radius:999px;background:#fff2dc;color:#946215;font-size:11px;font-weight:700;letter-spacing:.02em}.estado.ok{background:#e6f6ee;color:#117a51}.estado.editable{background:#e6f6ee;color:#117a51}
.mensaje{padding:13px 16px;margin-bottom:18px;border:1px solid transparent;border-radius:13px;line-height:1.5;font-size:13px}.mensaje.exito{background:#e9f7ef;color:#176338;border-color:#ccebd8}.mensaje.error{background:#fff0f0;color:#922b2b;border-color:#f4d1d1}.mensaje.info{background:#f1efff;color:#51409a;border-color:#ded8ff}
.totales{display:flex;flex-wrap:wrap;gap:11px;margin:15px 0}.total{flex:1 1 150px;min-width:130px;padding:13px 15px;border:1px solid #e5e1f5;border-radius:13px;background:#f8f6ff}.total small{display:block;margin-bottom:5px;color:var(--suave);font-size:11px}.total strong{display:block;color:var(--primario-oscuro);font-size:17px;font-weight:700;font-variant-numeric:tabular-nums}
.tabla-contenedor{width:100%;overflow-x:auto;border:1px solid var(--borde);border-radius:13px}.tabla,.tabla-revision{width:100%;min-width:690px;border-collapse:separate;border-spacing:0;margin:0}.tabla th,.tabla td,.tabla-revision th,.tabla-revision td{padding:12px;border-bottom:1px solid #edf0f6;text-align:left;vertical-align:middle;font-size:13px}.tabla th,.tabla-revision th{background:#f7f6fc;color:#514b70;font-size:12px;font-weight:600;white-space:nowrap}.tabla tbody tr:last-child td,.tabla-revision tbody tr:last-child td{border-bottom:0}.tabla tbody tr:hover,.tabla-revision tbody tr:hover{background:#fbfaff}.tabla input,.campo input,.campo textarea{width:100%;max-width:100%;min-height:40px;padding:9px 11px;border:1px solid #d9ddeb;border-radius:10px;background:#fff;color:var(--texto);font:400 13px var(--fuente);transition:border-color .18s,box-shadow .18s}.tabla input:focus,.campo input:focus,.campo textarea:focus{outline:0;border-color:#8b7bd0;box-shadow:0 0 0 3px rgba(87,65,160,.12)}.tabla input[type=number]{min-width:110px}.tabla input[type=date]{min-width:145px}.tabla input[readonly]{background:#f4f5f9;color:#68738c}.motivo{margin-top:8px;color:var(--suave);font-size:11px;line-height:1.5}.motivo label{display:grid;gap:4px}.motivo input{min-width:165px;font-size:12px}.procedencia{max-width:320px;color:var(--suave);font-size:11px;line-height:1.5;overflow-wrap:anywhere}.fila{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:15px}.campo{display:flex;flex-direction:column;gap:7px;margin-bottom:13px}.campo label{color:#4b4569;font-size:12px;font-weight:600}.acciones{display:flex;gap:10px;flex-wrap:wrap;align-items:center}.boton{display:inline-flex;align-items:center;justify-content:center;gap:7px;min-height:42px;padding:10px 16px;border:1px solid var(--primario);border-radius:11px;background:var(--primario);color:#fff;text-decoration:none;font:600 13px var(--fuente);cursor:pointer;transition:transform .16s,background .16s,box-shadow .16s}.boton:hover:not(:disabled){background:var(--primario-oscuro);box-shadow:0 7px 17px rgba(56,32,128,.16);transform:translateY(-1px)}.boton:disabled{background:#aab1c2;border-color:#aab1c2;cursor:not-allowed;box-shadow:none}.boton.secundario{border-color:var(--borde);background:#fff;color:var(--primario)}.boton.secundario:hover:not(:disabled){background:#f5f2ff;border-color:#d6cef4;color:var(--primario-oscuro)}.boton.peligro{border-color:#d5b16f;background:#966719;color:#fff}.vacio{padding:17px;border:1px dashed #d8ddec;border-radius:12px;background:#fafbfe;color:var(--suave);line-height:1.6}.panel form{margin:0}.panel form .boton{margin-top:3px}.acciones-informe{justify-content:flex-start;gap:11px}.acciones-informe .form-accion-inline{display:inline-flex}.acciones-informe .boton{min-width:145px}.panel-acciones-principales{padding-top:19px;padding-bottom:19px}
@media(max-width:1120px){.main{margin-left:244px;padding-right:22px;padding-left:22px}.topbar{margin-right:-22px;margin-left:-22px;padding-right:22px;padding-left:22px}.meta{grid-template-columns:repeat(2,minmax(0,1fr))}}
@media(max-width:820px){.sidebar{width:275px;transform:translateX(-105%);transition:transform .22s ease;border-radius:0 22px 22px 0}.sidebar-open .sidebar{transform:translateX(0)}.mobile-overlay{position:fixed;z-index:25;inset:0;display:block;width:100%;height:100%;padding:0;border:0;background:rgba(18,15,45,.42);opacity:0;pointer-events:none;transition:opacity .22s}.sidebar-open .mobile-overlay{opacity:1;pointer-events:auto}.main{margin-left:0;padding:0 18px 28px}.topbar{min-height:72px;gap:10px;margin-right:-18px;margin-left:-18px;margin-bottom:18px;padding:12px 18px}.menu-toggle{display:grid}.topbar-user .user-copy{display:none}.panel{padding:18px}.fuente{padding:17px}.page-hero{flex-direction:column}.fila{grid-template-columns:1fr}.acciones{align-items:stretch;flex-direction:column}.acciones .boton,.pie-acciones .boton{width:100%}.acciones-informe .form-accion-inline{width:100%}.acciones-informe .form-accion-inline .boton{width:100%}.pie-acciones{align-items:stretch}.informe-chip{align-self:flex-start}}
@media(max-width:520px){.meta{grid-template-columns:1fr}.page-title{font-size:19px}.panel{padding:16px}.fuente{padding:14px}.navegacion{gap:9px;flex-direction:column}.totales{display:grid;grid-template-columns:1fr}.total{min-width:0}}
@media(prefers-reduced-motion:reduce){*,*::before,*::after{scroll-behavior:auto!important;transition-duration:.01ms!important}}
</style>
</head><body>
<div class="app">
    <aside class="sidebar" id="sidebar" aria-label="Menú principal">
        <div class="brand">
            <div class="brand-mark">
                <?php if ($logoBuenasNuevasVista !== null): ?>
                    <img src="<?= $escapar($logoBuenasNuevasVista) ?>" alt="Logo de Buenas Nuevas Global">
                <?php else: ?><span style="color:#382080;font-weight:700">BN</span><?php endif; ?>
            </div>
            <div><p class="brand-name">BUENAS NUEVAS</p><p class="brand-subtitle">Sistema de Informes Ministeriales</p></div>
        </div>
        <div class="nav-title">Menú principal</div>
        <nav class="nav-menu" aria-label="Secciones">
            <a class="nav-link" href="/dashboard"><span class="nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="m3 10 9-7 9 7"></path><path d="M5 9v11h14V9M9 20v-6h6v6"></path></svg></span><span>Inicio</span></a>
            <a class="nav-link" href="/dashboard#mi-informacion"><span class="nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><circle cx="12" cy="8" r="4"></circle><path d="M4 21a8 8 0 0 1 16 0"></path></svg></span><span>Mi información</span></a>
            <a class="nav-link active" href="/informes" aria-current="page"><span class="nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8Z"></path><path d="M14 2v6h6M8 13h8M8 17h8"></path></svg></span><span>Informes ministeriales</span></a>
        </nav>
        <div class="sidebar-spacer"></div>
        <div class="sidebar-note"><span class="nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M12 22s8-4 8-11V5l-8-3-8 3v6c0 7 8 11 8 11Z"></path><path d="m9 12 2 2 4-4"></path></svg></span><div><strong>Acceso seguro</strong>Tu sesión y tus permisos se gestionan de acuerdo con tu rol.</div></div>
        <div class="sidebar-footer"><form class="logout-form" action="/logout" method="POST"><?= csrfField() ?><button class="nav-link logout-button" type="submit"><span class="nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M10 17l5-5-5-5M15 12H3"></path><path d="M12 3h6a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-6"></path></svg></span><span>Cerrar sesión</span></button></form></div>
    </aside>
    <button class="mobile-overlay" id="mobileOverlay" type="button" aria-label="Cerrar menú"></button>
    <main class="main">
        <header class="topbar">
            <div class="topbar-left">
                <button class="menu-toggle" id="menuToggle" type="button" aria-label="Abrir menú" aria-expanded="false" aria-controls="sidebar"><svg viewBox="0 0 24 24" width="21" height="21" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><path d="M4 6h16M4 12h16M4 18h16"></path></svg></button>
                <div><h1 class="page-title">Informe 3 · Finanzas</h1><span class="page-kicker">Sistema de Informes Ministeriales · Buenas Nuevas</span></div>
            </div>
            <div class="topbar-user"><div class="avatar" aria-hidden="true"><?= $escapar($inicialesUsuarioVista) ?></div><div class="user-copy"><span class="user-mini-name"><?= $escapar($nombreUsuarioVista) ?></span><span class="user-mini-role"><?= $escapar($rolUsuarioVista) ?></span></div></div>
        </header>
        <div class="content">
            <div class="page-hero"><div><h2>Informe Mensual de Finanzas</h2><p>Registro y seguimiento de aportes recibidos, uso de fondos y revisiones por nivel.</p></div><span class="informe-chip">Informe #<?= $idInforme ?></span></div>
<?php if (($mensaje ?? null) !== null): ?><div class="mensaje <?= $claseMensaje ?>" role="status"><?= $escapar($mensaje) ?></div><?php endif; ?>
<section class="panel"><div class="pie-acciones"><div><h2><?= $escapar($informe['nombre_centro'] ?? 'Centro sin nombre') ?></h2><p class="ayuda">Persona que completa el formulario: <?= $escapar($informe['nombre_persona_crea'] ?? 'No disponible') ?></p></div><span class="estado <?= !$esBorrador?'ok':'' ?>"><?= $escapar($informe['estado_informe']) ?></span></div>
<div class="meta">
<div><small>País/Equipo</small><div class="dato"><?= $escapar(($informe['pais_equipo'] ?? '') !== '' ? $informe['pais_equipo'] : 'No especificado') ?></div></div>
<div><small>Mes de informe</small><div class="dato"><?= $escapar($nombreMes) ?> <?= (int)$informe['anio'] ?></div></div>
<div><small>Fecha de creación</small><div class="dato"><?= $escapar($informe['fecha_creacion'] ?? '') ?></div></div>
<div><small>Rol de esta unidad</small><div class="dato"><?= $escapar($ctx['nombre_rol'] ?? '') ?></div></div>
<div><small>Región / Estado</small><div class="dato"><?= $escapar(trim((string)($ctx['nombre_region'] ?? '') . ((string)($ctx['nombre_estado'] ?? '') !== '' ? ' · ' . $ctx['nombre_estado'] : '')) ?: 'No aplica') ?></div></div>
<div><small>Fecha de envío</small><div class="dato"><?= $escapar($informe['fecha_envio'] ?? 'Pendiente de envío') ?></div></div>
</div>
<div class="totales"><div class="total"><small>Total recibido</small><strong>Bs <?= $numero($datos['total_aportes']) ?></strong></div><div class="total"><small>Total usado</small><strong>Bs <?= $numero($datos['total_gastos']) ?></strong></div><div class="total"><small>Saldo general</small><strong>Bs <?= $numero($datos['saldo']) ?></strong></div></div>
<?php if ($rol === 5): ?>
<p class="ayuda">Regla de control: para cada fuente, el total de aportes recibidos debe coincidir exactamente con el total del uso de fondos. Cuando no se recibieron fondos, deja la sección sin aportes ni gastos; al guardar, el sistema registra automáticamente «SIN FONDOS» por Bs 0,00. El marcador no es un gasto real.</p>
<?php else: ?>
<p class="ayuda">Regla de consolidación: el sistema combina los aportes y usos reales de todos los informes recibidos. Las filas «SIN FONDOS» de los informes de origen se omiten y no se copian al consolidado; si una fuente no tiene movimientos reales en ningún origen, su tabla puede quedar vacía. El balance se comprueba por cada informe de origen.</p>
<?php endif; ?>
</section>

<?php if ($puedeEditar): ?>
<form method="post" action="/informes/finanzas/guardar" id="form-finanzas"><?= csrfField() ?><input type="hidden" name="id_informe" value="<?= $idInforme ?>">
<?php if ($puedeEditarInicial): ?>
<section class="panel"><h2>Datos del formulario</h2><div class="fila"><div class="campo"><label for="nombre_centro">Nombre del centro *</label><input id="nombre_centro" name="nombre_centro" maxlength="150" required value="<?= $escapar($informe['nombre_centro'] ?? '') ?>"></div><div class="campo"><label for="pais_equipo">País/Equipo</label><input id="pais_equipo" name="pais_equipo" maxlength="100" value="<?= $escapar($informe['pais_equipo'] ?? '') ?>"></div></div></section>
<?php endif; ?>
<?php foreach ([1=>'EMPRESAS',2=>'IGLESIAS',3=>'PERSONAS NATURALES',4=>'PASTORAL EVANGÉLICA PENITENCIARIA'] as $idFuente=>$nombreFuente): $sec=$secciones[$idFuente]; ?>
<section class="panel fuente" data-fuente="<?= $idFuente ?>"><h2><?= $idFuente ?>. <?= $escapar($nombreFuente) ?></h2>
<h3>Aportes recibidos</h3><p class="ayuda">Registra una fila por cada aporte. Fecha, nombre del aportante y monto son campos obligatorios para cada fila que tenga algún dato.</p>
<div class="tabla-contenedor"><table class="tabla"><thead><tr><th>Fecha de recepción</th><th>Nombre de la empresa / iglesia / persona / fuente</th><th>Monto (Bs)</th><?php if ($puedeEditarRevision): ?><th>Procedencia</th><?php endif; ?></tr></thead><tbody class="cuerpo-aportes">
<?php if ($puedeEditarInicial): ?>
<?php $rowsA=$sec['aportes']; if ($rowsA===[]) $rowsA=[['fecha_recepcion'=>'','nombre_aportante'=>'','monto'=>'']]; foreach($rowsA as $a): ?>
<tr><td><input type="date" name="aportes[<?= $idFuente ?>][fecha_recepcion][]" value="<?= $escapar($a['fecha_recepcion'] ?? '') ?>" aria-label="Fecha de recepción"></td><td><input type="text" name="aportes[<?= $idFuente ?>][nombre_aportante][]" maxlength="255" value="<?= $escapar($a['nombre_aportante'] ?? '') ?>" aria-label="Nombre del aportante"></td><td><input type="number" min="0.01" step="0.01" name="aportes[<?= $idFuente ?>][monto][]" value="<?= $escapar($a['monto'] ?? '') ?>" aria-label="Monto"></td></tr>
<?php endforeach; ?>
<?php else: ?>
<?php foreach($sec['aportes'] as $a): $idA=(int)$a['id_aporte']; $origen=(int)($a['source_report_id'] ?? 0); $rev=$revisionesPorOrigen[$origen] ?? null; $editable=$puedeEditarRevision && $origen>0 && ($rev['estado_revision'] ?? '')==='PENDIENTE'; ?>
<tr><td><?php if ($editable): ?><input type="date" name="aportes[<?= $idA ?>][fecha_recepcion]" value="<?= $escapar($a['fecha_recepcion']) ?>" aria-label="Fecha de recepción"><?php else: ?><?= $escapar($a['fecha_recepcion']) ?><?php endif; ?><?php if($editable): ?><div class="motivo"><label>Motivo si cambia la fecha <input name="motivos_aporte[<?= $idA ?>][fecha_recepcion]" maxlength="500" placeholder="Justificación de la corrección"></label></div><?php endif; ?></td>
<td><?php if ($editable): ?><input type="text" name="aportes[<?= $idA ?>][nombre_aportante]" maxlength="255" value="<?= $escapar($a['nombre_aportante']) ?>" aria-label="Nombre del aportante"><?php else: ?><?= $escapar($a['nombre_aportante']) ?><?php endif; ?><?php if($editable): ?><div class="motivo"><label>Motivo si cambia el nombre <input name="motivos_aporte[<?= $idA ?>][nombre_aportante]" maxlength="500" placeholder="Justificación de la corrección"></label></div><?php endif; ?></td>
<td><?php if ($editable): ?><input type="number" min="0.01" step="0.01" name="aportes[<?= $idA ?>][monto]" value="<?= $escapar($a['monto']) ?>" aria-label="Monto"><?php else: ?>Bs <?= $numero($a['monto']) ?><?php endif; ?><?php if($editable): ?><div class="motivo"><label>Motivo si cambia el monto <input name="motivos_aporte[<?= $idA ?>][monto]" maxlength="500" placeholder="Justificación de la corrección"></label></div><?php endif; ?></td>
<?php if($puedeEditarRevision): ?><td><div class="procedencia"><?= $escapar($a['ruta_origen'] ?: $a['origen_label']) ?><br>Informe origen: #<?= (int)($a['source_report_id'] ?? 0) ?><?php if(!$editable): ?><br><strong>Fila bloqueada por estado de revisión.</strong><?php endif; ?></div></td><?php endif; ?></tr>
<?php endforeach; if ($sec['aportes']===[]): ?><tr><td colspan="<?= $puedeEditarRevision?4:3 ?>" class="ayuda">No hay aportes registrados en esta fuente.</td></tr><?php endif; ?>
<?php endif; ?>
</tbody></table></div>
<?php if ($puedeEditarInicial): ?><p><button class="boton secundario" type="button" data-agregar="aporte" data-fuente="<?= $idFuente ?>">+ Agregar aporte</button></p><?php endif; ?>
<div class="fila"><div><h3>Uso de fondos</h3><p class="ayuda">Una fila por cada uso del dinero. Si no hubo fondos, deja aportes y gastos vacíos: al guardar, el sistema registra «SIN FONDOS» por Bs 0,00. Si después agregas aportes, el marcador se retira automáticamente.</p></div><div class="totales"><div class="total"><small>Recibido (guardado)</small><strong>Bs <?= $numero($sec['total_aportes']) ?></strong></div><div class="total"><small>Usado (guardado)</small><strong>Bs <?= $numero($sec['total_gastos']) ?></strong></div><div class="total"><small>Diferencia</small><strong>Bs <?= $numero($sec['diferencia']) ?></strong></div></div></div>
<div class="tabla-contenedor"><table class="tabla"><thead><tr><th>Descripción del gasto</th><th>Monto (Bs)</th><?php if ($puedeEditarRevision): ?><th>Procedencia</th><?php endif; ?></tr></thead><tbody class="cuerpo-gastos">
<?php if ($puedeEditarInicial): ?>
<?php $rowsG=$sec['gastos']; if($rowsG===[]) $rowsG=[['descripcion'=>'','monto'=>'']]; foreach($rowsG as $g): ?><tr><td><input type="text" name="gastos[<?= $idFuente ?>][descripcion][]" maxlength="500" value="<?= $escapar($g['descripcion'] ?? '') ?>" aria-label="Descripción del gasto"></td><td><input type="number" min="0" step="0.01" name="gastos[<?= $idFuente ?>][monto][]" value="<?= $escapar($g['monto'] ?? '') ?>" aria-label="Monto del gasto"></td></tr><?php endforeach; ?>
<?php else: ?>
<?php foreach($sec['gastos'] as $g): $idG=(int)$g['id_gasto']; $origen=(int)($g['source_report_id'] ?? 0); $rev=$revisionesPorOrigen[$origen] ?? null; $editable=$puedeEditarRevision && $origen>0 && ($rev['estado_revision'] ?? '')==='PENDIENTE'; ?>
<tr><td><?php if($editable): ?><input type="text" name="gastos[<?= $idG ?>][descripcion]" maxlength="500" value="<?= $escapar($g['descripcion']) ?>" aria-label="Descripción del gasto"><?php else: ?><?= $escapar($g['descripcion']) ?><?php endif; ?><?php if($editable): ?><div class="motivo"><label>Motivo si cambia la descripción <input name="motivos_gasto[<?= $idG ?>][descripcion]" maxlength="500" placeholder="Justificación de la corrección"></label></div><?php endif; ?></td>
<td><?php if($editable): ?><input type="number" min="0" step="0.01" name="gastos[<?= $idG ?>][monto]" value="<?= $escapar($g['monto']) ?>" aria-label="Monto del gasto"><?php else: ?>Bs <?= $numero($g['monto']) ?><?php endif; ?><?php if($editable): ?><div class="motivo"><label>Motivo si cambia el monto <input name="motivos_gasto[<?= $idG ?>][monto]" maxlength="500" placeholder="Justificación de la corrección"></label></div><?php endif; ?></td>
<?php if($puedeEditarRevision): ?><td><div class="procedencia"><?= $escapar($g['ruta_origen'] ?: $g['origen_label']) ?><br>Informe origen: #<?= (int)($g['source_report_id'] ?? 0) ?><?php if(!$editable): ?><br><strong>Fila bloqueada por estado de revisión.</strong><?php endif; ?></div></td><?php endif; ?></tr>
<?php endforeach; if($sec['gastos']===[]): ?><tr><td colspan="<?= $puedeEditarRevision?3:2 ?>" class="ayuda">No hay gastos registrados en esta fuente.</td></tr><?php endif; ?>
<?php endif; ?></tbody></table></div>
<?php if($puedeEditarInicial): ?><p><button class="boton secundario" type="button" data-agregar="gasto" data-fuente="<?= $idFuente ?>">+ Agregar uso de fondos</button></p><?php endif; ?>
</section>
<?php endforeach; ?>
</form>
<?php else: ?>
<?php foreach ([1=>'EMPRESAS',2=>'IGLESIAS',3=>'PERSONAS NATURALES',4=>'PASTORAL EVANGÉLICA PENITENCIARIA'] as $idFuente=>$nombreFuente): $sec=$secciones[$idFuente]; ?>
<section class="panel fuente"><h2><?= $idFuente ?>. <?= $escapar($nombreFuente) ?></h2><h3>Aportes recibidos</h3><div class="tabla-contenedor"><table class="tabla"><thead><tr><th>Fecha</th><th>Aportante</th><th>Monto (Bs)</th><?php if(in_array($rol,[2,3,4],true)): ?><th>Procedencia</th><?php endif; ?></tr></thead><tbody>
<?php if($sec['aportes']===[]): ?><tr><td colspan="<?= in_array($rol,[2,3,4],true)?4:3 ?>">Sin aportes registrados.</td></tr><?php else: foreach($sec['aportes'] as $a): ?><tr><td><?= $escapar($a['fecha_recepcion']) ?></td><td><?= $escapar($a['nombre_aportante']) ?></td><td>Bs <?= $numero($a['monto']) ?></td><?php if(in_array($rol,[2,3,4],true)): ?><td class="procedencia"><?= $escapar($a['ruta_origen'] ?: $a['origen_label']) ?><?php if(!empty($a['source_report_id'])): ?><br>Informe origen: #<?= (int)$a['source_report_id'] ?><?php endif; ?></td><?php endif; ?></tr><?php endforeach; endif; ?>
</tbody></table></div><h3>Uso de fondos</h3><div class="tabla-contenedor"><table class="tabla"><thead><tr><th>Descripción</th><th>Monto (Bs)</th><?php if(in_array($rol,[2,3,4],true)): ?><th>Procedencia</th><?php endif; ?></tr></thead><tbody>
<?php if($sec['gastos']===[]): ?><tr><td colspan="<?= in_array($rol,[2,3,4],true)?3:2 ?>">Sin usos registrados.</td></tr><?php else: foreach($sec['gastos'] as $g): ?><tr><td><?= $escapar($g['descripcion']) ?></td><td>Bs <?= $numero($g['monto']) ?></td><?php if(in_array($rol,[2,3,4],true)): ?><td class="procedencia"><?= $escapar($g['ruta_origen'] ?: $g['origen_label']) ?><?php if(!empty($g['source_report_id'])): ?><br>Informe origen: #<?= (int)$g['source_report_id'] ?><?php endif; ?></td><?php endif; ?></tr><?php endforeach; endif; ?>
</tbody></table></div><div class="totales"><div class="total"><small>Recibido</small><strong>Bs <?= $numero($sec['total_aportes']) ?></strong></div><div class="total"><small>Usado</small><strong>Bs <?= $numero($sec['total_gastos']) ?></strong></div><div class="total"><small>Diferencia</small><strong>Bs <?= $numero($sec['diferencia']) ?></strong></div></div></section>
<?php endforeach; ?>
<?php endif; ?>


<?php if (in_array($rol,[2,3,4],true) && $revisiones!==[]): ?>
<section class="panel"><h2>Revisión individual de informes recibidos</h2><p class="ayuda">Para cada informe de origen, revisa sus aportes y gastos identificados por procedencia. Si corriges un campo, el motivo es obligatorio. No finalices una revisión hasta verificar que cada una de sus cuatro fuentes esté balanceada.</p>
<div class="tabla-contenedor"><table class="tabla-revision"><thead><tr><th>Informe recibido</th><th>Unidad / responsable de origen</th><th>Estado de revisión</th><th>Acción</th></tr></thead><tbody>
<?php foreach($revisiones as $rev): $revStatus=(string)$rev['estado_revision']; ?><tr id="revision-origen-<?= (int)$rev['id_informe_origen'] ?>" style="scroll-margin-top:110px"><td>#<?= (int)$rev['id_informe_origen'] ?><br><span class="ayuda"><?= $escapar($rev['centro_origen'] ?? '') ?></span></td><td><?= $escapar($rev['nombre_usuario_origen'] ?? 'Usuario sin nombre') ?><br><?= $escapar(trim((string)($rev['nombre_region_origen'] ?? '').((string)($rev['nombre_estado_origen'] ?? '')!==''?' · '.$rev['nombre_estado_origen']:''))) ?><br><span class="ayuda">Rol de origen: <?= (int)$rev['rol_origen'] ?></span></td><td><span class="estado <?= $revStatus==='REVISADO'?'ok':'' ?>"><?= $escapar($revStatus) ?></span><?php if(!empty($rev['fecha_revision'])): ?><br><span class="ayuda"><?= $escapar($rev['fecha_revision']) ?></span><?php endif; ?></td><td>
<?php if($esBorrador && $revStatus==='PENDIENTE'): ?><form method="post" action="/informes/finanzas/revisar"><?= csrfField() ?><input type="hidden" name="id_informe" value="<?= $idInforme ?>"><input type="hidden" name="id_informe_origen" value="<?= (int)$rev['id_informe_origen'] ?>"><button class="boton" type="submit">Marcar como revisado</button></form>
<?php elseif($esBorrador && $revStatus==='REVISADO'): ?><form method="post" action="/informes/finanzas/reabrir"><?= csrfField() ?><input type="hidden" name="id_informe" value="<?= $idInforme ?>"><input type="hidden" name="id_informe_origen" value="<?= (int)$rev['id_informe_origen'] ?>"><button class="boton secundario" type="submit" onclick="return confirm('¿Reabrir esta revisión? El informe destino sigue en borrador.');">Reabrir revisión</button></form>
<?php else: ?><span class="ayuda">Informe ya enviado; revisión bloqueada.</span><?php endif; ?></td></tr><?php endforeach; ?>
</tbody></table></div>
<?php if($esBorrador && $hayRevisionPendiente): ?><p class="ayuda">Quedan revisiones pendientes. El envío de la consolidación se bloqueará mientras exista alguna revisión sin finalizar.</p><?php elseif($esBorrador): ?><p class="ayuda">Todas las revisiones están marcadas como revisadas. Antes del envío, el sistema volverá a comprobar el balance de las cuatro fuentes.</p><?php endif; ?></section>
<?php endif; ?>

<section class="panel panel-acciones-principales" aria-label="Acciones del informe">
<div class="acciones acciones-informe">
<?php if ($puedeEditar): ?><button class="boton" type="submit" form="form-finanzas" formaction="/informes/finanzas/guardar">Guardar cambios</button><?php endif; ?>
<?php if ($esBorrador): $envioBloqueado = in_array($rol,[2,3,4],true) && $hayRevisionPendiente; ?>
<form class="form-accion-inline" method="post" action="/informes/finanzas/enviar"><?= csrfField() ?><input type="hidden" name="id_informe" value="<?= $idInforme ?>"><button class="boton secundario" type="submit" <?= $envioBloqueado?'disabled':'' ?> onclick="return confirm('¿Confirmas el envío? El informe quedará bloqueado para edición en este nivel.');">Enviar Informe</button></form>
<?php endif; ?>
<a class="boton" target="_blank" rel="noopener" href="/informes/finanzas/pdf?id_informe=<?= $idInforme ?>">Generar/Ver PDF</a>
<a class="boton secundario" href="/informes/finanzas?id_periodo=<?= (int)$informe['id_periodo'] ?>">Volver al listado</a>
</div>
<?php if (!empty($envioBloqueado) && $esBorrador): ?><p class="ayuda">Envío bloqueado: hay revisiones individuales pendientes.</p><?php endif; ?>
</section>

<section class="panel"><h2>Historial de correcciones</h2>
<?php if(($datos['historial'] ?? [])===[]): ?><div class="vacio">No se han registrado correcciones en este informe.</div><?php else: ?><div class="tabla-contenedor"><table class="tabla"><thead><tr><th>Informe de origen</th><th>Registro / campo</th><th>Valor anterior</th><th>Valor corregido</th><th>Motivo</th><th>Responsable / fecha</th></tr></thead><tbody>
<?php foreach($datos['historial'] as $cambio): ?><tr><td>#<?= (int)$cambio['id_informe_origen'] ?><br><?= $escapar($cambio['centro_origen'] ?? '') ?></td><td><?= !empty($cambio['id_aporte'])?'Aporte #'.(int)$cambio['id_aporte']:'Gasto #'.(int)($cambio['id_gasto'] ?? 0) ?><br><?= $escapar($nombreCampo[$cambio['campo_modificado']] ?? $cambio['campo_modificado']) ?></td><td><?= $escapar($cambio['valor_anterior']) ?></td><td><?= $escapar($cambio['valor_nuevo']) ?></td><td><?= $escapar($cambio['motivo']) ?></td><td><?= $escapar($cambio['nombre_revisor'] ?? '') ?><br><?= $escapar($cambio['fecha_modificacion'] ?? '') ?></td></tr><?php endforeach; ?>
</tbody></table></div><?php endif; ?></section>

        </div><!-- /.content -->
    </main>
</div><!-- /.app -->
<script>
(function(){
  const menuToggle = document.getElementById('menuToggle');
  const mobileOverlay = document.getElementById('mobileOverlay');
  function cerrarMenu(){document.body.classList.remove('sidebar-open');if(menuToggle)menuToggle.setAttribute('aria-expanded','false');}
  if(menuToggle){menuToggle.addEventListener('click',function(){const abierto=document.body.classList.toggle('sidebar-open');menuToggle.setAttribute('aria-expanded',abierto?'true':'false');});}
  if(mobileOverlay){mobileOverlay.addEventListener('click',cerrarMenu);}
  window.addEventListener('resize',function(){if(window.innerWidth>820)cerrarMenu();});
})();
(function(){
  const nombresFuente = {1:'EMPRESAS',2:'IGLESIAS',3:'PERSONAS NATURALES',4:'PASTORAL EVANGÉLICA PENITENCIARIA'};
  document.querySelectorAll('[data-agregar]').forEach(function(boton){
    boton.addEventListener('click', function(){
      const tipo = boton.getAttribute('data-agregar');
      const fuente = boton.getAttribute('data-fuente');
      const seccion = document.querySelector('.fuente[data-fuente="'+fuente+'"]');
      if(!seccion) return;
      const tbody = seccion.querySelector(tipo==='aporte'?'.cuerpo-aportes':'.cuerpo-gastos');
      if(!tbody) return;
      const fila = document.createElement('tr');
      if(tipo==='aporte'){
        fila.innerHTML = '<td><input type="date" name="aportes['+fuente+'][fecha_recepcion][]" aria-label="Fecha de recepción"></td><td><input type="text" maxlength="255" name="aportes['+fuente+'][nombre_aportante][]" aria-label="Nombre del aportante"></td><td><input type="number" min="0.01" step="0.01" name="aportes['+fuente+'][monto][]" aria-label="Monto"></td>';
      } else {
        fila.innerHTML = '<td><input type="text" maxlength="500" name="gastos['+fuente+'][descripcion][]" aria-label="Descripción del gasto"></td><td><input type="number" min="0" step="0.01" name="gastos['+fuente+'][monto][]" aria-label="Monto del gasto"></td>';
      }
      tbody.appendChild(fila);
    });
  });
})();
</script>
</body></html>
