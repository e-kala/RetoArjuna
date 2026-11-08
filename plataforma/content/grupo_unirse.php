<?php
require_once __DIR__ . '/../backend/grupos.php';

$token = trim((string) ($_GET['token'] ?? ''));
$grupo = $token !== '' ? grupo_obtener_por_token($conn, $token) : null;

if (!$grupo) {
    echo '<div class="container text-center" style="margin-top:143px;margin-bottom:80px;"><h1 class="h4">Invitación no válida</h1><p class="text-muted">Este enlace de invitación ya no existe o fue desactivado.</p></div>';
    return;
}

$u = current_user();

if (!$u) {
    $volver = urlencode($_SERVER['REQUEST_URI']);
    echo '<div class="container text-center" style="margin-top:143px;margin-bottom:80px;">'
        . '<h1 class="h4">Te invitaron al grupo "' . htmlspecialchars($grupo['nombre']) . '"</h1>'
        . '<p class="text-muted">Crea tu cuenta o inicia sesión para unirte.</p>'
        . '<a class="btn btn-lg" style="background:#F6C500;color:#171717;" href="?action=registro&volver=' . $volver . '">Crear cuenta</a> '
        . '<a class="btn btn-outline-secondary" href="?action=ingreso&volver=' . $volver . '">Ya tengo cuenta</a>'
        . '</div>';
    return;
}

$yaEraMiembro = usuario_pertenece_grupo($conn, (int) $grupo['id'], (int) $u['id']);
if (!$yaEraMiembro) {
    grupo_agregar_miembro($conn, (int) $grupo['id'], (int) $u['id']);
}
?>
<div class="container text-center" style="margin-top:143px;margin-bottom:80px;">
  <h1 class="h4">¡Listo!</h1>
  <p class="text-muted"><?= $yaEraMiembro ? 'Ya eras parte del grupo' : 'Te uniste al grupo' ?> "<?= htmlspecialchars($grupo['nombre']) ?>".</p>
  <a class="btn" style="background:#F6C500;color:#171717;" href="panel/dashboard.php">Ir a mi panel</a>
</div>
