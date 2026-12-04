<?php

use App\Controllers\LogoutController;

require_once __DIR__ . '/../app/bootstrap.php';
require_once __DIR__ . '/../auth/csrf.php';

$controller = new LogoutController();

$controller->cerrarSesion();