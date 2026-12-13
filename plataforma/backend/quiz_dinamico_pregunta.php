<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/quiz_dinamico.php';
require_once __DIR__ . '/wizard_ia.php';
header('Content-Type: application/json');

if (!is_logged_in()) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Debes iniciar sesión.']);
    exit;
}

$sesionId = (int) ($_GET['sesion_id'] ?? 0);
$preguntaId = (int) ($_GET['pregunta_id'] ?? 0);
$usuarioId = (int) $_SESSION['usuario_perfil_id'];

$stmt = $conn->prepare("SELECT quiz_id,pregunta_actual_id,ia_paso_pendiente_json,proceso_id,pregunta_para_que_id,sesion_base_id FROM quiz_dinamico_sesiones WHERE id = ? AND usuario_id = ? AND estado='en_progreso'");
$stmt->bind_param('ii', $sesionId, $usuarioId);
$stmt->execute();
$sesion = $stmt->get_result()->fetch_assoc();
$stmt->close();
if (!$sesion) {
    echo json_encode(['success' => false, 'message' => 'Sesión no encontrada.']);
    exit;
}
if ((int)$sesion['pregunta_actual_id'] !== $preguntaId) {
    echo json_encode(['success' => false, 'message' => 'Esta ya no es la pregunta actual.']);
    exit;
}
$valorInicial = null;
if (!empty($sesion['proceso_id'])) {
    $cambio = quiz_dinamico_cambio_propio($conn, $usuarioId, (int) $sesion['proceso_id']);
    if (!$cambio || !quiz_dinamico_acceso_cambio($conn, (int) $sesion['quiz_id'], current_user())) {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'Este cambio o Wizard ya no está disponible.']);
        exit;
    }
    if ((int) $sesion['pregunta_para_que_id'] === $preguntaId) $valorInicial = (string) $cambio['motivacion'];
}
$confirmacion = json_decode((string)($sesion['ia_paso_pendiente_json'] ?? ''), true);
if ($confirmacion && (int)($confirmacion['pregunta_id'] ?? 0) === $preguntaId) {
    // Compatibilidad con sesiones que quedaron justo en el antiguo paso
    // "Entendí": se confirman en silencio y continúan sin mostrarlo.
    $resultado = wizard_ia_confirmar_paso($conn, $sesionId, $usuarioId, false);
    if (($resultado['success'] ?? false) && ($resultado['completado'] ?? false)) {
        $resultado['ia_estado'] = wizard_ia_procesar_sesion($conn, $sesionId, $usuarioId);
    }
    echo json_encode($resultado);
    exit;
}

$stmt = $conn->prepare('SELECT * FROM quiz_dinamico_preguntas WHERE id = ? AND quiz_id = ? AND (sesion_id IS NULL OR sesion_id = ?)');
$stmt->bind_param('iii', $preguntaId, $sesion['quiz_id'], $sesionId);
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

// «Editar mis respuestas»: precarga lo que contestó en la sesión base. El
// para qué de un cambio (valor_inicial de arriba) tiene prioridad.
$opcionesIniciales = [];
if (!empty($sesion['sesion_base_id'])) {
    $base = quiz_dinamico_respuesta_base($conn, (int) $sesion['sesion_base_id'], $pregunta, $opciones);
    if ($base) {
        if ($valorInicial === null && $base['texto'] !== null && !in_array($pregunta['tipo'], ['opcion_unica', 'opcion_multiple', 'lista'], true)) {
            $valorInicial = (string) $base['texto'];
        }
        $opcionesIniciales = $base['opciones'];
    }
}

$stmt = $conn->prepare('SELECT COUNT(*) FROM quiz_dinamico_respuestas WHERE sesion_id=?');
$stmt->bind_param('i', $sesionId);
$stmt->execute();
$puedeRegresar = (int)$stmt->get_result()->fetch_row()[0] > 0;
$stmt->close();

$stmt = $conn->prepare('SELECT COUNT(*) FROM quiz_dinamico_preguntas WHERE quiz_id = ? AND sesion_id IS NULL');
$stmt->bind_param('i', $sesion['quiz_id']);
$stmt->execute();
$totalBloques = (int)$stmt->get_result()->fetch_row()[0];
$stmt->close();

echo json_encode([
    'success' => true,
    'puede_regresar' => $puedeRegresar,
    'total_bloques' => $totalBloques,
    'bloque' => (int) $pregunta['orden'],
    'pregunta' => [
        'id' => (int) $pregunta['id'],
        'tipo' => $pregunta['tipo'],
        'enunciado' => $pregunta['enunciado'],
        'valor_inicial' => $valorInicial,
        'opciones_iniciales' => $opcionesIniciales,
        'editando' => !empty($sesion['sesion_base_id']),
        'ayuda' => $pregunta['ayuda'],
        'narrar' => (int) $pregunta['narrar_pregunta'] === 1,
        'orientacion' => (int) $pregunta['orientar_pregunta'] === 1 ? ($pregunta['orientacion_texto'] ?: null) : null,
        'opciones' => array_map(static fn ($o) => ['id' => (int) $o['id'], 'texto' => $o['texto']], $opciones),
    ],
]);
