<?php
require_once __DIR__.'/includes/auth_ui.php'; 
mk_auth_start();

require_once __DIR__.'/conexion.php'; 
require_once __DIR__.'/includes/verificar_rut.php';

$nombre=$rutTexto=$email='';

if ($_SERVER['REQUEST_METHOD']==='POST') {
    $nombre=trim(mk_post('nombre-usuario')); 
    $rutTexto=trim(mk_post('rut-registro')); 
    $email=trim(mk_post('email-registro'));
    $password=mk_post('contrasena-usuario'); 
    $confirmar=mk_post('confirmar-contrasena-usuario'); 
    $rut=normalizarRutValido($rutTexto); 
    $error='';

    if (!mk_auth_csrf()) 
        $error='La sesión del formulario expiró. Intenta nuevamente.';

    elseif ($nombre==='' || strlen($nombre)>100) 
        $error='Ingresa un nombre válido de hasta 100 bytes.';

    elseif ($rut===false) $error='El RUT ingresado no es válido.';
    
    elseif (!filter_var($email,FILTER_VALIDATE_EMAIL) || strlen($email)>150) 
        $error='Ingresa un correo electrónico válido.';
    
    elseif ($password==='' || strlen($password)>72 || strpos($password,"\0")!==false) 
        $error='Ingresa una contraseña de hasta 72 bytes.';

    elseif ($password!==$confirmar) $error='Las contraseñas no coinciden.';
    else {
        try {
            $stmt=$conexion->prepare(
                'SELECT id_usuario 
                FROM usuarios 
                WHERE gmail = ? 
                OR rut = ?'); 
                
            $stmt->bind_param('ss',$email,$rut); 
            $stmt->execute(); 
            $existe=$stmt->get_result()->num_rows>0; 
            $stmt->close();

            if ($existe) 
                $error='El correo o RUT ya está registrado.';

            else {
                $hash=password_hash($password,PASSWORD_DEFAULT); $rol='cliente';
                $stmt=$conexion->prepare(
                    'INSERT INTO usuarios (nombre,rut,gmail,contrasena,rol) 
                    VALUES (?,?,?,?,?)'); 
                    
                $stmt->bind_param('sssss',$nombre,$rut,$email,$hash,$rol);

                if (!$stmt->execute()) 
                    throw new RuntimeException('No se pudo insertar usuario'); 
                
                $stmt->close();
                notificar('exito','Cuenta creada',
                    'Ya puedes iniciar sesión en MiniAppKet.'); 
                
                    header('Location: login.php'); 
                exit;
            }
        } catch (Throwable $e) { 
            error_log($e->getMessage()); 
            $error='No se pudo crear la cuenta. Revisa tus datos e intenta nuevamente.'; }
    }
    notificar('error','No se pudo registrar',$error);
}
mk_auth_header('Crea tu cuenta'); 
?>

<p class="mk-muted">
    Comienza a comprar en MiniAppKet.
</p>

<form method="post">
    <input type="hidden" name="csrf" value="<?= mk_e($_SESSION['mk_auth_csrf']) ?>">

    <?php 
        mk_auth_field('nombre-usuario','Nombre completo','text',$nombre,'name',100); 
        mk_auth_field('rut-registro','RUT','text',$rutTexto,'off',12); 
        mk_auth_field('email-registro','Correo electrónico','email',$email,'email',150); 
        mk_auth_field('contrasena-usuario','Contraseña','password','','new-password',72); 
        mk_auth_field('confirmar-contrasena-usuario','Confirmar contraseña','password','','new-password',72); 
    ?>

    <button class="mk-btn mk-auth-submit" type="submit">
        Crear cuenta
    </button>
</form>
<div class="mk-auth-switch">
    ¿Ya tienes una cuenta? 
<a href="login.php">
    Inicia sesión
</a>
</div>

<?php 
    mk_auth_footer(); 
?>
