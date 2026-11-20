<?php
// Narraciones del instrumento (solo admin). Acciones:
//   estado   — textos (JSON) → qué tramos ya tienen audio guardado (no llama a la IA)
//   generar  — texto (+ regenerar=1) → genera con la voz de Asistente Arjuna y lo guarda
// Los audios quedan para siempre en uploads/narraciones_voz/ (backend/narracion_voz.php):
// se generan una vez y los estudiantes solo los reproducen.
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/leccion_instrumento.php';
require_once __DIR__ . '/narracion_voz.php';
require_role('admin');
header('Content-Type: application/json');
requerir_csrf_json();

$accion = (string) ($_POST['accion'] ?? 'generar');

if ($accion === 'estado') {
    $textos = json_decode((string) ($_POST['textos'] ?? '[]'), true);
    if (!is_array($textos) || count($textos) > 150) {
        echo json_encode(['success' => false, 'message' => 'Lista de textos no válida.']);
        exit;
    }
    $textos = array_map(static fn($t) => leccion_instrumento_texto($t, 4000, true), $textos);
    echo json_encode(['success' => true, 'tramos' => narracion_voz_estado($conn, $textos)]);
    exit;
}

$texto = narracion_voz_normalizar(leccion_instrumento_texto($_POST['texto'] ?? '', 4000, true));
if ($texto === '') {
    echo json_encode(['success' => false, 'message' => 'No hay texto para narrar.']);
    exit;
}
try {
    $url = narracion_voz_generar($conn, $texto, ($_POST['regenerar'] ?? '') === '1');
    echo json_encode(['success' => true, 'url' => $url]);
} catch (Throwable $e) {
    error_log('[LeccionInstrumentoNarradorAdmin] ' . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'No se pudo generar la voz: ' . $e->getMessage()]);
}
