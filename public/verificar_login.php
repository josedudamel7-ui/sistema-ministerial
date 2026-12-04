<?php

use App\Controllers\AuthController;

require_once __DIR__ . '/../app/bootstrap.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../auth/csrf.php';
require_once __DIR__ . '/../auth/rate_limit.php';

$controller = new AuthController($conexion);

$controller->procesarLogin();