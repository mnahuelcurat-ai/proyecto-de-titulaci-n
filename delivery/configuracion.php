<?php
require_once __DIR__.'/seguridad.php';
$stmt=$conexion->prepare('SELECT nombre, actividad, delivery_disponible, costo_delivery, radio_delivery, monto_minimo_delivery, tiempo_preparacion FROM minimarkets WHERE id_minimarket=?');
$stmt->bind_param('i',$id_minimarket); $stmt->execute(); $m=$stmt->get_result()->fetch_assoc(); $stmt->close();
if (!$m || (int)$m['actividad']!==1) { http_response_code(403); exit('Minimarket no disponible.'); }
$mensaje=$_SESSION['mensaje_delivery']??null; unset($_SESSION['mensaje_delivery']);
?>
<!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Configuración de delivery</title><link rel="stylesheet" href="../css/delivery.css"><script defer src="../js/delivery.js"></script></head><body><main>
<a href="../panel_trabajador.php">Volver al panel</a><h1>Configuración de delivery</h1><p><?=e($m['nombre'])?></p>
<?php if ($mensaje): ?><p class="mensaje <?=e($mensaje['tipo'])?>" role="status"><?=e($mensaje['texto'])?></p><?php endif; ?>
<form method="post" action="guardar_configuracion.php" id="delivery-form">
<input type="hidden" name="csrf" value="<?=e($_SESSION['csrf_delivery'])?>">
<label class="interruptor"><input type="checkbox" name="delivery_disponible" id="disponible" value="1" <?= $m['delivery_disponible'] ? 'checked' : '' ?>> Habilitar reparto a domicilio</label>
<label>Costo de envío ($)<input type="number" name="costo_delivery" id="costo" min="0" max="2147483647" step="1" required value="<?=e($m['costo_delivery'])?>"></label>
<label>Monto mínimo ($)<input type="number" name="monto_minimo_delivery" id="minimo" min="0" max="2147483647" step="1" required value="<?=e($m['monto_minimo_delivery']??0)?>"></label>
<label>Radio de cobertura (km)<input type="number" name="radio_delivery" id="radio" min="0" max="999.99" step="0.01" required value="<?=e($m['radio_delivery']??0)?>"></label>
<label>Tiempo de preparación (minutos)<input type="number" name="tiempo_preparacion" id="tiempo" min="1" max="2147483647" step="1" required value="<?=e($m['tiempo_preparacion']??30)?>"></label>
<p class="nota">El radio es informativo. Desactivar el delivery no elimina tus condiciones de reparto.</p>
<section class="vista" aria-live="polite"><h2>Vista previa</h2><p id="vista-delivery"></p></section>
<button type="submit">Guardar configuración</button></form></main></body></html>
