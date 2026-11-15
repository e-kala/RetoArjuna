<?php
// Vista previa del narrador del instrumento (solo admin): genera con la voz
// de Asistente Arjuna el audio de un tramo del guion que se está editando,
// aunque la lección no se haya guardado. Usa la misma caché en disco que el
// estudiante, así que escuchar aquí deja el audio listo para todos.
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/leccion_instrumento.php';
require_once __DIR__ . '/asistente_arjuna.php';
require_role('admin');
header('Content-Type: application/json');
requerir_csrf_json();

$texto = leccion_instrumento_texto($_POST['texto'] ?? '', 4000, true);
$texto = trim(preg_replace('/\s+/u', ' ', $texto) ?? '');
if ($texto === '') {
    echo json_encode(['success' => false, 'message' => 'No hay texto para narrar.']);
    exit;
}
try {
    $ruta = asistente_arjuna_audio_cacheado($texto, asistente_arjuna_voz_obtener_config($conn));
    echo json_encode(['success' => true, 'url' => $ruta]);
} catch (Throwable $e) {
    error_log('[LeccionInstrumentoNarradorAdmin] ' . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'No se pudo generar la voz: ' . $e->getMessage()]);
}
