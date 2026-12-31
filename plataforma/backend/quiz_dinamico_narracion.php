<?php
// Audio de la narración de la pregunta actual de una sesión de Wizard. Reutiliza
// la voz configurada en Asistente Arjuna y su caché en disco. Solo sirve audio
// si la pregunta tiene la narración activada y es la pregunta actual del dueño.
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/quiz_dinamico.php';
require_once __DIR__ . '/asistente_arjuna.php';
header('Content-Type: application/json');
requerir_csrf_json();

if (!is_logged_in()) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Debes iniciar sesión.']);
    exit;
}

$sesionId = (int) ($_POST['sesion_id'] ?? 0);
$preguntaId = (int) ($_POST['pregunta_id'] ?? 0);
$usuarioId = (int) $_SESSION['usuario_perfil_id'];

$stmt = $conn->prepare(
    "SELECT s.pregunta_actual_id, p.enunciado, p.narrar_pregunta, p.narracion_texto, p.narracion_modo, p.orientar_pregunta, p.orientacion_texto
     FROM quiz_dinamico_sesiones s
     JOIN quiz_dinamico_preguntas p ON p.id = s.pregunta_actual_id
     WHERE s.id = ? AND s.usuario_id = ? AND s.estado = 'en_progreso'"
);
$stmt->bind_param('ii', $sesionId, $usuarioId);
$stmt->execute();
$sesion = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$sesion || (int) $sesion['pregunta_actual_id'] !== $preguntaId) {
    echo json_encode(['success' => false, 'message' => 'Esta pregunta ya no es la actual.']);
    exit;
}
if ((int) $sesion['narrar_pregunta'] !== 1) {
    echo json_encode(['success' => false, 'message' => 'Esta pregunta no tiene narración.']);
    exit;
}

$guion = trim((string) ($sesion['narracion_texto'] ?? '')) ?: trim((string) $sesion['enunciado']);
if ((int) $sesion['orientar_pregunta'] === 1 && trim((string) $sesion['orientacion_texto']) !== '') {
    $guion = trim((string) $sesion['orientacion_texto']) . "\n\n" . $guion;
}
$guion = str_replace('**', '', $guion); // las negritas del texto no se pronuncian
$guion = preg_replace('/\bArjuna\b/u', 'Aryuna', $guion) ?? $guion; // así lo pronuncia bien la voz (en pantalla sigue «Arjuna»)
$segmentos = wizard_narracion_segmentos($guion);
if (!$segmentos) {
    echo json_encode(['success' => false, 'message' => 'Esta narración no tiene texto para leer.']);
    exit;
}

try {
    $config = asistente_arjuna_voz_obtener_config($conn);
    $lista = [];
    foreach ($segmentos as $segmento) {
        $lista[] = [
            'url' => asistente_arjuna_audio_cacheado($segmento['texto'], $config),
            'pausa_despues' => (int) $segmento['pausa_despues'],
        ];
    }
    echo json_encode(['success' => true, 'url' => $lista[0]['url'], 'segmentos' => $lista, 'modo' => ($sesion['narracion_modo'] ?? 'esencia') === 'literal' ? 'literal' : 'esencia']);
} catch (Throwable $e) {
    error_log('[QuizNarracion] ' . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'No se pudo preparar la narración. Intenta más tarde.']);
}
