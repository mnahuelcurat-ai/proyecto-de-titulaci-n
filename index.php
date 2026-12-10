<?php
session_start();

require __DIR__.'/conexion.php';

function homeEsc($v) { 
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); 
}

$buscar = trim(is_string($_GET['buscar'] ?? null) ? $_GET['buscar'] : '');
$tiendas = []; $error = false;
try {
    $sql = 
        'SELECT m.id_minimarket,m.nombre,
        m.imagen,m.direccion,
        m.delivery_disponible,m.costo_delivery,
        z.nombre 
        AS zona 
        FROM minimarkets m 
        LEFT JOIN zona z 
        ON z.id=m.id_zona 
        WHERE m.actividad=1';

    if ($buscar !== '') {
        $sql .= ' AND (m.nombre LIKE ? OR z.nombre LIKE ?)';
        $stmt = $conexion->prepare($sql.' ORDER BY m.id_minimarket DESC');
        $patron = '%'.$buscar.'%'; $stmt->bind_param('ss',$patron,$patron);

    } else { 
        $stmt = $conexion->prepare($sql.' ORDER BY m.id_minimarket DESC LIMIT 4'); 
    }

    $stmt->execute(); $res=$stmt->get_result();
    while ($fila=$res->fetch_assoc()) $tiendas[]=$fila;
    $stmt->close();
} catch (Throwable $e) { 
    error_log('Inicio: '.$e->getMessage()); 
    $error=true; 
}
?>

<!doctype html>
<html lang="es">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width,initial-scale=1">
        <title>MiniAppKet | Inicio</title>
        <link rel="icon" href="assets/img/identidad/favicon.svg">
        <link rel="stylesheet" href="css/variables.css">
        <link rel="stylesheet" href="css/navbar.css">
        <link rel="stylesheet" href="css/index.css">
        <script src="js/navbar.js" defer></script>
    </head>
    
    <body>

        <?php 
            require __DIR__.'/includes/navbar.php'; 
        ?>

        <main class="mk-home">
            <section class="home-hero">
                <div class="home-wrap hero-grid">
                    <div>
                        <p class="home-kicker">
                            TU COMERCIO LOCAL, MÁS CERCA
                        </p>
                        
                        <h1>Todo lo que necesitas,<br> 
                                a unos clics de distancia.
                        </h1>
                        
                        <p>
                            Descubre los minimarkets de tu zona y compra desde donde estés.
                        </p>
                        
                        <a class="home-btn" href="minimarkets.php">
                            Explorar minimarkets
                        </a>
                    </div>
                    
                    <div class="hero-brand">
                        <img src="assets/img/identidad/logo_vertical_oscuro.svg" alt="MiniAppKet">
                        <svg viewBox="0 0 320 90" aria-hidden="true">
                        
                                <?php 
                                    for($i=0;$i<40;$i++): $h=12+abs(sin($i*.43)*cos($i*.19))*70; 
                                ?>

                                <rect x="<?= $i*8 ?>" y="<?= 45-$h/2 ?>" width="3" height="
                                
                                <?= $h ?>" 
                                    fill="#EA580C" opacity=".65"/>
                                <?php endfor; ?>

                        </svg>
                    </div>
                </div>
            </section>

            <section class="home-wrap home-section" id="comercios">
                <div class="home-heading">
                    <div>
                        <h2>
                            <?= 
                                $buscar!==''?'Resultados de búsqueda':'Descubre minimarkets'
                            ?>
                        </h2>
                        
                        <p>
                            Encuentra comercios disponibles en la plataforma.
                        </p>
                    </div>
                    
                    <a class="home-link" href="minimarkets.php">
                        Ver todos
                    </a>
                </div>

                <form class="home-search" action="index.php#comercios" method="get">
                    <label for="home-search">
                        Buscar por nombre o zona
                    </label>
                    
                    <div>
                        <input id="home-search" type="search" name="buscar" value="
                            
                            <?= 
                                homeEsc($buscar) 
                            ?>" 
                            
                        placeholder="Ej. Traiguén" maxlength="150">    
                        
                        <button class="home-btn" type="submit">
                            Buscar
                        </button>
                    </div>
                    
                    <?php 
                        if($buscar!==''): 
                    ?>
                    
                    <a class="home-link" href="index.php#comercios">
                        Limpiar búsqueda
                    </a>
                    
                    <?php 
                        endif; 
                    ?>
                </form>

                <?php 
                    if($error): 
                ?>
                
                <p role="alert" class="home-empty">
                    No pudimos cargar los comercios. Intenta nuevamente.
                </p>
                
                <?php 
                    elseif(!$tiendas): 
                ?>
                
                <p class="home-empty">
                    No encontramos minimarkets disponibles.
                </p>
                
                <?php 
                    else: 
                ?>
                
                <div class="home-cards">
                    <?php 
                        foreach($tiendas as $t): 
                    ?>
                    
                    <article class="home-card">
                        <div class="home-photo">
                            <?php 
                                if(!empty($t['imagen'])): 
                            ?>
                            
                            <img loading="lazy" src="<?= homeEsc($t['imagen']) ?>" 
                            alt="<?= homeEsc($t['nombre']) ?>">
                            <?php 
                                else: 
                            ?>
                            
                            <span aria-hidden="true">MK</span>
                            
                            <?php 
                                endif; 
                            ?>
                        </div>
                        
                        <div class="home-card-body">
                            <h3>
                                <?= homeEsc($t['nombre']) ?>
                            </h3>
                            
                            <p>
                                <?= homeEsc($t['zona'] ?? '') ?> · <?= homeEsc($t['direccion']) ?>
                            </p>
                            
                            <p class="home-delivery">
                                <?= $t['delivery_disponible']?'Retiro y delivery · 
                                $'.number_format((int)$t['costo_delivery'],0,',','.').' despacho':'Retiro en tienda' ?>
                            </p>
                            
                            <a class="home-btn home-dark" href="productos.php?id=<?= (int)$t['id_minimarket'] ?>">
                                Ver productos
                            </a>
                        </div>
                    </article>
                    
                    <?php 
                        endforeach; 
                    ?>
                    
                </div>
                
                <?php 
                    endif; 
                ?>
                
            </section>
            
            <section class="home-wrap home-section home-join">
                <div>
                    <h2>
                        ¿Tienes un minimarket?
                    </h2>
                    
                    <p>
                        Forma parte de MiniAppKet y acerca tus productos a más clientes.
                    </p>
                </div>
                
                <a class="home-btn" href="solicitar_minimarket.php">
                    Solicitar registro
                </a>
            </section>
        </main>
        
        <footer class="home-footer">
            <div class="home-wrap">
                <strong>MiniApp
                    <span>Ket</span>
                </strong>
                
                <p>
                    Compra libre, seguro y desde casa.
                </p>
                
                <small>
                    © <?= date('Y') ?> MiniAppKet
                </small>
            </div>
        </footer>
    </body>
</html>
