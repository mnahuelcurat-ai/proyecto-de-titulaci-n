<?php
require __DIR__.'/seguridad.php';
if($rol!=='trabajador'){http_response_code(403);exit;}
$id=filter_var($_POST['id']??$_GET['id']??0,FILTER_VALIDATE_INT);
if(!$id||$id<1){http_response_code(400);exit;}
if($_SERVER['REQUEST_METHOD']==='POST'){
 post_r();$dest=filter_var($_POST['responsable']??0,FILTER_VALIDATE_INT);
 try{$conexion->begin_transaction();
 $p=filas_r("SELECT p.estado,p.modalidad_entrega,c.estado_pago FROM pedidos p JOIN compras c ON c.id_compra=p.id_compra WHERE p.id_pedido=? AND p.id_minimarket=? FOR UPDATE",'ii',$id,$local)[0]??null;
 if(!$p||$p['estado']!=='listo'||$p['modalidad_entrega']!=='delivery'||$p['estado_pago']!=='aprobado')throw new DomainException('Pedido no disponible para asignar.');
 $r=filas_r("SELECT id_reparto FROM repartos WHERE id_pedido=? AND estado IN ('asignado','en_reparto') FOR UPDATE",'i',$id);
 if($r)throw new DomainException('Ya existe un reparto activo.');
 if(!$dest||!filas_r("SELECT id_usuario FROM usuarios WHERE id_usuario=? AND id_minimarket=? AND activo=1 AND rol IN ('trabajador','repartidor') FOR UPDATE",'ii',$dest,$local))throw new DomainException('Responsable inválido.');
 consulta_r('INSERT INTO repartos(id_pedido,id_repartidor,id_asignado_por) VALUES(?,?,?)','iii',$id,$dest,$uid)->close();$conexion->commit();$_SESSION['mensaje_reparto']='Reparto asignado correctamente.';
 }catch(Throwable $ex){$conexion->rollback();error_log($ex->getMessage());$_SESSION['mensaje_reparto']=$ex instanceof DomainException?$ex->getMessage():'No se pudo asignar el reparto.';}
 header('Location: asignar_reparto.php?id='.$id);exit;
}
$p=filas_r("SELECT p.*,c.estado_pago FROM pedidos p JOIN compras c ON c.id_compra=p.id_compra WHERE p.id_pedido=? AND p.id_minimarket=? AND p.modalidad_entrega='delivery'",'ii',$id,$local)[0]??null;
if(!$p){http_response_code(404);exit('Pedido no encontrado.');}
cab_r('Reparto del pedido #'.$id);
$r=filas_r("SELECT r.*,u.nombre FROM repartos r JOIN usuarios u ON u.id_usuario=r.id_repartidor WHERE r.id_pedido=? ORDER BY r.id_reparto DESC",'i',$id);
foreach($r as $a)echo '<article>'.e($a['nombre']).' — '.e($a['estado']).'</article>';
$activo=array_filter($r,fn($a)=>in_array($a['estado'],['asignado','en_reparto'],true));
if(!$activo&&$p['estado']==='listo'&&$p['estado_pago']==='aprobado'){
 echo '<form method="post" data-confirmar="Asignar reparto"><input type="hidden" name="id" value="'.$id.'">';token_r();echo '<label>Responsable <select name="responsable" required>';
 foreach(filas_r("SELECT id_usuario,nombre,rol FROM usuarios WHERE id_minimarket=? AND activo=1 AND rol IN ('trabajador','repartidor') ORDER BY nombre",'i',$local) as $a)echo '<option value="'.(int)$a['id_usuario'].'">'.e($a['nombre'].' — '.$a['rol'].($a['id_usuario']==$uid?' (yo)':'')).'</option>';
 echo '</select></label><button>Asignar reparto</button></form>';
} else echo '<p>No hay una nueva asignación disponible.</p>';
fin_r();
