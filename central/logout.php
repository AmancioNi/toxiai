<?php
declare(strict_types=1);
require __DIR__ . '/../app/central.php';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verificar();
    Auth::sair();
}
redirecionar('central/login.php');
