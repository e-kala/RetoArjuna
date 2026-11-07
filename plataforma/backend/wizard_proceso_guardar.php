<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/wizard_procesos.php';
header('Content-Type: application/json; charset=utf-8');
requerir_csrf_json();

if (!is_logged_in()) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Debes iniciar sesión.']);
    exit;
}

$usuarioId = (int)$_SESSION['usuario_perfil_id'];
$operacion = (string)($_POST['operacion'] ?? '');
wizard_procesos_asegurar_esquema($conn);

try {
    if ($operacion === 'crear_proceso') {
        $area = mb_strimwidth(trim((string)($_POST['area'] ?? '')), 0, 180, '…');
        $cambio = mb_strimwidth(trim((string)($_POST['cambio'] ?? '')), 0, 500, '…');
        $motivacion = mb_strimwidth(trim((string)($_POST['motivacion'] ?? '')), 0, 2000, '…');
        if ($area === '' || $cambio === '') throw new RuntimeException('Escribe el área y el cambio específico.');
        $stmt = $conn->prepare("INSERT INTO usuario_wizard_procesos(usuario_id,area,cambio,motivacion,estado,confirmado_at) VALUES(?,?,?,?,'activo',NOW())");
        $stmt->bind_param('isss', $usuarioId, $area, $cambio, $motivacion); $stmt->execute(); $stmt->close();
    } elseif ($operacion === 'actualizar_proceso') {
        $procesoId = (int)($_POST['proceso_id'] ?? 0);
        $area = mb_strimwidth(trim((string)($_POST['area'] ?? '')), 0, 180, '…');
        $cambio = mb_strimwidth(trim((string)($_POST['cambio'] ?? '')), 0, 500, '…');
        $motivacion = mb_strimwidth(trim((string)($_POST['motivacion'] ?? '')), 0, 2000, '…');
        $estado = (string)($_POST['estado'] ?? 'activo');
        if (!in_array($estado, ['activo','pausado','completado','archivado'], true)) throw new RuntimeException('Estado de proceso no válido.');
        if (!$procesoId || $area === '' || $cambio === '') throw new RuntimeException('Completa el área y el cambio.');
        $stmt = $conn->prepare('UPDATE usuario_wizard_procesos SET area=?,cambio=?,motivacion=?,estado=?,confirmado_at=COALESCE(confirmado_at,NOW()) WHERE id=? AND usuario_id=?');
        $stmt->bind_param('ssssii', $area, $cambio, $motivacion, $estado, $procesoId, $usuarioId); $stmt->execute();
        if ($stmt->affected_rows < 1) {
            $comprobar = $conn->prepare('SELECT 1 FROM usuario_wizard_procesos WHERE id=? AND usuario_id=?');
            $comprobar->bind_param('ii', $procesoId, $usuarioId); $comprobar->execute();
            if (!$comprobar->get_result()->fetch_row()) throw new RuntimeException('No se encontró ese proceso.');
            $comprobar->close();
        }
        $stmt->close();
    } elseif ($operacion === 'crear_accion') {
        $procesoId = (int)($_POST['proceso_id'] ?? 0);
        $descripcion = mb_strimwidth(trim((string)($_POST['descripcion'] ?? '')), 0, 700, '…');
        if (!$procesoId || $descripcion === '') throw new RuntimeException('Escribe una acción concreta.');
        $stmt = $conn->prepare('SELECT 1 FROM usuario_wizard_procesos WHERE id=? AND usuario_id=?');
        $stmt->bind_param('ii', $procesoId, $usuarioId); $stmt->execute(); $propio=(bool)$stmt->get_result()->fetch_row(); $stmt->close();
        if (!$propio) throw new RuntimeException('No se encontró ese proceso.');
        $stmt = $conn->prepare("INSERT INTO usuario_wizard_acciones(proceso_id,descripcion,estado,efectividad) VALUES(?,?,'pendiente','sin_evaluar')");
        $stmt->bind_param('is', $procesoId, $descripcion); $stmt->execute(); $accionId=(int)$stmt->insert_id; $stmt->close();
        $stmt = $conn->prepare("INSERT INTO usuario_wizard_acciones_historial(accion_id,usuario_id,estado_nuevo,efectividad_nueva) VALUES(?,?,'pendiente','sin_evaluar')");
        $stmt->bind_param('ii', $accionId, $usuarioId); $stmt->execute(); $stmt->close();
    } elseif ($operacion === 'actualizar_accion') {
        $accionId = (int)($_POST['accion_id'] ?? 0);
        $descripcion = mb_strimwidth(trim((string)($_POST['descripcion'] ?? '')), 0, 700, '…');
        $estado = (string)($_POST['estado'] ?? 'pendiente');
        $efectividad = (string)($_POST['efectividad'] ?? 'sin_evaluar');
        $notas = mb_strimwidth(trim((string)($_POST['notas'] ?? '')), 0, 3000, '…');
        if (!in_array($estado, ['pendiente','en_progreso','realizada','descartada'], true)) throw new RuntimeException('Estado de acción no válido.');
        if (!in_array($efectividad, ['sin_evaluar','efectiva','parcial','no_efectiva'], true)) throw new RuntimeException('Evaluación no válida.');
        if (!$accionId || $descripcion === '') throw new RuntimeException('Escribe una acción concreta.');
        $stmt = $conn->prepare('SELECT a.* FROM usuario_wizard_acciones a JOIN usuario_wizard_procesos p ON p.id=a.proceso_id WHERE a.id=? AND p.usuario_id=?');
        $stmt->bind_param('ii', $accionId, $usuarioId); $stmt->execute(); $anterior=$stmt->get_result()->fetch_assoc(); $stmt->close();
        if (!$anterior) throw new RuntimeException('No se encontró esa acción.');
        $stmt = $conn->prepare("UPDATE usuario_wizard_acciones SET descripcion=?,estado=?,efectividad=?,notas=?,completada_at=CASE WHEN ?='realizada' THEN COALESCE(completada_at,NOW()) ELSE NULL END WHERE id=?");
        $stmt->bind_param('sssssi', $descripcion, $estado, $efectividad, $notas, $estado, $accionId); $stmt->execute(); $stmt->close();
        if ($anterior['estado'] !== $estado || $anterior['efectividad'] !== $efectividad || trim((string)$anterior['notas']) !== $notas) {
            $stmt = $conn->prepare('INSERT INTO usuario_wizard_acciones_historial(accion_id,usuario_id,estado_anterior,estado_nuevo,efectividad_anterior,efectividad_nueva,notas) VALUES(?,?,?,?,?,?,?)');
            $stmt->bind_param('iisssss', $accionId, $usuarioId, $anterior['estado'], $estado, $anterior['efectividad'], $efectividad, $notas); $stmt->execute(); $stmt->close();
        }
    } else {
        throw new RuntimeException('Operación no válida.');
    }
    echo json_encode(['success' => true, 'message' => 'Cambios guardados.']);
} catch (Throwable $e) {
    http_response_code(422);
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
