<?php

declare(strict_types=1);

$meses = [
    1 => 'Enero', 2 => 'Febrero', 3 => 'Marzo', 4 => 'Abril',
    5 => 'Mayo', 6 => 'Junio', 7 => 'Julio', 8 => 'Agosto',
    9 => 'Septiembre', 10 => 'Octubre', 11 => 'Noviembre', 12 => 'Diciembre',
];

$escapar = static function (mixed $valor): string {
    return htmlspecialchars((string) ($valor ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
};

$claseMensaje = match ($tipoMensaje ?? 'info') {
    'exito' => 'exito',
    'error' => 'error',
    default => 'info',
};

$periodoSeleccionado = null;
foreach ($periodos as $periodo) {
    if ((int) $periodo['id_periodo'] === (int) ($idPeriodoSeleccionado ?? 0)) {
        $periodoSeleccionado = $periodo;
        break;
    }
}

$esAdministrador = (int) ($_SESSION['id_rol'] ?? 0) === 1;
$nombreVista = trim((string) ($_SESSION['nombre'] ?? '') . ' ' . (string) ($_SESSION['apellido'] ?? ''));
if ($nombreVista === '') {
    $nombreVista = (string) ($_SESSION['usuario_login'] ?? 'Usuario');
}
$rolVista = (string) ($nombreRol ?? ($_SESSION['nombre_rol'] ?? 'Usuario'));
$idRolVista = (int) ($_SESSION['id_rol'] ?? 0);
// El Informe 2 no corresponde a Subcoordinación (5) ni a Coordinación Estadal (4).
$mostrarAccesoInforme2 = !in_array($idRolVista, [4, 5], true);
$usuarioVista = (string) ($_SESSION['usuario_login'] ?? '');
$partesIniciales = [];
foreach (preg_split('/\s+/', trim($nombreVista)) ?: [] as $parteNombre) {
    if ($parteNombre !== '') {
        preg_match('/^./u', $parteNombre, $coincidenciaInicial);
        $partesIniciales[] = $coincidenciaInicial[0] ?? substr($parteNombre, 0, 1);
    }
    if (count($partesIniciales) >= 2) {
        break;
    }
}
$iniciales = $partesIniciales !== [] ? implode('', $partesIniciales) : 'U';
if (function_exists('mb_strtoupper')) {
    $iniciales = mb_strtoupper($iniciales, 'UTF-8');
} else {
    $iniciales = strtoupper($iniciales);
}

$rutaLogoBuenasNuevas = __DIR__ . '/../../resources/good_news_global.jpg';
$logoBuenasNuevas = is_file($rutaLogoBuenasNuevas)
    ? 'data:image/jpeg;base64,' . base64_encode((string) file_get_contents($rutaLogoBuenasNuevas))
    : null;

$totalPeriodosAbiertos = count($periodos ?? []);
$totalConsolidacionesDisponibles = count(array_filter(
    $disponibilidades ?? [],
    static fn (array $item): bool => !empty($item['disponible'])
));
$totalConsolidacionesBloqueadas = count($disponibilidades ?? []) - $totalConsolidacionesDisponibles;
$totalOpcionesCreacion = count($tiposDisponibles ?? []);

$seguimientoInformes = is_array($seguimientoInformes ?? null) ? $seguimientoInformes : [];

// Nombres oficiales y uniformes para identificar cada informe en el tablero.
$nombresInformesMinisteriales = [
    1 => 'Informe 1: Estadística ministerial',
    2 => 'Informe 2: Estadística regional',
    3 => 'Informe 3: Finanzas',
    4 => 'Informe 4: Matriz de gastos',
];
$seguimientoBorradores = count(array_filter(
    $seguimientoInformes,
    static fn (array $informe): bool => in_array($informe['categoria'] ?? '', ['borrador', 'en-proceso'], true)
));
$seguimientoTerminados = count(array_filter(
    $seguimientoInformes,
    static fn (array $informe): bool => ($informe['categoria'] ?? '') === 'terminado'
));
$seguimientoPendientes = count(array_filter(
    $seguimientoInformes,
    static fn (array $informe): bool => in_array($informe['categoria'] ?? '', ['sin-iniciar', 'consolidar', 'bloqueado'], true)
));
$periodosSeguimientoFiltro = [];
foreach ($seguimientoInformes as $informeSeguimientoFiltro) {
    $clavePeriodoSeguimiento = (string) ($informeSeguimientoFiltro['id_periodo'] ?? '');
    if ($clavePeriodoSeguimiento !== '') {
        $periodosSeguimientoFiltro[$clavePeriodoSeguimiento] = [
            'id' => (int) $clavePeriodoSeguimiento,
            'mes' => (int) ($informeSeguimientoFiltro['mes'] ?? 0),
            'anio' => (int) ($informeSeguimientoFiltro['anio'] ?? 0),
        ];
    }
}

?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#382080">
    <title>Informes ministeriales | Sistema de Informes Ministeriales</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root {
            --fondo: #f3f5fb;
            --panel: #ffffff;
            --texto: #17213c;
            --texto-suave: #68738c;
            --borde: #e1e6f0;
            --primario: #382080;
            --primario-oscuro: #25135c;
            --primario-claro: #eeeaff;
            --azul: #2a8bf2;
            --verde: #117a51;
            --verde-claro: #e8f7ef;
            --rojo: #a53f4c;
            --rojo-claro: #fff0f1;
            --dorado: #edc66c;
            --ambar: #895b0d;
            --ambar-claro: #fff7e4;
            --fuente: "Outfit", system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif;
            --sombra: 0 12px 35px rgba(26, 23, 72, .07);
            --radio: 20px;
        }
        * { box-sizing: border-box; }
        html { scroll-behavior: smooth; }
        body { margin: 0; min-height: 100vh; background: var(--fondo); color: var(--texto); font: 400 15px/1.55 var(--fuente); }
        button, input, select { font: inherit; }
        a { color: inherit; }
        .app { min-height: 100vh; }

        /* Menú lateral compartido con el dashboard */
        .sidebar {
            position: fixed; z-index: 30; inset: 0 auto 0 0; width: 264px;
            display: flex; flex-direction: column; padding: 25px 16px 18px;
            overflow-x: hidden; overflow-y: auto; overscroll-behavior-y: contain;
            -webkit-overflow-scrolling: touch; scrollbar-width: thin;
            scrollbar-color: rgba(255,255,255,.42) transparent;
            color: #fff; background: linear-gradient(180deg, #382080 0%, #302070 58%, #25135c 100%);
            border-radius: 0 0 28px 0; box-shadow: 10px 0 35px rgba(30, 17, 82, .10);
        }
        .sidebar > * { flex-shrink: 0; }
        .sidebar::-webkit-scrollbar { width: 7px; }
        .sidebar::-webkit-scrollbar-track { background: transparent; }
        .sidebar::-webkit-scrollbar-thumb { background: rgba(255,255,255,.34); border: 2px solid transparent; border-radius: 99px; background-clip: padding-box; }
        .sidebar::-webkit-scrollbar-thumb:hover { background: rgba(255,255,255,.58); border: 2px solid transparent; background-clip: padding-box; }
        .brand { display: flex; align-items: center; gap: 12px; padding: 0 11px 25px; border-bottom: 1px solid rgba(255,255,255,.16); }
        .brand-mark { width: 48px; height: 48px; flex: 0 0 48px; display: grid; place-items: center; overflow: hidden; border-radius: 13px; background: #fff; box-shadow: 0 6px 15px rgba(0,0,0,.12); }
        .brand-mark img { display: block; width: 100%; height: 100%; object-fit: contain; }
        .brand-fallback { color: var(--primario); font-size: 20px; font-weight: 700; letter-spacing: -1px; }
        .brand-name { margin: 0; font-size: 14px; line-height: 1.3; font-weight: 700; letter-spacing: .055em; }
        .brand-subtitle { margin: 4px 0 0; color: rgba(255,255,255,.72); font-size: 11px; line-height: 1.35; }
        .nav-title { padding: 24px 13px 9px; color: rgba(255,255,255,.56); font-size: 10px; font-weight: 700; letter-spacing: .14em; text-transform: uppercase; }
        .nav-menu { display: grid; gap: 6px; }
        .nav-link { display: flex; align-items: center; gap: 13px; width: 100%; min-height: 47px; padding: 11px 13px; border: 0; border-radius: 13px; background: transparent; color: rgba(255,255,255,.84); font: 500 14px/1.25 var(--fuente); text-align: left; text-decoration: none; cursor: pointer; transition: background .18s ease, color .18s ease, transform .18s ease; }
        .nav-link:hover { background: rgba(255,255,255,.10); color: #fff; transform: translateX(2px); }
        .nav-link.active { color: var(--primario-oscuro); background: #fff; box-shadow: 0 5px 16px rgba(16, 9, 52, .12); font-weight: 600; }
        .nav-link.active .nav-icon { color: var(--primario); }
        .nav-icon { width: 20px; height: 20px; display: inline-grid; place-items: center; flex: 0 0 20px; color: currentColor; }
        .nav-icon svg { width: 20px; height: 20px; fill: none; stroke: currentColor; stroke-width: 1.75; stroke-linecap: round; stroke-linejoin: round; }
        .sidebar-spacer { flex: 1; min-height: 25px; }
        .sidebar-note { display: flex; gap: 10px; align-items: flex-start; padding: 13px 12px; border: 1px solid rgba(255,255,255,.14); border-radius: 14px; color: rgba(255,255,255,.76); font-size: 11px; line-height: 1.45; }
        .sidebar-note strong { display: block; color: #fff; font-size: 12px; margin-bottom: 3px; }
        .sidebar-footer { margin-top: 14px; padding-top: 13px; border-top: 1px solid rgba(255,255,255,.16); }
        .logout-form { margin: 0; }
        .logout-button { color: rgba(255,255,255,.9); }
        .logout-button:hover { color: #fff; background: rgba(255,255,255,.1); }

        /* Cabecera y contenido */
        .main { min-height: 100vh; margin-left: 264px; padding: 0 30px 35px; }
        .topbar { position: sticky; top: 0; z-index: 15; display: flex; align-items: center; justify-content: space-between; gap: 20px; min-height: 82px; margin: 0 -30px 28px; padding: 16px 30px; background: rgba(255,255,255,.94); border-bottom: 1px solid rgba(225,230,240,.85); backdrop-filter: blur(14px); }
        .topbar-left { display: flex; align-items: center; gap: 14px; min-width: 0; }
        .menu-toggle { display: none; width: 40px; height: 40px; place-items: center; border: 1px solid var(--borde); border-radius: 12px; background: #fff; color: var(--primario); cursor: pointer; }
        .page-title { margin: 0; font-size: clamp(20px, 2vw, 26px); line-height: 1.2; font-weight: 600; letter-spacing: -.035em; }
        .page-kicker { display: block; margin-top: 4px; color: var(--texto-suave); font-size: 12px; }
        .topbar-user { display: flex; align-items: center; gap: 11px; }
        .user-mini { display: flex; align-items: center; gap: 10px; min-width: 0; }
        .avatar { display: grid; place-items: center; width: 42px; height: 42px; flex: 0 0 42px; border: 2px solid #fff; border-radius: 50%; color: #fff; background: linear-gradient(145deg, #5d48b0, #2a8bf2); box-shadow: 0 0 0 1px #e5e3f4; font-size: 13px; font-weight: 700; }
        .user-mini-name { display: block; max-width: 210px; overflow: hidden; color: var(--texto); font-size: 13px; font-weight: 600; text-overflow: ellipsis; white-space: nowrap; }
        .user-mini-role { display: block; margin-top: 1px; color: var(--texto-suave); font-size: 11px; }
        .content { width: min(100%, 1360px); margin: 0 auto; }
        .intro { position: relative; display: grid; grid-template-columns: minmax(0, 1fr) 190px; align-items: center; gap: 22px; overflow: hidden; padding: 27px 30px; color: #fff; border-radius: 23px; background: radial-gradient(circle at 84% 12%, rgba(116,95,204,.55), transparent 33%), linear-gradient(120deg, #25135c 0%, #382080 58%, #4e3ba0 100%); box-shadow: 0 15px 35px rgba(35,20,88,.16); }
        .intro:before { content: ""; position: absolute; width: 280px; height: 280px; right: 130px; bottom: -230px; border: 1px solid rgba(255,255,255,.13); border-radius: 50%; box-shadow: 0 0 0 28px rgba(255,255,255,.025), 0 0 0 58px rgba(255,255,255,.02); }
        .intro-copy, .intro-logo { position: relative; z-index: 1; }
        .eyebrow { display: inline-flex; align-items: center; gap: 8px; margin: 0 0 11px; color: #e2dbff; font-size: 11px; font-weight: 700; letter-spacing: .14em; text-transform: uppercase; }
        .eyebrow-dot { width: 7px; height: 7px; border-radius: 50%; background: var(--dorado); box-shadow: 0 0 0 5px rgba(237,198,108,.14); }
        .intro h2 { max-width: 720px; margin: 0; font-size: clamp(25px, 3vw, 35px); line-height: 1.14; font-weight: 600; letter-spacing: -.04em; }
        .intro p { max-width: 720px; margin: 12px 0 0; color: rgba(255,255,255,.78); font-size: 14px; line-height: 1.7; }
        .intro-logo { justify-self: end; display: grid; place-items: center; width: 100%; min-height: 120px; padding: 14px; border: 1px solid rgba(255,255,255,.38); border-radius: 18px; background: rgba(255,255,255,.96); box-shadow: 0 18px 36px rgba(6,9,46,.17); transform: rotate(1deg); }
        .intro-logo img { display: block; width: 100%; max-height: 100px; object-fit: contain; }
        .section-heading { display: flex; justify-content: space-between; align-items: end; gap: 18px; margin: 27px 0 13px; }
        .section-heading h2, .section-heading h3 { margin: 0; font-size: 19px; line-height: 1.3; font-weight: 600; letter-spacing: -.025em; }
        .section-heading p { margin: 4px 0 0; color: var(--texto-suave); font-size: 13px; }
        .role-pill { display: inline-flex; align-items: center; gap: 7px; padding: 8px 11px; border: 1px solid #ddd5fb; border-radius: 999px; color: var(--primario); background: #f8f6ff; font-size: 12px; font-weight: 600; white-space: nowrap; }
        .metrics { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 13px; margin-top: 18px; }
        .metric { display: flex; align-items: center; gap: 12px; min-width: 0; padding: 16px; border: 1px solid var(--borde); border-radius: 16px; background: var(--panel); box-shadow: 0 5px 22px rgba(22,31,66,.025); }
        .metric-icon { width: 42px; height: 42px; flex: 0 0 42px; display: grid; place-items: center; border-radius: 13px; color: var(--primario); background: var(--primario-claro); }
        .metric-icon svg { width: 21px; height: 21px; fill: none; stroke: currentColor; stroke-width: 1.8; stroke-linecap: round; stroke-linejoin: round; }
        .metric-icon.green { color: var(--verde); background: var(--verde-claro); }
        .metric-icon.amber { color: var(--ambar); background: var(--ambar-claro); }
        .metric-number { display: block; font-size: 23px; line-height: 1.1; letter-spacing: -.035em; font-weight: 600; }
        .metric-label { display: block; margin-top: 4px; color: var(--texto-suave); font-size: 11px; line-height: 1.35; }
        .shortcut-grid { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 13px; margin-top: 17px; }
        .shortcut-card { display: flex; align-items: center; gap: 14px; min-width: 0; padding: 16px 18px; border: 1px solid var(--borde); border-radius: 16px; background: #fff; text-decoration: none; box-shadow: 0 5px 22px rgba(22,31,66,.025); transition: transform .18s ease, border-color .18s ease, box-shadow .18s ease; }
        .shortcut-card:hover { transform: translateY(-2px); border-color: #d0c8f1; box-shadow: var(--sombra); }
        .shortcut-icon { width: 44px; height: 44px; flex: 0 0 44px; display: grid; place-items: center; border-radius: 13px; color: var(--primario); background: var(--primario-claro); }
        .shortcut-icon.blue { color: #1766a8; background: #e7f3ff; }
        .shortcut-icon svg { width: 23px; height: 23px; fill: none; stroke: currentColor; stroke-width: 1.8; stroke-linecap: round; stroke-linejoin: round; }
        .shortcut-copy { min-width: 0; flex: 1; }
        .shortcut-copy strong { display: block; font-size: 14px; font-weight: 600; }
        .shortcut-copy span { display: block; margin-top: 3px; color: var(--texto-suave); font-size: 12px; line-height: 1.45; }
        .shortcut-arrow { color: var(--primario); font-size: 22px; line-height: 1; }

        /* Componentes del módulo */
        .card { min-width: 0; margin-top: 18px; padding: 23px; border: 1px solid var(--borde); border-radius: 18px; background: var(--panel); box-shadow: 0 5px 22px rgba(22,31,66,.025); }
        .card-heading { display: flex; align-items: flex-start; gap: 12px; margin-bottom: 16px; }
        .card-heading-icon { display: grid; place-items: center; width: 42px; height: 42px; flex: 0 0 42px; color: var(--primario); background: var(--primario-claro); border-radius: 13px; }
        .card-heading-icon svg { width: 21px; height: 21px; fill: none; stroke: currentColor; stroke-width: 1.8; stroke-linecap: round; stroke-linejoin: round; }
        .card-heading h2 { margin: 0; font-size: 17px; line-height: 1.35; font-weight: 600; letter-spacing: -.02em; }
        .card-heading p { margin: 4px 0 0; color: var(--texto-suave); font-size: 12px; line-height: 1.55; }
        .two-column { display: grid; grid-template-columns: minmax(0, .88fr) minmax(0, 1.12fr); align-items: start; gap: 17px; }
        .two-column > .card { margin-top: 18px; height: 100%; }
        .field { display: flex; flex-direction: column; gap: 7px; margin: 0 0 16px; }
        .field label { color: var(--texto); font-size: 13px; font-weight: 600; }
        .field input, .field select { width: 100%; min-height: 47px; padding: 11px 13px; border: 1px solid #d5dbea; border-radius: 12px; outline: none; color: var(--texto); background: #fff; font-size: 14px; transition: border-color .15s ease, box-shadow .15s ease; }
        .field input:focus, .field select:focus { border-color: #8976d0; box-shadow: 0 0 0 4px rgba(56,32,128,.09); }
        .field-hint { margin: 0; color: var(--texto-suave); font-size: 11px; line-height: 1.55; }
        .button { display: inline-flex; align-items: center; justify-content: center; gap: 8px; min-height: 43px; padding: 11px 16px; border: 1px solid transparent; border-radius: 12px; color: #fff; background: var(--primario); font-size: 13px; font-weight: 600; line-height: 1.25; text-decoration: none; cursor: pointer; transition: background .15s ease, transform .15s ease, box-shadow .15s ease; }
        .button:hover { color: #fff; background: var(--primario-oscuro); box-shadow: 0 6px 15px rgba(56,32,128,.15); transform: translateY(-1px); }
        .button:disabled { cursor: not-allowed; opacity: .55; transform: none; box-shadow: none; }
        .button-outline { color: var(--primario); background: #fff; border-color: #dcd5f6; }
        .button-outline:hover { color: var(--primario-oscuro); background: #f8f6ff; }
        .button svg { width: 17px; height: 17px; fill: none; stroke: currentColor; stroke-width: 1.9; stroke-linecap: round; stroke-linejoin: round; }
        .message { padding: 13px 15px; margin: 0 0 17px; border: 1px solid transparent; border-radius: 13px; font-size: 13px; line-height: 1.55; }
        .message.exito { color: #176338; background: #e9f7ef; border-color: #c2e7d0; }
        .message.error { color: #922b38; background: #fff0f1; border-color: #f4c9ce; }
        .message.info { color: var(--primario); background: #f2efff; border-color: #ddd5fb; }
        .empty-state { display: flex; align-items: flex-start; gap: 11px; padding: 15px; color: var(--texto-suave); background: #f8f9fd; border: 1px dashed #d6dbea; border-radius: 13px; font-size: 13px; line-height: 1.55; }
        .empty-state svg { width: 20px; height: 20px; flex: 0 0 20px; fill: none; stroke: #7f88a0; stroke-width: 1.8; stroke-linecap: round; stroke-linejoin: round; }
        .availability-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 13px; }
        .availability-card { min-width: 0; padding: 17px; border: 1px solid var(--borde); border-radius: 15px; background: #fff; }
        .availability-card.ok { border-color: #c6e6d3; background: linear-gradient(180deg, #fff 0%, #fbfffc 100%); }
        .availability-card.blocked { border-color: #f0d8aa; background: linear-gradient(180deg, #fff 0%, #fffdf8 100%); }
        .availability-top { display: flex; justify-content: space-between; align-items: flex-start; gap: 11px; }
        .availability-top strong { font-size: 14px; line-height: 1.4; font-weight: 600; }
        .status-pill { display: inline-flex; align-items: center; gap: 5px; padding: 5px 8px; border-radius: 999px; font-size: 10px; font-weight: 700; letter-spacing: .035em; white-space: nowrap; }
        .status-pill.ok { color: #176338; background: #dff5e7; }
        .status-pill.blocked { color: #86520a; background: #ffedc9; }
        .status-dot { width: 6px; height: 6px; border-radius: 50%; background: currentColor; }
        .availability-card > p { margin: 10px 0 0; color: #525e78; font-size: 12px; line-height: 1.6; }
        .mini-progress { display: flex; align-items: center; gap: 10px; margin-top: 12px; }
        .progress-track { flex: 1; height: 6px; overflow: hidden; border-radius: 99px; background: #e8ecf4; }
        .progress-fill { height: 100%; border-radius: inherit; background: linear-gradient(90deg, #5b48b0, #2a8bf2); }
        .progress-label { color: var(--texto-suave); font-size: 11px; font-weight: 600; white-space: nowrap; }
        .pending-details { margin-top: 13px; border-top: 1px solid #e9edf4; padding-top: 11px; }
        .pending-details summary { color: var(--primario); font-size: 12px; font-weight: 600; cursor: pointer; }
        .pending-list { margin: 10px 0 0; padding-left: 18px; color: #525e78; font-size: 12px; line-height: 1.6; }
        .pending-list li + li { margin-top: 7px; }
        .inline-action { margin-top: 13px; }
        .help-note { display: flex; align-items: flex-start; gap: 9px; margin-top: 15px; padding: 12px 13px; border-radius: 12px; color: #5b4d80; background: #f7f5ff; font-size: 11px; line-height: 1.55; }
        .help-note svg { width: 17px; height: 17px; flex: 0 0 17px; fill: none; stroke: currentColor; stroke-width: 1.8; stroke-linecap: round; stroke-linejoin: round; }
        .report4-card { display: flex; align-items: center; justify-content: space-between; gap: 18px; border-color: #ddd5fb; background: linear-gradient(115deg, #fff 0%, #faf8ff 100%); }
        .report4-copy { display: flex; align-items: flex-start; gap: 13px; min-width: 0; }
        .report4-copy h2 { margin: 0; font-size: 16px; line-height: 1.35; font-weight: 600; }
        .report4-copy p { margin: 5px 0 0; color: var(--texto-suave); font-size: 12px; line-height: 1.6; }
        .report4-icon { background: #fff4d8; color: #8b6315; }
        .report4-button { flex: 0 0 auto; }
        .table-wrap { overflow-x: auto; border: 1px solid var(--borde); border-radius: 13px; }
        table { width: 100%; border-collapse: collapse; min-width: 570px; background: #fff; }
        th, td { padding: 13px 15px; border-bottom: 1px solid #edf0f6; text-align: left; font-size: 12px; }
        th { color: #5f6982; background: #f8f9fd; font-size: 10px; font-weight: 700; letter-spacing: .08em; text-transform: uppercase; }
        tbody tr:last-child td { border-bottom: 0; }
        tbody tr:hover { background: #fcfbff; }
        .period-name { font-weight: 600; color: var(--texto); }
        .period-date { color: var(--texto-suave); font-variant-numeric: tabular-nums; }
        .status-open { display: inline-flex; align-items: center; gap: 6px; padding: 5px 9px; border-radius: 999px; color: #176338; background: #e3f6eb; font-size: 10px; font-weight: 700; }
        .status-open:before { content: ""; width: 6px; height: 6px; border-radius: 50%; background: #23965d; }
        .footer { margin: 30px 0 0; padding-top: 16px; border-top: 1px solid var(--borde); color: #8790a5; font-size: 11px; text-align: center; }
        .mobile-overlay { display: none; }
        .sr-only { position: absolute; width: 1px; height: 1px; padding: 0; margin: -1px; overflow: hidden; clip: rect(0,0,0,0); white-space: nowrap; border: 0; }


        /* Seguimiento personal de informes y tareas */
        .tracking-card { margin-top: 18px; }
        .tracking-stats { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 11px; margin: 0 0 18px; }
        .tracking-stat { min-width: 0; padding: 14px 15px; border: 1px solid var(--borde); border-radius: 14px; background: #fff; }
        .tracking-stat-label { display: block; margin-bottom: 4px; color: var(--texto-suave); font-size: 11px; }
        .tracking-stat-value { display: block; color: var(--texto); font-size: 23px; line-height: 1.2; font-weight: 700; letter-spacing: -.03em; }
        .tracking-toolbar { display: flex; flex-wrap: wrap; align-items: end; gap: 11px; margin: 0 0 14px; }
        .tracking-filter { display: flex; flex: 1 1 155px; flex-direction: column; gap: 5px; min-width: 135px; }
        .tracking-filter.search { flex: 2 1 220px; }
        .tracking-filter label { color: #5f6982; font-size: 11px; font-weight: 600; }
        .tracking-filter select, .tracking-filter input { width: 100%; min-height: 41px; padding: 9px 11px; border: 1px solid var(--borde); border-radius: 10px; background: #fff; color: var(--texto); }
        .tracking-filter select:focus, .tracking-filter input:focus { outline: 0; border-color: #8976d0; box-shadow: 0 0 0 3px rgba(56,32,128,.09); }
        .tracking-search-row { display: flex; align-items: center; gap: 8px; width: 100%; }
        .tracking-search-row input { flex: 1 1 auto; min-width: 0; }
        .tracking-clear { display: inline-grid; place-items: center; width: 41px; height: 41px; flex: 0 0 41px; padding: 0; border: 1px solid #dcd5f6; border-radius: 10px; color: var(--primario); background: #fff; cursor: pointer; transition: background .15s ease, border-color .15s ease, transform .15s ease; }
        .tracking-clear:hover:not(:disabled) { border-color: #bdb1eb; background: #f7f4ff; transform: translateY(-1px); }
        .tracking-clear:disabled { color: #a0a7b8; border-color: var(--borde); background: #f8f9fc; cursor: default; }
        .tracking-clear:focus-visible { outline: 3px solid rgba(56,32,128,.2); outline-offset: 2px; }
        .tracking-clear svg { width: 18px; height: 18px; fill: none; stroke: currentColor; stroke-width: 2; stroke-linecap: round; }
        .tracking-results { margin-left: auto; color: var(--texto-suave); font-size: 11px; white-space: nowrap; }
        .tracking-table { min-width: 850px; }
        .tracking-table td { vertical-align: middle; }
        .tracking-report-name { display: block; min-width: 170px; color: var(--texto); font-size: 13px; font-weight: 600; line-height: 1.4; }
        .tracking-report-meta { display: block; margin-top: 3px; color: var(--texto-suave); font-size: 10px; }
        .tracking-period { color: var(--texto); font-weight: 600; white-space: nowrap; }
        .tracking-state { display: inline-flex; align-items: center; gap: 6px; max-width: 210px; padding: 6px 9px; border-radius: 999px; font-size: 10px; line-height: 1.35; font-weight: 700; }
        .tracking-state:before { content: ''; width: 6px; height: 6px; flex: 0 0 6px; border-radius: 50%; background: currentColor; }
        .tracking-state.terminado { color: #176338; background: #e3f6eb; }
        .tracking-state.borrador, .tracking-state.en-proceso { color: #51408e; background: #efebff; }
        .tracking-state.sin-iniciar { color: #52617d; background: #edf1f8; }
        .tracking-state.consolidar { color: #176338; background: #e3f6eb; }
        .tracking-state.bloqueado { color: #86520a; background: #ffedc9; }
        .tracking-description { max-width: 430px; color: #5f6982; font-size: 11px; line-height: 1.5; }
        .tracking-action-form { display: inline-flex; margin: 0; }
        .tracking-action { min-width: 112px; white-space: nowrap; cursor: pointer; }
        .tracking-action.button { min-height: 36px; padding: 9px 12px; font-size: 11px; }
        .tracking-empty { padding: 23px 18px; text-align: center; }
        .tracking-empty[hidden] { display: none; }
        .tracking-empty strong { display: block; margin-bottom: 5px; color: var(--texto); font-size: 14px; }
        .tracking-empty span { color: var(--texto-suave); font-size: 12px; }
        .tracking-footnote { margin: 12px 0 0; color: var(--texto-suave); font-size: 11px; line-height: 1.55; }

        @media (max-width: 1220px) {
            .sidebar { width: 244px; }
            .main { margin-left: 244px; padding-right: 22px; padding-left: 22px; }
            .topbar { margin-right: -22px; margin-left: -22px; padding-right: 22px; padding-left: 22px; }
            .metrics { grid-template-columns: repeat(2, minmax(0, 1fr)); }
            .shortcut-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
            .two-column { grid-template-columns: 1fr; }
            .two-column > .card { height: auto; }
            .tracking-stats { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        }
        @media (max-width: 820px) {
            .sidebar { width: 275px; transform: translateX(-105%); transition: transform .22s ease; border-radius: 0 22px 22px 0; }
            body.sidebar-open .sidebar { transform: translateX(0); }
            .mobile-overlay { position: fixed; z-index: 25; inset: 0; display: block; background: rgba(18,15,45,.42); opacity: 0; pointer-events: none; transition: opacity .22s ease; border: 0; }
            body.sidebar-open .mobile-overlay { opacity: 1; pointer-events: auto; }
            .main { margin-left: 0; padding-right: 18px; padding-left: 18px; }
            .topbar { margin-right: -18px; margin-left: -18px; padding-right: 18px; padding-left: 18px; }
            .menu-toggle { display: grid; }
            .intro { grid-template-columns: minmax(0, 1fr) 150px; gap: 17px; padding: 24px; }
            .intro-logo { min-height: 100px; padding: 11px; }
            .intro-logo img { max-height: 78px; }
            .availability-grid { grid-template-columns: 1fr; }
            .report4-card { align-items: stretch; flex-direction: column; }
            .report4-button { align-self: flex-start; }
            .tracking-toolbar { align-items: stretch; }
            .tracking-filter, .tracking-filter.search { flex-basis: 100%; }
            .tracking-results { margin-left: 0; }
            .tracking-stats { gap: 8px; }
            .tracking-stat { padding: 12px; }
            .tracking-stat-value { font-size: 21px; }
        }
        @media (max-width: 560px) {
            .topbar { min-height: 72px; gap: 10px; margin-bottom: 18px; }
            .page-title { font-size: 20px; }
            .page-kicker { display: none; }
            .user-mini-copy { display: none; }
            .intro { grid-template-columns: 1fr; padding: 23px; }
            .intro h2 { font-size: 28px; }
            .intro-logo { justify-self: start; width: 175px; min-height: 80px; transform: none; }
            .intro-logo img { max-height: 60px; }
            .metrics { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 9px; }
            .metric { align-items: flex-start; flex-direction: column; gap: 9px; padding: 13px; }
            .metric-icon { width: 37px; height: 37px; flex-basis: 37px; }
            .metric-number { font-size: 21px; }
            .shortcut-grid { grid-template-columns: 1fr; }
            .section-heading { align-items: flex-start; flex-direction: column; }
            .card { padding: 17px; }
            .availability-top { flex-direction: column; }
            .progress-label { font-size: 10px; }
            .user-mini .avatar { width: 38px; height: 38px; flex-basis: 38px; }
        }
        @media (prefers-reduced-motion: reduce) {
            *, *::before, *::after { animation-duration: .01ms !important; animation-iteration-count: 1 !important; scroll-behavior: auto !important; transition-duration: .01ms !important; }
        }
    </style>
</head>
<body>
<div class="app">
    <aside class="sidebar" id="sidebar" aria-label="Menú principal">
        <div class="brand">
            <div class="brand-mark">
                <?php if ($logoBuenasNuevas !== null): ?>
                    <img src="<?= $escapar($logoBuenasNuevas) ?>" alt="Logo de Buenas Nuevas Global">
                <?php else: ?>
                    <span class="brand-fallback" aria-hidden="true">BN</span>
                <?php endif; ?>
            </div>
            <div>
                <p class="brand-name">BUENAS NUEVAS</p>
                <p class="brand-subtitle">Sistema de Informes Ministeriales</p>
            </div>
        </div>

        <div class="nav-title">Menú principal</div>
        <nav class="nav-menu" aria-label="Secciones">
            <a class="nav-link" href="/dashboard">
                <span class="nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="m3 10 9-7 9 7"></path><path d="M5 9v11h14V9M9 20v-6h6v6"></path></svg></span>
                <span>Inicio</span>
            </a>
            <a class="nav-link" href="/dashboard#mi-informacion">
                <span class="nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><circle cx="12" cy="8" r="4"></circle><path d="M4 21a8 8 0 0 1 16 0"></path></svg></span>
                <span>Mi información</span>
            </a>
            <?php if ($esAdministrador): ?>
                <a class="nav-link" href="/periodos">
                    <span class="nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><rect x="3" y="5" width="18" height="16" rx="2"></rect><path d="M16 3v4M8 3v4M3 10h18M8 14h3"></path></svg></span>
                    <span>Gestión de períodos</span>
                </a>
                <a class="nav-link" href="/admin/solicitudes-usuarios">
                    <span class="nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"></path><circle cx="9" cy="7" r="4"></circle><path d="M19 8v6M16 11h6"></path></svg></span>
                    <span>Solicitudes de usuarios</span>
                </a>
            <?php else: ?>
                <a class="nav-link active" href="/informes" aria-current="page">
                    <span class="nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8Z"></path><path d="M14 2v6h6M8 13h8M8 17h8"></path></svg></span>
                    <span>Informes ministeriales</span>
                </a>
            <?php endif; ?>
        </nav>
        <div class="sidebar-spacer"></div>
        <div class="sidebar-note">
            <span class="nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M12 22s8-4 8-11V5l-8-3-8 3v6c0 7 8 11 8 11Z"></path><path d="m9 12 2 2 4-4"></path></svg></span>
            <div><strong>Acceso seguro</strong>Tu sesión y tus permisos se gestionan de acuerdo con tu rol.</div>
        </div>
        <div class="sidebar-footer">
            <form class="logout-form" action="/logout" method="POST">
                <?= \csrfField() ?>
                <button class="nav-link logout-button" type="submit">
                    <span class="nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M10 17l5-5-5-5M15 12H3"></path><path d="M12 3h6a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-6"></path></svg></span>
                    <span>Cerrar sesión</span>
                </button>
            </form>
        </div>
    </aside>
    <button class="mobile-overlay" id="mobileOverlay" type="button" aria-label="Cerrar menú" tabindex="-1"></button>

    <main class="main">
        <header class="topbar">
            <div class="topbar-left">
                <button class="menu-toggle" id="menuToggle" type="button" aria-label="Abrir menú" aria-expanded="false" aria-controls="sidebar">
                    <svg viewBox="0 0 24 24" width="21" height="21" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><path d="M4 6h16M4 12h16M4 18h16"></path></svg>
                </button>
                <div>
                    <h1 class="page-title">Informes ministeriales</h1>
                    <span class="page-kicker">Sistema de Informes Ministeriales · Buenas Nuevas</span>
                </div>
            </div>
            <div class="topbar-user">
                <div class="user-mini">
                    <div class="avatar" aria-hidden="true"><?= $escapar($iniciales) ?></div>
                    <div class="user-mini-copy">
                        <span class="user-mini-name"><?= $escapar($nombreVista) ?></span>
                        <span class="user-mini-role"><?= $escapar($rolVista) ?></span>
                    </div>
                </div>
            </div>
        </header>

        <div class="content">
            <?php if ($mensaje !== null): ?>
                <div class="message <?= $claseMensaje ?>" role="status" aria-live="polite">
                    <?= $escapar($mensaje) ?>
                </div>
            <?php endif; ?>
            <?php if ($errorAcceso !== null): ?>
                <div class="message error" role="alert">
                    <?= $escapar($errorAcceso) ?>
                </div>
            <?php endif; ?>

            <section class="intro" aria-labelledby="intro-title">
                <div class="intro-copy">
                    <p class="eyebrow"><span class="eyebrow-dot"></span> Plataforma ministerial</p>
                    <h2 id="intro-title">Gestiona tus informes de forma sencilla</h2>
                    <p>Consulta tus informes por período, identifica cuáles están pendientes, en elaboración o terminados y continúa cada tarea desde su propia fila. El sistema mostrará las acciones que corresponden a tu función.</p>
                </div>
                <div class="intro-logo">
                    <?php if ($logoBuenasNuevas !== null): ?>
                        <img src="<?= $escapar($logoBuenasNuevas) ?>" alt="Logo de Buenas Nuevas Global">
                    <?php else: ?>
                        <span class="brand-fallback">BUENAS NUEVAS</span>
                    <?php endif; ?>
                </div>
            </section>

            <div class="metrics" aria-label="Resumen de gestión">
                <div class="metric">
                    <div class="metric-icon"><svg viewBox="0 0 24 24"><rect x="3" y="5" width="18" height="16" rx="2"></rect><path d="M16 3v4M8 3v4M3 10h18"></path></svg></div>
                    <div><span class="metric-number"><?= $totalPeriodosAbiertos ?></span><span class="metric-label">Períodos abiertos</span></div>
                </div>
                <div class="metric">
                    <div class="metric-icon green"><svg viewBox="0 0 24 24"><path d="m5 12 4 4L19 6"></path><circle cx="12" cy="12" r="9"></circle></svg></div>
                    <div><span class="metric-number"><?= $totalConsolidacionesDisponibles ?></span><span class="metric-label">Consolidaciones disponibles</span></div>
                </div>
                <div class="metric">
                    <div class="metric-icon amber"><svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"></circle><path d="M12 7v6M12 16h.01"></path></svg></div>
                    <div><span class="metric-number"><?= $totalConsolidacionesBloqueadas ?></span><span class="metric-label">Consolidaciones bloqueadas</span></div>
                </div>
                <div class="metric">
                    <div class="metric-icon"><svg viewBox="0 0 24 24"><path d="M8 6h13M8 12h13M8 18h13"></path><path d="M3 6h.01M3 12h.01M3 18h.01"></path></svg></div>
                    <div><span class="metric-number"><?= $totalOpcionesCreacion ?></span><span class="metric-label">Tipos de informe habilitados</span></div>
                </div>
            </div>

            <div class="section-heading">
                <div><h2>Accesos rápidos</h2><p>Filtra tus informes por tipo y consulta sus tareas con un solo clic.</p></div>
                <span class="role-pill"><span class="eyebrow-dot"></span><?= $escapar($rolVista) ?></span>
            </div>
            <div class="shortcut-grid">
                <a class="shortcut-card" href="#seguimiento-informes" data-tipo-filtro="1" aria-label="Filtrar el seguimiento por Informe 1">
                    <span class="shortcut-icon"><svg viewBox="0 0 24 24"><path d="M7 3h8l4 4v14H7a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2Z"></path><path d="M15 3v5h5M9 12h6M9 16h6M9 8h2"></path></svg></span>
                    <span class="shortcut-copy"><strong>Informe 1: Estadística ministerial</strong><span>Consulta su estado y continúa o consolida las tareas que te corresponden.</span></span>
                    <span class="shortcut-arrow" aria-hidden="true">›</span>
                </a>
                <?php if ($mostrarAccesoInforme2): ?>
                <a class="shortcut-card" href="#seguimiento-informes" data-tipo-filtro="2" aria-label="Filtrar el seguimiento por Informe 2">
                    <span class="shortcut-icon"><svg viewBox="0 0 24 24"><path d="M4 19V5M4 19h17"></path><rect x="7" y="11" width="3" height="5" rx=".5"></rect><rect x="13" y="7" width="3" height="9" rx=".5"></rect><rect x="19" y="4" width="2" height="12" rx=".5"></rect></svg></span>
                    <span class="shortcut-copy"><strong>Informe 2: Estadística regional</strong><span>Consulta su estado y gestiona las tareas disponibles según tus permisos.</span></span>
                    <span class="shortcut-arrow" aria-hidden="true">›</span>
                </a>
                <?php endif; ?>
                <a class="shortcut-card" href="#seguimiento-informes" data-tipo-filtro="3" aria-label="Filtrar el seguimiento por Informe 3">
                    <span class="shortcut-icon blue"><svg viewBox="0 0 24 24"><rect x="3" y="5" width="18" height="14" rx="2"></rect><path d="M3 10h18M7 15h4"></path></svg></span>
                    <span class="shortcut-copy"><strong>Informe 3: Finanzas</strong><span>Consulta y gestiona los registros financieros que te corresponden.</span></span>
                    <span class="shortcut-arrow" aria-hidden="true">›</span>
                </a>
            </div>

            <?php require __DIR__ . '/informe4_enlace.php'; ?>


            <section class="card tracking-card" id="seguimiento-informes" aria-labelledby="tracking-title">
                <div class="card-heading">
                    <div class="card-heading-icon"><svg viewBox="0 0 24 24"><path d="M8 4h11a2 2 0 0 1 2 2v14H7a3 3 0 0 1-3-3V6a2 2 0 0 1 2-2h2Z"></path><path d="M8 4v13M11 9h6M11 13h6M11 17h4"></path></svg></div>
                    <div><h2 id="tracking-title">Mis informes y tareas</h2><p>Consulta lo que has iniciado, lo que ya enviaste y las consolidaciones que te corresponden según tu rol.</p></div>
                </div>

                <div class="tracking-stats" aria-label="Resumen de mis informes">
                    <div class="tracking-stat"><span class="tracking-stat-label">Informes y tareas</span><strong class="tracking-stat-value"><?= count($seguimientoInformes) ?></strong></div>
                    <div class="tracking-stat"><span class="tracking-stat-label">En elaboración</span><strong class="tracking-stat-value"><?= $seguimientoBorradores ?></strong></div>
                    <div class="tracking-stat"><span class="tracking-stat-label">Terminados / enviados</span><strong class="tracking-stat-value"><?= $seguimientoTerminados ?></strong></div>
                    <div class="tracking-stat"><span class="tracking-stat-label">Pendientes de iniciar o consolidar</span><strong class="tracking-stat-value"><?= $seguimientoPendientes ?></strong></div>
                </div>

                <?php if ($seguimientoInformes === []): ?>
                    <div class="empty-state tracking-empty"><div><strong>Aún no hay informes asociados a tu rol.</strong><span>Cuando exista un período abierto o tengas informes registrados, aparecerán aquí con la acción correspondiente.</span></div></div>
                <?php else: ?>
                    <div class="tracking-toolbar" aria-label="Filtros de informes">
                        <div class="tracking-filter">
                            <label for="trackingPeriodFilter">Período</label>
                            <select id="trackingPeriodFilter">
                                <option value="todos">Todos los períodos</option>
                                <?php foreach ($periodosSeguimientoFiltro as $periodoFiltro): ?>
                                    <option value="<?= (int) $periodoFiltro['id'] ?>"><?= $escapar($meses[$periodoFiltro['mes']] ?? (string) $periodoFiltro['mes']) ?> <?= (int) $periodoFiltro['anio'] ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="tracking-filter">
                            <label for="trackingStatusFilter">Estado</label>
                            <select id="trackingStatusFilter">
                                <option value="todos">Todos los estados</option>
                                <option value="en-elaboracion">En elaboración</option>
                                <option value="terminado">Terminados / enviados</option>
                                <option value="sin-iniciar">Sin iniciar</option>
                                <option value="consolidar">Disponibles para consolidar</option>
                                <option value="bloqueado">Esperando informes / bloqueados</option>
                            </select>
                        </div>
                        <div class="tracking-filter search">
                            <label for="trackingSearch">Buscar informe</label>
                            <div class="tracking-search-row">
                                <input id="trackingSearch" type="search" placeholder="Ej. Informe 1, octubre, borrador…" autocomplete="off">
                                <button class="tracking-clear" id="trackingClearFilters" type="button" aria-label="Quitar todos los filtros" title="Quitar todos los filtros">
                                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="m6 6 12 12M18 6 6 18"></path></svg>
                                </button>
                            </div>
                        </div>
                        <span class="tracking-results" id="trackingResults" aria-live="polite"><?= count($seguimientoInformes) ?> resultados</span>
                    </div>
                    <div class="table-wrap">
                        <table class="tracking-table">
                            <thead><tr><th>Informe</th><th>Período</th><th>Estado</th><th>Detalle</th><th>Acción</th></tr></thead>
                            <tbody id="trackingRows">
                            <?php foreach ($seguimientoInformes as $informeSeguimiento): ?>
                                <?php
                                    $categoriaFila = (string) ($informeSeguimiento['categoria'] ?? 'sin-iniciar');
                                    $modoFiltroFila = in_array($categoriaFila, ['borrador', 'en-proceso'], true) ? 'en-elaboracion' : $categoriaFila;
                                    $idPeriodoFila = (int) ($informeSeguimiento['id_periodo'] ?? 0);
                                    $idTipoFila = (int) ($informeSeguimiento['id_tipo_informe'] ?? 0);
                                    $nombreInformeFila = $nombresInformesMinisteriales[$idTipoFila] ?? (string) ($informeSeguimiento['nombre_tipo'] ?? 'Informe ministerial');
                                    $nombreMesFila = $meses[(int) ($informeSeguimiento['mes'] ?? 0)] ?? (string) ($informeSeguimiento['mes'] ?? '');
                                    $crearDirectamenteDesdeFila = in_array($categoriaFila, ['sin-iniciar', 'consolidar'], true)
                                        && in_array($idTipoFila, [1, 2, 3, 4], true);
                                    $modoCrearDesdeFila = $categoriaFila === 'consolidar' ? 'CONSOLIDADO' : 'INICIAL';
                                ?>
                                <tr data-tipo="<?= $idTipoFila ?>" data-periodo="<?= $idPeriodoFila ?>" data-categoria="<?= $escapar($categoriaFila) ?>" data-estado-filtro="<?= $escapar($modoFiltroFila) ?>">
                                    <td>
                                        <span class="tracking-report-name"><?= $escapar($nombreInformeFila) ?></span>
                                        <?php if (!empty($informeSeguimiento['id_informe'])): ?><span class="tracking-report-meta">N.º <?= (int) $informeSeguimiento['id_informe'] ?> · <?= $escapar($informeSeguimiento['estado_periodo'] ?? '') ?></span><?php endif; ?>
                                    </td>
                                    <td><span class="tracking-period"><?= $escapar($nombreMesFila) ?> <?= (int) ($informeSeguimiento['anio'] ?? 0) ?></span></td>
                                    <td><span class="tracking-state <?= $escapar($categoriaFila) ?>"><?= $escapar($informeSeguimiento['estado_visible'] ?? 'Pendiente') ?></span></td>
                                    <td><div class="tracking-description"><?= $escapar($informeSeguimiento['detalle'] ?? '') ?></div></td>
                                    <td>
                                        <?php if ($crearDirectamenteDesdeFila): ?>
                                            <form class="tracking-action-form" action="/informes/crear" method="POST">
                                                <?= \csrfField() ?>
                                                <input type="hidden" name="id_periodo" value="<?= $idPeriodoFila ?>">
                                                <input type="hidden" name="operacion" value="<?= $idTipoFila ?>|<?= $escapar($modoCrearDesdeFila) ?>">
                                                <input type="hidden" name="pais_equipo" value="">
                                                <button type="submit" class="<?= $escapar($informeSeguimiento['clase_accion'] ?? 'button button-outline') ?> tracking-action">
                                                    <?= $escapar($informeSeguimiento['etiqueta_accion'] ?? ($categoriaFila === 'consolidar' ? 'Consolidar' : 'Iniciar informe')) ?>
                                                </button>
                                            </form>
                                        <?php elseif (!empty($informeSeguimiento['url_accion'])): ?>
                                            <a class="<?= $escapar($informeSeguimiento['clase_accion'] ?? 'button button-outline') ?> tracking-action" href="<?= $escapar($informeSeguimiento['url_accion']) ?>"<?= !empty($informeSeguimiento['nueva_pestana']) ? ' target="_blank" rel="noopener noreferrer"' : '' ?>><?= $escapar($informeSeguimiento['etiqueta_accion'] ?? 'Abrir') ?></a>
                                        <?php else: ?>
                                            <span class="field-hint">Sin acción disponible</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <div class="empty-state tracking-empty" id="trackingNoResults" hidden><div><strong>No hay resultados para esos filtros.</strong><span>Prueba con otro período, estado o término de búsqueda.</span></div></div>
                    <p class="tracking-footnote">Al iniciar se crea el borrador para el período indicado. Después, pulsa Continuar para completar los datos generales que correspondan y abrir el formulario. Los informes enviados o terminados permiten abrir su PDF.</p>
                <?php endif; ?>
            </section>

            <?php if ($errorAcceso === null && $periodoSeleccionado !== null): ?>
                <section class="card" aria-labelledby="availability-title">
                    <div class="card-heading">
                        <div class="card-heading-icon"><svg viewBox="0 0 24 24"><path d="M4 19V5M4 19h17"></path><path d="m7 14 4-4 3 2 5-6"></path></svg></div>
                        <div><h2 id="availability-title">Estado de las consolidaciones</h2><p>Período seleccionado: <strong><?= $escapar($meses[(int) $periodoSeleccionado['mes']] ?? $periodoSeleccionado['mes']) ?> <?= $escapar($periodoSeleccionado['anio']) ?></strong>. Revisa el estado antes de iniciar una consolidación.</p></div>
                    </div>
                    <?php if ($disponibilidades === []): ?>
                        <div class="empty-state"><svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"></circle><path d="M12 7v5M12 16h.01"></path></svg><div>Tu rol no tiene consolidaciones disponibles para este período.</div></div>
                    <?php else: ?>
                        <div class="availability-grid">
                            <?php foreach ($disponibilidades as $disponibilidad): ?>
                                <?php
                                $disponible = (bool) $disponibilidad['disponible'];
                                $requeridos = (int) ($disponibilidad['total_requeridos'] ?? 0);
                                $enviados = (int) ($disponibilidad['total_enviados'] ?? 0);
                                $porcentaje = $requeridos > 0 ? (int) round(min(100, ($enviados / $requeridos) * 100)) : 0;
                                $pendientesLista = $disponibilidad['pendientes'] ?? [];
                                $pendientesRevisionLista = $disponibilidad['pendientes_revision'] ?? [];
                                ?>
                                <?php
                                $idTipoDisponibilidad = (int) ($disponibilidad['id_tipo_informe'] ?? 0);
                                $nombreTipoDisponibilidad = $nombresInformesMinisteriales[$idTipoDisponibilidad] ?? (string) ($disponibilidad['nombre_tipo'] ?? 'Informe ministerial');
                                ?>
                                <article class="availability-card <?= $disponible ? 'ok' : 'blocked' ?>">
                                    <div class="availability-top">
                                        <strong><?= $escapar($nombreTipoDisponibilidad) ?></strong>
                                        <span class="status-pill <?= $disponible ? 'ok' : 'blocked' ?>"><span class="status-dot"></span><?= $disponible ? 'DISPONIBLE' : 'BLOQUEADA' ?></span>
                                    </div>
                                    <p><?= $escapar($disponibilidad['mensaje']) ?></p>
                                    <?php if ($requeridos > 0): ?>
                                        <div class="mini-progress" aria-label="Informes enviados: <?= $enviados ?> de <?= $requeridos ?>">
                                            <div class="progress-track"><div class="progress-fill" style="width: <?= $porcentaje ?>%;"></div></div>
                                            <span class="progress-label"><?= $enviados ?> de <?= $requeridos ?></span>
                                        </div>
                                        <p class="field-hint">Informes enviados</p>
                                    <?php endif; ?>
                                    <?php if (!$disponible && !empty($pendientesLista)): ?>
                                        <details class="pending-details">
                                            <summary>Ver informes pendientes (<?= count($pendientesLista) ?>)</summary>
                                            <ul class="pending-list">
                                                <?php foreach ($pendientesLista as $pendiente): ?>
                                                    <?php
                                                    $unidades = array_filter([
                                                        $pendiente['nombre_region'] ?? null,
                                                        $pendiente['nombre_estado'] ?? null,
                                                    ], static fn ($valor): bool => is_string($valor) && trim($valor) !== '');
                                                    $unidad = implode(' — ', $unidades);
                                                    if ($unidad === '') $unidad = 'Usuario #' . (int) $pendiente['id_usuario'];
                                                    ?>
                                                    <li><strong><?= $escapar($unidad) ?>:</strong> <?= $escapar($pendiente['motivo']) ?><?php if (($pendiente['id_informe'] ?? null) !== null): ?> (Informe #<?= (int) $pendiente['id_informe'] ?>)<?php endif; ?></li>
                                                <?php endforeach; ?>
                                            </ul>
                                        </details>
                                    <?php endif; ?>
                                    <?php if (!empty($disponibilidad['requiere_revision'])): ?>
                                        <?php if (!empty($pendientesRevisionLista)): ?>
                                            <details class="pending-details">
                                                <summary>Ver informes pendientes de revisión (<?= count($pendientesRevisionLista) ?>)</summary>
                                                <ul class="pending-list">
                                                    <?php foreach ($pendientesRevisionLista as $pendienteRevision): ?>
                                                        <li><strong><?= $escapar(($pendienteRevision['autor'] ?? '') !== '' ? $pendienteRevision['autor'] : 'Subcoordinador') ?>:</strong> <?= $escapar($pendienteRevision['motivo']) ?><?php if (($pendienteRevision['id_informe'] ?? null) !== null): ?> (Informe #<?= (int) $pendienteRevision['id_informe'] ?>)<?php endif; ?></li>
                                                    <?php endforeach; ?>
                                                </ul>
                                            </details>
                                        <?php endif; ?>
                                        <div class="inline-action"><a class="button button-outline" href="/informes/revision-informe-1?id_periodo=<?= (int) $disponibilidad['id_periodo'] ?>">Revisar informes de subcoordinadores</a></div>
                                    <?php elseif ($idTipoDisponibilidad === 3 && $idRolVista === 4): ?>
                                        <div class="inline-action"><a class="button button-outline" href="/informes/finanzas?id_periodo=<?= (int) $disponibilidad['id_periodo'] ?>">Revisar informes de subcoordinadores</a></div>
                                    <?php endif; ?>
                                    <?php if ($disponible): ?>
                                        <form class="inline-action" action="/informes/crear" method="POST">
                                            <?= \csrfField() ?>
                                            <input type="hidden" name="id_periodo" value="<?= (int) $disponibilidad['id_periodo'] ?>">
                                            <input type="hidden" name="operacion" value="<?= $idTipoDisponibilidad ?>|CONSOLIDADO">
                                            <input type="hidden" name="pais_equipo" value="">
                                            <button type="submit" class="button">Crear consolidación</button>
                                        </form>
                                    <?php endif; ?>
                                </article>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </section>
            <?php endif; ?>

            <section class="card" aria-labelledby="open-periods-title">
                <div class="card-heading">
                    <div class="card-heading-icon"><svg viewBox="0 0 24 24"><rect x="3" y="5" width="18" height="16" rx="2"></rect><path d="M16 3v4M8 3v4M3 10h18"></path></svg></div>
                    <div><h2 id="open-periods-title">Períodos abiertos</h2><p>Estos son los períodos en los que puedes trabajar actualmente.</p></div>
                </div>
                <?php if ($periodos === []): ?>
                    <div class="empty-state"><svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"></circle><path d="M12 7v5M12 16h.01"></path></svg><div>No hay períodos abiertos en este momento.</div></div>
                <?php else: ?>
                    <div class="table-wrap">
                        <table>
                            <thead><tr><th>Período</th><th>Fecha de inicio</th><th>Fecha de cierre</th><th>Estado</th></tr></thead>
                            <tbody>
                            <?php foreach ($periodos as $periodo): ?>
                                <tr>
                                    <td class="period-name"><?= $escapar($meses[(int) $periodo['mes']] ?? $periodo['mes']) ?> <?= $escapar($periodo['anio']) ?></td>
                                    <td class="period-date"><?= $escapar($periodo['fecha_inicio']) ?></td>
                                    <td class="period-date"><?= $escapar($periodo['fecha_fin']) ?></td>
                                    <td><span class="status-open"><?= $escapar($periodo['estado_periodo']) ?></span></td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </section>

            <footer class="footer">Sistema de Informes Ministeriales · Buenas Nuevas Global</footer>
        </div>
    </main>
</div>
<script>
(() => {
    'use strict';
    const menuToggle = document.getElementById('menuToggle');
    const mobileOverlay = document.getElementById('mobileOverlay');
    const openMenu = () => {
        document.body.classList.add('sidebar-open');
        menuToggle?.setAttribute('aria-expanded', 'true');
    };
    const closeMenu = () => {
        document.body.classList.remove('sidebar-open');
        menuToggle?.setAttribute('aria-expanded', 'false');
    };
    menuToggle?.addEventListener('click', () => {
        if (document.body.classList.contains('sidebar-open')) closeMenu();
        else openMenu();
    });
    mobileOverlay?.addEventListener('click', closeMenu);

    // Filtros locales del tablero, sin enviar cambios al servidor.
    const trackingPeriodFilter = document.getElementById('trackingPeriodFilter');
    const trackingStatusFilter = document.getElementById('trackingStatusFilter');
    const trackingSearch = document.getElementById('trackingSearch');
    const trackingClearFilters = document.getElementById('trackingClearFilters');
    const trackingRows = Array.from(document.querySelectorAll('#trackingRows tr'));
    const trackingResults = document.getElementById('trackingResults');
    const trackingNoResults = document.getElementById('trackingNoResults');
    const trackingTypeNames = {
        '1': 'Informe 1: Estadística ministerial',
        '2': 'Informe 2: Estadística regional',
        '3': 'Informe 3: Finanzas',
        '4': 'Informe 4: Matriz de gastos'
    };
    let activeTypeFilter = 'todos';

    const filterTrackingRows = () => {
        const period = trackingPeriodFilter?.value || 'todos';
        const status = trackingStatusFilter?.value || 'todos';
        const search = (trackingSearch?.value || '').trim().toLocaleLowerCase('es');
        let visible = 0;

        trackingRows.forEach((row) => {
            const matchesType = activeTypeFilter === 'todos' || row.dataset.tipo === activeTypeFilter;
            const matchesPeriod = period === 'todos' || row.dataset.periodo === period;
            const filterCategory = row.dataset.estadoFiltro || row.dataset.categoria || '';
            const matchesStatus = status === 'todos' || filterCategory === status;
            const matchesSearch = search === '' || row.textContent.toLocaleLowerCase('es').includes(search);
            const show = matchesType && matchesPeriod && matchesStatus && matchesSearch;
            row.hidden = !show;
            if (show) visible++;
        });

        const resultadoTexto = `${visible} ${visible === 1 ? 'resultado' : 'resultados'}`;
        const nombreTipoActivo = trackingTypeNames[activeTypeFilter] || '';
        if (trackingResults) {
            trackingResults.textContent = nombreTipoActivo ? `${resultadoTexto} · ${nombreTipoActivo}` : resultadoTexto;
        }
        if (trackingNoResults) trackingNoResults.hidden = visible > 0;

        const hayFiltrosActivos = activeTypeFilter !== 'todos'
            || period !== 'todos'
            || status !== 'todos'
            || search !== '';
        if (trackingClearFilters) trackingClearFilters.disabled = !hayFiltrosActivos;
    };

    [trackingPeriodFilter, trackingStatusFilter].forEach((control) => control?.addEventListener('change', filterTrackingRows));
    trackingSearch?.addEventListener('input', filterTrackingRows);

    // Cada acceso rápido desplaza a la tabla y filtra únicamente el tipo seleccionado.
    document.querySelectorAll('[data-tipo-filtro]').forEach((shortcut) => {
        shortcut.addEventListener('click', (event) => {
            event.preventDefault();
            activeTypeFilter = shortcut.dataset.tipoFiltro || 'todos';
            filterTrackingRows();
            const trackingSection = document.getElementById('seguimiento-informes');
            trackingSection?.scrollIntoView({ behavior: 'smooth', block: 'start' });
            if (window.location.hash !== '#seguimiento-informes') {
                window.history.replaceState(null, '', '#seguimiento-informes');
            }
        });
    });

    // La X elimina todos los filtros: tipo, período, estado y texto de búsqueda.
    trackingClearFilters?.addEventListener('click', () => {
        activeTypeFilter = 'todos';
        if (trackingPeriodFilter) trackingPeriodFilter.value = 'todos';
        if (trackingStatusFilter) trackingStatusFilter.value = 'todos';
        if (trackingSearch) trackingSearch.value = '';
        filterTrackingRows();
        trackingSearch?.focus();
    });

    filterTrackingRows();

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') closeMenu();
    });
})();
</script>
</body>
</html>
