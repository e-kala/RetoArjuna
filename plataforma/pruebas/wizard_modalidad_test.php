<?php
// W02: modalidad por Wizard guardada en la sesión, y referencia temporal
// separada del vínculo (permiso de escribir en un cambio).
require_once __DIR__ . '/bootstrap.php';
require_once dirname(__DIR__) . '/backend/quiz_dinamico.php';
require_once dirname(__DIR__) . '/backend/wizard_cadenas.php';

$fallos = 0;
$cfg = static fn (array $c) => json_encode($c);

$fallos += prueba('la sesión conserva su modalidad aunque el Wizard cambie',
    wizard_presentacion_sesion($cfg(['presentacion' => 'formulario']), 'conversacion') === 'formulario');
$fallos += prueba('sin instantánea usa la vigente', wizard_presentacion_sesion(null, 'conversacion') === 'conversacion');
$fallos += prueba('un valor raro cae en Bloques', wizard_presentacion_sesion($cfg(['presentacion' => 'x']), 'y') === 'formulario');
$fallos += prueba('Chat = conversación y Bloques = formulario',
    wizard_modalidades()['conversacion'] === 'Chat' && wizard_modalidades()['formulario'] === 'Bloques');

$sinVinculo = ['quiz_id' => 0, 'config_json' => $cfg(['menus' => ['cambio' => 'ninguno'], 'operacion' => 'contexto'])];
$fallos += prueba('sin menú de cambio ni operación que escriba: no hay vínculo', !wizard_sesion_con_vinculo($conn, $sinVinculo));
$fallos += prueba('con menú de cambio al inicio sí hay vínculo',
    wizard_sesion_con_vinculo($conn, ['config_json' => $cfg(['menus' => ['cambio' => 'existentes'], 'operacion' => 'contexto'])]));
$fallos += prueba('con «agregar acción» al terminar sí hay vínculo',
    wizard_sesion_con_vinculo($conn, ['config_json' => $cfg(['menus' => ['cambio' => 'ninguno'], 'operacion' => 'agregar_accion'])]));
$fallos += prueba('con pregunta del para qué sí hay vínculo', wizard_sesion_con_vinculo($conn, $sinVinculo + ['pregunta_para_que_id' => 5]));

$quiz = $conn->query('SELECT id, presentacion FROM quiz_dinamico ORDER BY id LIMIT 1')->fetch_assoc();
if ($quiz) {
    $inst = wizard_config_instantanea($conn, (int) $quiz['id']);
    $fallos += prueba('la instantánea de inicio guarda la modalidad', ($inst['presentacion'] ?? null) === $quiz['presentacion']);
}

$conn->begin_transaction();
try {
    $usuario = (int) $conn->query('SELECT id FROM usuarios_perfil ORDER BY id LIMIT 1')->fetch_row()[0];
    $stmt = $conn->prepare("INSERT INTO quiz_dinamico_sesiones (usuario_id, quiz_id, estado, es_preview, iniciada_at, config_json) VALUES (?, ?, 'en_progreso', 1, NOW(), ?)");
    $json = $sinVinculo['config_json'];
    $quizId = (int) ($quiz['id'] ?? 0);
    $stmt->bind_param('iis', $usuario, $quizId, $json);
    $stmt->execute();
    $sesionId = (int) $stmt->insert_id;
    $stmt->close();
    wizard_sesion_guardar_referencia($conn, $sesionId, $usuario, $json, 77, 88);
    $fila = $conn->query('SELECT proceso_id, accion_id, config_json FROM quiz_dinamico_sesiones WHERE id=' . $sesionId)->fetch_assoc();
    $ref = wizard_sesion_referencia($fila);
    $fallos += prueba('la referencia se guarda aparte y no toca proceso_id/accion_id',
        $ref === ['cambio_id' => 77, 'accion_id' => 88] && $fila['proceso_id'] === null && $fila['accion_id'] === null);
    $fallos += prueba('la referencia conserva el resto de la instantánea', (json_decode($fila['config_json'], true)['menus']['cambio'] ?? '') === 'ninguno');
} finally {
    $conn->rollback();
}
return $fallos;
