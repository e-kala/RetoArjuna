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
$esPreview = ($_POST['preview'] ?? '') === '1';
$esAdmin = ($_SESSION['rol'] ?? '') === 'admin';
if ($esPreview && !$esAdmin) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'La vista previa es exclusiva para administradores.']);
    exit;
}

$stmt = $conn->prepare("SELECT id, ia_activa, pregunta_inicial_id FROM quiz_dinamico WHERE id = ? AND (estado = 'publicado' OR ?=1)");
$previewValor = $esPreview ? 1 : 0;
$stmt->bind_param('ii', $quizId, $previewValor);
$stmt->execute();
$wizard = $stmt->get_result()->fetch_assoc();
$stmt->close();
if (!$wizard) {
    echo json_encode(['success' => false, 'message' => 'Wizard no encontrado.']);
    exit;
}
if (empty($wizard['pregunta_inicial_id'])) {
    echo json_encode(['success' => false, 'message' => 'Agrega y guarda una pregunta inicial antes de probar el Wizard.']);
    exit;
}
$consentimientoIa = ($_POST['consentimiento_ia'] ?? '') === '1';
if ((int) $wizard['ia_activa'] === 1 && !$consentimientoIa) {
    echo json_encode(['success' => false, 'message' => 'Necesitamos tu autorización para procesar este ejercicio con IA.']);
    exit;
}

$sesionId = quiz_dinamico_iniciar_sesion($conn, $usuarioId, $quizId, $consentimientoIa, $esPreview);
echo json_encode(['success' => true, 'sesion_id' => $sesionId]);
