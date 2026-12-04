<?php

require_once __DIR__ . '/../auth/auth.php';
require_once __DIR__ . '/../auth/csrf.php';

$error = $_SESSION['error'] ?? null;
unset($_SESSION['error']);

if (isset($_SESSION['id_usuario'])) {
    header('Location: dashboard.php');
    exit;
}
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Iniciar sesión | Sistema de Informes</title>
</head>
<body>

    <h1>Sistema de Informes Ministeriales</h1>

    <h2>Iniciar sesión</h2>

    <?php if ($error): ?>
        <p style="color: red;">
            <?= htmlspecialchars($error) ?>
        </p>
    <?php endif; ?>

    <form action="verificar_login.php" method="POST">
        <?= csrfField() ?>
        <div>
            <label for="usuario_login">Usuario</label>
            <input
                type="text"
                id="usuario_login"
                name="usuario_login"
                required
                autocomplete="username"
            >
        </div>

        <br>

        <div>
            <label for="password">Contraseña</label>
            <input
                type="password"
                id="password"
                name="password"
                required
                autocomplete="current-password"
            >
        </div>

        <br>

        <button type="submit">
            Iniciar sesión
        </button>

    </form>

</body>
</html>