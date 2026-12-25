<?php
// Token efímero para responder UNA pregunta de texto de un Wizard hablando con
// Arjuna. La validación de dueño de la sesión y de pregunta actual replica la
// de quiz_dinamico_responder.php; el guardado real lo hace ese mismo endpoint
// cuando el estudiante confirma su respuesta.
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/quiz_dinamico.php';
require_once __DIR__ . '/wizard_voz_realtime.php';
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
    "SELECT s.pregunta_actual_id, q.titulo AS quiz_titulo, p.enunciado, p.ayuda, p.tipo, p.narrar_pregunta, p.narracion_texto, p.narracion_modo, p.orientar_pregunta, p.orientacion_texto
     FROM quiz_dinamico_sesiones s
     JOIN quiz_dinamico q ON q.id = s.quiz_id
     JOIN quiz_dinamico_preguntas p ON p.id = s.pregunta_actual_id
     WHERE s.id = ? AND s.usuario_id = ? AND s.estado = 'en_progreso'"
);
$stmt->bind_param('ii', $sesionId, $usuarioId);
$stmt->execute();
$sesion = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$sesion || (int) $sesion['pregunta_actual_id'] !== $preguntaId) {
    echo json_encode(['success' => false, 'message' => 'Esta sesión ya no coincide con la pregunta actual.']);
    exit;
}
if (!in_array($sesion['tipo'], ['texto_corto', 'texto_libre'], true)) {
    echo json_encode(['success' => false, 'message' => 'Esta pregunta se responde con las opciones.']);
    exit;
}
if (!wizard_voz_realtime_disponible()) {
    echo json_encode(['success' => false, 'message' => 'La conversación por voz no está disponible ahora. Puedes responder por escrito.']);
    exit;
}

$narrar = (int) $sesion['narrar_pregunta'] === 1;
$yaNarrada = (int) ($_POST['ya_narrada'] ?? 0) === 1;
$modoLiteral = ($sesion['narracion_modo'] ?? 'esencia') === 'literal';
$textoNarrado = trim((string) ($sesion['narracion_texto'] ?? '')) ?: $sesion['enunciado'];
$textoNarrado = implode(' ', array_column(wizard_narracion_segmentos($textoNarrado) ?: [['texto' => $textoNarrado]], 'texto'));
$orientacion = (int) $sesion['orientar_pregunta'] === 1 ? trim((string) $sesion['orientacion_texto']) : '';
if (!$narrar || $yaNarrada) {
    $pasoNarrar = "1) No narres la pregunta. Escucharla y responder son acciones distintas, y no debes repetir una narración que ya pudo reproducirse. Espera la respuesta hablada.";
} elseif ($modoLiteral) {
    $pasoNarrar = "1) Lee en voz alta, palabra por palabra, solo este texto: «{$textoNarrado}». No lo reformules y no menciones pausas.";
} else {
    $pasoNarrar = "1) Explica con tus palabras, en una frase breve, la esencia de: «{$textoNarrado}». No lo leas literal.";
}
if ($orientacion !== '' && $narrar && !$yaNarrada) {
    $pasoNarrar .= $modoLiteral
        ? " Antes, lee también esta orientación tal cual: «{$orientacion}»."
        : " Antes, explica con tus palabras esta orientación: «{$orientacion}».";
}
$instrucciones = "Eres Arjuna, guía del Wizard «{$sesion['quiz_titulo']}». Pregunta actual: «{$sesion['enunciado']}»."
    . ($sesion['ayuda'] ? " Contexto de ayuda: «{$sesion['ayuda']}»." : '') . "\n"
    . $pasoNarrar . "\n"
    . "2) Espera la respuesta. Si el estudiante hace una pregunta, respóndela brevemente y vuelve a la pregunta.\n"
    . "3) Cuando la respuesta sea clara, resúmela en una frase en primera persona y pregunta si es correcta.\n"
    . "4) Solo si el estudiante confirma en voz, llama a confirmar_respuesta con ese resumen.\n"
    . "No diagnostiques, no des consejo médico o psicológico y no inventes datos.";

try {
    $token = wizard_voz_realtime_token($instrucciones);
    echo json_encode(['success' => true, 'token' => $token['valor'], 'expira' => $token['expira'], 'narrar' => $narrar]);
} catch (Throwable $e) {
    error_log('[QuizVoz] ' . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'No se pudo iniciar la conversación por voz. Puedes responder por escrito.']);
}
