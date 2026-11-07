<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/app_handoff.php';

$usuarioId = app_handoff_consumir(trim((string) ($_GET['token'] ?? '')));
if (!$usuarioId) {
    header('Location: ' . BASE_URL . '/index.php?action=ingreso&app_error=sesion_expirada');
    exit;
}
login_user($usuarioId);
header('Location: ' . redirect_post_login());
exit;
