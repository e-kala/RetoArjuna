<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/app_handoff.php';
header('Content-Type: application/json; charset=utf-8');
requerir_csrf_json();

$usuario = current_user();
if (!$usuario) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'La sesión de Google no quedó activa.']);
    exit;
}
$token = app_handoff_crear((int) $usuario['id']);
echo json_encode([
    'success' => true,
    'redirect' => 'academiaarjuna://auth?token=' . rawurlencode($token),
]);
