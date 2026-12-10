<?php
require_once __DIR__.'/../carrito/seguridad.php';

function filas_compra($sql,$tipos,...$args){
        $s=consulta($sql,$tipos,...$args);
        $r=$s->get_result()->fetch_all(MYSQLI_ASSOC);
        $s->close();return $r;
}

function items_compra($carrito,$bloquear=false){
    return filas_compra(
        'SELECT p.id_producto,p.nombre,p.precio,p.stock,p.actividad,m.id_minimarket,m.nombre 
        AS local_nombre,m.actividad 
        AS local_activo,m.delivery_disponible,m.costo_delivery,m.monto_minimo_delivery,m.radio_delivery,d.cantidad 
        FROM carrito_detalle d 
        JOIN productos p 
        ON p.id_producto=d.id_producto 
        JOIN minimarkets m 
        ON m.id_minimarket=p.id_minimarket 
        WHERE d.id_carrito=? 
        ORDER BY p.id_producto'.($bloquear?' FOR UPDATE':''),'i',$carrito);
}

function resumen_compra($items){
    $grupos=[];
    $total=0;

    foreach($items as $p){
        $q=(int)$p['cantidad'];
        $precio=(int)$p['precio'];
        if($q<1 || $precio<0 || $q>(int)$p['stock'] || !$p['actividad'] || !$p['local_activo'])
            throw new DomainException('Revisa la disponibilidad de '.$p['nombre'].'.');
        
        $id=(int)$p['id_minimarket'];
        $importe=$q*$precio;
        if(!isset($grupos[$id]))$grupos[$id]=['nombre'=>$p['local_nombre'],
            'subtotal'=>0,'items'=>[],'delivery'=>(int)$p['delivery_disponible'],
            'costo'=>(int)$p['costo_delivery'],'minimo'=>(int)$p['monto_minimo_delivery'],
            'radio'=>$p['radio_delivery']];if($importe>PHP_INT_MAX-$total)
                throw new DomainException('Total fuera de rango.');
                
        $total+=$importe;$grupos[$id]['subtotal']+=$importe;
        $grupos[$id]['items'][]=$p;}return [$grupos,$total];
}

function firma_compra($items){return hash('sha256',json_encode(array_map(function($p){return [(int)$p['id_producto'],(int)$p['cantidad'],(int)$p['precio'],(int)$p['id_minimarket'],(int)$p['delivery_disponible'],(int)$p['costo_delivery'],(int)$p['monto_minimo_delivery'],$p['radio_delivery']];},$items)));}
function dinero($n){return '$'.number_format($n,0,',','.');}
function cabecera_compra($titulo){?><!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title><?=e($titulo)?> | MiniAppKet</title><link rel="stylesheet" href="../css/compras.css"></head><body><main><nav><a href="../carrito/ver_carrito.php">Mi carrito</a> · <a href="mis_compras.php">Mis compras</a></nav><h1><?=e($titulo)?></h1><?php }
function pie_compra(){echo '</main></body></html>';}
