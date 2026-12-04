<?php
$meses = [1 => 'Enero', 2 => 'Febrero', 3 => 'Marzo', 4 => 'Abril', 5 => 'Mayo', 6 => 'Junio', 7 => 'Julio', 8 => 'Agosto', 9 => 'Septiembre', 10 => 'Octubre', 11 => 'Noviembre', 12 => 'Diciembre'];
$claseMensaje = match ($tipoMensaje ?? 'info') { 'exito' => 'exito', 'error' => 'error', default => 'info' };
$nombrePeriodo = ($meses[(int) ($periodo['mes'] ?? 0)] ?? (string) ($periodo['mes'] ?? '')) . ' ' . (string) ($periodo['anio'] ?? '');
$etiquetas = ['SIN_INICIAR' => 'Sin iniciar', 'EN_REVISION' => 'En revisión', 'REVISADO' => 'Revisado', 'OTRA_ASIGNACION' => 'Otra asignación'];
$clasesEstado = ['SIN_INICIAR' => 'pendiente', 'EN_REVISION' => 'revision', 'REVISADO' => 'revisado', 'OTRA_ASIGNACION' => 'bloqueado'];
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Revisión <?= $escapar($nombreNivelFuente) ?> · Informe 1</title>
    <style>
        *{box-sizing:border-box}body{margin:0;background:#f4f6fa;color:#253047;font-family:Arial,sans-serif}header{background:#17365c;color:#fff;padding:24px 5%}header h1{margin:0 0 8px;font-size:25px}header p{margin:0;color:#dbe6f5}main{max-width:1280px;margin:28px auto;padding:0 20px}.nav{margin-bottom:22px;display:flex;gap:18px;flex-wrap:wrap}a{color:#174b83}.panel{background:#fff;padding:24px;margin-bottom:24px;border:1px solid #e1e7ef;border-radius:10px;box-shadow:0 3px 12px rgb(20 40 70 / 5%)}h2{margin-top:0;font-size:21px}.descripcion{color:#657187;font-size:14px;line-height:1.65}.mensaje{padding:14px 16px;margin-bottom:20px;border-radius:6px;line-height:1.5}.mensaje.exito{background:#e9f7ef;color:#176338}.mensaje.error{background:#fff0f0;color:#922b2b}.mensaje.info{background:#edf4fc;color:#174b83}.grid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:12px}.resumen{background:#f7f9fc;border:1px solid #e1e7ef;padding:14px;border-radius:8px}.resumen span{display:block;color:#657187;font-size:12px;margin-bottom:6px}.resumen strong{font-size:24px}.boton{display:inline-block;border:0;border-radius:6px;padding:10px 15px;background:#174b83;color:#fff;text-decoration:none;font-weight:bold;cursor:pointer}.boton:hover{background:#10365f}.boton:disabled{background:#aab5c4;cursor:not-allowed}.estado{display:inline-block;padding:5px 9px;border-radius:14px;font-size:11px;font-weight:bold;white-space:nowrap}.estado.revisado{background:#d7f0df;color:#176338}.estado.revision{background:#fff2cc;color:#7a5a00}.estado.pendiente{background:#edf1f6;color:#586579}.estado.bloqueado{background:#ffe4e4;color:#922b2b}.tabla-contenedor{overflow-x:auto}table{width:100%;border-collapse:collapse;min-width:930px}th,td{padding:12px;border-bottom:1px solid #e5eaf0;text-align:left;vertical-align:top;font-size:13px}th{background:#f5f7fa}.acciones{display:flex;gap:10px;flex-wrap:wrap;align-items:center;margin-top:16px}.ok{color:#176338;font-weight:bold}.aviso{background:#fff8ef;border:1px solid #f1d3a9;color:#7b4b14;padding:14px;border-radius:7px;line-height:1.55}.vacio{padding:16px;background:#f7f9fc;border-radius:6px;color:#657187;line-height:1.6}@media(max-width:800px){.grid{grid-template-columns:repeat(2,minmax(0,1fr))}header h1{font-size:21px}main{padding:0 12px}.panel{padding:18px}}@media(max-width:460px){.grid{grid-template-columns:1fr}}
    </style>
</head>
<body>
<header>
    <h1>Revisión de informes <?= $escapar($nombreNivelFuente) ?></h1>
    <p>Sistema de Informes Ministeriales · Informe 1 · <?= $escapar($nombreNivelSuperior) ?></p>
</header>
<main>
    <nav class="nav"><a href="/informes">← Gestión de informes</a><a href="/dashboard">Panel principal</a></nav>
    <?php if ($mensaje !== null): ?><div class="mensaje <?= $escapar($claseMensaje) ?>" role="status"><?= $escapar($mensaje) ?></div><?php endif; ?>

    <section class="panel">
        <h2>Estado de revisión · <?= $escapar($nombrePeriodo) ?></h2>
        <p class="descripcion">Revisa cada informe enviado individualmente. Puedes corregir los valores que recibiste, pero los valores originales permanecen intactos. Toda modificación requiere motivo. Solo cuando todas las unidades requeridas hayan enviado y completado su revisión se podrá generar la consolidación de este nivel.</p>
        <div class="grid">
            <div class="resumen"><span>Unidades requeridas</span><strong><?= (int) $resumen['total'] ?></strong></div>
            <div class="resumen"><span>Informes enviados</span><strong><?= (int) $resumen['enviadas'] ?></strong></div>
            <div class="resumen"><span>Revisiones completas</span><strong><?= (int) $resumen['revisadas'] ?></strong></div>
            <div class="resumen"><span>Estado de consolidación</span><strong style="font-size:15px"><?= !empty($resumen['listo_para_consolidar']) ? 'Disponible' : 'Bloqueada' ?></strong></div>
        </div>
        <form method="get" action="<?= $escapar($urlBase) ?>" class="acciones">
            <label for="id_periodo">Período</label>
            <select id="id_periodo" name="id_periodo" required style="padding:10px;border:1px solid #cbd4e1;border-radius:6px;min-width:220px">
                <?php foreach ($periodos as $p): ?>
                    <option value="<?= (int) $p['id_periodo'] ?>" <?= (int) $p['id_periodo'] === (int) $periodo['id_periodo'] ? 'selected' : '' ?>><?= $escapar(($meses[(int) $p['mes']] ?? $p['mes']) . ' ' . $p['anio']) ?> — <?= $escapar($p['estado_periodo']) ?></option>
                <?php endforeach; ?>
            </select>
            <button type="submit" class="boton">Consultar período</button>
        </form>
    </section>

    <?php if (!empty($resumen['listo_para_consolidar'])): ?>
        <section class="panel">
            <div class="aviso"><strong>Revisiones completas.</strong> Todos los informes requeridos están enviados y revisados por esta asignación. Ya puedes ir a <a href="/informes?id_periodo=<?= (int) $periodo['id_periodo'] ?>">Gestión de informes</a> y generar/regenerar la consolidación del Informe 1. La generación vuelve a validar estas condiciones en el servidor.</div>
        </section>
    <?php else: ?>
        <section class="panel"><div class="aviso"><strong>Consolidación bloqueada.</strong> Debes esperar los informes que falten y terminar la revisión de todos los informes enviados del período.</div></section>
    <?php endif; ?>

    <section class="panel">
        <h2>Unidades de origen</h2>
        <?php if ($fuentes === []): ?>
            <div class="vacio">No hay asignaciones activas del nivel inferior dentro de este ámbito para el período consultado.</div>
        <?php else: ?>
            <div class="tabla-contenedor"><table>
                <thead><tr><th><?= $escapar($nombreTerritorio) ?></th><th>Responsable de origen</th><th>Informe</th><th>Envío</th><th>Revisión</th><th>Indicadores corregidos</th><th>Acción</th></tr></thead>
                <tbody>
                <?php foreach ($fuentes as $f): ?>
                    <?php $estado = (string) ($f['estado_revision_mostrar'] ?? 'SIN_INICIAR'); ?>
                    <tr>
                        <td><strong><?= $escapar($f['unidad_geografica'] ?? '—') ?></strong><?php if (!empty($f['nombre_region']) && $rolRevisor === 3): ?><div class="descripcion"><?= $escapar($f['nombre_region']) ?></div><?php endif; ?></td>
                        <td><?= $escapar($f['autor']) ?></td>
                        <td><?php if (!empty($f['id_informe'])): ?>#<?= (int) $f['id_informe'] ?><?php else: ?><span class="descripcion">Sin informe</span><?php endif; ?></td>
                        <td><?php if (!empty($f['enviado'])): ?><span class="estado revisado">ENVIADO</span><div class="descripcion"><?= $escapar($f['fecha_envio'] ?? '') ?></div><?php elseif (!empty($f['id_informe'])): ?><span class="estado pendiente"><?= $escapar($f['estado_informe'] ?? 'PENDIENTE') ?></span><?php else: ?><span class="estado pendiente">SIN INFORME</span><?php endif; ?></td>
                        <td><span class="estado <?= $escapar($clasesEstado[$estado] ?? 'pendiente') ?>"><?= $escapar($etiquetas[$estado] ?? $estado) ?></span></td>
                        <td><?= !empty($f['enviado']) && !empty($f['revision_propia']) ? (int) $f['total_modificados'] : '—' ?></td>
                        <td><?php if (!empty($f['enviado'])): ?><a class="boton" href="<?= $escapar($urlBase) ?>/detalle?id=<?= (int) $f['id_informe'] ?>"><?= $estado === 'SIN_INICIAR' ? 'Revisar' : 'Abrir revisión' ?></a><?php else: ?><span class="descripcion">Esperando envío</span><?php endif; ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table></div>
        <?php endif; ?>
    </section>
</main>
</body>
</html>
