<?php
session_start();
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
require_once __DIR__.'/../conexion.php';
function e($v){return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');}
function consulta_r($sql,$tipos,...$args){global $conexion;$s=$conexion->prepare($sql);$s->bind_param($tipos,...$args);$s->execute();return $s;}
function filas_r($sql,$tipos,...$args){$s=consulta_r($sql,$tipos,...$args);$r=$s->get_result()->fetch_all(MYSQLI_ASSOC);$s->close();return $r;}
$uid=(int)($_SESSION['id_usuario']??0);
$u=filas_r("SELECT u.rol,u.id_minimarket FROM usuarios u JOIN minimarkets m ON m.id_minimarket=u.id_minimarket WHERE u.id_usuario=? AND u.activo=1 AND u.rol IN ('trabajador','repartidor') AND m.actividad=1",'i',$uid)[0]??null;
if(!$u||$u['rol']!==($_SESSION['rol']??'')){http_response_code(403);exit('Acceso no autorizado.');}
$local=(int)$u['id_minimarket'];$rol=$u['rol'];
if(empty($_SESSION['csrf_repartos']))$_SESSION['csrf_repartos']=bin2hex(random_bytes(32));
function post_r(){if($_SERVER['REQUEST_METHOD']!=='POST'||!is_string($_POST['csrf']??null)||!hash_equals($_SESSION['csrf_repartos'],$_POST['csrf'])){http_response_code(403);exit('Solicitud inválida.');}}
function cab_r($titulo){global $rol;echo '<!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><link rel="stylesheet" href="../css/pedidos.css"><script defer src="../js/repartos.js"></script><title>'.e($titulo).'</title></head><body><main><nav><a href="../'.($rol==='trabajador'?'panel_trabajador.php':'panel_repartidor.php').'">Panel</a> · <a href="mis_repartos.php">Mis repartos</a></nav><h1>'.e($titulo).'</h1>';if(isset($_SESSION['mensaje_reparto'])){echo '<p role="status">'.e($_SESSION['mensaje_reparto']).'</p>';unset($_SESSION['mensaje_reparto']);}}
function fin_r(){echo '</main></body></html>';}
function token_r(){echo '<input type="hidden" name="csrf" value="'.e($_SESSION['csrf_repartos']).'">';}
