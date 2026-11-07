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
$sesionId = (int) ($_POST['sesion_id'] ?? 0);
$usuarioId = (int) $_SESSION['usuario_perfil_id'];
$estado = wizard_ia_procesar_sesion($conn, $sesionId, $usuarioId);
echo json_encode([
    'success' => in_array($estado, ['completada', 'no_aplica'], true),
    'estado' => $estado,
    'message' => $estado === 'no_configurada' ? 'La IA todavía no está configurada.' : ($estado === 'error' ? 'No se pudo generar el resumen. Intenta de nuevo más tarde.' : ''),
]);
