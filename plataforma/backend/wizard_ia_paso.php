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
$accion = (string) ($_POST['accion'] ?? '');
$usuarioId = (int) $_SESSION['usuario_perfil_id'];

if ($accion === 'corregir') {
    $aclaracion = trim((string) ($_POST['aclaracion'] ?? ''));
    if ($aclaracion === '') {
        echo json_encode(['success' => false, 'message' => 'Escribe una aclaración breve.']);
        exit;
    }
    $stmt = $conn->prepare("SELECT pregunta_actual_id,ia_paso_pendiente_json FROM quiz_dinamico_sesiones WHERE id=? AND usuario_id=? AND estado='en_progreso'");
    $stmt->bind_param('ii', $sesionId, $usuarioId); $stmt->execute();
    $sesion = $stmt->get_result()->fetch_assoc(); $stmt->close();
    $pendiente = $sesion ? json_decode((string)$sesion['ia_paso_pendiente_json'], true) : null;
    if (!$pendiente || (int)$pendiente['pregunta_id'] !== (int)($sesion['pregunta_actual_id'] ?? 0)) {
        echo json_encode(['success' => false, 'message' => 'La interpretación pendiente ya no está disponible.']);
        exit;
    }
    $resultado = wizard_ia_preparar_paso(
        $conn, $sesionId, $usuarioId, (int)$pendiente['pregunta_id'],
        isset($pendiente['opcion_id']) ? (int)$pendiente['opcion_id'] : null,
        isset($pendiente['texto_respuesta']) ? (string)$pendiente['texto_respuesta'] : null,
        $aclaracion,
        isset($pendiente['opcion_ids']) && is_array($pendiente['opcion_ids']) ? $pendiente['opcion_ids'] : []
    );
    if (($resultado['estado'] ?? '') !== 'pendiente') {
        echo json_encode(['success' => false, 'message' => 'No fue posible reinterpretar la respuesta.']);
        exit;
    }
    $confirmacion=$resultado['confirmacion'];
    echo json_encode(['success' => true, 'requiere_confirmacion' => true, 'confirmacion' => [
        'interpretacion'=>$confirmacion['interpretacion'],
        'accion'=>$confirmacion['accion'],
        'pregunta'=>$confirmacion['pregunta'],
    ]]);
    exit;
}

if (!in_array($accion, ['confirmar','respaldo'], true)) {
    echo json_encode(['success' => false, 'message' => 'Acción no válida.']);
    exit;
}
$resultado = wizard_ia_confirmar_paso($conn, $sesionId, $usuarioId, $accion === 'respaldo');
if (($resultado['success'] ?? false) && ($resultado['completado'] ?? false)) {
    $resultado['ia_estado'] = wizard_ia_procesar_sesion($conn, $sesionId, $usuarioId);
}
echo json_encode($resultado);
