<?php
// Estado de una sesión del Wizard, para que la pantalla se recupere sola:
// - «¡Terminaste!» lo consulta mientras Arjuna prepara el resumen;
// - si la última respuesta tarda o se corta la conexión, la pantalla pregunta
//   aquí si ya quedó guardada en vez de quedarse en «Guardando tu respuesta…».
require_once __DIR__ . '/auth.php';
header('Content-Type: application/json');
header('Cache-Control: no-store');
if (!is_logged_in()) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Debes iniciar sesión.']);
    exit;
}
$sesionId = (int) ($_GET['sesion_id'] ?? 0);
$usuarioId = (int) $_SESSION['usuario_perfil_id'];
session_write_close();
$stmt = $conn->prepare('SELECT estado, pregunta_actual_id, ia_estado FROM quiz_dinamico_sesiones WHERE id = ? AND usuario_id = ?');
$stmt->bind_param('ii', $sesionId, $usuarioId);
$stmt->execute();
$sesion = $stmt->get_result()->fetch_assoc();
$stmt->close();
if (!$sesion) {
    echo json_encode(['success' => false, 'message' => 'Sesión no encontrada.']);
    exit;
}
echo json_encode([
    'success' => true,
    'estado' => $sesion['estado'],
    'pregunta_actual_id' => $sesion['pregunta_actual_id'] !== null ? (int) $sesion['pregunta_actual_id'] : null,
    'ia_estado' => $sesion['ia_estado'],
]);
