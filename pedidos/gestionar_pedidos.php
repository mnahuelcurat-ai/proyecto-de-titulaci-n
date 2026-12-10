<?php
require_once __DIR__.'/seguridad.php';
$pedidos=filas_pedido('SELECT p.*,c.estado_pago,c.direccion_entrega,u.nombre AS cliente FROM pedidos p JOIN compras c ON c.id_compra=p.id_compra JOIN usuarios u ON u.id_usuario=c.id_usuario WHERE p.id_minimarket=? ORDER BY p.id_pedido DESC','i',$id_minimarket);
$local=filas_pedido('SELECT nombre FROM minimarkets WHERE id_minimarket=?','i',$id_minimarket);
encabezado_pedido('Gestionar pedidos');
?>
<p><?=e($local[0]['nombre']??'Mi minimarket')?></p>
<div class="resumen"><?php foreach(['Pendientes'=>['pendiente'],'En proceso'=>['aceptado','en_preparacion','listo','en_reparto'],'Entregados'=>['entregado']] as $titulo=>$grupo): ?><section><strong><?=count(array_filter($pedidos,fn($p)=>in_array($p['estado'],$grupo,true)))?></strong><p><?=e($titulo)?></p></section><?php endforeach;?></div>
<label for="filtro">Filtrar por estado</label><select id="filtro"><option value="todos">Todos</option><?php foreach($estados as $k=>$v):?><option value="<?=e($k)?>"><?=e($v)?></option><?php endforeach;?></select>
<p id="sin-pedidos" <?=count($pedidos)?'hidden':''?>>No hay pedidos en este estado.</p>
<?php foreach($pedidos as $p):?><article data-estado="<?=e($p['estado'])?>"><h2>Pedido #<?=(int)$p['id_pedido']?></h2><p><?=e($estados[$p['estado']])?> · <?=e($p['fecha_creacion'])?></p><p>Cliente: <?=e($p['cliente'])?></p><p>Modalidad: <?=e($p['modalidad_entrega']??'No registrada')?></p><p>Pago: <?=e($p['estado_pago'])?> · <strong><?=monto_pedido($p['subtotal']+$p['costo_delivery'])?></strong></p><a href="detalle_pedido.php?id=<?=(int)$p['id_pedido']?>">Ver detalle</a><?php accion_pedido($p);?></article><?php endforeach;?></main></body></html>
