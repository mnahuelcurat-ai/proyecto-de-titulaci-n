<?php
require_once __DIR__.'/../inventario/seguridad.php';
if (empty($_SESSION['csrf_delivery'])) $_SESSION['csrf_delivery'] = bin2hex(random_bytes(32));
function mensaje_delivery($tipo, $texto) {
    $_SESSION['mensaje_delivery'] = ['tipo'=>$tipo,'texto'=>$texto];
    header('Location: configuracion.php', true, 303); exit;
}
