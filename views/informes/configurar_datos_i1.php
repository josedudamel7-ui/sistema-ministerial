<?php
$mesesDatosInforme = [1=>'Enero',2=>'Febrero',3=>'Marzo',4=>'Abril',5=>'Mayo',6=>'Junio',7=>'Julio',8=>'Agosto',9=>'Septiembre',10=>'Octubre',11=>'Noviembre',12=>'Diciembre'];
$nombreMesDatosInforme = $periodo !== null ? ($mesesDatosInforme[$periodo->mes] ?? (string)$periodo->mes) : 'Período';
$rutaLogoDatosInforme = __DIR__ . '/../../resources/good_news_global.jpg';
$logoDatosInforme = is_file($rutaLogoDatosInforme) ? 'data:image/jpeg;base64,' . base64_encode((string)file_get_contents($rutaLogoDatosInforme)) : null;
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#382080">
    <title>Datos generales · Informe 1</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        *{box-sizing:border-box}body{margin:0;min-height:100vh;background:#f3f5fb;color:#17213c;font:400 15px/1.55 "Outfit",system-ui,sans-serif;display:grid;place-items:center;padding:24px}
        .wrap{width:min(100%,650px)}.brand{display:flex;align-items:center;gap:13px;margin:0 0 18px;padding:0 8px;color:#382080}.brand-logo{width:50px;height:50px;object-fit:contain;border-radius:13px;background:#fff;padding:4px;box-shadow:0 5px 16px #25135c18}.brand-fallback{width:50px;height:50px;display:grid;place-items:center;background:#fff;border-radius:13px;font-size:19px;font-weight:700}.brand strong{display:block;font-size:14px;letter-spacing:.05em}.brand span{display:block;font-size:12px;color:#68738c}
        .card{background:#fff;border:1px solid #e1e6f0;border-radius:22px;padding:clamp(22px,5vw,38px);box-shadow:0 16px 44px #1a174812}.eyebrow{font-size:11px;font-weight:700;letter-spacing:.14em;text-transform:uppercase;color:#7963b9}.card h1{font-size:27px;line-height:1.2;margin:8px 0;color:#25135c}.intro{margin:0 0 22px;color:#68738c}.periodo{display:inline-flex;padding:7px 12px;border-radius:999px;background:#eeeaff;color:#382080;font-weight:600;font-size:13px;margin-bottom:20px}.field{display:grid;gap:8px;margin:0 0 18px}.field label{font-size:14px;font-weight:600}.field input{width:100%;min-height:48px;border:1px solid #d8deeb;border-radius:12px;padding:12px 14px;font:inherit;color:#17213c;background:#fff;outline:none}.field input:focus{border-color:#7559c6;box-shadow:0 0 0 4px #eeeaff}.hint{font-size:12px;color:#7b8599}.actions{display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;margin-top:26px}.btn{display:inline-flex;align-items:center;justify-content:center;min-height:46px;padding:11px 18px;border:0;border-radius:12px;background:linear-gradient(135deg,#382080,#25135c);color:#fff;text-decoration:none;font:600 14px "Outfit",sans-serif;cursor:pointer}.btn.secondary{background:#f0eef9;color:#382080}.message{margin:0 0 18px;padding:12px 14px;border-radius:12px;background:#fff0f1;color:#a53f4c}.message.exito{background:#e8f7ef;color:#117a51}.message.info{background:#eeeaff;color:#382080}
        @media(max-width:500px){body{padding:14px}.brand{padding:0 4px}.brand-logo,.brand-fallback{width:44px;height:44px}.card h1{font-size:23px}.actions{align-items:stretch}.actions .btn{width:100%}}
    </style>
</head>
<body>
<div class="wrap">
    <div class="brand">
        <?php if ($logoDatosInforme !== null): ?><img class="brand-logo" src="<?= $escapar($logoDatosInforme) ?>" alt="Buenas Nuevas Global"><?php else: ?><div class="brand-fallback">BN</div><?php endif; ?>
        <div><strong>BUENAS NUEVAS GLOBAL</strong><span>Sistema de Informes Ministeriales</span></div>
    </div>
    <section class="card">
        <span class="eyebrow">Paso previo · Informe 1</span>
        <h1>Completa los datos generales</h1>
        <p class="intro">Antes de registrar los indicadores, identifica el país o equipo al que corresponde este informe.</p>
        <div class="periodo"><?= $escapar($nombreMesDatosInforme) ?> <?= $periodo !== null ? (int)$periodo->anio : '' ?></div>
        <?php if (!empty($mensaje)): ?><div class="message <?= $escapar($tipoMensaje ?? 'info') ?>" role="alert"><?= $escapar($mensaje) ?></div><?php endif; ?>
        <form method="post" action="/informes/detalle/datos-generales">
            <?= csrfField() ?>
            <input type="hidden" name="id_informe" value="<?= (int)$informe['id_informe'] ?>">
            <div class="field">
                <label for="pais_equipo">País o equipo responsable *</label>
                <input id="pais_equipo" name="pais_equipo" type="text" maxlength="100" required autofocus autocomplete="organization" placeholder="Ej. Venezuela / Equipo Lara" value="<?= $escapar($informe['pais_equipo'] ?? '') ?>">
                <span class="hint">Este dato identificará el informe en su consulta y seguimiento.</span>
            </div>
            <div class="actions">
                <a class="btn secondary" href="/informes">Volver a informes</a>
                <button class="btn" type="submit">Guardar y continuar</button>
            </div>
        </form>
    </section>
</div>
</body>
</html>
