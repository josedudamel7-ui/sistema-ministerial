<?php

use App\Controllers\DashboardController;

require_once __DIR__ . '/../app/bootstrap.php';

$controller = new DashboardController();

$controller->index();