<?php
/**
 * Confirma o descarta la escritura en Mi proceso que propone la operación del
 * Wizard al terminar (asociar a acción, agregar acción, crear cambio).
 * Nada se escribe sin esta confirmación explícita (3a Actualización §3).
 */
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/wizard_cadenas.php';
require_once __DIR__ . '/wizard_procesos.php';
header('Content-Type: application/json');
requerir_csrf_json();
if (!is_logged_in()) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Debes iniciar sesión.']);
    exit;
}
wizard_cadenas_asegurar_esquema($conn);
$usuarioId = (int) $_SESSION['usuario_perfil_id'];
$sesionId = (int) ($_POST['sesion_id'] ?? 0);
$decision = (string) ($_POST['decision'] ?? '');

$s = $conn->prepare("SELECT * FROM quiz_dinamico_sesiones WHERE id=? AND usuario_id=? AND estado='completada' AND es_preview=0");
$s->bind_param('ii', $sesionId, $usuarioId);
$s->execute();
$sesion = $s->get_result()->fetch_assoc();
$s->close();
$propuesta = $sesion ? wizard_operacion_propuesta($conn, $sesion) : null;
if (!$propuesta) {
    echo json_encode(['success' => false, 'message' => 'Ya no hay nada pendiente de confirmar en este recorrido.']);
    exit;
}
if ($decision === 'descartar') {
    $conn->query("UPDATE quiz_dinamico_sesiones SET operacion_estado='descartada' WHERE id=" . $sesionId);
    echo json_encode(['success' => true, 'message' => 'No se guardó nada en Mi proceso.']);
    exit;
}
if ($decision !== 'confirmar') {
    echo json_encode(['success' => false, 'message' => 'Decisión no válida.']);
    exit;
}

$conn->begin_transaction();
try {
    $procesoId = $propuesta['cambio']['id'] ?? null;
    $accionId = $propuesta['accion']['id'] ?? null;
    $respuestaId = $propuesta['respuesta_id'];
    $aporte = 'progreso';
    $origen = hash('sha256', 'wizard-operacion:' . $sesionId . ':' . $propuesta['tipo']);
    if ($propuesta['tipo'] === 'para_que') {
        // Misma escritura y fuente que la ruta del preset (quiz_dinamico_responder_cambio).
        $s = $conn->prepare('SELECT titulo FROM quiz_dinamico WHERE id=?');
        $s->bind_param('i', $sesion['quiz_id']);
        $s->execute();
        $tituloQuiz = (string) ($s->get_result()->fetch_row()[0] ?? 'Wizard');
        $s->close();
        wizard_procesos_confirmar_para_que($conn, (int) $procesoId, $usuarioId, $propuesta['valor'], $tituloQuiz, $sesionId, null);
        $aporte = 'motivacion';
        $origen = hash('sha256', 'wizard-para-que:' . $sesionId . ':' . $procesoId);
    } elseif ($propuesta['tipo'] === 'agregar_accion') {
        $desc = mb_substr($propuesta['valor'], 0, 700);
        $s = $conn->prepare("INSERT INTO usuario_wizard_acciones(proceso_id,descripcion,estado,efectividad,tipo) VALUES(?,?,'en_consideracion','sin_evaluar','tarea')");
        $s->bind_param('is', $procesoId, $desc);
        $s->execute();
        $accionId = (int) $s->insert_id;
        $s->close();
        $s = $conn->prepare("INSERT INTO usuario_wizard_acciones_historial(accion_id,usuario_id,estado_nuevo,efectividad_nueva) VALUES(?,?,'en_consideracion','sin_evaluar')");
        $s->bind_param('ii', $accionId, $usuarioId);
        $s->execute();
        $s->close();
        wizard_procesos_registrar($conn, (int) $procesoId, $usuarioId, 'Un Wizard añadió la acción «' . mb_strimwidth($desc, 0, 80, '…') . '» (confirmada).');
        $aporte = 'accion';
    } elseif ($propuesta['tipo'] === 'crear_cambio') {
        $area = $propuesta['pide_area'] ? mb_substr(trim((string) ($_POST['area'] ?? '')), 0, 180) : (string) $sesion['area_elegida'];
        if ($area === '') throw new DomainException('Elige el área de vida del cambio.');
        $cambio = mb_substr($propuesta['valor'], 0, 500);
        $s = $conn->prepare("INSERT INTO usuario_wizard_procesos(usuario_id,area,cambio,estado,confirmado_at,origen) VALUES(?,?,?,'activo',NOW(),'Wizard')");
        $s->bind_param('iss', $usuarioId, $area, $cambio);
        $s->execute();
        $procesoId = (int) $s->insert_id;
        $s->close();
        wizard_procesos_registrar($conn, $procesoId, $usuarioId, 'Cambio creado desde un Wizard (confirmado).');
        $aporte = 'cambio';
    }
    $s = $conn->prepare('INSERT IGNORE INTO usuario_wizard_fuentes(proceso_id,accion_id,sesion_id,respuesta_id,aporte,origen_clave) VALUES (?,?,?,?,?,?)');
    $s->bind_param('iiiiss', $procesoId, $accionId, $sesionId, $respuestaId, $aporte, $origen);
    $s->execute();
    $s->close();
    $conn->query("UPDATE quiz_dinamico_sesiones SET operacion_estado='confirmada' WHERE id=" . $sesionId);
    $conn->commit();
    echo json_encode(['success' => true, 'message' => 'Guardado en Mi proceso.', 'proceso_id' => $procesoId]);
} catch (DomainException $e) {
    $conn->rollback();
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
} catch (Throwable $e) {
    $conn->rollback();
    error_log('wizard_operacion: ' . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'No se pudo guardar. Intenta de nuevo.']);
}
