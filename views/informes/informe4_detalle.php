<?php
$meses = [1=>'Enero',2=>'Febrero',3=>'Marzo',4=>'Abril',5=>'Mayo',6=>'Junio',7=>'Julio',8=>'Agosto',9=>'Septiembre',10=>'Octubre',11=>'Noviembre',12=>'Diciembre'];
$e = static fn(mixed $v): string => htmlspecialchars((string)($v ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$tipoMensaje = $tipoMensaje ?? 'info';
$claseMensaje = match ($tipoMensaje) { 'exito' => 'success', 'error' => 'error', default => 'info' };
$ctx = $datos['contexto'];
$informe = $datos['informe'];
$periodo = $datos['periodo'];
$esRevision = ($modo ?? '') === 'revision';
$esEdicionNacional = !$esRevision && (bool)($datos['puede_editar_nacional'] ?? false);
$esEditable = $esRevision ? (bool)($datos['puede_editar_revision'] ?? false) : ((bool)($datos['puede_editar'] ?? false) || $esEdicionNacional);
$requierePaisEquipo = !$esRevision && $esEditable && trim((string)($informe['pais_equipo'] ?? '')) === '';
$fuentes = $datos['fuentes'] ?? [];

// Datos de presentación: no modifican permisos, consultas ni reglas de negocio.
$nombreUsuarioVista = trim((string)($_SESSION['nombre'] ?? '') . ' ' . (string)($_SESSION['apellido'] ?? ''));
if ($nombreUsuarioVista === '') {
    $nombreUsuarioVista = (string)($_SESSION['usuario_login'] ?? 'Usuario');
}
$rolUsuarioVista = (string)($_SESSION['nombre_rol'] ?? 'Usuario');
$inicialesUsuarioVista = '';
foreach (preg_split('/\s+/', trim($nombreUsuarioVista)) ?: [] as $parteNombreVista) {
    if ($parteNombreVista === '') continue;
    $inicialesUsuarioVista .= function_exists('mb_substr')
        ? mb_strtoupper(mb_substr($parteNombreVista, 0, 1, 'UTF-8'), 'UTF-8')
        : strtoupper(substr($parteNombreVista, 0, 1));
    if (strlen($inicialesUsuarioVista) >= 2) break;
}
$inicialesUsuarioVista = $inicialesUsuarioVista !== '' ? $inicialesUsuarioVista : 'U';
$rutaLogoBuenasNuevas = __DIR__ . '/../../resources/good_news_global.jpg';
$logoBuenasNuevasVista = is_file($rutaLogoBuenasNuevas)
    ? 'data:image/jpeg;base64,' . base64_encode((string)file_get_contents($rutaLogoBuenasNuevas))
    : null;
$estadoInformeVista = (string)($informe['estado_informe'] ?? 'DESCONOCIDO');
$nombrePeriodoVista = (string)($meses[(int)($periodo['mes'] ?? 0)] ?? ($periodo['mes'] ?? '')) . ' ' . (string)($periodo['anio'] ?? '');
require_once __DIR__ . '/../../auth/csrf.php';
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Informe 4 · Gastos</title>
<style>
:root{
 --fondo:#f3f5fb;--panel:#fff;--texto:#17213c;--suave:#68738c;--borde:#e1e6f0;
 --primario:#382080;--primario-oscuro:#25135c;--primario-claro:#eeeaff;
 --verde:#117a51;--verde-fondo:#e8f7ef;--rojo:#a52c36;--rojo-fondo:#fff0f1;
 --ambar:#8a5a0a;--ambar-fondo:#fff5df;--fuente:"Outfit",system-ui,-apple-system,"Segoe UI",sans-serif;
 --sombra:0 12px 35px rgba(26,23,72,.07)
}
*{box-sizing:border-box}html{scroll-behavior:smooth}
body{margin:0;min-height:100vh;background:var(--fondo);color:var(--texto);font:400 14px/1.55 var(--fuente)}
a{color:var(--primario)}button,input,select,textarea{font:inherit}
.app{min-height:100vh}
.sidebar{position:fixed;z-index:30;inset:0 auto 0 0;width:264px;display:flex;flex-direction:column;padding:25px 16px 18px;overflow-x:hidden;overflow-y:auto;overscroll-behavior-y:contain;-webkit-overflow-scrolling:touch;scrollbar-width:thin;scrollbar-color:rgba(255,255,255,.42) transparent;color:#fff;background:linear-gradient(180deg,#382080 0%,#302070 58%,#25135c 100%);border-radius:0 0 28px 0;box-shadow:10px 0 35px rgba(30,17,82,.10)}
.sidebar>*{flex-shrink:0}.sidebar::-webkit-scrollbar{width:7px}.sidebar::-webkit-scrollbar-thumb{background:rgba(255,255,255,.34);border:2px solid transparent;border-radius:99px;background-clip:padding-box}
.brand{display:flex;align-items:center;gap:12px;padding:0 11px 25px;border-bottom:1px solid rgba(255,255,255,.16)}.brand-mark{width:50px;height:50px;flex:0 0 50px;display:grid;place-items:center;overflow:hidden;border-radius:14px;background:#fff}.brand-mark img{width:100%;height:100%;object-fit:contain;padding:4px}.brand-name{margin:0;font-size:15px;font-weight:700;letter-spacing:.055em}.brand-subtitle{margin:4px 0 0;color:rgba(255,255,255,.72);font-size:11px;line-height:1.4}
.nav-title{padding:24px 13px 9px;color:rgba(255,255,255,.56);font-size:10px;font-weight:700;letter-spacing:.14em;text-transform:uppercase}.nav-menu{display:grid;gap:6px}.nav-link{display:flex;align-items:center;gap:13px;width:100%;min-height:47px;padding:11px 13px;border:0;border-radius:13px;background:transparent;color:rgba(255,255,255,.84);font:500 14px/1.25 var(--fuente);text-align:left;text-decoration:none;cursor:pointer;transition:background .18s,color .18s}.nav-link:hover{background:rgba(255,255,255,.10);color:#fff}.nav-link.active{color:var(--primario-oscuro);background:#fff;font-weight:600}.nav-icon{width:20px;height:20px;display:inline-grid;place-items:center;flex:0 0 20px}.nav-icon svg{width:20px;height:20px;fill:none;stroke:currentColor;stroke-width:1.75;stroke-linecap:round;stroke-linejoin:round}
.sidebar-spacer{flex:1;min-height:25px}.sidebar-note{display:flex;gap:10px;align-items:flex-start;padding:13px 12px;border:1px solid rgba(255,255,255,.14);border-radius:14px;color:rgba(255,255,255,.76);font-size:11px;line-height:1.45}.sidebar-note strong{display:block;color:#fff;font-size:12px;margin-bottom:3px}.sidebar-footer{margin-top:14px;padding-top:13px;border-top:1px solid rgba(255,255,255,.16)}.logout-form{margin:0}.logout-button{color:rgba(255,255,255,.9)}
.mobile-overlay{display:none}.main{min-height:100vh;min-width:0;margin-left:264px;padding:0 30px 34px}.topbar{position:sticky;top:0;z-index:15;display:flex;align-items:center;justify-content:space-between;gap:20px;min-height:86px;margin:0 -30px 28px;padding:16px 30px;background:rgba(255,255,255,.96);border-bottom:1px solid rgba(225,230,240,.9);backdrop-filter:blur(14px)}.topbar-left{display:flex;align-items:center;gap:14px;min-width:0}.menu-toggle{display:none;width:40px;height:40px;place-items:center;border:1px solid var(--borde);border-radius:12px;background:#fff;color:var(--primario);cursor:pointer}.page-title{margin:0;font-size:clamp(20px,2vw,26px);line-height:1.2;font-weight:650;letter-spacing:-.035em}.page-kicker{display:block;margin-top:4px;color:var(--suave);font-size:12px}.topbar-user{display:flex;align-items:center;gap:10px;flex:0 0 auto}.avatar{display:grid;place-items:center;width:42px;height:42px;flex:0 0 42px;border:2px solid #fff;border-radius:50%;color:#fff;background:linear-gradient(145deg,#5d48b0,#2a8bf2);box-shadow:0 0 0 1px #e5e3f4;font-size:13px;font-weight:700}.user-mini-name{display:block;max-width:210px;overflow:hidden;color:var(--texto);font-size:13px;font-weight:600;text-overflow:ellipsis;white-space:nowrap}.user-mini-role{display:block;margin-top:1px;color:var(--suave);font-size:11px}
.content{width:min(100%,1500px);margin:0 auto}.page-hero{display:flex;align-items:flex-start;justify-content:space-between;gap:18px;margin-bottom:20px}.page-hero h2{margin:0;font-size:clamp(22px,2.3vw,29px);font-weight:650;letter-spacing:-.035em}.page-hero p{margin:5px 0 0;color:var(--suave);font-size:13px}.hero-meta{display:flex;align-items:center;gap:8px;flex-wrap:wrap}
.panel,.source{min-width:0;margin:0 0 18px;padding:23px;border:1px solid var(--borde);border-radius:18px;background:var(--panel);box-shadow:0 5px 22px rgba(22,31,66,.035)}.panel h2{margin:0 0 10px;font-size:18px;font-weight:650;letter-spacing:-.02em}.source{padding:0;overflow:hidden}.source-head{display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;padding:16px 20px;background:#f7f6fc;border-bottom:1px solid var(--borde)}.source-head h2{margin:0;color:#2b2353;font-size:16px;font-weight:650}.source-body{padding:17px 18px}.muted,.help,.descripcion{color:var(--suave);font-size:13px;line-height:1.65}.message{padding:13px 16px;margin:0 0 18px;border:1px solid transparent;border-radius:13px;font-size:13px;line-height:1.55}.message.success{background:var(--verde-fondo);border-color:#ccebd9;color:#176338}.message.error{background:var(--rojo-fondo);border-color:#f2d0d3;color:#922b2b}.message.info{background:#f0efff;border-color:#ded9fb;color:#49358e}
.ficha{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:12px;margin-top:17px}.ficha-item{min-width:0;padding:14px 15px;border:1px solid var(--borde);border-radius:13px;background:#fafbff}.ficha-item span{display:block;margin-bottom:5px;color:var(--suave);font-size:11px}.ficha-item strong{display:block;overflow-wrap:anywhere;color:var(--texto);font-size:13px;font-weight:650}.pill{display:inline-flex;align-items:center;padding:6px 11px;border-radius:99px;background:#eeeaff;color:#51409a;font-size:11px;font-weight:700;letter-spacing:.1px}.pill.ok{background:#e5f6ed;color:#137449}.pill.pending{background:#fff4dc;color:#8c6513}
.notice{padding:14px 16px;margin:15px 0;border:1px solid #e4defa;border-left:4px solid var(--primario);border-radius:12px;background:#f7f5ff;color:#4d456e;font-size:13px;line-height:1.65}.notice strong{color:var(--primario-oscuro)}.notice p{margin:7px 0}.btn,.btn-row button{display:inline-flex;align-items:center;justify-content:center;gap:8px;min-height:41px;padding:10px 16px;border:1px solid var(--primario);border-radius:10px;background:var(--primario);color:#fff;font:600 13px var(--fuente);text-decoration:none;cursor:pointer;transition:background .16s,border-color .16s,transform .16s}.btn:hover,.btn-row button:hover{background:var(--primario-oscuro);border-color:var(--primario-oscuro)}.btn.secondary{border-color:#dcd5f6;background:#fff;color:var(--primario)}.btn.secondary:hover{background:#f5f2ff;border-color:#d6cef4}.btn.warning{background:#fff;color:var(--primario);border-color:#dcd5f6}.btn.warning:hover{background:#f5f2ff}.btn-row{display:flex;gap:10px;flex-wrap:wrap;margin-top:16px}.form-actions-row{margin-bottom:18px}.actions-top{display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;margin-top:16px}
.table-wrap{width:100%;overflow:auto;border:1px solid var(--borde);border-radius:13px;background:#fff}.matrix{border-collapse:separate;border-spacing:0;min-width:1450px;width:max-content;background:#fff}.matrix th,.matrix td{padding:9px 8px;border-bottom:1px solid #edf0f6;border-right:1px solid #f0f1f6;text-align:center;vertical-align:middle}.matrix th{position:sticky;top:0;background:#f3f0fc;color:#514477;font-size:11px;line-height:1.35;font-weight:700;min-width:88px;max-width:155px;white-space:normal}.matrix th:first-child,.matrix td:first-child{min-width:54px;width:54px}.matrix th:nth-child(2),.matrix td:nth-child(2){min-width:225px;text-align:left}.matrix td{color:#26314e;font-size:12px}.matrix tbody tr:hover{background:#fcfbff}.matrix tbody tr:last-child td{border-bottom:0}.matrix td:nth-child(2) input[type=text]{min-width:205px}.matrix input[type=text],.matrix input[type=number]{width:100%;min-width:82px;min-height:37px;padding:7px 8px;border:1px solid #d9ddeb;border-radius:8px;background:#fff;color:var(--texto);font:500 12px var(--fuente)}.matrix input[type=number]{min-width:78px;text-align:right;font-variant-numeric:tabular-nums}.matrix input:focus,.matrix textarea:focus{outline:0;border-color:#8b7bd0;box-shadow:0 0 0 3px rgba(87,65,160,.11)}.matrix textarea{width:100%;min-width:115px;min-height:55px;padding:7px 8px;border:1px solid #d9ddeb;border-radius:8px;background:#fff;color:var(--texto);font:12px var(--fuente);resize:vertical}.matrix .reason-cell{min-width:145px;max-width:195px;background:#fffdf8}.matrix .total td{background:#eeeaff!important;color:var(--primario-oscuro);font-weight:700;border-bottom:0}.total-number{font-variant-numeric:tabular-nums;font-weight:650}.reason-label{display:block;margin:6px 0 4px;color:#8a6419;font-size:10px;text-align:left;font-weight:650}.reason-input{display:none}.reason-input.visible{display:block}.matrix .is-modified{border:2px solid #d4a33b!important;background:#fff7df!important;color:#704d08!important;box-shadow:0 0 0 2px rgba(212,163,59,.12)}.regional-note{display:block;margin-top:4px;color:#68738c;font-size:10px;line-height:1.4}.column-help{display:block;margin-top:4px;color:#8a6419;font-size:10px;line-height:1.35}.small{font-size:12px}.right{text-align:right}
.bottom-navigation{display:flex;justify-content:flex-start;gap:10px;flex-wrap:wrap;margin:25px 0 8px;padding-top:2px}.bottom-navigation a{text-decoration:none}.footer{padding:16px 0 4px;color:#8a92a6;text-align:center;font-size:11px}
@media(max-width:1180px){.main{padding-right:24px;padding-left:24px}.topbar{margin-right:-24px;margin-left:-24px;padding-right:24px;padding-left:24px}.panel{padding:20px}.source-body{padding:13px}}
@media(max-width:820px){.sidebar{width:275px;transform:translateX(-105%);transition:transform .22s ease;border-radius:0 22px 22px 0}.sidebar-open .sidebar{transform:translateX(0)}.mobile-overlay{position:fixed;z-index:25;inset:0;display:block;width:100%;height:100%;padding:0;border:0;background:rgba(18,15,45,.42);opacity:0;pointer-events:none;transition:opacity .22s}.sidebar-open .mobile-overlay{opacity:1;pointer-events:auto}.main{margin-left:0;padding:0 18px 22px}.topbar{min-height:76px;gap:10px;margin-right:-18px;margin-left:-18px;margin-bottom:20px;padding:12px 18px}.menu-toggle{display:grid}.topbar-user .user-copy{display:none}.page-hero{flex-direction:column}.hero-meta{justify-content:flex-start}.ficha{grid-template-columns:repeat(2,minmax(0,1fr))}.panel{padding:18px}.source-body{padding:10px}.matrix{min-width:1350px}}
@media(max-width:560px){.main{padding-right:13px;padding-left:13px}.topbar{margin-right:-13px;margin-left:-13px;padding-right:13px;padding-left:13px}.page-title{font-size:19px}.page-hero h2{font-size:22px}.panel{padding:15px}.ficha{grid-template-columns:1fr}.source-head{padding:13px 14px}.source-body{padding:8px}.bottom-navigation{flex-direction:column}.bottom-navigation .btn{width:100%}.btn-row .btn,.btn-row button{width:100%}.actions-top{align-items:stretch}.actions-top .btn{width:100%}}
@media(prefers-reduced-motion:reduce){*,*::before,*::after{scroll-behavior:auto!important;transition-duration:.01ms!important}}
</style>
</head>
<body>
<div class="app" id="appShell">
    <aside class="sidebar" id="sidebar" aria-label="Menú principal">
        <div class="brand">
            <div class="brand-mark">
                <?php if ($logoBuenasNuevasVista !== null): ?><img src="<?= $e($logoBuenasNuevasVista) ?>" alt="Logo de Buenas Nuevas Global">
                <?php else: ?><span style="color:#382080;font-weight:700">BN</span><?php endif; ?>
            </div>
            <div><p class="brand-name">BUENAS NUEVAS</p><p class="brand-subtitle">Sistema de Informes Ministeriales</p></div>
        </div>
        <div class="nav-title">Menú principal</div>
        <nav class="nav-menu" aria-label="Secciones">
            <a class="nav-link" href="/dashboard"><span class="nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="m3 10 9-7 9 7M5 9v11h14V9M9 20v-6h6v6"/></svg></span><span>Inicio</span></a>
            <a class="nav-link" href="/dashboard#mi-informacion"><span class="nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/></svg></span><span>Mi información</span></a>
            <a class="nav-link active" href="/informes" aria-current="page"><span class="nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8Z M14 2v6h6M8 13h8M8 17h8"/></svg></span><span>Informes ministeriales</span></a>
        </nav>
        <div class="sidebar-spacer"></div>
        <div class="sidebar-note"><span class="nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M12 22s8-4 8-11V5l-8-3-8 3v6c0 7 8 11 8 11Z"/><path d="m9 12 2 2 4-4"/></svg></span><div><strong>Acceso seguro</strong>Tu sesión y tus permisos se gestionan de acuerdo con tu rol.</div></div>
        <div class="sidebar-footer">
            <form class="logout-form" action="/logout" method="POST">
                <?= csrfField() ?>
                <button class="nav-link logout-button" type="submit"><span class="nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M10 17l5-5-5-5M15 12H3M12 3h6a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-6"/></svg></span><span>Cerrar sesión</span></button>
            </form>
        </div>
    </aside>
    <button class="mobile-overlay" id="mobileOverlay" type="button" aria-label="Cerrar menú"></button>

    <main class="main">
        <header class="topbar">
            <div class="topbar-left">
                <button class="menu-toggle" id="menuToggle" type="button" aria-label="Abrir menú" aria-expanded="false" aria-controls="sidebar"><svg viewBox="0 0 24 24" width="21" height="21" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><path d="M4 6h16M4 12h16M4 18h16"/></svg></button>
                <div><h1 class="page-title">Matriz de gastos</h1><span class="page-kicker">Sistema de Informes Ministeriales · Informe 4</span></div>
            </div>
            <div class="topbar-user"><div class="avatar" aria-hidden="true"><?= $e($inicialesUsuarioVista) ?></div><div class="user-copy"><span class="user-mini-name"><?= $e($nombreUsuarioVista) ?></span><span class="user-mini-role"><?= $e($rolUsuarioVista) ?></span></div></div>
        </header>

        <div class="content">
            <div class="page-hero">
                <div>
                    <h2><?= $esRevision ? 'Revisión nacional del informe regional #' . (int)$informe['id_informe'] : ($esEdicionNacional ? 'Consolidación nacional de gastos' : 'Detalle del informe de gastos #' . (int)$informe['id_informe']) ?></h2>
                    <p>Matriz de gastos por procedencia · BUENAS NUEVAS GLOBAL</p>
                </div>
                <div class="hero-meta">
                    <span class="pill <?= $estadoInformeVista === 'ENVIADO' || $estadoInformeVista === 'CONSOLIDADO' ? 'ok' : 'pending' ?>"><?= $e($estadoInformeVista) ?></span>
                    <span class="pill">Período: <?= $e($nombrePeriodoVista) ?></span>
                    <?php if (!empty($informe['nombre_region'])): ?><span class="pill"><?= $e($informe['nombre_region']) ?></span><?php endif; ?>
                </div>
            </div>

            <?php if (!empty($mensaje)): ?><div class="message <?= $e($claseMensaje) ?>" role="status"><?= $e($mensaje) ?></div><?php endif; ?>

            <section class="panel">
                <h2>Datos del informe</h2>
                <p class="descripcion">Identificación del período, la coordinación responsable y el estado actual de la matriz.</p>
                <div class="ficha">
                    <div class="ficha-item"><span>Número de informe</span><strong>#<?= (int)$informe['id_informe'] ?></strong></div>
                    <div class="ficha-item"><span>Período</span><strong><?= $e($nombrePeriodoVista) ?></strong></div>
                    <div class="ficha-item"><span>Estado</span><strong><span class="pill <?= $estadoInformeVista === 'ENVIADO' || $estadoInformeVista === 'CONSOLIDADO' ? 'ok' : 'pending' ?>"><?= $e($estadoInformeVista) ?></span></strong></div>
                    <div class="ficha-item"><span>Región</span><strong><?= $e($informe['nombre_region'] ?? 'NACIONAL') ?></strong></div>
                    <div class="ficha-item"><span>Responsable</span><strong><?= $e($informe['nombre_persona_crea'] ?? '—') ?></strong></div>
                    <div class="ficha-item"><span>País / Equipo</span><strong><?= $e($informe['pais_equipo'] ?? '—') ?></strong></div>
                    <?php if ($esRevision): ?><div class="ficha-item"><span>Estado de revisión</span><strong><span class="pill <?= (($datos['revision']['estado_revision'] ?? 'PENDIENTE') === 'REVISADO') ? 'ok' : 'pending' ?>"><?= $e($datos['revision']['estado_revision'] ?? 'PENDIENTE') ?></span></strong></div><?php endif; ?>
                </div>
                <?php if ($esRevision): ?><div class="notice"><strong>Fuente original preservada.</strong> Las correcciones se guardan en un historial separado y cada campo modificado exige su propio motivo. Estado: <span class="pill <?= (($datos['revision']['estado_revision']??'PENDIENTE')==='REVISADO')?'ok':'pending' ?>"><?= $e($datos['revision']['estado_revision'] ?? 'PENDIENTE') ?></span></div>
                <?php elseif ($esEdicionNacional): ?><div class="notice"><strong>Edición nacional del consolidado.</strong> Las filas recibidas de las regiones permanecen bloqueadas. Puedes añadir filas nacionales en cada sección y editar únicamente las filas que agregó Coordinación Nacional; los montos se suman a los totales de su categoría. Toda corrección de una fila nacional ya guardada requiere un motivo y queda en el anexo del PDF.</div>
                <?php elseif (!$esEditable): ?><div class="notice">Este informe está en modo de consulta. Los informes enviados o consolidados no se pueden editar desde esta pantalla.</div><?php endif; ?>
                <?php if ($esEdicionNacional && ($informe['estado_informe'] ?? '') === 'BORRADOR'): ?>
                    <form method="post" action="/informes/gastos/nacional/recuperar-filas-regionales" class="notice" onsubmit="return confirm('Se comprobarán los informes regionales enviados y revisados y se copiarán solo las filas de origen que todavía falten. No se borrarán ni duplicarán filas existentes. ¿Continuar?');">
                        <?= csrfField() ?><input type="hidden" name="id_informe" value="<?= (int)$informe['id_informe'] ?>">
                        <strong>¿No aparecen las filas regionales?</strong>
                        <p>Esta acción recupera en este consolidado las filas de informes regionales enviados y revisados que todavía no estén vinculadas. Conserva las filas nacionales y las filas ya importadas. No realiza cambios en los informes originales.</p>
                        <button type="submit" class="btn">Recuperar filas regionales faltantes</button>
                    </form>
                <?php endif; ?>
                <div class="actions-top"><span class="descripcion">Puedes consultar el documento PDF sin salir del sistema.</span><a class="btn secondary" href="/informes/gastos/pdf?id_informe=<?= (int)$informe['id_informe'] ?>" target="_blank" rel="noopener">Generar PDF</a></div>
            </section>

<?php if ($requierePaisEquipo): ?>
<section class="panel" id="datos-generales-i4">
    <h2>Antes de comenzar: datos generales</h2>
    <p class="descripcion">Para iniciar la captura de la Matriz de gastos, primero identifica el País / Equipo al que corresponde este informe. Después de guardar este dato se habilitarán las cuatro fuentes y sus campos.</p>
    <form method="post" action="/informes/gastos/datos-generales" class="general-data-form">
        <?= csrfField() ?>
        <input type="hidden" name="id_informe" value="<?= (int)$informe['id_informe'] ?>">
        <div class="field" style="max-width:560px">
            <label for="pais_equipo_general">País / Equipo <span aria-hidden="true">*</span></label>
            <input id="pais_equipo_general" name="pais_equipo" type="text" maxlength="100" required autofocus autocomplete="organization" placeholder="Ej. Venezuela / Equipo regional">
            <small class="help">Este dato es obligatorio y quedará asociado al informe.</small>
        </div>
        <div class="btn-row"><button type="submit" class="btn">Guardar y continuar</button><a class="btn secondary" href="/informes/gastos">Cancelar</a></div>
    </form>
</section>
<?php else: ?>
<?php if ($esEditable): ?>
<form method="post" action="<?= $esRevision ? '/informes/gastos/revision/guardar' : ($esEdicionNacional ? '/informes/gastos/nacional/guardar-filas' : '/informes/gastos/guardar') ?>" id="form-i4">
<?= csrfField() ?><input type="hidden" name="<?= $esRevision ? 'id_informe_origen' : 'id_informe' ?>" value="<?= (int)$informe['id_informe'] ?>">
<?php endif; ?>

<?php foreach ($fuentes as $idFuente => $fuente):
    $campos = array_values($fuente['campos'] ?? []);
    $rows = $fuente['registros'] ?? [];
    $conteoEtiquetas = []; $totalCols = [];
    foreach ($campos as $campo) { $key = strtoupper(trim((string)$campo['etiqueta'])); $conteoEtiquetas[$key] = ($conteoEtiquetas[$key] ?? 0) + 1; $totalCols[(int)$campo['id_campo_gasto_4']] = 0; }
    $vistosEtiquetas = [];
    foreach ($campos as &$campoVista) { $key = strtoupper(trim((string)$campoVista['etiqueta'])); $vistosEtiquetas[$key] = ($vistosEtiquetas[$key] ?? 0) + 1; $campoVista['etiqueta_ui'] = ($conteoEtiquetas[$key] > 1) ? $campoVista['etiqueta'] . ' (' . $vistosEtiquetas[$key] . ')' : $campoVista['etiqueta']; }
    unset($campoVista);
?>
<section class="source" data-source-section="<?= (int)$idFuente ?>">
<div class="source-head"><h2><?= $e($fuente['nombre']) ?></h2><span class="pill"><?= count($rows) ?> fila(s) registrada(s)</span></div><div class="source-body">
<?php if ($esEditable && $esRevision): ?>
<p class="help">Edita únicamente los valores que deban corregirse. Al modificar una procedencia o un monto aparecerá su campo de motivo; el servidor exige un motivo por cada cambio.</p>
<div class="table-wrap"><table class="matrix"><thead><tr><th>N°</th><th>INSTITUCIÓN / PROCEDENCIA</th><?php foreach ($campos as $campo): ?><th><?= $e($campo['etiqueta_ui'] ?? $campo['etiqueta']) ?></th><?php endforeach; ?><th>TOTAL FILA (Bs)</th></tr></thead><tbody>
<?php foreach ($rows as $r): $idRegistro=(int)$r['id_registro']; $dBy=[]; $subtotal=0; foreach ($r['detalles'] as $d) $dBy[(int)$d['id_campo_gasto_4']]=$d; ?><tr data-review-row="<?= $idRegistro ?>"><td><?= (int)$r['numero'] ?></td><td><input type="text" maxlength="255" name="nombres[<?= $idRegistro ?>]" value="<?= $e($r['nombre_efectivo'] ?? $r['nombre_procedencia']) ?>" data-original-text="<?= $e($r['nombre_efectivo'] ?? $r['nombre_procedencia']) ?>" data-name-review-input="1" aria-label="Procedencia"><div class="reason-input"><label class="reason-label" for="reason-name-<?= $idRegistro ?>">Motivo si corriges la procedencia</label><textarea id="reason-name-<?= $idRegistro ?>" name="motivos_nombre[<?= $idRegistro ?>]" placeholder="Motivo obligatorio si cambias este nombre"></textarea></div><?php if (!empty($r['region_origen'])): ?><span class="regional-note">ORIGEN: <?= $e($r['region_origen']) ?> · INFORME #<?= (int)($r['id_informe_origen'] ?? 0) ?></span><?php endif; ?></td>
<?php foreach ($campos as $campo): $idCampo=(int)$campo['id_campo_gasto_4']; $d=$dBy[$idCampo]??[]; $idDetalle=(int)($d['id_detalle_gasto']??0); $m=(string)($d['monto_efectivo']??$d['monto']??'0.00'); $subtotal+=(int)round((float)$m*100); $totalCols[$idCampo]=($totalCols[$idCampo]??0)+(int)round((float)$m*100); ?><td><?php if ($idDetalle>0): ?><input type="number" min="0" max="9999999999999.99" step="0.01" name="montos[<?= $idDetalle ?>]" value="<?= $e(number_format((float)$m,2,'.','')) ?>" data-source="<?= (int)$idFuente ?>" data-field="<?= $idCampo ?>" data-review-record="<?= $idRegistro ?>" data-original-amount="<?= $e(number_format((float)$m,2,'.','')) ?>" data-amount-review-input="1" aria-label="<?= $e($campo['etiqueta_ui'] ?? $campo['etiqueta']) ?>"><div class="reason-input"><label class="reason-label" for="reason-amount-<?= $idDetalle ?>">Motivo de corrección</label><textarea id="reason-amount-<?= $idDetalle ?>" name="motivos_monto[<?= $idDetalle ?>]" placeholder="Motivo obligatorio si cambias este monto"></textarea></div><?php else: ?><?= number_format((float)$m,2,',','.') ?><span class="column-help">Detalle heredado sin campo vinculado; no editable aquí.</span><?php endif; ?></td><?php endforeach; ?><td class="total-number" data-review-row-total="<?= $idRegistro ?>"><?= number_format($subtotal/100,2,',','.') ?></td></tr><?php endforeach; ?>
<?php if ($rows === []): ?><tr><td colspan="<?= count($campos)+3 ?>">No hay filas registradas para esta fuente.</td></tr><?php endif; ?>
</tbody><tfoot><tr class="total"><td colspan="2">TOTAL POR CATEGORÍA</td><?php foreach ($campos as $campo): ?><td data-total-source="<?= (int)$idFuente ?>" data-total-field="<?= (int)$campo['id_campo_gasto_4'] ?>"><?= number_format(($totalCols[(int)$campo['id_campo_gasto_4']]??0)/100,2,',','.') ?></td><?php endforeach; ?><td data-total-source="<?= (int)$idFuente ?>" data-total-field="__overall__"><?= number_format(array_sum($totalCols)/100,2,',','.') ?></td></tr></tfoot></table></div>

<?php elseif ($esEditable && !$esEdicionNacional): ?>
<div class="help">La tabla usa las 17 categorías del catálogo oficial de la base de datos. Las categorías vacías se guardan como cero; los totales se recalculan en el servidor.</div>
<div class="table-wrap"><table class="matrix" data-edit-table="<?= (int)$idFuente ?>"><thead><tr><th>N°</th><th>INSTITUCIÓN</th><?php foreach ($campos as $campo): ?><th><?= $e($campo['etiqueta_ui'] ?? $campo['etiqueta']) ?></th><?php endforeach; ?></tr></thead><tbody data-source-rows="<?= (int)$idFuente ?>" data-next-index="<?= count($rows)+1 ?>">
<?php $rowIndex=0; foreach ($rows as $r): $rowIndex++; $rowKey='r'.(int)$r['id_registro']; $dBy=[]; foreach ($r['detalles'] as $d) $dBy[(int)$d['id_campo_gasto_4']]=$d; ?><tr data-edit-row><td class="row-num"><?= $rowIndex ?></td><td><input type="text" maxlength="255" name="registros[<?= (int)$idFuente ?>][<?= $e($rowKey) ?>][nombre_procedencia]" value="<?= $e($r['nombre_procedencia']) ?>" placeholder="Institución / procedencia"></td><?php foreach ($campos as $campo): $idCampo=(int)$campo['id_campo_gasto_4']; $d=$dBy[$idCampo]??[]; $m=(float)($d['monto']??0); ?><td><input type="number" min="0" max="9999999999999.99" step="0.01" data-source="<?= (int)$idFuente ?>" data-field="<?= $idCampo ?>" name="montos[<?= (int)$idFuente ?>][<?= $e($rowKey) ?>][<?= $idCampo ?>]" value="<?= $m==0?'':$e(number_format($m,2,'.','')) ?>" aria-label="<?= $e($campo['etiqueta_ui'] ?? $campo['etiqueta']) ?>"></td><?php endforeach; ?></tr><?php endforeach; ?>
<?php for ($i=1; $i<=max(3,3-count($rows)); $i++): $rowKey='n'.$i; $rowIndex++; ?><tr data-edit-row><td class="row-num"><?= $rowIndex ?></td><td><input type="text" maxlength="255" name="registros[<?= (int)$idFuente ?>][<?= $rowKey ?>][nombre_procedencia]" placeholder="Institución / procedencia"></td><?php foreach ($campos as $campo): $idCampo=(int)$campo['id_campo_gasto_4']; ?><td><input type="number" min="0" max="9999999999999.99" step="0.01" data-source="<?= (int)$idFuente ?>" data-field="<?= $idCampo ?>" name="montos[<?= (int)$idFuente ?>][<?= $rowKey ?>][<?= $idCampo ?>]" value="" aria-label="<?= $e($campo['etiqueta_ui'] ?? $campo['etiqueta']) ?>"></td><?php endforeach; ?></tr><?php endfor; ?>
</tbody><tfoot><tr class="total"><td colspan="2">TOTAL POR CATEGORÍA</td><?php foreach ($campos as $campo): ?><td class="total-number" data-total-source="<?= (int)$idFuente ?>" data-total-field="<?= (int)$campo['id_campo_gasto_4'] ?>">0,00</td><?php endforeach; ?></tr></tfoot></table></div>
<div class="btn-row"><button type="button" class="btn secondary" data-add-row="<?= (int)$idFuente ?>">Agregar fila en <?= $e($fuente['nombre']) ?></button></div>
<template id="template-row-<?= (int)$idFuente ?>"><tr data-edit-row><td class="row-num"></td><td><input type="text" maxlength="255" name="registros[<?= (int)$idFuente ?>][__ROW__][nombre_procedencia]" placeholder="Institución / procedencia"></td><?php foreach ($campos as $campo): $idCampo=(int)$campo['id_campo_gasto_4']; ?><td><input type="number" min="0" max="9999999999999.99" step="0.01" data-source="<?= (int)$idFuente ?>" data-field="<?= $idCampo ?>" name="montos[<?= (int)$idFuente ?>][__ROW__][<?= $idCampo ?>]" value="" aria-label="<?= $e($campo['etiqueta_ui'] ?? $campo['etiqueta']) ?>"></td><?php endforeach; ?></tr></template>

<?php elseif ($esEdicionNacional): ?>
<div class="help">Las filas de cada región son de solo lectura. Puedes añadir nuevas procedencias en esta sección. También puedes corregir filas agregadas anteriormente por Coordinación Nacional; cada cambio requiere su motivo y queda en el historial. Los importes de ambas clases de filas se suman en los totales de esta sección.</div>
<div class="table-wrap"><table class="matrix"><thead><tr><th>N°</th><th>INSTITUCIÓN / PROCEDENCIA</th><?php foreach ($campos as $campo): ?><th><?= $e($campo['etiqueta_ui'] ?? $campo['etiqueta']) ?></th><?php endforeach; ?><th>TOTAL FILA (Bs)</th></tr></thead><tbody data-national-source-rows="<?= (int)$idFuente ?>" data-next-national-index="<?= max(3, count($rows)+1) ?>">
<?php $nationalRowIndex=0; foreach ($rows as $r): $nationalRowIndex++; $idRegistro=(int)$r['id_registro']; $esFilaNacional=(int)($r['es_fila_nacional']??0)===1; $dBy=[]; $subtotal=0; foreach ($r['detalles'] as $d) $dBy[(int)$d['id_campo_gasto_4']]=$d; ?><tr <?= $esFilaNacional?'data-edit-row data-national-existing-row="'. $idRegistro .'"':'' ?>><td class="row-num"><?= (int)$r['numero'] ?></td><td><?php if ($esFilaNacional): ?><input type="text" maxlength="255" name="filas_nacionales_existentes[<?= $idRegistro ?>][nombre_procedencia]" value="<?= $e($r['nombre_procedencia']) ?>" data-national-name-input="1" data-original-text="<?= $e($r['nombre_procedencia']) ?>" aria-label="Procedencia nacional"><div class="reason-input"><label class="reason-label" for="motivo-nombre-nacional-<?= $idRegistro ?>">Motivo de corrección</label><textarea id="motivo-nombre-nacional-<?= $idRegistro ?>" name="motivos_nombres_nacionales[<?= $idRegistro ?>]" placeholder="Motivo obligatorio si cambias este nombre"></textarea></div><span class="regional-note">FILA ADICIONAL DE COORDINACIÓN NACIONAL</span><?php else: ?><?= $e($r['nombre_efectivo'] ?? $r['nombre_procedencia']) ?><?php if (!empty($r['region_origen'])): ?><span class="regional-note">ORIGEN: <?= $e($r['region_origen']) ?> · INFORME #<?= (int)($r['id_informe_origen'] ?? 0) ?></span><?php endif; ?><?php endif; ?></td>
<?php foreach ($campos as $campo): $idCampo=(int)$campo['id_campo_gasto_4']; $d=$dBy[$idCampo]??[]; $idDetalle=(int)($d['id_detalle_gasto']??0); $m=(string)($d['monto_final']??$d['monto_calculado']??$d['monto']??'0.00'); $centavos=(int)round((float)$m*100); $subtotal+=$centavos; $totalCols[$idCampo]=($totalCols[$idCampo]??0)+$centavos; ?><td><?php if ($esFilaNacional && $idDetalle>0): ?><input type="number" min="0" max="9999999999999.99" step="0.01" data-source="<?= (int)$idFuente ?>" data-field="<?= $idCampo ?>" name="montos_nacionales_existentes[<?= $idDetalle ?>]" value="<?= $e(number_format((float)$m,2,'.','')) ?>" data-original-amount="<?= $e(number_format((float)$m,2,'.','')) ?>" data-national-amount-input="1" aria-label="<?= $e($campo['etiqueta_ui'] ?? $campo['etiqueta']) ?>"><div class="reason-input"><label class="reason-label" for="motivo-monto-nacional-<?= $idDetalle ?>">Motivo de corrección</label><textarea id="motivo-monto-nacional-<?= $idDetalle ?>" name="motivos_montos_nacionales[<?= $idDetalle ?>]" placeholder="Motivo obligatorio si cambias este monto"></textarea></div><?php else: ?><span<?php if (!$esFilaNacional): ?> data-total-value-source="<?= (int)$idFuente ?>" data-total-value-field="<?= $idCampo ?>" data-value-centavos="<?= $centavos ?>"<?php endif; ?>><?= number_format((float)$m,2,',','.') ?></span><?php endif; ?></td><?php endforeach; ?><td class="total-number"<?php if ($esFilaNacional): ?> data-national-row-total="<?= $idRegistro ?>"<?php endif; ?>><?= number_format($subtotal/100,2,',','.') ?></td></tr><?php endforeach; ?>
<?php for ($i=1; $i<=max(2,2-count(array_filter($rows, static fn(array $r): bool => (int)($r['es_fila_nacional']??0)===1))); $i++): $rowKey='n'.$i; ?><tr data-edit-row data-national-new-row><td class="row-num"></td><td><input type="text" maxlength="255" name="registros_nacionales[<?= (int)$idFuente ?>][<?= $rowKey ?>][nombre_procedencia]" placeholder="Procedencia adicional nacional"></td><?php foreach ($campos as $campo): $idCampo=(int)$campo['id_campo_gasto_4']; ?><td><input type="number" min="0" max="9999999999999.99" step="0.01" data-source="<?= (int)$idFuente ?>" data-field="<?= $idCampo ?>" name="montos_nacionales[<?= (int)$idFuente ?>][<?= $rowKey ?>][<?= $idCampo ?>]" value="" aria-label="<?= $e($campo['etiqueta_ui'] ?? $campo['etiqueta']) ?>"></td><?php endforeach; ?><td class="total-number" data-national-new-row-total>0,00</td></tr><?php endfor; ?>
</tbody><tfoot><tr class="total"><td colspan="2">TOTAL POR CATEGORÍA</td><?php foreach ($campos as $campo): ?><td data-total-source="<?= (int)$idFuente ?>" data-total-field="<?= (int)$campo['id_campo_gasto_4'] ?>"><?= number_format(($totalCols[(int)$campo['id_campo_gasto_4']]??0)/100,2,',','.') ?></td><?php endforeach; ?><td data-total-source="<?= (int)$idFuente ?>" data-total-field="__overall__"><?= number_format(array_sum($totalCols)/100,2,',','.') ?></td></tr></tfoot></table></div>
<div class="btn-row"><button type="button" class="btn secondary" data-add-row-national="<?= (int)$idFuente ?>">Agregar fila nacional en <?= $e($fuente['nombre']) ?></button></div>
<template id="template-national-row-<?= (int)$idFuente ?>"><tr data-edit-row data-national-new-row><td class="row-num"></td><td><input type="text" maxlength="255" name="registros_nacionales[<?= (int)$idFuente ?>][__ROW__][nombre_procedencia]" placeholder="Procedencia adicional nacional"></td><?php foreach ($campos as $campo): $idCampo=(int)$campo['id_campo_gasto_4']; ?><td><input type="number" min="0" max="9999999999999.99" step="0.01" data-source="<?= (int)$idFuente ?>" data-field="<?= $idCampo ?>" name="montos_nacionales[<?= (int)$idFuente ?>][__ROW__][<?= $idCampo ?>]" value="" aria-label="<?= $e($campo['etiqueta_ui'] ?? $campo['etiqueta']) ?>"></td><?php endforeach; ?><td class="total-number" data-national-new-row-total>0,00</td></tr></template>
<?php else: ?>
<div class="table-wrap"><table class="matrix"><thead><tr><th>N°</th><th>INSTITUCIÓN / PROCEDENCIA</th><?php foreach ($campos as $campo): ?><th><?= $e($campo['etiqueta_ui'] ?? $campo['etiqueta']) ?></th><?php endforeach; ?><th>TOTAL FILA (Bs)</th></tr></thead><tbody>
<?php foreach ($rows as $r): $subtotal=0; $dBy=[]; foreach ($r['detalles'] as $d) $dBy[(int)$d['id_campo_gasto_4']]=$d; ?><tr><td><?= (int)$r['numero'] ?></td><td><?= $e($r['nombre_efectivo'] ?? $r['nombre_procedencia']) ?><?php if ((int)($r['es_fila_nacional']??0)===1): ?><span class="regional-note">FILA ADICIONAL DE COORDINACIÓN NACIONAL</span><?php endif; ?><?php if (!empty($r['region_origen'])): ?><span class="regional-note">ORIGEN: <?= $e($r['region_origen']) ?> · INFORME #<?= (int)($r['id_informe_origen'] ?? 0) ?></span><?php endif; ?></td><?php foreach ($campos as $campo): $idCampo=(int)$campo['id_campo_gasto_4']; $d=$dBy[$idCampo]??[]; $m=$esRevision?($d['monto_efectivo']??$d['monto']??'0.00'):($d['monto_final']??$d['monto_calculado']??$d['monto']??'0.00'); $subtotal+=(int)round((float)$m*100); $totalCols[$idCampo]=($totalCols[$idCampo]??0)+(int)round((float)$m*100); ?><td><?= number_format((float)$m,2,',','.') ?></td><?php endforeach; ?><td class="total-number"><?= number_format($subtotal/100,2,',','.') ?></td></tr><?php endforeach; ?>
<?php if ($rows === []): ?><tr><td colspan="<?= count($campos)+3 ?>">No hay filas registradas para esta fuente.</td></tr><?php endif; ?>
</tbody><tfoot><tr class="total"><td colspan="2">TOTAL POR CATEGORÍA</td><?php foreach ($campos as $campo): ?><td><?= number_format(($totalCols[(int)$campo['id_campo_gasto_4']]??0)/100,2,',','.') ?></td><?php endforeach; ?><td><?= number_format(array_sum($totalCols)/100,2,',','.') ?></td></tr></tfoot></table></div>
<?php endif; ?>
</div></section>
<?php endforeach; ?>

<?php if ($esEditable): ?>
<div class="btn-row form-actions-row"><button type="submit" class="btn"><?= $esRevision ? 'Guardar correcciones de revisión' : ($esEdicionNacional ? 'Guardar filas nacionales y correcciones' : 'Guardar cambios') ?></button><a class="btn secondary" href="/informes/gastos">Cancelar</a></div></form>
<?php if (!$esRevision && !$esEdicionNacional && (int)$ctx['id_rol']===3 && ($informe['estado_informe']??'')==='BORRADOR'): ?><form method="post" action="/informes/gastos/enviar" class="panel" onsubmit="return confirm('¿Enviar el Informe 4 regional? Una vez enviado quedará bloqueado para edición.');"><?= csrfField() ?><input type="hidden" name="id_informe" value="<?= (int)$informe['id_informe'] ?>"><p><strong>Antes de enviar:</strong> comprueba las cuatro fuentes, las procedencias y los montos. Después del envío, la Coordinación Nacional podrá revisar cada campo y registrar correcciones por separado.</p><button type="submit" class="btn warning">Enviar informe regional</button></form><?php endif; ?>
<?php if (!$esRevision && $esEdicionNacional && (int)$ctx['id_rol']===2 && ($informe['estado_informe']??'')==='BORRADOR'): ?><form method="post" action="/informes/gastos/enviar-nacional" class="panel" onsubmit="return confirm('¿Enviar y cerrar la consolidación nacional del Informe 4?');"><?= csrfField() ?><input type="hidden" name="id_informe" value="<?= (int)$informe['id_informe'] ?>"><p><strong>Antes de enviar:</strong> comprueba las cuatro secciones, las filas regionales y las filas adicionales nacionales. Todos sus importes se incluirán en los totales de cada sección.</p><button class="btn warning" type="submit">Enviar consolidado nacional</button></form><?php endif; ?>
<?php elseif (!$esRevision): ?>
<?php if (($informe['estado_informe']??'')==='BORRADOR' && (int)$ctx['id_rol']===2): ?><form method="post" action="/informes/gastos/enviar-nacional" class="panel" onsubmit="return confirm('¿Enviar y cerrar la consolidación nacional del Informe 4?');"><?= csrfField() ?><input type="hidden" name="id_informe" value="<?= (int)$informe['id_informe'] ?>"><p>El servidor volverá a validar que todos los informes regionales estén enviados, revisados y sin cambios posteriores a su revisión.</p><button class="btn warning" type="submit">Enviar consolidado nacional</button></form><?php endif; ?>
<?php endif; ?>
<?php if ($esRevision && ($datos['revision']['estado_revision'] ?? 'PENDIENTE') === 'PENDIENTE' && ($periodo['estado_periodo'] ?? '') === 'ABIERTO'): ?>
<div class="panel"><form method="post" action="/informes/gastos/revisar" onsubmit="return validarAntesDeMarcarRevisado() && confirm('¿Marcar este informe regional como revisado? No podrás seguir editando esta revisión después de confirmarlo.');"><?= csrfField() ?><input type="hidden" name="id_informe_origen" value="<?= (int)$informe['id_informe'] ?>"><p><strong>Paso final de la revisión.</strong> Primero pulsa <em>Guardar correcciones de revisión</em>. Después, cuando no queden cambios pendientes de guardar, marca el informe como revisado. Si todos los valores son correctos, puedes marcarlo sin realizar cambios.</p><button type="submit" class="btn">Marcar como revisado</button></form></div>
<?php elseif ($esRevision && ($datos['revision']['estado_revision'] ?? '') === 'REVISADO'): ?>
<div class="panel"><p><strong>Revisión completada.</strong> Este informe regional ya está marcado como revisado y está listo para formar parte del consolidado nacional si todos los demás informes requeridos también están revisados.</p></div>
<?php endif; ?>
<?php if ($esRevision && $esEditable): ?><div class="panel"><p class="muted">Los campos de motivo se muestran al editar cada valor. Si cambias un nombre o monto, escribe la justificación correspondiente antes de guardar. El sistema rechazará cualquier modificación sin motivo.</p></div><?php endif; ?>
<?php endif; // Cierra el flujo de captura o el formulario de datos generales obligatorio. ?>
<nav class="bottom-navigation" aria-label="Navegación secundaria">
    <a class="btn secondary" href="/informes/gastos">← Volver al Informe 4</a>
    <a class="btn secondary" href="/informes">Gestión general de informes</a>
    <a class="btn secondary" href="/dashboard">Panel principal</a>
</nav>
<footer class="footer">Sistema de Informes Ministeriales · BUENAS NUEVAS GLOBAL</footer>
<script>
(function(){
 function renumber(tbody){const rows=tbody.hasAttribute('data-national-source-rows')?Array.from(tbody.querySelectorAll('tr')):Array.from(tbody.querySelectorAll('tr[data-edit-row]'));rows.forEach((tr,i)=>{const cell=tr.querySelector('.row-num');if(cell)cell.textContent=String(i+1);});}
 function recalc(){document.querySelectorAll('[data-total-source][data-total-field]').forEach(out=>{const source=out.dataset.totalSource,field=out.dataset.totalField;let total=0;document.querySelectorAll('input[data-source="'+source+'"]').forEach(inp=>{if(field!=='__overall__'&&inp.dataset.field!==field)return;const v=parseFloat(inp.value||'0');if(Number.isFinite(v))total+=Math.round(v*100);});document.querySelectorAll('[data-total-value-source="'+source+'"]').forEach(el=>{if(field!=='__overall__'&&el.dataset.totalValueField!==field)return;const n=parseInt(el.dataset.valueCentavos||'0',10);if(Number.isFinite(n))total+=n;});out.textContent=(total/100).toLocaleString('es-VE',{minimumFractionDigits:2,maximumFractionDigits:2});});document.querySelectorAll('[data-review-row-total]').forEach(out=>{const row=out.dataset.reviewRowTotal;let total=0;document.querySelectorAll('input[data-review-record="'+row+'"]').forEach(inp=>{const v=parseFloat(inp.value||'0');if(Number.isFinite(v))total+=Math.round(v*100);});out.textContent=(total/100).toLocaleString('es-VE',{minimumFractionDigits:2,maximumFractionDigits:2});});document.querySelectorAll('[data-national-row-total]').forEach(out=>{const row=out.dataset.nationalRowTotal,tr=document.querySelector('[data-national-existing-row="'+row+'"]');if(!tr)return;let total=0;tr.querySelectorAll('input[data-national-amount-input]').forEach(inp=>{const v=parseFloat(inp.value||'0');if(Number.isFinite(v))total+=Math.round(v*100);});out.textContent=(total/100).toLocaleString('es-VE',{minimumFractionDigits:2,maximumFractionDigits:2});});document.querySelectorAll('[data-national-new-row-total]').forEach(out=>{const tr=out.closest('tr');let total=0;if(tr)tr.querySelectorAll('input[data-source][data-field]').forEach(inp=>{const v=parseFloat(inp.value||'0');if(Number.isFinite(v))total+=Math.round(v*100);});out.textContent=(total/100).toLocaleString('es-VE',{minimumFractionDigits:2,maximumFractionDigits:2});});}
 function actualizaMotivo(input){const wrapper=input.parentElement.querySelector('.reason-input');if(!wrapper)return;let changed=false;if(input.hasAttribute('data-original-text'))changed=input.value!==input.dataset.originalText;else if(input.hasAttribute('data-original-amount'))changed=Math.round(parseFloat(input.value||'0')*100)!==Math.round(parseFloat(input.dataset.originalAmount||'0')*100);wrapper.classList.toggle('visible',changed);input.classList.toggle('is-modified',changed);}
 window.validarAntesDeMarcarRevisado=function(){const inputs=document.querySelectorAll('[data-name-review-input],[data-amount-review-input]');for(const input of inputs){if(input.hasAttribute('data-original-text') && input.value!==input.dataset.originalText){alert('Hay una procedencia modificada que todavía no se ha guardado. Pulsa primero “Guardar correcciones de revisión”.');return false;}if(input.hasAttribute('data-original-amount')){const actual=Math.round(Number(input.value||'0')*100);const original=Math.round(Number(input.dataset.originalAmount||'0')*100);if(actual!==original){alert('Hay un monto modificado que todavía no se ha guardado. Pulsa primero “Guardar correcciones de revisión”.');return false;}}}return true;};
 document.querySelectorAll('[data-add-row]').forEach(btn=>btn.addEventListener('click',()=>{const id=btn.dataset.addRow,tbody=document.querySelector('[data-source-rows="'+id+'"]'),template=document.getElementById('template-row-'+id);if(!tbody||!template)return;let n=parseInt(tbody.dataset.nextIndex||'1',10);const rowKey='n'+n;tbody.dataset.nextIndex=String(n+1);const fragment=template.content.cloneNode(true);fragment.querySelectorAll('[name]').forEach(el=>el.name=el.name.replaceAll('__ROW__',rowKey));tbody.appendChild(fragment);renumber(tbody);recalc();}));
 document.querySelectorAll('[data-add-row-national]').forEach(btn=>btn.addEventListener('click',()=>{const id=btn.dataset.addRowNational,tbody=document.querySelector('[data-national-source-rows="'+id+'"]'),template=document.getElementById('template-national-row-'+id);if(!tbody||!template)return;let n=parseInt(tbody.dataset.nextNationalIndex||'1',10);const rowKey='n'+n;tbody.dataset.nextNationalIndex=String(n+1);const fragment=template.content.cloneNode(true);fragment.querySelectorAll('[name]').forEach(el=>el.name=el.name.replaceAll('__ROW__',rowKey));tbody.appendChild(fragment);renumber(tbody);recalc();}));
 document.addEventListener('input',e=>{if(e.target.matches('input[data-source][data-field]'))recalc();if(e.target.matches('[data-name-review-input],[data-amount-review-input],[data-national-name-input],[data-national-amount-input]'))actualizaMotivo(e.target);});
 document.querySelectorAll('[data-source-rows],[data-national-source-rows]').forEach(renumber);document.querySelectorAll('[data-name-review-input],[data-amount-review-input],[data-national-name-input],[data-national-amount-input]').forEach(actualizaMotivo);recalc();
})();
</script>
        </div><!-- /.content -->
    </main>
    <script>
    (function(){
        const shell = document.getElementById('appShell');
        const toggle = document.getElementById('menuToggle');
        const overlay = document.getElementById('mobileOverlay');
        const sidebar = document.getElementById('sidebar');
        if (!shell || !toggle || !overlay || !sidebar) return;
        const closeMenu = () => { shell.classList.remove('sidebar-open'); toggle.setAttribute('aria-expanded', 'false'); };
        toggle.addEventListener('click', () => {
            const open = shell.classList.toggle('sidebar-open');
            toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
        });
        overlay.addEventListener('click', closeMenu);
        sidebar.querySelectorAll('a').forEach(link => link.addEventListener('click', closeMenu));
        document.addEventListener('keydown', event => { if (event.key === 'Escape') closeMenu(); });
        window.addEventListener('resize', () => { if (window.innerWidth > 820) closeMenu(); });
    })();
    </script>
</div>
</body></html>
