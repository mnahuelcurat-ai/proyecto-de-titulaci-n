<?php
require __DIR__.'/seguridad.php';post_r();$id=filter_input(INPUT_POST,'id',FILTER_VALIDATE_INT);$actual=$_POST['actual']??'';
if(!$id||!in_array($actual,['asignado','en_reparto'],true)){http_response_code(400);exit;}
try{$conexion->begin_transaction();
 $ref=filas_r('SELECT id_pedido FROM repartos WHERE id_reparto=? AND id_repartidor=?','ii',$id,$uid)[0]??null;
 if(!$ref)throw new DomainException('Reparto no disponible.');
 $p=filas_r("SELECT p.estado,p.modalidad_entrega,c.estado_pago FROM pedidos p JOIN compras c ON c.id_compra=p.id_compra WHERE p.id_pedido=? AND p.id_minimarket=? FOR UPDATE",'ii',$ref['id_pedido'],$local)[0]??null;
 $r=filas_r('SELECT estado FROM repartos WHERE id_reparto=? AND id_repartidor=? FOR UPDATE','ii',$id,$uid)[0]??null;
 $esperado=$actual==='asignado'?'listo':'en_reparto';$nuevo=$actual==='asignado'?'en_reparto':'entregado';
 if(!$p||!$r||$r['estado']!==$actual||$p['estado']!==$esperado||$p['modalidad_entrega']!=='delivery'||$p['estado_pago']!=='aprobado')throw new DomainException('El estado del reparto cambió o no está disponible.');
 $fecha=$actual==='asignado'?'fecha_inicio':'fecha_entrega';
 consulta_r("UPDATE repartos SET estado=?, $fecha=NOW() WHERE id_reparto=?",'si',$nuevo,$id)->close();
 consulta_r('UPDATE pedidos SET estado=? WHERE id_pedido=?','si',$nuevo,$ref['id_pedido'])->close();$conexion->commit();$_SESSION['mensaje_reparto']='Estado actualizado.';
}catch(Throwable $ex){$conexion->rollback();error_log($ex->getMessage());$_SESSION['mensaje_reparto']=$ex instanceof DomainException?$ex->getMessage():'No se pudo actualizar.';}
header('Location: detalle_reparto.php?id='.$id);exit;
