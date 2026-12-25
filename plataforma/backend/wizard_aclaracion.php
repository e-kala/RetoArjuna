<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/wizard_ia.php';
header('Content-Type: application/json');
requerir_csrf_json();
if (!is_logged_in()) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Debes iniciar sesión.']);
    exit;
}
try {
    $respuesta = wizard_duda_responder($conn, (int) ($_POST['sesion_id'] ?? 0), (int) $_SESSION['usuario_perfil_id'], (string) ($_POST['duda'] ?? ''));
    echo json_encode(['success' => true, 'respuesta' => $respuesta]);
} catch (DomainException $e) {
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
} catch (Throwable $e) {
    error_log('wizard_aclaracion: ' . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'No pude aclararlo ahora. Puedes responder la pregunta.']);
}
