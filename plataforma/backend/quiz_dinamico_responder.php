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

$sesionId = (int) ($_POST['sesion_id'] ?? 0);
$preguntaId = (int) ($_POST['pregunta_id'] ?? 0);
$opcionId = isset($_POST['opcion_id']) && $_POST['opcion_id'] !== '' ? (int) $_POST['opcion_id'] : null;
$texto = isset($_POST['texto_respuesta']) ? trim((string) $_POST['texto_respuesta']) : null;
$usuarioId = (int) $_SESSION['usuario_perfil_id'];

$stmt = $conn->prepare("SELECT id, pregunta_actual_id FROM quiz_dinamico_sesiones WHERE id = ? AND usuario_id = ? AND estado = 'en_progreso'");
$stmt->bind_param('ii', $sesionId, $usuarioId);
$stmt->execute();
$sesion = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$sesion || (int) $sesion['pregunta_actual_id'] !== $preguntaId) {
    echo json_encode(['success' => false, 'message' => 'Esta sesión ya no coincide con la pregunta actual.']);
    exit;
}

$siguienteId = quiz_dinamico_responder($conn, $sesionId, $preguntaId, $opcionId, $texto !== '' ? $texto : null);
echo json_encode(['success' => true, 'siguiente_pregunta_id' => $siguienteId, 'completado' => $siguienteId === null]);
