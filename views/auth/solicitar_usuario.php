<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Solicitar usuario | Sistema de Informes</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root{--f1:#0d0a2b;--f2:#2a1170;--f3:#0b3a63;--glass:rgba(255,255,255,.12);--border:rgba(255,255,255,.28);--text:#fff;--muted:rgba(255,255,255,.76);--font:"Outfit",system-ui,sans-serif}
        *{box-sizing:border-box}body{margin:0;min-height:100vh;padding:32px 16px;display:grid;place-items:center;font-family:var(--font);color:var(--text);background:radial-gradient(120% 90% at 0 0,var(--f2),transparent 60%),radial-gradient(100% 80% at 100% 100%,var(--f3),transparent 65%),var(--f1)}
        .shell{width:min(100%,860px);padding:clamp(22px,4vw,42px);background:var(--glass);border:1px solid var(--border);border-radius:28px;box-shadow:0 24px 60px rgba(5,3,30,.45);backdrop-filter:blur(24px)}
        .heading{text-align:center;margin-bottom:28px}.eyebrow{font-size:.9rem;color:var(--muted);margin:0 0 8px}.heading h1{font-size:clamp(1.8rem,4vw,2.5rem);font-weight:400;margin:0 0 10px}.heading p:last-child{color:var(--muted);margin:0;line-height:1.6}
        .notice{padding:13px 16px;border-radius:14px;margin-bottom:18px;line-height:1.5}.notice.error{background:rgba(255,82,110,.18);border:1px solid rgba(255,140,160,.6);color:#ffe5e9}.notice.success{background:rgba(56,210,155,.15);border:1px solid rgba(97,237,184,.52);color:#e0fff2}
        .grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:17px}.field label{display:block;margin:0 0 7px 3px;font-size:.94rem;color:var(--muted)}.field input,.field select,.field textarea{width:100%;min-height:48px;border-radius:12px;padding:12px 14px;border:1px solid rgba(255,255,255,.3);background:rgba(18,14,62,.42);color:#fff;font:400 1rem var(--font);outline:none}.field select option{color:#171334}.field input:focus,.field select:focus,.field textarea:focus{border-color:#fff;box-shadow:0 0 0 3px rgba(255,255,255,.15)}.field.full{grid-column:1/-1}.security-title{font-size:1.1rem;font-weight:600;margin:12px 0 0}.hint{font-size:.83rem;color:var(--muted);line-height:1.45;margin:7px 3px 0}
        .actions{display:flex;gap:12px;align-items:center;justify-content:space-between;flex-wrap:wrap;margin-top:24px}.btn{display:inline-flex;align-items:center;justify-content:center;text-align:center;text-decoration:none;min-height:48px;border-radius:13px;padding:12px 18px;font:600 1rem var(--font);cursor:pointer}.btn-primary{border:0;color:#29136f;background:linear-gradient(135deg,#fff,#e4dcff);box-shadow:0 8px 24px rgba(8,4,40,.3)}.btn-secondary{border:1px solid rgba(255,255,255,.32);color:#fff;background:rgba(255,255,255,.08)}.btn:focus-visible{outline:2px solid #fff;outline-offset:3px}.required{color:#ffe2a9}
        @media(max-width:620px){.grid{grid-template-columns:1fr}.field.full{grid-column:auto}.actions>*{width:100%}.shell{border-radius:22px}}@media(prefers-reduced-motion:reduce){*{scroll-behavior:auto!important;transition:none!important}}
    </style>
</head>
<body>
<main class="shell">
    <header class="heading">
        <p class="eyebrow">Sistema de Informes Ministeriales</p>
        <h1>Solicitar nuevo usuario</h1>
        <p>Completa tus datos. La cuenta solo se habilitará cuando el administrador revise y apruebe la solicitud.</p>
    </header>

    <?php if (!empty($error)): ?><div class="notice error" role="alert"><?= htmlspecialchars((string) $error, ENT_QUOTES, 'UTF-8') ?></div><?php endif; ?>
    <?php if (!empty($exito)): ?><div class="notice success" role="status"><?= htmlspecialchars((string) $exito, ENT_QUOTES, 'UTF-8') ?></div><?php endif; ?>

    <form action="/solicitar-usuario" method="POST" autocomplete="on">
        <?= \csrfField() ?>
        <div class="grid">
            <div class="field"><label for="cedula">Cédula <span class="required">*</span></label><input id="cedula" name="cedula" value="<?= htmlspecialchars((string)($old['cedula'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" maxlength="20" required autocomplete="off"></div>
            <div class="field"><label for="correo">Correo electrónico <span class="required">*</span></label><input id="correo" type="email" name="correo" value="<?= htmlspecialchars((string)($old['correo'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" maxlength="150" required autocomplete="email"></div>
            <div class="field"><label for="nombre">Nombres <span class="required">*</span></label><input id="nombre" name="nombre" value="<?= htmlspecialchars((string)($old['nombre'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" maxlength="100" required autocomplete="given-name"></div>
            <div class="field"><label for="apellido">Apellidos <span class="required">*</span></label><input id="apellido" name="apellido" value="<?= htmlspecialchars((string)($old['apellido'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" maxlength="100" required autocomplete="family-name"></div>
            <div class="field"><label for="telefono">Teléfono</label><input id="telefono" name="telefono" value="<?= htmlspecialchars((string)($old['telefono'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" maxlength="30" autocomplete="tel"></div>
            <div class="field"><label for="pais">País <span class="required">*</span></label><input id="pais" name="pais" value="<?= htmlspecialchars((string)($old['pais'] ?? 'Venezuela'), ENT_QUOTES, 'UTF-8') ?>" maxlength="100" required></div>
            <div class="field"><label for="municipio">Municipio</label><input id="municipio" name="municipio" value="<?= htmlspecialchars((string)($old['municipio'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" maxlength="100"></div>
            <div class="field"><label for="id_estado">Estado de adscripción</label><select id="id_estado" name="id_estado"><option value="">No aplica / aún no asignado</option><?php foreach ($estados as $estado): ?><option value="<?= (int)$estado['id_estado'] ?>" <?= (string)($old['id_estado'] ?? '') === (string)$estado['id_estado'] ? 'selected' : '' ?>><?= htmlspecialchars($estado['nombre'] . ' — ' . $estado['region_nombre'], ENT_QUOTES, 'UTF-8') ?></option><?php endforeach; ?></select><p class="hint">Obligatorio para Coordinación Regional, Coordinación Estadal y Subcoordinación.</p></div>
            <div class="field full"><label for="id_rol_solicitado">Nivel de acceso solicitado <span class="required">*</span></label><select id="id_rol_solicitado" name="id_rol_solicitado" required><option value="">Selecciona el nivel</option><?php foreach ($roles as $rol): ?><option value="<?= (int)$rol['id_rol'] ?>" <?= (string)($old['id_rol_solicitado'] ?? '') === (string)$rol['id_rol'] ? 'selected' : '' ?>><?= htmlspecialchars($rol['nombre'], ENT_QUOTES, 'UTF-8') ?><?= !empty($rol['descripcion']) ? ' — ' . htmlspecialchars($rol['descripcion'], ENT_QUOTES, 'UTF-8') : '' ?></option><?php endforeach; ?></select><p class="hint">El rol solicitado será revisado. En este formulario no se puede solicitar el rol Administrador.</p></div>
            <div class="field"><label for="usuario_solicitado">Nombre de usuario deseado <span class="required">*</span></label><input id="usuario_solicitado" name="usuario_solicitado" value="<?= htmlspecialchars((string)($old['usuario_solicitado'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" minlength="3" maxlength="50" pattern="[A-Za-z0-9][A-Za-z0-9._-]{2,49}" required autocomplete="username"><p class="hint">Letras sin acentos, números, punto, guion y guion bajo.</p></div>
            <div class="field"><label for="password">Contraseña <span class="required">*</span></label><input id="password" type="password" name="password" minlength="10" required autocomplete="new-password"><p class="hint">Mínimo 10 caracteres.</p></div>
            <div class="field full"><label for="password_confirmacion">Confirmar contraseña <span class="required">*</span></label><input id="password_confirmacion" type="password" name="password_confirmacion" minlength="10" required autocomplete="new-password"></div>
            <div class="field full"><h2 class="security-title">Preguntas de seguridad para recuperar tu contraseña</h2><p class="hint">Elige dos preguntas distintas y respuestas que puedas recordar. Las respuestas se almacenan protegidas; no las compartas con nadie.</p></div>
            <div class="field"><label for="pregunta_1">Pregunta de seguridad 1 <span class="required">*</span></label><select id="pregunta_1" name="pregunta_1" required><option value="">Selecciona una pregunta</option><?php foreach (["¿Cómo se llamaba tu primera mascota?", "¿En qué ciudad naciste?", "¿Cuál era el apodo que tenías de niño/a?", "¿Cómo se llamaba tu primera escuela?", "¿Cuál fue tu primer empleo?", "¿Cuál es el nombre de una calle donde viviste durante tu infancia?", "¿Cuál es tu libro favorito?", "¿Cuál es el segundo nombre de una persona importante para ti?"] as $pregunta): ?><option value="<?= htmlspecialchars($pregunta, ENT_QUOTES, 'UTF-8') ?>" <?= (string)($old['pregunta_1'] ?? '') === $pregunta ? 'selected' : '' ?>><?= htmlspecialchars($pregunta, ENT_QUOTES, 'UTF-8') ?></option><?php endforeach; ?></select></div>
            <div class="field"><label for="respuesta_1">Respuesta de seguridad 1 <span class="required">*</span></label><input id="respuesta_1" name="respuesta_1" type="password" minlength="3" maxlength="255" required autocomplete="off"><p class="hint">Se comparará sin distinguir mayúsculas, minúsculas ni tildes.</p></div>
            <div class="field"><label for="pregunta_2">Pregunta de seguridad 2 <span class="required">*</span></label><select id="pregunta_2" name="pregunta_2" required><option value="">Selecciona otra pregunta</option><?php foreach (["¿Cómo se llamaba tu primera mascota?", "¿En qué ciudad naciste?", "¿Cuál era el apodo que tenías de niño/a?", "¿Cómo se llamaba tu primera escuela?", "¿Cuál fue tu primer empleo?", "¿Cuál es el nombre de una calle donde viviste durante tu infancia?", "¿Cuál es tu libro favorito?", "¿Cuál es el segundo nombre de una persona importante para ti?"] as $pregunta): ?><option value="<?= htmlspecialchars($pregunta, ENT_QUOTES, 'UTF-8') ?>" <?= (string)($old['pregunta_2'] ?? '') === $pregunta ? 'selected' : '' ?>><?= htmlspecialchars($pregunta, ENT_QUOTES, 'UTF-8') ?></option><?php endforeach; ?></select></div>
            <div class="field"><label for="respuesta_2">Respuesta de seguridad 2 <span class="required">*</span></label><input id="respuesta_2" name="respuesta_2" type="password" minlength="3" maxlength="255" required autocomplete="off"><p class="hint">No tiene que ser una respuesta pública o fácil de adivinar.</p></div>
        </div>
        <div class="actions"><a class="btn btn-secondary" href="/login">Volver al inicio de sesión</a><button class="btn btn-primary" type="submit">Enviar solicitud</button></div>
    </form>
</main>
<script>
(() => {
    const rol = document.getElementById('id_rol_solicitado');
    const estado = document.getElementById('id_estado');
    const pregunta1 = document.getElementById('pregunta_1');
    const pregunta2 = document.getElementById('pregunta_2');
    const actualizarEstado = () => {
        const requiereEstado = ['3', '4', '5'].includes(rol.value);
        estado.required = requiereEstado;
        estado.setCustomValidity(requiereEstado && !estado.value ? 'Selecciona el estado de adscripción para el nivel solicitado.' : '');
    };
    rol.addEventListener('change', actualizarEstado);
    estado.addEventListener('change', actualizarEstado);
    const validarPreguntas = () => {
        const iguales = pregunta1.value !== '' && pregunta1.value === pregunta2.value;
        pregunta2.setCustomValidity(iguales ? 'Selecciona dos preguntas de seguridad diferentes.' : '');
    };
    pregunta1.addEventListener('change', validarPreguntas);
    pregunta2.addEventListener('change', validarPreguntas);
    actualizarEstado();
    validarPreguntas();
})();
</script>
</body>
</html>
