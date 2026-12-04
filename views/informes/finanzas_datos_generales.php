<?php
require_once __DIR__ . '/../../auth/csrf.php';
$escaparDatosI3 = static fn(mixed $v): string => htmlspecialchars((string)($v ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$informeDatosI3 = $datos['informe'];
$ctxDatosI3 = $datos['contexto'];
$rolDatosI3 = (int)$ctxDatosI3['id_rol'];
$idInformeDatosI3 = (int)$informeDatosI3['id_informe'];
$mesesDatosI3 = [1=>'Enero',2=>'Febrero',3=>'Marzo',4=>'Abril',5=>'Mayo',6=>'Junio',7=>'Julio',8=>'Agosto',9=>'Septiembre',10=>'Octubre',11=>'Noviembre',12=>'Diciembre'];
$periodoDatosI3 = ($mesesDatosI3[(int)($informeDatosI3['mes'] ?? 0)] ?? (string)($informeDatosI3['mes'] ?? '')) . ' ' . (int)($informeDatosI3['anio'] ?? 0);
$claseMensajeDatosI3 = match ($tipoMensaje ?? 'info') {'exito'=>'exito','error'=>'error',default=>'info'};
$rutaLogoDatosI3 = __DIR__ . '/../../resources/good_news_global.jpg';
$logoDatosI3 = is_file($rutaLogoDatosI3) ? 'data:image/jpeg;base64,' . base64_encode((string)file_get_contents($rutaLogoDatosI3)) : null;
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><meta name="theme-color" content="#382080">
<title>Datos generales · Informe 3</title>
<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600;700&display=swap" rel="stylesheet">
<style>
*{box-sizing:border-box}body{margin:0;min-height:100vh;padding:24px;display:grid;place-items:center;background:#f3f5fb;color:#17213c;font:400 15px/1.55 "Outfit",system-ui,sans-serif}.wrap{width:min(100%,680px)}.brand{display:flex;align-items:center;gap:12px;margin:0 0 18px;padding:0 8px;color:#382080}.brand img,.brand-mark{width:50px;height:50px;object-fit:contain;border-radius:13px;background:#fff;padding:4px;box-shadow:0 5px 16px #25135c18}.brand-mark{display:grid;place-items:center;font-weight:700;font-size:19px}.brand strong{display:block;font-size:14px;letter-spacing:.05em}.brand small{display:block;color:#68738c}.card{background:#fff;border:1px solid #e1e6f0;border-radius:22px;padding:clamp(22px,5vw,38px);box-shadow:0 16px 44px #1a174812}.eyebrow{color:#7963b9;font-size:11px;font-weight:700;letter-spacing:.14em;text-transform:uppercase}.card h1{margin:8px 0;color:#25135c;font-size:27px;line-height:1.2}.intro{margin:0 0 18px;color:#68738c}.periodo{display:inline-flex;margin-bottom:19px;padding:7px 12px;border-radius:999px;background:#eeeaff;color:#382080;font-size:13px;font-weight:600}.field{display:grid;gap:8px;margin-bottom:18px}.field label{font-size:14px;font-weight:600}.field input{width:100%;min-height:48px;padding:12px 14px;border:1px solid #d8deeb;border-radius:12px;background:#fff;color:#17213c;font:inherit;outline:none}.field input:focus{border-color:#7559c6;box-shadow:0 0 0 4px #eeeaff}.hint{color:#7b8599;font-size:12px}.notice{margin:0 0 18px;padding:12px 14px;border-radius:12px;background:#f5f3fc;color:#5e4a9b;font-size:13px}.message{margin:0 0 18px;padding:12px 14px;border-radius:12px}.message.exito{background:#e8f7ef;color:#117a51}.message.error{background:#fff0f1;color:#a53f4c}.message.info{background:#eeeaff;color:#382080}.actions{display:flex;justify-content:space-between;gap:12px;flex-wrap:wrap;margin-top:25px}.btn{display:inline-flex;align-items:center;justify-content:center;min-height:46px;padding:11px 18px;border:0;border-radius:12px;background:linear-gradient(135deg,#382080,#25135c);color:#fff;text-decoration:none;font:600 14px "Outfit",sans-serif;cursor:pointer}.btn.secondary{background:#f0eef9;color:#382080}@media(max-width:520px){body{padding:14px}.card h1{font-size:23px}.actions{align-items:stretch}.actions .btn{width:100%}}
</style>
</head>
<body><div class="wrap">
<div class="brand"><?php if($logoDatosI3 !== null): ?><img src="<?= $escaparDatosI3($logoDatosI3) ?>" alt="Buenas Nuevas Global"><?php else: ?><div class="brand-mark">BN</div><?php endif; ?><div><strong>BUENAS NUEVAS GLOBAL</strong><small>Sistema de Informes Ministeriales</small></div></div>
<section class="card">
<span class="eyebrow">Paso previo · Informe 3: Finanzas</span>
<h1>Completa los datos generales</h1>
<p class="intro">Identifica el país o equipo responsable antes de registrar o revisar los movimientos financieros.</p>
<div class="periodo"><?= $escaparDatosI3($periodoDatosI3) ?></div>
<?php if(!empty($mensaje)): ?><div class="message <?= $claseMensajeDatosI3 ?>" role="alert"><?= $escaparDatosI3($mensaje) ?></div><?php endif; ?>
<?php if($rolDatosI3 !== 5): ?><p class="notice">El nombre del consolidado se asigna automáticamente según tu nivel de coordinación. Solo debes completar el país o equipo responsable.</p><?php endif; ?>
<form method="post" action="/informes/finanzas/datos-generales">
<?= csrfField() ?>
<input type="hidden" name="id_informe" value="<?= $idInformeDatosI3 ?>">
<div class="field"><label for="pais_equipo">País o equipo responsable *</label><input id="pais_equipo" name="pais_equipo" type="text" maxlength="100" required autofocus placeholder="Ej. Venezuela / Equipo Lara" value="<?= $escaparDatosI3($informeDatosI3['pais_equipo'] ?? '') ?>"><span class="hint">Máximo 100 caracteres.</span></div>
<?php if($rolDatosI3 === 5): ?><div class="field"><label for="nombre_centro">Nombre del centro *</label><input id="nombre_centro" name="nombre_centro" type="text" maxlength="150" required autocomplete="organization" placeholder="Escribe el nombre del centro" value="<?= $escaparDatosI3($informeDatosI3['nombre_centro'] ?? '') ?>"><span class="hint">Este nombre identificará el informe en las revisiones y consolidaciones posteriores.</span></div><?php endif; ?>
<div class="actions"><a class="btn secondary" href="/informes">Volver a informes</a><button class="btn" type="submit">Guardar y continuar</button></div>
</form>
</section></div></body></html>
