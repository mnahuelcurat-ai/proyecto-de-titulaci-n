<?php
require __DIR__.'/seguridad.php';$id=(int)($_GET['id']??0);
$a=filas_r("SELECT r.*,p.estado AS estado_pedido,c.direccion_entrega,u.nombre AS cliente FROM repartos r JOIN pedidos p ON p.id_pedido=r.id_pedido JOIN compras c ON c.id_compra=p.id_compra JOIN usuarios u ON u.id_usuario=c.id_usuario WHERE r.id_reparto=? AND r.id_repartidor=? AND p.id_minimarket=?",'iii',$id,$uid,$local)[0]??null;
if(!$a){http_response_code(404);exit('Reparto no encontrado.');}cab_r('Pedido #'.$a['id_pedido']);
echo '<p>Estado: '.e($a['estado']).'</p><p>Cliente: '.e($a['cliente']).'</p><p>Dirección: '.e($a['direccion_entrega']).'</p>';
foreach(filas_r('SELECT nombre_producto,cantidad FROM pedido_detalle WHERE id_pedido=?','i',$a['id_pedido']) as $d)echo '<p>'.e($d['nombre_producto']).' × '.(int)$d['cantidad'].'</p>';
if(in_array($a['estado'],['asignado','en_reparto'],true)){echo '<form method="post" action="actualizar_estado.php" data-confirmar="Confirmar cambio de estado">';token_r();echo '<input type="hidden" name="id" value="'.$id.'"><input type="hidden" name="actual" value="'.e($a['estado']).'"><button>'.($a['estado']==='asignado'?'Iniciar reparto':'Confirmar entrega').'</button></form>';}fin_r();
