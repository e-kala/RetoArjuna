<?php
require_once __DIR__ . '/auth.php';
header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false]);
    exit;
}
if (strcasecmp((string) ($_SERVER['HTTP_X_ARJUNA_APP'] ?? ''), 'android') !== 0) {
    http_response_code(403);
    echo json_encode(['success' => false]);
    exit;
}
$usuario = current_user();
if (!$usuario) {
    http_response_code(401);
    echo json_encode(['success' => false, 'login_required' => true]);
    exit;
}
$datos = json_decode((string) file_get_contents('php://input'), true) ?: [];
$ok = push_registrar_dispositivo(
    (int) $usuario['id'],
    trim((string) ($datos['token'] ?? '')),
    trim((string) ($datos['app_version'] ?? ''))
);
http_response_code($ok ? 200 : 422);
echo json_encode(['success' => $ok]);
