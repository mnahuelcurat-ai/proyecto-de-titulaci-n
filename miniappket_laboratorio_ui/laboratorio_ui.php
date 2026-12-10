<?php
session_start();
require_once __DIR__ . '/../includes/notificaciones.php';
$_SESSION['mk_demo_csrf'] ??= bin2hex(random_bytes(32));
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!is_string($_POST['csrf'] ?? null) || !hash_equals($_SESSION['mk_demo_csrf'], $_POST['csrf'])) {
        http_response_code(403); exit('Solicitud inválida');
    }
    $tipo = $_POST['tipo'] ?? '';
    $titulos = ['exito'=>'Operación exitosa','error'=>'Error de prueba','aviso'=>'Advertencia de prueba','info'=>'Información de prueba'];
    if (is_string($tipo) && isset($titulos[$tipo])) {
        notificar($tipo, $titulos[$tipo], 'Mensaje de sesión PHP. No se modificaron datos reales.');
    }
    header('Location: laboratorio_ui.php', true, 303); exit;
}
?>
<!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>MiniAppKet | Laboratorio UI</title>
<?php foreach(['variables','global','componentes','notificaciones','confirmaciones'] as $css): ?><link rel="stylesheet" href="css/<?= $css ?>.css"><?php endforeach; ?>
</head><body class="mk-ui"><header class="mk-header"><div class="mk-brand">MiniApp<span>Ket</span></div>Compra libre, seguro y desde casa.</header><main class="mk-shell"><h1>Laboratorio UI</h1><p class="mk-muted">Entorno de pruebas visuales. No modifica datos reales.</p><div class="mk-grid"><section class="mk-card"><h2>Botones</h2><div class="mk-actions"><button class="mk-btn">Principal</button><button class="mk-btn mk-btn--dark">Secundario</button><button class="mk-btn mk-btn--outline">Cancelar</button><button class="mk-btn" disabled>Deshabilitado</button></div></section><section class="mk-card"><h2>Formulario</h2><form id="demo-form" novalidate><label class="mk-field">Correo<input type="email" required id="correo" aria-describedby="correo-error"><span class="mk-error" id="correo-error"></span></label><button class="mk-btn">Validar</button></form></section><section class="mk-card"><h2>Notificaciones</h2><div class="mk-actions" id="demo-notices"><button class="mk-btn" data-type="exito">Éxito</button><button class="mk-btn mk-btn--danger" data-type="error">Error</button><button class="mk-btn mk-btn--outline" data-type="aviso">Aviso</button><button class="mk-btn mk-btn--dark" data-type="info">Información</button></div><h3>Prueba real PHP y redirección</h3><form method="post" class="mk-actions"><input type="hidden" name="csrf" value="<?= htmlspecialchars($_SESSION['mk_demo_csrf'], ENT_QUOTES, 'UTF-8') ?>"><?php foreach (['exito'=>'Éxito PHP','error'=>'Error PHP','aviso'=>'Aviso PHP','info'=>'Info PHP'] as $tipo=>$texto): ?><button class="mk-btn" name="tipo" value="<?= $tipo ?>"><?= $texto ?></button><?php endforeach; ?></form><?php mostrarNotificaciones(); ?></section><section class="mk-card"><h2>Confirmación</h2><button id="demo-confirm" class="mk-btn mk-btn--danger">Eliminar producto ficticio</button></section><section class="mk-card"><h2>Tabla y estados</h2><div class="mk-table-wrap"><table class="mk-table"><thead><tr><th>Pedido</th><th>Estado</th></tr></thead><tbody><tr><td>#001</td><td><span class="mk-status">Pendiente</span></td></tr><tr><td>#002</td><td><span class="mk-status mk-status--success">Entregado</span></td></tr></tbody></table></div></section></div></main><dialog id="mk-confirmacion" class="mk-dialog" aria-labelledby="mk-dialog-title"><h2 id="mk-dialog-title"></h2><p></p><form method="dialog" class="mk-actions"><button class="mk-btn mk-btn--outline" value="cancelar" autofocus>Cancelar</button><button class="mk-btn mk-btn--danger" value="confirmar">Confirmar</button></form></dialog><script src="js/notificaciones.js"></script><script src="js/confirmaciones.js"></script><script src="js/laboratorio_ui.js"></script></body></html>
