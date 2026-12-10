<?php
require_once __DIR__.'/seguridad.php';

$estado=estadoCarrito(); $grupos=[];

foreach($estado['items'] as $p) $grupos[$p['id_minimarket']][]=$p;

$mensaje=$_SESSION['mensaje_carrito']??null; 
unset($_SESSION['mensaje_carrito']);

function dinero($n){return '$'.number_format($n,0,',','.');}
?>

<!doctype html>
<html lang="es">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width,initial-scale=1">
        <title>Mi carrito | MiniAppKet</title>
        <link rel="icon" href="../assets/img/identidad/favicon.svg">
        <link rel="stylesheet" href="../css/variables.css">
        <link rel="stylesheet" href="../css/navbar.css">
        <link rel="stylesheet" href="../css/notificaciones.css">
        <link rel="stylesheet" href="../css/confirmaciones.css">
        <link rel="stylesheet" href="../css/carrito.css">
        <script defer src="../js/navbar.js"></script>
        <script defer src="../js/notificaciones.js"></script>
        <script defer src="../js/carrito.js"></script>
    </head>
    <body>
        <?php 
            require __DIR__.'/../includes/navbar.php';
         ?>

        <main class="carrito" data-csrf="<?=e($_SESSION['csrf_carrito'])?>">
            <a class="cart-back" href="../productos.php">
                Seguir comprando
            </a>
            
            <h1>Mi carrito</h1>
            
            <p class="cart-muted" id="cart-count" aria-live="polite"><?= $estado['unidades']?> 
                unidades · <?=count($estado['items'])?> 
                productos · <?=count($grupos)?> minimarkets
            </p>

            <?php 
                if($mensaje):
            ?>
            
            <p role="status" class="
                <?= $mensaje['ok']?'cart-success':'cart-error'?>"><?=e($mensaje['texto'])?>
            </p>
            
            <?php endif;?>

            <div id="cart-empty" class="cart-empty" 
                <?= $grupos?'hidden':''?>>
                
                <h2>Tu carrito está vacío</h2>
                
                <p>
                    Descubre los productos de nuestros minimarkets.
                </p>
                
                <a class="cart-primary" href="../productos.php">
                    Explorar productos
                </a>
            </div>
            <div class="cart-layout" id="cart-layout" 
                <?= !$grupos?'hidden':''?>>
                
                <div id="cart-groups">
                    <?php foreach($grupos as $id=>$items): $subtotal=0; ?>

                    <section class="cart-group" data-store="<?=$id?>">
                        <h2>
                            <a href="../productos.php?id=<?=$id?>">
                                ▣ <?=e($items[0]['local_nombre'])?>
                            </a>
                        </h2>
                        
                        <?php 
                            foreach($items as $p): 
                            $importe=(int)$p['precio']*(int)$p['cantidad'];
                            $subtotal+=$importe;$activo=$p['actividad']&&$p['local_activo'];
                            $valido=$activo&&$p['cantidad']<=$p['stock']; 
                        ?>

                        <article class="cart-item" data-product="<?=$p['id_producto']?>">
                            <div class="cart-photo">
                                <?php if($p['imagen']):?>
                                    
                                    <img src="../<?=e($p['imagen'])?>" alt="" loading="lazy">
                                        <?php else:?>MK<?php endif;?>
                            </div>
                            
                            <div class="cart-info">
                                <strong>
                                    <?=e($p['nombre'])?>
                                </strong>
                                
                                <p class="cart-muted" data-unit>
                                    <?=dinero($p['precio'])?> c/u · <?= (int)$p['stock']?> disponibles
                                </p>
                                
                                <p class="cart-error" data-warning <?= $valido?'hidden':''?>>
                                    Cantidad o producto no disponible. Ajusta o elimina este producto.
                                </p>
                            </div>

                            <form class="cart-quantity" method="post" action="actualizar_cantidad.php">
                                <input type="hidden" name="csrf" value="<?=e($_SESSION['csrf_carrito'])?>">
                                <input type="hidden" name="id_producto" value="<?=$p['id_producto']?>">
                                <button type="button" data-step="-1" aria-label="Disminuir cantidad" hidden>
                                    −
                                </button>
                                
                                <input aria-label="Cantidad de <?=e($p['nombre'])?>" 
                                    type="number" name="cantidad" min="1" max="<?=max(1,(int)$p['stock'])?>" 
                                    value="<?=$p['cantidad']?>" required <?= !$activo?'disabled':''?>>
                                    
                                <button type="button" data-step="1" aria-label="Aumentar cantidad" hidden>
                                    +
                                </button>
                                
                                <button class="cart-update" <?= !$activo?'disabled':''?>>
                                    Actualizar
                                </button>
                            </form>

                            <strong class="cart-amount" data-amount>
                                <?=dinero($importe)?>
                            </strong>

                            <form class="cart-remove" method="post" action="eliminar_producto.php">
                                <input type="hidden" name="csrf" value="<?=e($_SESSION['csrf_carrito'])?>">
                                <input type="hidden" name="id_producto" value="<?=$p['id_producto']?>">
                                <button aria-label="Eliminar <?=e($p['nombre'])?>" title="Eliminar producto">
                                    ✕
                                </button>
                            </form>

                        </article><?php endforeach;?>

                        <div class="cart-subtotal">
                            Subtotal comercio 
                            <strong data-subtotal>
                                <?=dinero($subtotal)?>
                            </strong>
                        </div>
                    </section>
                    
                    <?php endforeach;?>

                </div>
                
                <aside class="cart-summary">
                    <h2>Resumen de compra</h2>
                    <div class="cart-summary-line">
                        <span>Productos (
                            <span data-units>
                                <?=$estado['unidades']?>
                            </span>)
                        </span>
                        
                        <strong data-total>
                            <?=dinero($estado['importe'])?>
                        </strong>
                    </div>
                    
                    <div class="cart-total">
                        <span>Total productos</span>
                        <strong data-total>
                            <?=dinero($estado['importe'])?>
                        </strong>
                    </div>
                    
                    <p class="cart-muted cart-delivery">
                        Envío calculado al continuar.
                    </p>
                    
                    <p id="cart-invalid" class="cart-error" <?= $estado['valido']?'hidden':''?>>
                        Ajusta los productos no disponibles.
                    </p>
                    
                    <a id="cart-checkout" class="cart-primary" href="../compras/confirmar_compra.php" 
                        <?= !$estado['valido']?'hidden':''?>>Continuar compra
                    </a>
                </aside>
            </div>
        </main>
        
        <div 
            id="mk-notificaciones" class="cart-toast" aria-label="Notificaciones">
        </div>

        <dialog id="cart-confirm" class="mk-dialog cart-dialog">
            <form method="dialog">
                <h2>Eliminar producto</h2>
                <p>¿Deseas eliminar este producto de tu carrito?</p>
                
                <div>
                    <button value="cancelar" autofocus>Cancelar</button>
                    <button value="confirmar" class="cart-danger">Eliminar</button>
                </div>
            </form>
        </dialog>
</body>
</html>
