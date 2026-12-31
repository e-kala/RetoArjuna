<?php
// W05: omitir, pausar y terminar se distinguen; el contexto de la IA
// lleva las correcciones de la persona. W06: la tarjeta conserva su esquema.
require_once __DIR__ . '/bootstrap.php';
require_once dirname(__DIR__) . '/backend/wizard_ia.php';

$fallos = 0;
foreach (['quiero terminar', 'Ya no quiero seguir.', 'terminar', 'me gustaría terminar por hoy'] as $t) {
    $fallos += prueba("«{$t}» pide aclarar el alcance de terminar", wizard_respuesta_pide_terminar($t));
}
foreach (['paso', 'guardar y salir', 'no sé', 'quiero terminar la carrera de medicina', 'Me siento agotado'] as $t) {
    $fallos += prueba("«{$t}» no se toma como terminar", !wizard_respuesta_pide_terminar($t));
}
$fallos += prueba('«paso» es omitir', wizard_respuesta_es_paso('paso'));
$fallos += prueba('«guardar y salir» es pausar', wizard_respuesta_es_salir('Guardar y salir'));
$fallos += prueba('el cansancio ofrece descanso', wizard_respuesta_pide_pausa('tengo mucho sueño'));

$ctx = wizard_contexto_autorizado($conn, 0, 0, ['respuestas' => [
    ['id' => 1, 'omitida' => 1, 'texto_respuesta' => 'omitida', 'pregunta_enunciado' => 'P1'],
    ['id' => 2, 'omitida' => 0, 'texto_respuesta' => 'Quiero hablar — Aclaración: con mi jefe', 'pregunta_enunciado' => 'P2'],
], 'tarjetas_json' => json_encode(['9' => ['campos' => ['A'], 'perspectivas' => [['titulo' => 'X', 'valores' => [['tipo' => 'corregido', 'texto' => 'mío']]]]]])]);
$fallos += prueba('el contexto excluye lo omitido y conserva la última aclaración',
    count($ctx['historial']) === 1 && str_contains($ctx['historial'][0]['respuesta'], 'Aclaración: con mi jefe'));
$fallos += prueba('el contexto lleva la tarjeta corregida y la regla de que manda la corrección',
    ($ctx['tarjetas'][0]['perspectivas'][0]['valores'][0]['tipo'] ?? '') === 'corregido' && str_contains($ctx['nota'], 'corregido'));

$norm = wizard_comparar_normalizar(json_encode(['activa' => 1, 'campos' => ['A'], 'esquema' => 1, 'perspectivas' => [['titulo' => 'X', 'fuentes' => ['5']]]]), static fn ($f) => (int) $f);
$fallos += prueba('la tarjeta conserva «Incluir el esquema»', (json_decode((string) $norm, true)['esquema'] ?? 0) === 1);
return $fallos;
