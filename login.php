<?php
require_once __DIR__.'/includes/auth_ui.php';
mk_auth_start();
require_once __DIR__.'/conexion.php';

$email = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim(mk_post('email-login'));
    $password = mk_post('contrasena-login');
    $error = 'Correo o contraseña incorrectos.';

    if (!mk_auth_csrf()) $error = 'La sesión del formulario expiró. Intenta nuevamente.';
    elseif (!filter_var($email,FILTER_VALIDATE_EMAIL) || 
    $password === '') $error = 'Ingresa un correo y una contraseña válidos.';
    else {
        try {
            $stmt = $conexion->prepare(
                'SELECT * 
                FROM usuarios 
                WHERE gmail = ?');

            $stmt->bind_param('s',$email); 
            $stmt->execute(); 
            $result = $stmt->get_result();
            $usuario = $result->num_rows === 1 ? $result->fetch_assoc() : null; 
            $stmt->close();

            if ($usuario && password_verify($password,$usuario['contrasena'])) {
                if ((int)$usuario['activo'] !== 1) $error = 
                    'Esta cuenta no está habilitada. Contacta al administrador.';
                else {
                    session_regenerate_id(true);
                    unset($_SESSION['id_minimarket'],$_SESSION['mk_auth_csrf']);

                    foreach (['id_usuario','nombre','rol'] as $key) $_SESSION[$key] = $usuario[$key];
                    $destino = 'index.php';

                    if ($usuario['rol']==='admin') $destino='admin/admin.php';
                    elseif ($usuario['rol']==='dueno') {
                        $_SESSION['id_minimarket']=$usuario['id_minimarket'];
                        $destino='panel_dueno.php';
                    }
                    elseif (in_array($usuario['rol'],['trabajador','repartidor'],true)) {
                        $_SESSION['id_minimarket']=$usuario['id_minimarket'];
                        $destino=$usuario['rol']==='repartidor'?'panel_repartidor.php':'panel_trabajador.php';
                    }
                    
                    header('Location: '.$destino); exit;
                
                }
            }
        } catch (Throwable $e) { 
            error_log($e->getMessage()); $error='No se pudo iniciar sesión. Intenta nuevamente.';
        }
    }
    notificar('error','No se pudo iniciar sesión',$error);
}

mk_auth_header('¡Bienvenido!'); 
?>

<p class="mk-muted">
    Ingresa tus datos para continuar.
</p>

<form method="post">
    <input type="hidden" name="csrf" value="<?= mk_e($_SESSION['mk_auth_csrf']) ?>">
        <?php mk_auth_field(
            'email-login','Correo electrónico',
            'email',$email,'username',150); 
            
            mk_auth_field('contrasena-login','Contraseña','password','','current-password'); 
        ?>
    <button class="mk-btn mk-auth-submit" type="submit">
        Iniciar sesión
    </button>
</form>
<div class="mk-auth-switch">
    ¿No tienes una cuenta? 
    <a href="registro.php">
        Regístrate
    </a>
</div>
    
<?php 
    mk_auth_footer(); 
?>
