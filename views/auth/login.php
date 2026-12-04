<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1.0"
    >

    <title>Iniciar sesión | Sistema de Informes</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link
        href="https://fonts.googleapis.com/css2?family=Outfit:wght@200;300;400;500;600&display=swap"
        rel="stylesheet"
    >

    <style>
        /* ==========================================================
           Sistema de Informes Ministeriales · Pantalla de acceso
           Estilo: Glassmorphism (cristal esmerilado sobre esferas)
           ========================================================== */

        :root {
            --fondo-1: #0d0a2b;
            --fondo-2: #2a1170;
            --fondo-3: #0b3a63;

            --cristal: rgba(255, 255, 255, .12);
            --cristal-campo: rgba(255, 255, 255, .10);
            --borde-cristal: rgba(255, 255, 255, .28);
            --texto: #ffffff;
            --texto-suave: rgba(255, 255, 255, .72);

            --fuente: "Outfit", system-ui, -apple-system, "Segoe UI", sans-serif;
        }

        *,
        *::before,
        *::after {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            min-height: 100vh;
            min-height: 100dvh;
            display: grid;
            place-items: center;
            padding: 1.5rem;
            overflow: hidden;
            position: relative;
            isolation: isolate;

            font-family: var(--fuente);
            font-weight: 300;
            color: var(--texto);

            background:
                radial-gradient(120% 90% at 0% 0%, var(--fondo-2) 0%, transparent 60%),
                radial-gradient(100% 80% at 100% 100%, var(--fondo-3) 0%, transparent 65%),
                var(--fondo-1);
        }

        /* ---------- Esferas de fondo ---------- */

        .esferas {
            position: fixed;
            inset: 0;
            z-index: -1;
            pointer-events: none;
        }

        .esferas span {
            position: absolute;
            border-radius: 50%;
            /* luz arriba a la izquierda para dar volumen de esfera */
            background:
                radial-gradient(circle at 30% 28%,
                    rgba(255, 255, 255, .85) 0%,
                    rgba(255, 255, 255, 0) 22%),
                radial-gradient(circle at 35% 30%,
                    var(--claro) 0%,
                    var(--medio) 52%,
                    var(--oscuro) 100%);
            box-shadow:
                inset -18px -24px 50px rgba(0, 0, 0, .35),
                0 30px 80px var(--halo);
            animation: flotar var(--tiempo) ease-in-out infinite alternate;
        }

        .esferas span:nth-child(1) {
            --claro: #ff9ad0;
            --medio: #d63aa6;
            --oscuro: #5b1fd1;
            --halo: rgba(214, 58, 166, .45);
            --tiempo: 14s;
            width: clamp(200px, 32vmax, 400px);
            aspect-ratio: 1;
            top: 6%;
            left: 8%;
            filter: blur(1.5px);
        }

        .esferas span:nth-child(2) {
            --claro: #8af4ff;
            --medio: #2a8bf2;
            --oscuro: #1b2a9c;
            --halo: rgba(42, 139, 242, .45);
            --tiempo: 18s;
            width: clamp(240px, 40vmax, 520px);
            aspect-ratio: 1;
            right: -4%;
            bottom: -8%;
            filter: blur(3px);
            animation-direction: alternate-reverse;
        }

        .esferas span:nth-child(3) {
            --claro: #ffd49a;
            --medio: #ff7a59;
            --oscuro: #c2307c;
            --halo: rgba(255, 122, 89, .4);
            --tiempo: 11s;
            width: clamp(90px, 14vmax, 180px);
            aspect-ratio: 1;
            top: 14%;
            right: 18%;
            filter: blur(5px);
        }

        @keyframes flotar {
            from { transform: translate3d(0, 0, 0); }
            to   { transform: translate3d(2.5vmin, -3.5vmin, 0); }
        }

        /* ---------- Tarjeta de cristal ---------- */

        .login {
            position: relative;
            width: min(100%, 420px);
            padding: clamp(2rem, 6vw, 3rem) clamp(1.5rem, 6vw, 2.75rem);

            background: var(--cristal);
            -webkit-backdrop-filter: blur(26px) saturate(160%);
            backdrop-filter: blur(26px) saturate(160%);
            border: 1px solid var(--borde-cristal);
            border-radius: 28px;
            box-shadow:
                0 24px 60px rgba(5, 3, 30, .45),
                inset 0 1px 0 rgba(255, 255, 255, .45),
                inset 0 -1px 0 rgba(255, 255, 255, .08);
        }

        /* destello suave en la esquina superior, como el reflejo del vidrio */
        .login::before {
            content: "";
            position: absolute;
            inset: 0;
            border-radius: inherit;
            background: linear-gradient(
                135deg,
                rgba(255, 255, 255, .22) 0%,
                rgba(255, 255, 255, 0) 38%
            );
            pointer-events: none;
        }

        /* Si el navegador no soporta desenfoque, se usa un fondo más sólido */
        @supports not ((backdrop-filter: blur(1px)) or (-webkit-backdrop-filter: blur(1px))) {
            .login {
                background: rgba(38, 24, 98, .92);
            }
        }

        /* ---------- Textos ---------- */

        .login h1 {
            margin: 0 0 .5rem;
            font-weight: 300;
            font-size: 1.05rem;
            line-height: 1.3;
            letter-spacing: .02em;
            color: var(--texto-suave);
            text-align: center;
        }

        .login h2 {
            margin: 0 0 2rem;
            font-weight: 200;
            font-size: clamp(2.1rem, 8vw, 2.7rem);
            line-height: 1.05;
            letter-spacing: -.01em;
            text-align: center;
        }

        /* ---------- Error ---------- */

        .error {
            margin: 0 0 1.5rem;
            padding: .8rem 1rem;
            font-size: .95rem;
            font-weight: 400;
            line-height: 1.4;
            color: #ffe1e6;
            background: rgba(255, 82, 110, .2);
            border: 1px solid rgba(255, 140, 160, .55);
            border-radius: 14px;
            -webkit-backdrop-filter: blur(8px);
            backdrop-filter: blur(8px);
        }

        /* ---------- Formulario ---------- */

        form {
            display: grid;
            gap: 1.25rem;
        }

        .campo label {
            display: block;
            margin: 0 0 .5rem .25rem;
            font-size: .92rem;
            font-weight: 400;
            color: var(--texto-suave);
        }

        .campo input {
            width: 100%;
            padding: .95rem 1.1rem;
            font: 300 1.05rem/1.2 var(--fuente);
            color: var(--texto);
            background: var(--cristal-campo);
            border: 1px solid rgba(255, 255, 255, .3);
            border-radius: 14px;
            box-shadow: inset 0 2px 8px rgba(5, 3, 30, .18);
            transition: border-color .2s ease, background-color .2s ease, box-shadow .2s ease;
        }

        .campo input:hover {
            border-color: rgba(255, 255, 255, .5);
        }

        .campo input:focus {
            outline: none;
            background: rgba(255, 255, 255, .17);
            border-color: rgba(255, 255, 255, .85);
            box-shadow:
                inset 0 2px 8px rgba(5, 3, 30, .12),
                0 0 0 4px rgba(255, 255, 255, .18);
        }

        /* el autocompletado del navegador no debe romper el cristal */
        .campo input:-webkit-autofill,
        .campo input:-webkit-autofill:focus {
            -webkit-text-fill-color: var(--texto);
            caret-color: var(--texto);
            transition: background-color 9999s ease-in-out 0s;
            box-shadow: inset 0 0 0 1000px rgba(60, 40, 140, .55);
        }

        /* ---------- Botón ---------- */

        button {
            position: relative;
            overflow: hidden;
            width: 100%;
            margin-top: .75rem;
            padding: 1rem 1.25rem;
            font: 500 1.08rem/1 var(--fuente);
            letter-spacing: .03em;
            color: #2a1570;
            background: linear-gradient(135deg, #ffffff 0%, #e4dcff 100%);
            border: 0;
            border-radius: 14px;
            box-shadow:
                0 10px 28px rgba(8, 4, 40, .35),
                inset 0 1px 0 #fff;
            cursor: pointer;
            transition: transform .2s ease, box-shadow .2s ease;
        }

        /* brillo que cruza el botón al pasar el cursor */
        button::after {
            content: "";
            position: absolute;
            top: 0;
            left: -60%;
            width: 40%;
            height: 100%;
            background: linear-gradient(
                100deg,
                transparent,
                rgba(255, 255, 255, .85),
                transparent
            );
            transform: skewX(-20deg);
            transition: left .6s ease;
        }

        button:hover {
            transform: translateY(-2px);
            box-shadow:
                0 16px 36px rgba(8, 4, 40, .45),
                0 0 0 1px rgba(255, 255, 255, .6),
                inset 0 1px 0 #fff;
        }

        button:hover::after {
            left: 120%;
        }

        button:active {
            transform: translateY(1px);
            box-shadow: 0 4px 14px rgba(8, 4, 40, .4), inset 0 1px 0 #fff;
        }

        button:focus-visible {
            outline: 2px solid #fff;
            outline-offset: 4px;
        }

        /* ---------- Solicitud de acceso ---------- */

        .success {
            margin: 0 0 1.5rem;
            padding: .8rem 1rem;
            font-size: .95rem;
            font-weight: 400;
            line-height: 1.4;
            color: #e0fff2;
            background: rgba(56, 210, 155, .16);
            border: 1px solid rgba(97, 237, 184, .55);
            border-radius: 14px;
        }

        .solicitud-acceso {
            margin-top: 1.35rem;
            padding-top: 1.25rem;
            border-top: 1px solid rgba(255, 255, 255, .2);
            text-align: center;
            color: var(--texto-suave);
            font-size: .95rem;
            line-height: 1.5;
        }

        .solicitud-acceso a {
            display: inline-block;
            margin-top: .35rem;
            color: #fff;
            font-weight: 600;
            text-decoration: underline;
            text-decoration-color: rgba(255, 255, 255, .6);
            text-underline-offset: 4px;
        }

        .solicitud-acceso a:hover {
            text-decoration-color: #fff;
        }

        /* ---------- Pantallas pequeñas ---------- */

        @media (max-width: 480px) {
            body {
                padding: 1rem;
            }

            .login {
                border-radius: 24px;
            }
        }

        /* ---------- Accesibilidad ---------- */

        @media (prefers-reduced-motion: reduce) {
            *,
            *::before,
            *::after {
                animation: none !important;
                transition: none !important;
            }
        }
    </style>
</head>

<body>

    <div class="esferas" aria-hidden="true">
        <span></span>
        <span></span>
        <span></span>
    </div>

    <main class="login">

        <h1>Sistema de Informes Ministeriales</h1>

        <h2>Iniciar sesión</h2>

        <?php if ($error): ?>
            <p class="error" role="alert">
                <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?>
            </p>
        <?php endif; ?>

        <?php if (!empty($success)): ?>
            <p class="success" role="status">
                <?= htmlspecialchars((string) $success, ENT_QUOTES, 'UTF-8') ?>
            </p>
        <?php endif; ?>

        <form action="/login" method="POST">

            <?= \csrfField() ?>

            <div class="campo">
                <label for="usuario_login">Usuario</label>

                <input
                    type="text"
                    id="usuario_login"
                    name="usuario_login"
                    required
                    autocomplete="username"
                >
            </div>

            <div class="campo">
                <label for="password">Contraseña</label>

                <input
                    type="password"
                    id="password"
                    name="password"
                    required
                    autocomplete="current-password"
                >
            </div>

            <button type="submit">
                Iniciar sesión
            </button>

        </form>

        <div class="solicitud-acceso">
            <a href="/recuperar-contrasena">¿Olvidaste tu contraseña?</a><br>
            ¿Todavía no tienes usuario?<br>
            <a href="/solicitar-usuario">Solicitar nuevo usuario</a>
        </div>

    </main>

</body>

</html>