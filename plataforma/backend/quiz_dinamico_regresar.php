<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/quiz_dinamico.php';
header('Content-Type: application/json');
requerir_csrf_json();

if (!is_logged_in()) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Debes iniciar sesión.']);
    exit;
}

$sesionId = (int)($_POST['sesion_id'] ?? 0);
$usuarioId = (int)$_SESSION['usuario_perfil_id'];
try {
    $preguntaAnteriorId = quiz_dinamico_regresar_una_pregunta($conn, $sesionId, $usuarioId);
    echo json_encode(['success' => true, 'pregunta_id' => $preguntaAnteriorId]);
} catch (Throwable $e) {
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
