<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/quiz_dinamico.php';
header('Content-Type: application/json');

if (!is_logged_in()) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Debes iniciar sesión.']);
    exit;
}

$sesionId = (int) ($_GET['sesion_id'] ?? 0);
$preguntaId = (int) ($_GET['pregunta_id'] ?? 0);
$usuarioId = (int) $_SESSION['usuario_perfil_id'];

$stmt = $conn->prepare('SELECT quiz_id FROM quiz_dinamico_sesiones WHERE id = ? AND usuario_id = ?');
$stmt->bind_param('ii', $sesionId, $usuarioId);
$stmt->execute();
$sesion = $stmt->get_result()->fetch_assoc();
$stmt->close();
if (!$sesion) {
    echo json_encode(['success' => false, 'message' => 'Sesión no encontrada.']);
    exit;
}

$stmt = $conn->prepare('SELECT * FROM quiz_dinamico_preguntas WHERE id = ? AND quiz_id = ?');
$stmt->bind_param('ii', $preguntaId, $sesion['quiz_id']);
$stmt->execute();
$pregunta = $stmt->get_result()->fetch_assoc();
$stmt->close();
if (!$pregunta) {
    echo json_encode(['success' => false, 'message' => 'Pregunta no encontrada.']);
    exit;
}

$stmt = $conn->prepare('SELECT id, texto FROM quiz_dinamico_opciones WHERE pregunta_id = ? ORDER BY orden, id');
$stmt->bind_param('i', $preguntaId);
$stmt->execute();
$opciones = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

echo json_encode([
    'success' => true,
    'pregunta' => [
        'id' => (int) $pregunta['id'],
        'tipo' => $pregunta['tipo'],
        'enunciado' => $pregunta['enunciado'],
        'ayuda' => $pregunta['ayuda'],
        'opciones' => array_map(static fn ($o) => ['id' => (int) $o['id'], 'texto' => $o['texto']], $opciones),
    ],
]);
