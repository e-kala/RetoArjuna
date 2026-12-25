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
$usuarioId = (int) $_SESSION['usuario_perfil_id'];
$sesionId = (int) ($_POST['sesion_id'] ?? 0);
$accion = (string) ($_POST['accion'] ?? '');
$modo = (string) ($_POST['modo'] ?? '');
if (!in_array($accion, ['marcar', 'decidir'], true)) {
    echo json_encode(['success' => false, 'message' => 'Acción no válida.']);
    exit;
}
$valor = $accion === 'marcar' ? 1 : 0;
$stmt = $conn->prepare("UPDATE quiz_dinamico_sesiones SET retoma_pendiente=? WHERE id=? AND usuario_id=? AND estado='en_progreso'");
$stmt->bind_param('iii', $valor, $sesionId, $usuarioId);
$stmt->execute();
$ok = $stmt->affected_rows >= 0 && $stmt->errno === 0;
$stmt->close();
if ($accion === 'decidir' && !in_array($modo, ['retomar', 'actualizar', 'cambiar'], true)) $modo = 'retomar';
echo json_encode(['success' => $ok, 'modo' => $modo]);
