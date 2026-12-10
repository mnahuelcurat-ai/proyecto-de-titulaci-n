<?php
require __DIR__.'/seguridad.php';cab_r('Mis repartos');
$r=filas_r("SELECT r.*,p.estado AS estado_pedido FROM repartos r JOIN pedidos p ON p.id_pedido=r.id_pedido WHERE r.id_repartidor=? AND p.id_minimarket=? ORDER BY r.id_reparto DESC",'ii',$uid,$local);
if(!$r)echo '<p>No tienes repartos asignados.</p>';
foreach($r as $a)echo '<article><h2>Pedido #'.(int)$a['id_pedido'].'</h2><p>'.e($a['estado']).'</p><a href="detalle_reparto.php?id='.(int)$a['id_reparto'].'">Ver detalle</a></article>';
fin_r();
