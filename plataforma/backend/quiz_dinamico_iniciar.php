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

$quizId = (int) ($_POST['quiz_id'] ?? 0);
$usuarioId = (int) $_SESSION['usuario_perfil_id'];

$stmt = $conn->prepare("SELECT id FROM quiz_dinamico WHERE id = ? AND estado = 'publicado'");
$stmt->bind_param('i', $quizId);
$stmt->execute();
$existe = (bool) $stmt->get_result()->fetch_row();
$stmt->close();
if (!$existe) {
    echo json_encode(['success' => false, 'message' => 'Quiz no encontrado.']);
    exit;
}

$sesionId = quiz_dinamico_iniciar_sesion($conn, $usuarioId, $quizId);
echo json_encode(['success' => true, 'sesion_id' => $sesionId]);
