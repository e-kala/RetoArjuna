<?php
// Guardado de «Mi Proceso» (panel del estudiante). Cada operación verifica que
// el cambio/acción pertenezca al usuario de la sesión y deja historial.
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

$texto = static fn(string $campo, int $max) => mb_strimwidth(trim((string)($_POST[$campo] ?? '')), 0, $max, '…');

/** Área elegida: una de la lista oficial, u «Otra» con nombre propio. */
$leerArea = static function (string $prefijo = 'area') use ($texto): string {
    $opcion = trim((string)($_POST[$prefijo . '_opcion'] ?? ''));
    if ($opcion === '') return $texto($prefijo, 180);
    if ($opcion === '__otra') return $texto($prefijo . '_otra', 180);
    if (!in_array($opcion, wizard_procesos_opciones('areas'), true)) throw new RuntimeException('Elige un área de la lista o escribe una propia en «Otra».');
    return $opcion;
};

/** Valor de una dimensión ('' = sin valorar → NULL). */
$leerOpcion = static function (string $campo, string $dimension, bool $permiteVacio = true): ?string {
    $valor = trim((string)($_POST[$campo] ?? ''));
    if ($valor === '' && $permiteVacio) return null;
    if (!array_key_exists($valor, wizard_procesos_opciones($dimension))) throw new RuntimeException('Hay un valor no válido en el formulario.');
    return $valor;
};

$procesoPropio = static function (int $procesoId) use ($conn, $usuarioId): array {
    $stmt = $conn->prepare('SELECT * FROM usuario_wizard_procesos WHERE id=? AND usuario_id=?');
    $stmt->bind_param('ii', $procesoId, $usuarioId); $stmt->execute();
    $fila = $stmt->get_result()->fetch_assoc(); $stmt->close();
    if (!$fila) throw new RuntimeException('No se encontró ese cambio.');
    return $fila;
};

$tocar = static function (int $procesoId) use ($conn): void {
    // «Último cambio editado» = el que se tocó más recientemente, también por sus acciones.
    $stmt = $conn->prepare('UPDATE usuario_wizard_procesos SET updated_at=NOW() WHERE id=?');
    $stmt->bind_param('i', $procesoId); $stmt->execute(); $stmt->close();
};

$respuesta = ['success' => true, 'message' => 'Cambios guardados.'];

try {
    if ($operacion === 'crear_proceso') {
        $area = $leerArea();
        $cambio = $texto('cambio', 500);
        $motivacion = $texto('motivacion', 2000);
        if ($area === '' || $cambio === '') throw new RuntimeException('Escribe el área y el cambio específico.');
        $origen = 'Registrado en Mi Proceso';
        $stmt = $conn->prepare("INSERT INTO usuario_wizard_procesos(usuario_id,area,cambio,motivacion,estado,confirmado_at,origen) VALUES(?,?,?,?,'activo',NOW(),?)");
        $stmt->bind_param('issss', $usuarioId, $area, $cambio, $motivacion, $origen); $stmt->execute();
        $procesoId = (int)$stmt->insert_id; $stmt->close();
        wizard_procesos_registrar($conn, $procesoId, $usuarioId, 'Se registró el cambio.');
        $respuesta['proceso_id'] = $procesoId;
    } elseif ($operacion === 'actualizar_proceso') {
        $anterior = $procesoPropio((int)($_POST['proceso_id'] ?? 0));
        $area = $leerArea();
        $cambio = $texto('cambio', 500);
        $motivacion = $texto('motivacion', 2000);
        $contexto = $texto('contexto', 2000);
        $estado = (string)($_POST['estado'] ?? 'activo');
        if (!array_key_exists($estado, wizard_procesos_opciones('estado_todos'))) throw new RuntimeException('Estado de proceso no válido.');
        $avance = $leerOpcion('avance', 'avance');
        $conveniencia = $leerOpcion('conveniencia', 'conveniencia');
        if ($area === '' || $cambio === '') throw new RuntimeException('El área y el cambio son necesarios.');
        $stmt = $conn->prepare('UPDATE usuario_wizard_procesos SET area=?,cambio=?,motivacion=?,contexto=?,estado=?,avance=?,conveniencia=?,confirmado_at=COALESCE(confirmado_at,NOW()),updated_at=NOW() WHERE id=? AND usuario_id=?');
        $stmt->bind_param('sssssssii', $area, $cambio, $motivacion, $contexto, $estado, $avance, $conveniencia, $anterior['id'], $usuarioId);
        $stmt->execute(); $stmt->close();
        $cambios = [];
        if ($anterior['cambio'] !== $cambio) $cambios[] = 'el texto del cambio';
        if ($anterior['area'] !== $area) $cambios[] = 'el área («' . $area . '»)';
        if ((string)$anterior['motivacion'] !== $motivacion) $cambios[] = 'el para qué';
        if ((string)$anterior['contexto'] !== $contexto) $cambios[] = 'el contexto';
        if ($anterior['estado'] !== $estado) $cambios[] = 'el estado del proceso (' . wizard_procesos_etiqueta('estado_todos', $estado) . ')';
        if ($anterior['avance'] !== $avance) $cambios[] = 'el avance (' . wizard_procesos_etiqueta('avance', $avance) . ')';
        if ($anterior['conveniencia'] !== $conveniencia) $cambios[] = 'la conveniencia (' . wizard_procesos_etiqueta('conveniencia', $conveniencia) . ')';
        if ($cambios) wizard_procesos_registrar($conn, (int)$anterior['id'], $usuarioId, 'Se actualizó ' . implode(', ', $cambios) . '.');
    } elseif ($operacion === 'valor_rapido') {
        $anterior = $procesoPropio((int)($_POST['proceso_id'] ?? 0));
        $campo = (string)($_POST['campo'] ?? '');
        if (!in_array($campo, ['avance', 'conveniencia'], true)) throw new RuntimeException('Operación no válida.');
        $valor = $leerOpcion('valor', $campo);
        $stmt = $conn->prepare("UPDATE usuario_wizard_procesos SET $campo=?,updated_at=NOW() WHERE id=? AND usuario_id=?");
        $stmt->bind_param('sii', $valor, $anterior['id'], $usuarioId); $stmt->execute(); $stmt->close();
        if ($anterior[$campo] !== $valor) {
            wizard_procesos_registrar($conn, (int)$anterior['id'], $usuarioId, ($campo === 'avance' ? 'Avance del cambio: ' : 'Conveniencia percibida: ') . wizard_procesos_etiqueta($campo, $valor) . '.');
        }
        $respuesta['etiqueta'] = wizard_procesos_etiqueta($campo, $valor);
    } elseif ($operacion === 'actualizar_origen') {
        $anterior = $procesoPropio((int)($_POST['proceso_id'] ?? 0));
        $origenFoco = $leerOpcion('origen_foco', 'origen_foco');
        $nota = $texto('origen_foco_nota', 2000);
        $stmt = $conn->prepare('UPDATE usuario_wizard_procesos SET origen_foco=?,origen_foco_nota=?,updated_at=NOW() WHERE id=? AND usuario_id=?');
        $stmt->bind_param('ssii', $origenFoco, $nota, $anterior['id'], $usuarioId); $stmt->execute(); $stmt->close();
        wizard_procesos_registrar($conn, (int)$anterior['id'], $usuarioId, 'Se actualizó cómo llegó este cambio a tu atención.');
    } elseif ($operacion === 'valorar_area') {
        $area = $texto('area', 180);
        if ($area === '') throw new RuntimeException('Falta el área.');
        $satisfaccion = $leerOpcion('satisfaccion', 'satisfaccion');
        $clave = wizard_procesos_area_clave($area);
        $stmt = $conn->prepare('INSERT INTO usuario_wizard_areas(usuario_id,area_clave,area,satisfaccion) VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE area=VALUES(area), satisfaccion=VALUES(satisfaccion)');
        $stmt->bind_param('isss', $usuarioId, $clave, $area, $satisfaccion); $stmt->execute(); $stmt->close();
        $respuesta['etiqueta'] = wizard_procesos_etiqueta('satisfaccion', $satisfaccion);
    } elseif ($operacion === 'renombrar_area') {
        $anteriorArea = $texto('area_anterior', 180);
        $nueva = $leerArea();
        if ($anteriorArea === '' || $nueva === '') throw new RuntimeException('Escribe un nombre para el área.');
        $normal = wizard_procesos_normalizar($anteriorArea);
        $conn->begin_transaction();
        try {
            foreach (wizard_procesos_usuario($conn, $usuarioId, true) as $proceso) {
                if (wizard_procesos_normalizar((string)$proceso['area']) !== $normal) continue;
                $stmt = $conn->prepare('UPDATE usuario_wizard_procesos SET area=? WHERE id=? AND usuario_id=?');
                $stmt->bind_param('sii', $nueva, $proceso['id'], $usuarioId); $stmt->execute(); $stmt->close();
                wizard_procesos_registrar($conn, (int)$proceso['id'], $usuarioId, 'El área cambió de «' . $proceso['area'] . '» a «' . $nueva . '».');
            }
            // La valoración del área la acompaña (si la nueva no tenía una propia).
            $claveVieja = wizard_procesos_area_clave($anteriorArea);
            $claveNueva = wizard_procesos_area_clave($nueva);
            if ($claveVieja !== $claveNueva) {
                $stmt = $conn->prepare('INSERT IGNORE INTO usuario_wizard_areas(usuario_id,area_clave,area,satisfaccion) SELECT usuario_id,?,?,satisfaccion FROM usuario_wizard_areas WHERE usuario_id=? AND area_clave=?');
                $stmt->bind_param('ssis', $claveNueva, $nueva, $usuarioId, $claveVieja); $stmt->execute(); $stmt->close();
                $stmt = $conn->prepare('DELETE FROM usuario_wizard_areas WHERE usuario_id=? AND area_clave=?');
                $stmt->bind_param('is', $usuarioId, $claveVieja); $stmt->execute(); $stmt->close();
            }
            $conn->commit();
        } catch (Throwable $e) {
            $conn->rollback();
            throw $e;
        }
        $respuesta['area'] = $nueva;
    } elseif ($operacion === 'crear_accion') {
        $proceso = $procesoPropio((int)($_POST['proceso_id'] ?? 0));
        $descripcion = $texto('descripcion', 700);
        if ($descripcion === '') throw new RuntimeException('Escribe una acción concreta.');
        $estado = $leerOpcion('estado', 'accion_estado') ?? 'en_consideracion';
        $stmt = $conn->prepare("INSERT INTO usuario_wizard_acciones(proceso_id,descripcion,estado,efectividad) VALUES(?,?,?,'sin_evaluar')");
        $stmt->bind_param('iss', $proceso['id'], $descripcion, $estado); $stmt->execute(); $accionId=(int)$stmt->insert_id; $stmt->close();
        $stmt = $conn->prepare("INSERT INTO usuario_wizard_acciones_historial(accion_id,usuario_id,estado_nuevo,efectividad_nueva) VALUES(?,?,?,'sin_evaluar')");
        $stmt->bind_param('iis', $accionId, $usuarioId, $estado); $stmt->execute(); $stmt->close();
        wizard_procesos_registrar($conn, (int)$proceso['id'], $usuarioId, 'Se añadió la acción «' . mb_strimwidth($descripcion, 0, 80, '…') . '».');
        $tocar((int)$proceso['id']);
    } elseif ($operacion === 'actualizar_accion') {
        $accionId = (int)($_POST['accion_id'] ?? 0);
        $stmt = $conn->prepare('SELECT a.* FROM usuario_wizard_acciones a JOIN usuario_wizard_procesos p ON p.id=a.proceso_id WHERE a.id=? AND p.usuario_id=?');
        $stmt->bind_param('ii', $accionId, $usuarioId); $stmt->execute(); $anterior=$stmt->get_result()->fetch_assoc(); $stmt->close();
        if (!$anterior) throw new RuntimeException('No se encontró esa acción.');
        // Cada dato es opcional: la vista de detalle guarda solo el selector que cambió.
        $descripcion = isset($_POST['descripcion']) ? $texto('descripcion', 700) : (string)$anterior['descripcion'];
        $estado = isset($_POST['estado']) ? $leerOpcion('estado', 'accion_estado', false) : (string)$anterior['estado'];
        $efectividad = isset($_POST['efectividad']) ? $leerOpcion('efectividad', 'accion_efecto', false) : (string)$anterior['efectividad'];
        $notas = isset($_POST['notas']) ? $texto('notas', 3000) : trim((string)$anterior['notas']);
        if ($descripcion === '') throw new RuntimeException('Escribe una acción concreta.');
        $stmt = $conn->prepare("UPDATE usuario_wizard_acciones SET descripcion=?,estado=?,efectividad=?,notas=?,completada_at=CASE WHEN ?='realizada' THEN COALESCE(completada_at,NOW()) ELSE NULL END WHERE id=?");
        $stmt->bind_param('sssssi', $descripcion, $estado, $efectividad, $notas, $estado, $accionId); $stmt->execute(); $stmt->close();
        if ($anterior['estado'] !== $estado || $anterior['efectividad'] !== $efectividad || trim((string)$anterior['notas']) !== $notas) {
            $stmt = $conn->prepare('INSERT INTO usuario_wizard_acciones_historial(accion_id,usuario_id,estado_anterior,estado_nuevo,efectividad_anterior,efectividad_nueva,notas) VALUES(?,?,?,?,?,?,?)');
            $stmt->bind_param('iisssss', $accionId, $usuarioId, $anterior['estado'], $estado, $anterior['efectividad'], $efectividad, $notas); $stmt->execute(); $stmt->close();
        }
        if ($anterior['descripcion'] !== $descripcion) {
            wizard_procesos_registrar($conn, (int)$anterior['proceso_id'], $usuarioId, 'Se reescribió la acción «' . mb_strimwidth($descripcion, 0, 80, '…') . '».');
        }
        $tocar((int)$anterior['proceso_id']);
    } else {
        throw new RuntimeException('Operación no válida.');
    }
    echo json_encode($respuesta, JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    http_response_code(422);
    error_log('[MiProceso] ' . $e->getMessage());
    echo json_encode(['success' => false, 'message' => ($e instanceof RuntimeException && !($e instanceof mysqli_sql_exception)) ? $e->getMessage() : 'No se pudo guardar.'], JSON_UNESCAPED_UNICODE);
}
