<?php
require_once __DIR__.'/notificaciones.php';
function mk_e($v): string { return htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function mk_post($key): string { return is_string($_POST[$key] ?? null) ? $_POST[$key] : ''; }
function mk_auth_start(): void {
    if (session_status() !== PHP_SESSION_ACTIVE) session_start();
    if (empty($_SESSION['mk_auth_csrf'])) $_SESSION['mk_auth_csrf'] = bin2hex(random_bytes(32));
}
function mk_auth_csrf(): bool { return hash_equals($_SESSION['mk_auth_csrf'], mk_post('csrf')); }
function mk_auth_header(string $title): void { ?>
<!DOCTYPE html><html lang="es"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title><?= mk_e($title) ?> | MiniAppKet</title>
<link rel="icon" href="assets/img/identidad/favicon.svg" type="image/svg+xml">
<?php foreach (['variables','global','componentes','notificaciones','auth'] as $css): ?><link rel="stylesheet" href="css/<?= $css ?>.css"><?php endforeach; ?>
<script defer src="js/notificaciones.js"></script><script defer src="js/auth.js"></script></head><body class="mk-ui mk-auth"><main class="mk-auth-layout"><aside class="mk-auth-brand"><img src="assets/img/identidad/logo_vertical_oscuro.svg" alt="MiniAppKet — Compra libre, seguro y desde casa"><div class="mk-auth-line"></div><h2>Tu comercio local, más cerca de ti.</h2><p>Encuentra tus minimarkets favoritos y compra desde donde estés.</p><p>Comercio local · Retiro o delivery</p></aside><section class="mk-auth-content"><div class="mk-auth-inner"><a class="mk-auth-back" href="index.php">← Volver al inicio</a><h1><?= mk_e($title) ?></h1><?php mostrarNotificaciones(); ?><noscript><p>Activa JavaScript para visualizar las notificaciones.</p></noscript>
<?php }
function mk_auth_field(string $name,string $label,string $type='text',string $value='',string $auto='',int $max=255): void { ?>
<div class="mk-field"><label for="<?= mk_e($name) ?>"><?= mk_e($label) ?></label><div class="mk-auth-input"><input required id="<?= mk_e($name) ?>" name="<?= mk_e($name) ?>" type="<?= mk_e($type) ?>" value="<?= mk_e($value) ?>" autocomplete="<?= mk_e($auto) ?>" maxlength="<?= $max ?>"><?php if($type==='password'): ?><button type="button" class="mk-auth-toggle" data-password="<?= mk_e($name) ?>" aria-pressed="false">Mostrar</button><?php endif; ?></div></div>
<?php }
function mk_auth_footer(): void { ?><footer>© <?= date('Y') ?> MiniAppKet</footer></div></section></main></body></html><?php }
