<?php
require_once __DIR__ . '/bootstrap.php';
require_once dirname(__DIR__) . '/backend/quiz_dinamico.php';

$fallos = 0;

quiz_dinamico_asegurar_esquema($conn);
$conn->begin_transaction();
try {
    $correo = 'fixture-prueba-acciones-' . bin2hex(random_bytes(4)) . '@example.com';
    $nombre = 'FIXTURE prueba acciones';
    $stmt = $conn->prepare('INSERT INTO usuarios_perfil (username_cache, email_cache, es_prueba) VALUES (?, ?, 1)');
    $stmt->bind_param('ss', $nombre, $correo);
    $stmt->execute();
    $usuarioId = (int) $stmt->insert_id;
    $stmt->close();

    $correoB = 'fixture-prueba-acciones-b-' . bin2hex(random_bytes(4)) . '@example.com';
    $nombreB = 'FIXTURE prueba acciones b';
    $stmt = $conn->prepare('INSERT INTO usuarios_perfil (username_cache, email_cache, es_prueba) VALUES (?, ?, 1)');
    $stmt->bind_param('ss', $nombreB, $correoB);
    $stmt->execute();
    $usuarioB = (int) $stmt->insert_id;
    $stmt->close();

    $titulo = 'FIXTURE wizard acciones';
    $stmt = $conn->prepare('INSERT INTO quiz_dinamico (titulo) VALUES (?)');
    $stmt->bind_param('s', $titulo);
    $stmt->execute();
    $quizId = (int) $stmt->insert_id;
    $stmt->close();

    $stmt = $conn->prepare("INSERT INTO quiz_dinamico_sesiones (usuario_id, quiz_id, estado, iniciada_at, completada_at) VALUES (?, ?, 'completada', NOW(), NOW())");
    $stmt->bind_param('ii', $usuarioId, $quizId);
    $stmt->execute();
    $sesionId = (int) $stmt->insert_id;
    $stmt->close();

    $enunciado = 'FIXTURE pregunta';
    $tipo = 'texto_libre';
    $stmt = $conn->prepare('INSERT INTO quiz_dinamico_preguntas (quiz_id, tipo, enunciado) VALUES (?, ?, ?)');
    $stmt->bind_param('iss', $quizId, $tipo, $enunciado);
    $stmt->execute();
    $preguntaId = (int) $stmt->insert_id;
    $stmt->close();

    $texto = 'FIXTURE respuesta';
    $stmt = $conn->prepare('INSERT INTO quiz_dinamico_respuestas (sesion_id, pregunta_id, texto_respuesta) VALUES (?, ?, ?)');
    $stmt->bind_param('iis', $sesionId, $preguntaId, $texto);
    $stmt->execute();
    $respuestaId = (int) $stmt->insert_id;
    $stmt->close();

    $area = 'Trabajo';
    $cambio = 'Desarrollar el curso de facilitadores';
    $stmt = $conn->prepare("INSERT INTO usuario_wizard_procesos (usuario_id, area, cambio, estado) VALUES (?, ?, ?, 'activo')");
    $stmt->bind_param('iss', $usuarioId, $area, $cambio);
    $stmt->execute();
    $procesoId = (int) $stmt->insert_id;
    $stmt->close();
    $accionExistente = 'Recuperar mi experiencia';
    $stmt = $conn->prepare("INSERT INTO usuario_wizard_acciones (proceso_id, descripcion, estado, efectividad) VALUES (?, ?, 'pendiente', 'sin_evaluar')");
    $stmt->bind_param('is', $procesoId, $accionExistente);
    $stmt->execute();
    $accionId = (int) $stmt->insert_id;
    $stmt->close();

    $areaAjena = 'Salud';
    $cambioAjeno = 'Dormir más';
    $stmt = $conn->prepare("INSERT INTO usuario_wizard_procesos (usuario_id, area, cambio, estado) VALUES (?, ?, ?, 'activo')");
    $stmt->bind_param('iss', $usuarioB, $areaAjena, $cambioAjeno);
    $stmt->execute();
    $procesoAjeno = (int) $stmt->insert_id;
    $stmt->close();

    $payload = [[
        'proceso_id_existente' => $procesoId,
        'area' => 'otra área',
        'cambio' => 'otro cambio',
        'acciones' => [
            ['accion_id_existente' => $accionId, 'descripcion' => 'redacción distinta de la acción que ya existe', 'response_ids' => [$respuestaId]],
            ['accion_id_existente' => 0, 'descripcion' => 'Elaborar un primer borrador', 'response_ids' => [$respuestaId]],
            ['accion_id_existente' => 0, 'descripcion' => 'Investigar metodologías', 'response_ids' => [999999]],
        ],
    ], [
        'proceso_id_existente' => $procesoAjeno,
        'area' => 'Estudio',
        'cambio' => 'Preparar la primera clase',
        'acciones' => [
            ['accion_id_existente' => $accionId, 'descripcion' => 'Ensayar la introducción', 'response_ids' => []],
        ],
    ]];
    $propuesta = wizard_acciones_armar_propuesta($conn, $usuarioId, $sesionId, $payload);
    $grupoPropio = $propuesta['grupos'][0];
    $grupoNuevo = $propuesta['grupos'][1];
    $fallos += prueba('reconoce el cambio por id', (int) $grupoPropio['proceso_id'] === $procesoId && $grupoPropio['ya_existia'] === true, json_encode($grupoPropio['proceso_id']));
    $fallos += prueba('conserva el texto del cambio ya registrado', $grupoPropio['cambio'] === $cambio);
    $fallos += prueba('marca la acción existente', (int) $grupoPropio['acciones'][0]['accion_id'] === $accionId && $grupoPropio['acciones'][0]['ya_existia'] === true);
    $fallos += prueba('muestra la acción con el texto guardado', $grupoPropio['acciones'][0]['descripcion'] === $accionExistente);
    $fallos += prueba('deja nueva la acción que no existe', (int) $grupoPropio['acciones'][1]['accion_id'] === 0 && $grupoPropio['acciones'][1]['ya_existia'] === false);
    $fallos += prueba('descarta un response id de otra sesión', $grupoPropio['acciones'][2]['response_ids'] === []);
    $fallos += prueba('un cambio de otra persona no se vincula', (int) $grupoNuevo['proceso_id'] === 0 && $grupoNuevo['ya_existia'] === false && $grupoNuevo['cambio'] === 'Preparar la primera clase');
    $fallos += prueba('una acción de otro cambio no se reutiliza', (int) $grupoNuevo['acciones'][0]['accion_id'] === 0);

    wizard_acciones_guardar_propuesta($conn, $usuarioId, $sesionId, $payload);
    $vacio = false;
    try {
        wizard_acciones_aplicar($conn, $usuarioId, $sesionId, []);
    } catch (DomainException $e) {
        $vacio = true;
    }
    $fallos += prueba('sin selección no escribe', $vacio);

    $soloExistente = false;
    try {
        wizard_acciones_aplicar($conn, $usuarioId, $sesionId, [['grupo' => 0, 'accion' => 0, 'descripcion' => 'no debe usarse']]);
    } catch (DomainException $e) {
        $soloExistente = str_contains($e->getMessage(), 'ya están');
    }
    $stmt = $conn->prepare('SELECT COUNT(*) FROM usuario_wizard_acciones a JOIN usuario_wizard_procesos p ON p.id=a.proceso_id WHERE p.usuario_id=?');
    $stmt->bind_param('i', $usuarioId);
    $stmt->execute();
    $antes = (int) $stmt->get_result()->fetch_row()[0];
    $stmt->close();
    $fallos += prueba('elegir solo la acción existente no duplica', $soloExistente && $antes === 1, "acciones=$antes");

    $resultado = wizard_acciones_aplicar($conn, $usuarioId, $sesionId, [
        ['grupo' => 0, 'accion' => 1, 'descripcion' => '  Elaborar el borrador del curso  '],
        ['grupo' => 0, 'accion' => 2, 'descripcion' => 'Investigar metodologías'],
        ['grupo' => 1, 'accion' => 0, 'descripcion' => 'Ensayar la introducción'],
        ['grupo' => 9, 'accion' => 9, 'descripcion' => 'índice que no está en la propuesta'],
    ]);
    $stmt = $conn->prepare('SELECT COUNT(*) FROM usuario_wizard_procesos WHERE usuario_id=?');
    $stmt->bind_param('i', $usuarioId);
    $stmt->execute();
    $nProcesos = (int) $stmt->get_result()->fetch_row()[0];
    $stmt->close();
    $stmt = $conn->prepare('SELECT COUNT(*) FROM usuario_wizard_acciones a JOIN usuario_wizard_procesos p ON p.id=a.proceso_id WHERE p.usuario_id=?');
    $stmt->bind_param('i', $usuarioId);
    $stmt->execute();
    $nAcciones = (int) $stmt->get_result()->fetch_row()[0];
    $stmt->close();
    $stmt = $conn->prepare('SELECT COUNT(*) FROM usuario_wizard_procesos WHERE usuario_id=?');
    $stmt->bind_param('i', $usuarioB);
    $stmt->execute();
    $nAjenos = (int) $stmt->get_result()->fetch_row()[0];
    $stmt->close();
    $stmt = $conn->prepare('SELECT descripcion, estado FROM usuario_wizard_acciones WHERE proceso_id=? AND descripcion LIKE ?');
    $like = 'Elaborar el borrador%';
    $stmt->bind_param('is', $procesoId, $like);
    $stmt->execute();
    $editada = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    $stmt = $conn->prepare('SELECT COUNT(*) FROM usuario_wizard_fuentes WHERE sesion_id=? AND aporte=\'accion\'');
    $stmt->bind_param('i', $sesionId);
    $stmt->execute();
    $nFuentes = (int) $stmt->get_result()->fetch_row()[0];
    $stmt->close();
    $fallos += prueba('guarda las tres acciones nuevas', $resultado['creadas'] === 3 && $nAcciones === 4, "creadas={$resultado['creadas']} acciones=$nAcciones");
    $fallos += prueba('el cambio nuevo se crea una vez y el ajeno no se toca', $nProcesos === 2 && $nAjenos === 1, "procesos=$nProcesos ajenos=$nAjenos");
    $fallos += prueba('usa el texto corregido y la deja pendiente', ($editada['descripcion'] ?? '') === 'Elaborar el borrador del curso' && ($editada['estado'] ?? '') === 'pendiente');
    $fallos += prueba('enlaza la fuente solo con la respuesta de esta sesión', $nFuentes === 3, "fuentes=$nFuentes");

    $segunda = wizard_acciones_aplicar($conn, $usuarioId, $sesionId, [
        ['grupo' => 0, 'accion' => 1, 'descripcion' => 'Elaborar el borrador del curso'],
    ]);
    $stmt = $conn->prepare('SELECT COUNT(*) FROM usuario_wizard_acciones a JOIN usuario_wizard_procesos p ON p.id=a.proceso_id WHERE p.usuario_id=?');
    $stmt->bind_param('i', $usuarioId);
    $stmt->execute();
    $despues = (int) $stmt->get_result()->fetch_row()[0];
    $stmt->close();
    $fallos += prueba('confirmar otra vez no duplica', $segunda['ya'] === true && $despues === 4, "acciones=$despues");

    $stmt = $conn->prepare("INSERT INTO quiz_dinamico_sesiones (usuario_id, quiz_id, estado, es_preview, iniciada_at, completada_at) VALUES (?, ?, 'completada', 1, NOW(), NOW())");
    $stmt->bind_param('ii', $usuarioId, $quizId);
    $stmt->execute();
    $previewId = (int) $stmt->insert_id;
    $stmt->close();
    wizard_acciones_guardar_propuesta($conn, $usuarioId, $previewId, [[
        'proceso_id_existente' => 0,
        'area' => 'Estudio',
        'cambio' => 'Preparar la segunda clase',
        'acciones' => [['accion_id_existente' => 0, 'descripcion' => 'Hacer un esquema', 'response_ids' => []]],
    ]]);
    $simulada = wizard_acciones_aplicar($conn, $usuarioId, $previewId, [['grupo' => 0, 'accion' => 0, 'descripcion' => 'Hacer un esquema']]);
    $stmt = $conn->prepare('SELECT COUNT(*) FROM usuario_wizard_procesos WHERE usuario_id=? AND cambio=?');
    $cambioPreview = 'Preparar la segunda clase';
    $stmt->bind_param('is', $usuarioId, $cambioPreview);
    $stmt->execute();
    $nPreview = (int) $stmt->get_result()->fetch_row()[0];
    $stmt->close();
    $fallos += prueba('la vista previa no escribe', $simulada['simulada'] === true && $simulada['creadas'] === 1 && $nPreview === 0, "procesos=$nPreview");

    $stmt = $conn->prepare("INSERT INTO quiz_dinamico_sesiones (usuario_id, quiz_id, estado, iniciada_at, completada_at) VALUES (?, ?, 'completada', NOW(), NOW())");
    $stmt->bind_param('ii', $usuarioId, $quizId);
    $stmt->execute();
    $descartarId = (int) $stmt->insert_id;
    $stmt->close();
    wizard_acciones_guardar_propuesta($conn, $usuarioId, $descartarId, [[
        'area' => 'Casa',
        'cambio' => 'Ordenar el escritorio',
        'acciones' => [['descripcion' => 'Sacar los papeles']],
    ]]);
    $estado = wizard_acciones_cerrar($conn, $usuarioId, $descartarId, 'descartada');
    $stmt = $conn->prepare('SELECT COUNT(*) FROM usuario_wizard_procesos WHERE usuario_id=? AND cambio=?');
    $cambioDesc = 'Ordenar el escritorio';
    $stmt->bind_param('is', $usuarioId, $cambioDesc);
    $stmt->execute();
    $nDesc = (int) $stmt->get_result()->fetch_row()[0];
    $stmt->close();
    $fallos += prueba('continuar sin guardar no crea el cambio', $estado === 'descartada' && $nDesc === 0);
} catch (Throwable $e) {
    $fallos += prueba('acciones del wizard', false, $e->getMessage());
} finally {
    $conn->rollback();
}

return $fallos;
