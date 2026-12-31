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

quiz_dinamico_asegurar_esquema($conn);
wizard_ensayo_permitir($esPreview); // W08: cambios/acciones agregados al probar
require_once __DIR__ . '/wizard_cadenas.php';
wizard_cadenas_asegurar_esquema($conn);
$stmt = $conn->prepare("SELECT id, ia_activa, pregunta_inicial_id,pregunta_para_que_id,menu_cambio,menu_acciones,menu_area FROM quiz_dinamico WHERE id = ? AND (estado = 'publicado' OR ?=1)");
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
// Un Wizard sustituido ya no abre recorridos nuevos; quien lo tenía en curso
// puede terminarlo (backend/wizard_ubicaciones.php).
require_once __DIR__ . '/wizard_ubicaciones.php';
if (!$esPreview && (int) ($_POST['base_sesion_id'] ?? 0) === 0 && wizard_solo_sustituido($conn, $quizId)) {
    $stmt = $conn->prepare("SELECT 1 FROM quiz_dinamico_sesiones WHERE quiz_id=? AND usuario_id=? AND es_preview=0 AND estado='en_progreso' LIMIT 1");
    $stmt->bind_param('ii', $quizId, $usuarioId);
    $stmt->execute();
    $tieneEnCurso = (bool) $stmt->get_result()->fetch_row();
    $stmt->close();
    if (!$tieneEnCurso) {
        echo json_encode(['success' => false, 'message' => 'Este Wizard fue sustituido por uno nuevo. Ábrelo desde su lección o sesión.']);
        exit;
    }
}
$consentimientoIa = ($_POST['consentimiento_ia'] ?? '') === '1';
// «Editar mis respuestas»: parte de una sesión terminada; si ya se había
// autorizado la IA en ella, no se vuelve a pedir.
$sesionBase = null;
$baseId = (int) ($_POST['base_sesion_id'] ?? 0);
if ($baseId > 0) {
    $sesionBase = quiz_dinamico_sesion_base_valida($conn, $baseId, $usuarioId, $quizId, $esPreview);
    if (!$sesionBase) {
        echo json_encode(['success' => false, 'message' => 'No encontramos esas respuestas para editarlas.']);
        exit;
    }
    if (!empty($sesionBase['consentimiento_ia_at'])) $consentimientoIa = true;
}
if ((int) $wizard['ia_activa'] === 1 && !$consentimientoIa) {
    echo json_encode(['success' => false, 'message' => 'Necesitamos tu autorización para procesar este ejercicio con IA.']);
    exit;
}

$procesoId = null;
$activa = null;
$usaSelector = wizard_usa_selector_cambio($wizard);
if ($usaSelector) {
    // La vista previa (solo admins) también elige cambio, sin exigir acceso a la lección.
    if (!$esPreview && !quiz_dinamico_acceso_cambio($conn, $quizId, current_user())) {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'Necesitas acceso a la lección o sesión de este Wizard.']);
        exit;
    }
    $procesoId = filter_input(INPUT_POST, 'cambio_id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if (!$procesoId || !quiz_dinamico_cambio_propio($conn, $usuarioId, $procesoId)) {
        http_response_code(422);
        echo json_encode(['success' => false, 'message' => 'Selecciona un cambio de tu Mi proceso antes de empezar.']);
        exit;
    }
    $activa = quiz_dinamico_sesion_activa($conn, $quizId, $usuarioId, $esPreview, $procesoId);
} elseif (!$esPreview) {
    // Sin selector: el cambio llega como contexto desde una cadena (no escribe en Mi proceso).
    $contexto = filter_input(INPUT_POST, 'cambio_id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($contexto && quiz_dinamico_cambio_propio($conn, $usuarioId, $contexto)) {
        $procesoId = $contexto;
        $activa = quiz_dinamico_sesion_activa($conn, $quizId, $usuarioId, false, $procesoId);
    }
}
// Menú de acciones del cambio (opcional) y área elegida al inicio.
$accionId = null;
if ($procesoId && ($wizard['menu_acciones'] ?? 'ninguno') !== 'ninguno') {
    $accionPost = (int) ($_POST['accion_id'] ?? 0);
    if ($accionPost > 0 && wizard_ensayo_es_id($accionPost)) {
        $accionEnsayo = wizard_ensayo_accion($accionPost);
        $accionId = $accionEnsayo && (int) $accionEnsayo['proceso_id'] === (int) $procesoId ? $accionPost : null;
    } elseif ($accionPost > 0) {
        $stmt = $conn->prepare("SELECT id FROM usuario_wizard_acciones WHERE id=? AND proceso_id=? AND estado<>'descartada'");
        $stmt->bind_param('ii', $accionPost, $procesoId);
        $stmt->execute();
        $accionId = $stmt->get_result()->fetch_row() ? $accionPost : null;
        $stmt->close();
    }
}
$areaElegida = ($wizard['menu_area'] ?? 'ninguno') === 'inicio' ? mb_substr(trim((string) ($_POST['area'] ?? '')), 0, 180) : '';
// Editar siempre crea una sesión nueva: la página retoma la sesión en curso
// más reciente, así que la edición queda por encima de un borrador a medias.
if ($sesionBase) $activa = null;
$nueva = !isset($activa['id']);
$sesionId = $activa['id'] ?? quiz_dinamico_iniciar_sesion($conn, $usuarioId, $quizId, $consentimientoIa, $esPreview, $procesoId, $sesionBase ? (int) $sesionBase['id'] : null);
if ($nueva && ($accionId || $areaElegida !== '')) {
    $areaSql = $areaElegida !== '' ? $areaElegida : null;
    $stmt = $conn->prepare('UPDATE quiz_dinamico_sesiones SET accion_id=?, area_elegida=? WHERE id=?');
    $stmt->bind_param('isi', $accionId, $areaSql, $sesionId);
    $stmt->execute();
    $stmt->close();
}
if (!$esPreview) wizard_cadena_sincronizar($conn, (int) $sesionId);
echo json_encode(['success' => true, 'sesion_id' => (int) $sesionId, 'cambio_id' => $procesoId]);
