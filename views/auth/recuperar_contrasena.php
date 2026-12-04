<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Recuperar contraseña | Sistema de Informes</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root{--f1:#0d0a2b;--f2:#2a1170;--f3:#0b3a63;--glass:rgba(255,255,255,.12);--border:rgba(255,255,255,.28);--text:#fff;--muted:rgba(255,255,255,.76);--font:"Outfit",system-ui,sans-serif}
        *{box-sizing:border-box}body{margin:0;min-height:100vh;padding:28px 16px;display:grid;place-items:center;font-family:var(--font);color:var(--text);background:radial-gradient(120% 90% at 0 0,var(--f2),transparent 60%),radial-gradient(100% 80% at 100% 100%,var(--f3),transparent 65%),var(--f1)}
        .shell{width:min(100%,650px);padding:clamp(22px,4vw,40px);background:var(--glass);border:1px solid var(--border);border-radius:26px;box-shadow:0 24px 60px rgba(5,3,30,.45);backdrop-filter:blur(24px)}
        header{text-align:center;margin-bottom:24px}header p{color:var(--muted);line-height:1.6;margin:8px 0 0}h1{font-size:clamp(1.7rem,4vw,2.4rem);font-weight:500;margin:0}h2{font-size:1.1rem;margin:20px 0 12px}.notice{padding:13px 15px;border-radius:13px;margin:0 0 18px;line-height:1.5}.error{background:rgba(255,82,110,.18);border:1px solid rgba(255,140,160,.6);color:#ffe5e9}.grid{display:grid;grid-template-columns:1fr 1fr;gap:16px}.field{min-width:0}.field.full{grid-column:1/-1}.field label{display:block;margin:0 0 7px 3px;color:var(--muted);font-size:.94rem}.field input{width:100%;min-height:48px;border-radius:12px;padding:12px 14px;border:1px solid rgba(255,255,255,.3);background:rgba(18,14,62,.42);color:#fff;font:400 1rem var(--font);outline:none}.field input:focus{border-color:#fff;box-shadow:0 0 0 3px rgba(255,255,255,.15)}.hint{font-size:.84rem;line-height:1.45;color:var(--muted);margin:7px 3px 0}.actions{display:flex;justify-content:space-between;gap:12px;flex-wrap:wrap;margin-top:24px}.btn{display:inline-flex;align-items:center;justify-content:center;text-align:center;text-decoration:none;min-height:48px;border-radius:13px;padding:12px 18px;font:600 1rem var(--font);cursor:pointer}.primary{border:0;color:#29136f;background:linear-gradient(135deg,#fff,#e4dcff)}.secondary{border:1px solid rgba(255,255,255,.32);color:#fff;background:rgba(255,255,255,.08)}a{color:#fff}@media(max-width:560px){.grid{grid-template-columns:1fr}.field.full{grid-column:auto}.actions>*{width:100%}}
    </style>
</head>
<body>
<main class="shell">
    <header>
        <h1>Recuperar contraseña</h1>
        <p>Verifica tu identidad con los datos registrados y tus dos preguntas de seguridad. Por seguridad, el proceso vence a los 15 minutos.</p>
    </header>

    <?php if (!empty($error)): ?><div class="notice error" role="alert"><?= htmlspecialchars((string) $error, ENT_QUOTES, 'UTF-8') ?></div><?php endif; ?>

    <?php if (empty($preguntas)): ?>
        <form action="/recuperar-contrasena/validar" method="POST" autocomplete="on">
            <?= \csrfField() ?>
            <div class="grid">
                <div class="field full"><label for="usuario_login">Nombre de usuario</label><input id="usuario_login" name="usuario_login" maxlength="50" required autocomplete="username"></div>
                <div class="field full"><label for="correo">Correo electrónico registrado</label><input id="correo" name="correo" type="email" maxlength="150" required autocomplete="email"></div>
            </div>
            <p class="hint">Para mostrar tus preguntas deben coincidir el usuario y el correo registrados. Las cuentas antiguas que todavía no tienen preguntas configuradas deberán solicitar apoyo al administrador.</p>
            <div class="actions"><a class="btn secondary" href="/login">Volver al inicio de sesión</a><button class="btn primary" type="submit">Continuar</button></div>
        </form>
    <?php else: ?>
        <p class="hint">Cuenta: <strong><?= htmlspecialchars($usuarioBuscado, ENT_QUOTES, 'UTF-8') ?></strong></p>
        <form action="/recuperar-contrasena/restablecer" method="POST" autocomplete="off">
            <?= \csrfField() ?>
            <div class="grid">
                <div class="field full"><label for="respuesta_1"><?= htmlspecialchars((string) $preguntas['pregunta_1'], ENT_QUOTES, 'UTF-8') ?></label><input id="respuesta_1" name="respuesta_1" type="password" minlength="3" maxlength="255" required autocomplete="off"></div>
                <div class="field full"><label for="respuesta_2"><?= htmlspecialchars((string) $preguntas['pregunta_2'], ENT_QUOTES, 'UTF-8') ?></label><input id="respuesta_2" name="respuesta_2" type="password" minlength="3" maxlength="255" required autocomplete="off"></div>
                <div class="field"><label for="password">Nueva contraseña</label><input id="password" name="password" type="password" minlength="10" maxlength="128" required autocomplete="new-password"></div>
                <div class="field"><label for="password_confirmacion">Confirmar nueva contraseña</label><input id="password_confirmacion" name="password_confirmacion" type="password" minlength="10" maxlength="128" required autocomplete="new-password"></div>
            </div>
            <p class="hint">La nueva contraseña debe tener al menos 10 caracteres. Las respuestas se validan sin distinguir mayúsculas, minúsculas ni tildes.</p>
            <div class="actions"><a class="btn secondary" href="/recuperar-contrasena">Empezar de nuevo</a><button class="btn primary" type="submit">Restablecer contraseña</button></div>
        </form>
    <?php endif; ?>
</main>
</body>
</html>
