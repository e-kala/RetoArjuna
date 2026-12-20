<?php
// Marca o desmarca un colapsable con check («Ya lo revisé») de una lección.
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/leccion_checks.php';

header('Content-Type: application/json; charset=utf-8');
requerir_csrf_json();

if (!is_logged_in()) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Debes iniciar sesión.']);
    exit;
}

$usuario = current_user();
$usuarioId = (int) $usuario['id'];
$leccionId = (int) ($_POST['leccion_id'] ?? 0);
$checkId = (string) ($_POST['check_id'] ?? '');
$marcado = ($_POST['marcado'] ?? '') === '1';

if (!leccion_check_id_valido($checkId)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Recurso no válido.']);
    exit;
}

$stmt = $conn->prepare('SELECT curso_id, evento_id, vista_previa, estado_publicacion, contenido_texto FROM lecciones WHERE id = ? LIMIT 1');
$stmt->bind_param('i', $leccionId);
$stmt->execute();
$leccion = $stmt->get_result()->fetch_assoc();
$stmt->close();

// El check debe existir en el contenido de la lección (evita guardar basura).
if (!$leccion || strpos((string) $leccion['contenido_texto'], 'data-pf-check="' . $checkId . '"') === false) {
    http_response_code(404);
    echo json_encode(['success' => false, 'message' => 'Recurso no encontrado.']);
    exit;
}

$esAdmin = ($usuario['rol'] ?? '') === 'admin';
$tieneAcceso = $esAdmin || ($leccion['estado_publicacion'] === 'publicado' && ((int) $leccion['vista_previa'] === 1
    || ($leccion['curso_id'] !== null
        ? usuario_tiene_acceso_curso($usuarioId, (int) $leccion['curso_id'])
        : usuario_esta_inscrito_evento($usuarioId, (int) $leccion['evento_id']))));
if (!$tieneAcceso) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'No tienes acceso a esta lección.']);
    exit;
}

leccion_check_guardar($conn, $usuarioId, $leccionId, $checkId, $marcado);
echo json_encode(['success' => true, 'marcado' => $marcado]);
