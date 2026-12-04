<?php
$claseMensaje = match ($tipoMensaje ?? 'info') { 'exito' => 'exito', 'error' => 'error', default => 'info' };
$estadoEtiqueta = match ($estadoRevision ?? 'SIN_INICIAR') { 'EN_REVISION' => 'En revisión', 'REVISADO' => 'Revisado', default => 'Sin iniciar' };
$idOrigen = (int) $fuente['id_informe'];
$unidad = (string) ($fuente['unidad_geografica'] ?? '—');
$etiquetaFuente = $rolRevisor === 3 ? 'Coordinación estadal' : 'Coordinación regional';
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Revisión de origen · Informe 1</title>
    <style>
        *{box-sizing:border-box}body{margin:0;background:#f4f6fa;color:#253047;font-family:Arial,sans-serif}header{background:#17365c;color:#fff;padding:24px 5%}header h1{margin:0 0 8px;font-size:25px}header p{margin:0;color:#dbe6f5}main{max-width:1350px;margin:28px auto;padding:0 20px}.nav{margin-bottom:22px;display:flex;gap:18px;flex-wrap:wrap}a{color:#174b83}.panel{background:#fff;padding:24px;margin-bottom:24px;border:1px solid #e1e7ef;border-radius:10px;box-shadow:0 3px 12px rgb(20 40 70 / 5%)}h2{margin-top:0;font-size:21px}.descripcion{color:#657187;font-size:14px;line-height:1.65}.mensaje{padding:14px 16px;margin-bottom:20px;border-radius:6px;line-height:1.5}.mensaje.exito{background:#e9f7ef;color:#176338}.mensaje.error{background:#fff0f0;color:#922b2b}.mensaje.info{background:#edf4fc;color:#174b83}.ficha{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:12px;margin:18px 0}.ficha>div{background:#f7f9fc;border:1px solid #e1e7ef;border-radius:7px;padding:12px}.ficha span{display:block;color:#657187;font-size:12px;margin-bottom:5px}.ficha strong{font-size:14px;overflow-wrap:anywhere}.boton{display:inline-block;border:0;border-radius:6px;padding:10px 15px;background:#174b83;color:#fff;text-decoration:none;font-weight:bold;cursor:pointer}.boton:hover{background:#10365f}.boton.exito{background:#187243}.boton.secundario{background:#e8edf4;color:#29415f}.tabla-contenedor{overflow-x:auto}table{width:100%;border-collapse:collapse;min-width:1000px}th,td{padding:11px;border-bottom:1px solid #e5eaf0;text-align:left;vertical-align:middle;font-size:13px}th{background:#f5f7fa}.num{white-space:nowrap;font-variant-numeric:tabular-nums}.campo-numero,.campo-motivo{width:100%;min-width:115px;padding:9px;border:1px solid #cbd4e1;border-radius:5px;font:inherit}.campo-motivo{min-width:210px}.etiqueta-campo{display:block;margin-bottom:4px;color:#657187;font-size:11px;line-height:1.25}.campo-numero:disabled,.campo-motivo:disabled{background:#f0f2f5;color:#657187}.fila-indicador.cambiado{background:#fffaea}.fila-indicador.cambiado input[type=number]{border-color:#d9a400;background:#fff}.etiqueta-cambio{display:inline-block;margin-left:6px;padding:2px 7px;border-radius:10px;background:#fff2cc;color:#7a5a00;font-size:11px;font-weight:bold}.acciones{display:flex;gap:12px;flex-wrap:wrap;align-items:center;margin-top:18px}.acciones form{margin:0}.aviso{background:#fff8ef;border:1px solid #f1d3a9;color:#7b4b14;padding:14px;border-radius:7px;line-height:1.55}.estado{display:inline-block;padding:5px 9px;border-radius:14px;font-size:11px;font-weight:bold;background:#edf1f6;color:#586579}.estado.revisado{background:#d7f0df;color:#176338}.estado.revision{background:#fff2cc;color:#7a5a00}@media(max-width:750px){.ficha{grid-template-columns:1fr}.panel{padding:17px}main{padding:0 12px}header h1{font-size:21px}}
    </style>
</head>
<body>
<header>
    <h1>Revisión <?= $escapar($nombreNivelFuente) ?></h1>
    <p>Informe 1 · Fuente #<?= $idOrigen ?> · <?= $escapar($nombreNivelSuperior) ?></p>
</header>
<main>
    <nav class="nav"><a href="<?= $escapar($urlBase) ?>">← Volver a la lista</a><a href="/informes">Gestión de informes</a><a href="/dashboard">Panel principal</a></nav>
    <?php if ($mensaje !== null): ?><div class="mensaje <?= $escapar($claseMensaje) ?>" role="status"><?= $escapar($mensaje) ?></div><?php endif; ?>
    <?php if ($motivoBloqueo !== null): ?><div class="mensaje info" role="status"><strong>Solo lectura:</strong> <?= $escapar($motivoBloqueo) ?></div><?php endif; ?>
    <?php if (!empty($consolidadoEnBorrador) && $motivoBloqueo === null): ?><div class="aviso">Este informe ya está relacionado con una consolidación en borrador. Si haces cambios, deberás regenerar la consolidación desde Gestión de informes antes de enviarla.</div><?php endif; ?>

    <section class="panel">
        <h2>Procedencia del informe</h2>
        <div class="ficha">
            <div><span>Nivel de origen</span><strong><?= $escapar($etiquetaFuente) ?></strong></div>
            <div><span><?= $escapar($nombreTerritorio) ?> de origen</span><strong><?= $escapar($unidad) ?></strong></div>
            <div><span>Responsable de origen</span><strong><?= $escapar($fuente['autor']) ?></strong></div>
            <div><span>Número de informe</span><strong>#<?= $idOrigen ?></strong></div>
            <div><span>Enviado el</span><strong><?= $escapar($fuente['fecha_envio'] ?? '—') ?></strong></div>
            <div><span>Estado de la revisión</span><span class="estado <?= $estadoRevision === 'REVISADO' ? 'revisado' : ($estadoRevision === 'EN_REVISION' ? 'revision' : '') ?>"><?= $escapar($estadoEtiqueta) ?></span></div>
        </div>
        <p class="descripcion">Los valores de la columna <strong>Original</strong> representan los datos recibidos de la coordinación de origen. No se sobrescriben. Si corriges un valor, debes explicar por qué; la persona responsable, la fecha y los valores anteriores/nuevos quedan en la auditoría.</p>
        <?php if ($puedeIniciar): ?>
            <form method="post" action="<?= $escapar($urlBase) ?>/iniciar">
                <?= \csrfField() ?>
                <input type="hidden" name="id_informe_origen" value="<?= $idOrigen ?>">
                <button type="submit" class="boton">Iniciar revisión individual</button>
            </form>
        <?php endif; ?>
    </section>

    <section class="panel">
        <h2>Indicadores recibidos</h2>
        <p class="descripcion">Se encontraron <?= count($detalles) ?> indicador(es), con <?= (int) $totalModificados ?> indicador(es) diferente(s) de su valor original.</p>
        <?php $editable = (bool) $puedeEditar; ?>
        <form method="post" action="<?= $escapar($urlBase) ?>/guardar" id="form-revision-superior">
            <?= \csrfField() ?>
            <input type="hidden" name="id_informe_origen" value="<?= $idOrigen ?>">
            <div class="tabla-contenedor"><table>
                <thead><tr><th>N.º</th><th>Indicador</th><th>Valor 1 (original)</th><th>Valor 2 (original)</th><th>Valor 1 (revisado)</th><th>Valor 2 (revisado)</th><th>Motivo de la corrección</th></tr></thead>
                <tbody>
                <?php foreach ($detalles as $d): ?>
                    <?php
                    $id = (int) $d['id_indicador'];
                    $orden = (int) $d['orden'];
                    $etiquetaValor1 = $orden >= 17 ? 'Dentro de la instalación' : 'Capellanes';
                    $etiquetaValor2 = $orden >= 17 ? 'Exterior de la instalación' : 'Voluntarios';
                    ?>
                    <tr class="fila-indicador <?= !empty($d['modificado']) ? 'cambiado' : '' ?>">
                        <td><?= $orden ?></td>
                        <td><?= $escapar($d['nombre']) ?><?php if (!empty($d['modificado'])): ?> <span class="etiqueta-cambio">Modificado</span><?php endif; ?></td>
                        <td class="num"><span class="etiqueta-campo"><?= $escapar($etiquetaValor1) ?></span><?= $escapar($d['capellan_original']) ?></td>
                        <td class="num"><span class="etiqueta-campo"><?= $escapar($etiquetaValor2) ?></span><?= $escapar($d['voluntario_original']) ?></td>
                        <td><label class="etiqueta-campo" for="valor1_<?= $id ?>"><?= $escapar($etiquetaValor1) ?></label><input id="valor1_<?= $id ?>" class="campo-numero" type="number" name="valores[<?= $id ?>][capellan]" value="<?= $escapar($d['capellan_revisado']) ?>" data-original="<?= $escapar($d['capellan_original']) ?>" min="0" max="9999999999999.99" step="0.01" inputmode="decimal" required aria-label="<?= $escapar($etiquetaValor1) ?> revisado, indicador <?= $orden ?>" <?= $editable ? '' : 'disabled' ?>></td>
                        <td><label class="etiqueta-campo" for="valor2_<?= $id ?>"><?= $escapar($etiquetaValor2) ?></label><input id="valor2_<?= $id ?>" class="campo-numero" type="number" name="valores[<?= $id ?>][voluntario]" value="<?= $escapar($d['voluntario_revisado']) ?>" data-original="<?= $escapar($d['voluntario_original']) ?>" min="0" max="9999999999999.99" step="0.01" inputmode="decimal" required aria-label="<?= $escapar($etiquetaValor2) ?> revisado, indicador <?= $orden ?>" <?= $editable ? '' : 'disabled' ?>></td>
                        <td><input class="campo-motivo" type="text" name="motivos[<?= $id ?>]" value="<?= $escapar($d['motivo']) ?>" maxlength="500" placeholder="Obligatorio si modificas" aria-label="Motivo del indicador <?= $orden ?>" <?= $editable ? '' : 'disabled' ?>></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table></div>
            <?php if ($editable): ?><div class="acciones"><button type="submit" class="boton">Guardar revisión</button><span class="descripcion">Guarda los cambios antes de marcar como revisado.</span></div><?php endif; ?>
        </form>

        <?php if ($puedeMarcarRevisado || $puedeReabrir): ?>
            <div class="acciones">
                <?php if ($puedeMarcarRevisado): ?><form class="form-secundario" method="post" action="<?= $escapar($urlBase) ?>/marcar-revisado"><?= \csrfField() ?><input type="hidden" name="id_informe_origen" value="<?= $idOrigen ?>"><button class="boton exito" type="submit">Marcar informe como revisado</button></form><?php endif; ?>
                <?php if ($puedeReabrir): ?><form class="form-secundario" method="post" action="<?= $escapar($urlBase) ?>/reabrir"><?= \csrfField() ?><input type="hidden" name="id_informe_origen" value="<?= $idOrigen ?>"><button class="boton secundario" type="submit">Reabrir revisión</button></form><?php endif; ?>
            </div>
        <?php endif; ?>
    </section>
</main>
<script>
(function(){
    var formulario=document.getElementById('form-revision-superior');if(!formulario)return;
    var sinGuardar=false;
    function numero(texto){var n=parseFloat(String(texto).replace(',','.'));return isNaN(n)?null:n;}
    function actualizar(fila){var cambio=false;fila.querySelectorAll('input[type=number]').forEach(function(c){if(numero(c.value)!==numero(c.getAttribute('data-original')))cambio=true;});fila.classList.toggle('cambiado',cambio);var motivo=fila.querySelector('input[type=text]');if(motivo&&!motivo.disabled)motivo.required=cambio;}
    formulario.querySelectorAll('tr.fila-indicador').forEach(actualizar);
    formulario.addEventListener('input',function(e){sinGuardar=true;var fila=e.target.closest('tr.fila-indicador');if(fila)actualizar(fila);});
    formulario.addEventListener('submit',function(){sinGuardar=false;});
    document.querySelectorAll('form.form-secundario').forEach(function(f){f.addEventListener('submit',function(e){if(sinGuardar&&!confirm('Tienes cambios sin guardar. ¿Deseas continuar y perderlos?'))e.preventDefault();});});
})();
</script>
</body>
</html>
