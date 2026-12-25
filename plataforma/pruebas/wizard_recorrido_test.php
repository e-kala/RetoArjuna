<?php
require_once __DIR__ . '/bootstrap.php';
require_once dirname(__DIR__) . '/backend/quiz_dinamico.php';

$fallos = 0;

$seg = wizard_narracion_segmentos("Observa tu respiración.\n\n[Pausa de 3 segundos]\n\nVuelve por un momento.\n\n[Pausa de 99 segundos]\n\nSoy un alma.");
$textoJunto = implode(' ', array_column($seg, 'texto'));
$fallos += prueba('separa el guion en tres textos', count($seg) === 3 && $seg[0]['texto'] === 'Observa tu respiración.' && $seg[1]['texto'] === 'Vuelve por un momento.' && $seg[2]['texto'] === 'Soy un alma.', $textoJunto);
$fallos += prueba('la pausa no se pronuncia y 99 segundos se limita a 30', $seg[0]['pausa_despues'] === 3 && $seg[1]['pausa_despues'] === 30 && $seg[2]['pausa_despues'] === 0 && !str_contains($textoJunto, 'Pausa'));
$vacia = wizard_narracion_segmentos('[Pausa de 2 s]Hola [pausa 4]');
$fallos += prueba('un marcador al inicio no deja un texto vacío', count($vacia) === 1 && $vacia[0]['texto'] === 'Hola' && $vacia[0]['pausa_despues'] === 4);

$fallos += prueba('salir, guardar y salir, y salir y guardar', wizard_respuesta_es_salir('Salir.') && wizard_respuesta_es_salir('  Guardar y salir  ') && wizard_respuesta_es_salir('salir y guardar!'));
$fallos += prueba('quiero dar el paso no es una salida', !wizard_respuesta_es_salir('quiero dar el paso'));

$fallos += prueba('el cansancio pide una pausa', wizard_respuesta_pide_pausa('Estoy muy cansado y tengo sueño'));
$fallos += prueba('la negación no pide pausa', !wizard_respuesta_pide_pausa('no estoy cansado') && !wizard_respuesta_pide_pausa('no tengo sueño'));
$fallos += prueba('un sueño de vida no es pausa', !wizard_respuesta_pide_pausa('tengo un sueño'));
$fallos += prueba('quiero dar el paso no es pausa', !wizard_respuesta_pide_pausa('quiero dar el paso') && !wizard_respuesta_pide_pausa('paso a paso'));
$fallos += prueba('salir no se trata como pausa', !wizard_respuesta_pide_pausa('salir'));

$retoma = wizard_retoma_texto([
    ['omitida' => 1, 'pregunta_enunciado' => 'Primera', 'texto_respuesta' => 'paso'],
    ['omitida' => 0, 'pregunta_enunciado' => 'Informativa', 'texto_respuesta' => ''],
    ['omitida' => 0, 'pregunta_enunciado' => 'Cómo te sientes', 'texto_respuesta' => 'tenía mucho cansancio y sueño'],
]);
$fallos += prueba('la retoma usa la última respuesta dicha', str_contains($retoma, 'Cómo te sientes') && str_contains($retoma, 'cansancio y sueño') && !str_contains($retoma, 'Informativa'));

quiz_dinamico_asegurar_esquema($conn);
$conn->begin_transaction();
try {
    $correo = 'fixture-recorrido-' . bin2hex(random_bytes(4)) . '@example.com';
    $nombre = 'FIXTURE recorrido ' . bin2hex(random_bytes(3));
    $stmt = $conn->prepare('INSERT INTO usuarios_perfil (username_cache, email_cache, es_prueba) VALUES (?, ?, 1)');
    $stmt->bind_param('ss', $nombre, $correo);
    $stmt->execute();
    $stmt->close();

    $titulo = 'FIXTURE wizard recorrido';
    $stmt = $conn->prepare('INSERT INTO quiz_dinamico (titulo) VALUES (?)');
    $stmt->bind_param('s', $titulo);
    $stmt->execute();
    $quizId = (int) $stmt->insert_id;
    $stmt->close();

    $tipo = 'texto_libre';
    $ids = [];
    $ins = $conn->prepare('INSERT INTO quiz_dinamico_preguntas (quiz_id, tipo, enunciado) VALUES (?, ?, ?)');
    foreach (['Uno', 'Dos', 'Tres', 'Cuatro'] as $enunciado) {
        $ins->bind_param('iss', $quizId, $tipo, $enunciado);
        $ins->execute();
        $ids[] = (int) $ins->insert_id;
    }
    $ins->close();
    [$q1, $q2, $q3, $q4] = $ids;

    $enlace = $conn->prepare('UPDATE quiz_dinamico_preguntas SET siguiente_pregunta_id=?, permite_cubierto=?, bloque_protegido=? WHERE id=?');
    $sig = $q2; $cub = 0; $prot = 0; $enlace->bind_param('iiii', $sig, $cub, $prot, $q1); $enlace->execute();
    $sig = $q3; $cub = 0; $prot = 1; $enlace->bind_param('iiii', $sig, $cub, $prot, $q2); $enlace->execute();
    $sig = $q4; $cub = 1; $prot = 0; $enlace->bind_param('iiii', $sig, $cub, $prot, $q3); $enlace->execute();
    $marca = $conn->prepare('UPDATE quiz_dinamico_preguntas SET permite_cubierto=?, bloque_protegido=? WHERE id=?');
    $cub = 1; $prot = 0; $marca->bind_param('iii', $cub, $prot, $q4); $marca->execute();
    $destinos = wizard_destinos_permitidos($conn, $quizId, $q1, null);
    $fallos += prueba('un bloque protegido no deja saltar más allá', $destinos === [], json_encode($destinos));

    $sig = $q3; $cub = 1; $prot = 0; $enlace->bind_param('iiii', $sig, $cub, $prot, $q2); $enlace->execute();
    $sig = $q4; $cub = 0; $prot = 1; $enlace->bind_param('iiii', $sig, $cub, $prot, $q3); $enlace->execute();
    $cub = 1; $prot = 0; $marca->bind_param('iii', $cub, $prot, $q4); $marca->execute();
    $destinos = wizard_destinos_permitidos($conn, $quizId, $q1, null);
    $fallos += prueba('solo propone el bloque cubrible anterior al protegido', $destinos === [$q2], json_encode($destinos));

    $tituloB = 'FIXTURE wizard recorrido b';
    $stmt = $conn->prepare('INSERT INTO quiz_dinamico (titulo) VALUES (?)');
    $stmt->bind_param('s', $tituloB);
    $stmt->execute();
    $quizB = (int) $stmt->insert_id;
    $stmt->close();
    $enA = 'Inicio';
    $enB = 'Siguiente';
    $ins = $conn->prepare('INSERT INTO quiz_dinamico_preguntas (quiz_id, tipo, enunciado) VALUES (?, ?, ?)');
    $ins->bind_param('iss', $quizB, $tipo, $enA); $ins->execute(); $a = (int) $ins->insert_id;
    $ins->bind_param('iss', $quizB, $tipo, $enB); $ins->execute(); $b = (int) $ins->insert_id;
    $ins->close();
    $sig = $b; $cub = 0; $prot = 0; $enlace->bind_param('iiii', $sig, $cub, $prot, $a); $enlace->execute();
    $fallos += prueba('sin permiso de cubierto la lista queda vacía', wizard_destinos_permitidos($conn, $quizB, $a, null) === []);
    $cub = 1; $enlace->bind_param('iiii', $sig, $cub, $prot, $a); $enlace->execute();
    $cub = 1; $marca->bind_param('iii', $cub, $prot, $b); $marca->execute();
    $destinos = wizard_destinos_permitidos($conn, $quizB, $a, null);
    $fallos += prueba('el siguiente cubrible es un destino', $destinos === [$b], json_encode($destinos));
    $enlace->close();
    $marca->close();
} catch (Throwable $e) {
    $fallos += prueba('recorrido del wizard', false, $e->getMessage());
} finally {
    $conn->rollback();
}

return $fallos;
