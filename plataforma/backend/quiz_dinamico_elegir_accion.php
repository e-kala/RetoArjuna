<?php
// «Tus acciones» dentro de una pregunta del Wizard (interruptor «Mostrar al
// usuario la lista de sus acciones» del editor).
//   operacion=elegir: fija la acción con la que se trabaja (accion_id de la
//     sesión). Como toda acción pertenece a un cambio, el cambio de la sesión
//     pasa a ser el de esa acción.
//   operacion=crear: agrega una acción nueva («En consideración», igual que
//     las ideas de Arjuna en Mi proceso) al cambio que la persona eligió y la
//     deja como la acción con la que se trabaja.
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/quiz_dinamico.php';
require_once __DIR__ . '/wizard_procesos.php';
require_once __DIR__ . '/wizard_cadenas.php';
header('Content-Type: application/json');
requerir_csrf_json();

if (!is_logged_in()) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Debes iniciar sesión.']);
    exit;
}

$sesionId = (int) ($_POST['sesion_id'] ?? 0);
$operacion = (string) ($_POST['operacion'] ?? 'elegir');
$usuarioId = (int) $_SESSION['usuario_perfil_id'];

try {
    $stmt = $conn->prepare("SELECT quiz_id,es_preview,proceso_id,pregunta_para_que_id,config_json FROM quiz_dinamico_sesiones WHERE id=? AND usuario_id=? AND estado='en_progreso'");
    $stmt->bind_param('ii', $sesionId, $usuarioId);
    $stmt->execute();
    $sesion = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$sesion) throw new DomainException('Este recorrido ya no está en curso.');
    wizard_ensayo_permitir(!empty($sesion['es_preview']));
    if (empty($sesion['es_preview']) && !quiz_dinamico_acceso_cambio($conn, (int) $sesion['quiz_id'], current_user())) {
        throw new DomainException('Para ligar una acción necesitas acceso a la lección o sesión de este Wizard.');
    }

    if ($operacion === 'crear') {
        $cambio = quiz_dinamico_cambio_propio($conn, $usuarioId, (int) ($_POST['cambio_id'] ?? 0));
        if (!$cambio) throw new DomainException('Elige a qué cambio pertenece la acción.');
        $descripcion = mb_strimwidth(trim((string) ($_POST['descripcion'] ?? '')), 0, 700, '…');
        if ($descripcion === '') throw new DomainException('Escribe la acción.');
        $procesoId = (int) $cambio['id'];
        if (!empty($sesion['es_preview'])) {
            // Vista previa: la acción solo existe en esta prueba (W08).
            $accion = wizard_ensayo_crear_accion($procesoId, $descripcion);
            $accionId = (int) $accion['id'];
        } else {
        $conn->begin_transaction();
        $stmt = $conn->prepare("INSERT INTO usuario_wizard_acciones(proceso_id,descripcion,estado,efectividad,tipo) VALUES(?,?,'en_consideracion','sin_evaluar','tarea')");
        $stmt->bind_param('is', $procesoId, $descripcion);
        $stmt->execute();
        $accionId = (int) $stmt->insert_id;
        $stmt->close();
        $stmt = $conn->prepare("INSERT INTO usuario_wizard_acciones_historial(accion_id,usuario_id,estado_nuevo,efectividad_nueva) VALUES(?,?,'en_consideracion','sin_evaluar')");
        $stmt->bind_param('ii', $accionId, $usuarioId);
        $stmt->execute();
        $stmt->close();
        wizard_procesos_registrar($conn, $procesoId, $usuarioId, 'Se añadió la acción «' . mb_strimwidth($descripcion, 0, 80, '…') . '» (desde un Wizard).');
        $stmt = $conn->prepare('UPDATE usuario_wizard_procesos SET updated_at=NOW() WHERE id=? AND usuario_id=?');
        $stmt->bind_param('ii', $procesoId, $usuarioId);
        $stmt->execute();
        $stmt->close();
        $conn->commit();
        $accion = ['id' => $accionId, 'descripcion' => $descripcion];
        }
    } else {
        $accionId = (int) ($_POST['accion_id'] ?? 0);
        if (wizard_ensayo_es_id($accionId)) {
            $accion = wizard_ensayo_accion($accionId);
        } else {
        $stmt = $conn->prepare("SELECT a.id, a.descripcion, a.proceso_id FROM usuario_wizard_acciones a JOIN usuario_wizard_procesos p ON p.id=a.proceso_id
            WHERE a.id=? AND p.usuario_id=? AND p.estado<>'archivado' AND a.estado<>'descartada'");
        $stmt->bind_param('ii', $accionId, $usuarioId);
        $stmt->execute();
        $accion = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        }
        if (!$accion) throw new DomainException('Esta acción no está disponible en tu Mi proceso.');
        $cambio = quiz_dinamico_cambio_propio($conn, $usuarioId, (int) $accion['proceso_id']);
        if (!$cambio) throw new DomainException('El cambio de esta acción ya no está disponible.');
    }

    $procesoId = (int) $cambio['id'];
    $respuestaAccion = [
        'success' => true,
        'accion' => ['id' => $accionId, 'descripcion' => (string) $accion['descripcion']],
        'cambio' => ['id' => $procesoId, 'cambio' => (string) $cambio['cambio'], 'area' => (string) $cambio['area']],
    ];
    if (!wizard_sesion_con_vinculo($conn, $sesion)) {
        // W02: referencia temporal (la acción nueva sí quedó en Mi proceso si se creó).
        wizard_sesion_guardar_referencia($conn, $sesionId, $usuarioId, $sesion['config_json'] ?? null, $procesoId, $accionId);
        echo json_encode($respuestaAccion + ['referencia' => true, 'message' => ($operacion === 'crear' ? 'Acción agregada a «' . $cambio['cambio'] . '». ' : '')
            . 'La usarás como referencia en este recorrido.'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    if (!empty($sesion['proceso_id']) && (int) $sesion['proceso_id'] !== $procesoId) {
        // W02: la acción es de otro cambio = otra práctica; esta queda en pausa.
        echo json_encode($respuestaAccion + ['redirigir' => wizard_url_otra_practica((int) $sesion['quiz_id'], !empty($sesion['es_preview']), $procesoId),
            'message' => 'Esa acción es de «' . $cambio['cambio'] . '». Tu recorrido actual queda en pausa y se abre el de ese cambio…'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    $cambioCambia = (int) $sesion['proceso_id'] !== $procesoId;
    $stmt = $conn->prepare('UPDATE quiz_dinamico_sesiones SET proceso_id=?, accion_id=? WHERE id=? AND usuario_id=?');
    $stmt->bind_param('iiii', $procesoId, $accionId, $sesionId, $usuarioId);
    $stmt->execute();
    $stmt->close();
    if ($cambioCambia && empty($sesion['es_preview'])) wizard_cadena_sincronizar($conn, $sesionId);

    echo json_encode([
        'success' => true,
        'accion' => ['id' => $accionId, 'descripcion' => (string) $accion['descripcion']],
        'cambio' => ['id' => $procesoId, 'cambio' => (string) $cambio['cambio'], 'area' => (string) $cambio['area']],
        'message' => ($operacion === 'crear' ? 'Acción agregada a «' : 'Trabajarás con esta acción de «') . $cambio['cambio'] . '».',
    ], JSON_UNESCAPED_UNICODE);
} catch (DomainException $e) {
    echo json_encode(['success' => false, 'message' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
}
