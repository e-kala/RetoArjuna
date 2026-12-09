<?php
// Aviso de la última acción de un panel de rol (roles_accion_usuario en panel/dashboard.php).
$rolesFlash = $_SESSION['roles_flash'] ?? '';
$rolesFlashError = (bool) ($_SESSION['roles_flash_error'] ?? false);
unset($_SESSION['roles_flash'], $_SESSION['roles_flash_error']);
if ($rolesFlash): ?><div class="alert <?= $rolesFlashError ? 'alert-danger' : 'alert-success' ?>"><?= htmlspecialchars($rolesFlash) ?></div><?php endif;
