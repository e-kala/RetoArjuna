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

/** Fecha AAAA-MM-DD (o NULL) y hora HH:MM (o NULL). */
$leerFecha = static function (string $campo): ?string {
    $v = trim((string)($_POST[$campo] ?? ''));
    if ($v === '') return null;
    $d = DateTime::createFromFormat('!Y-m-d', $v);
    if (!$d || $d->format('Y-m-d') !== $v) throw new RuntimeException('La fecha no es válida.');
    return $v;
};
$leerHora = static function (string $campo): ?string {
    $v = trim((string)($_POST[$campo] ?? ''));
    if ($v === '') return null;
    if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $v)) throw new RuntimeException('La hora no es válida.');
    return $v . ':00';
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

// W08: desde la vista previa de un Wizard (solo admins), «Agregar cambio» y
// «Agregar acción» se guardan como ensayo en la sesión y no tocan Mi proceso.
$ensayo = (int) ($_POST['ensayo_quiz'] ?? 0) > 0 && wizard_ensayo_permitir(true);

try {
    if ($ensayo && in_array($operacion, ['crear_proceso', 'crear_accion'], true)) {
        if ($operacion === 'crear_proceso') {
            $area = $leerArea();
            $cambio = $texto('cambio', 500);
            if ($area === '' || $cambio === '') throw new RuntimeException('Escribe el área y el cambio específico.');
            $respuesta['proceso_id'] = (int) wizard_ensayo_crear_cambio($cambio, $area)['id'];
        } else {
            $procesoId = (int) ($_POST['proceso_id'] ?? 0);
            if (!quiz_dinamico_cambio_propio($conn, $usuarioId, $procesoId)) throw new RuntimeException('No se encontró ese cambio.');
            $descripcion = $texto('descripcion', 700);
            if ($descripcion === '') throw new RuntimeException('Escribe una acción concreta.');
            $respuesta['accion_id'] = (int) wizard_ensayo_crear_accion($procesoId, $descripcion)['id'];
        }
        $respuesta['ensayo'] = true;
        $respuesta['message'] = 'Agregado solo a esta prueba: no se guarda en tu Mi proceso.';
        echo json_encode($respuesta, JSON_UNESCAPED_UNICODE);
        exit;
    }
    if ($operacion === 'crear_proceso') {
        $area = $leerArea();
        $cambio = $texto('cambio', 500);
        $motivacion = '';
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
        $contexto = $texto('contexto', 2000);
        // El estado de participación ya no está en «Editar cambio» (vive en el
        // encabezado del detalle y en acciones rápidas): si no llega, se conserva.
        $estado = isset($_POST['estado']) ? (string)$_POST['estado'] : (string)$anterior['estado'];
        if (!array_key_exists($estado, wizard_procesos_opciones('estado_todos'))) throw new RuntimeException('Estado de proceso no válido.');
        $avance = $leerOpcion('avance', 'avance');
        $conveniencia = $leerOpcion('conveniencia', 'conveniencia');
        if ($area === '' || $cambio === '') throw new RuntimeException('El área y el cambio son necesarios.');
        $stmt = $conn->prepare('UPDATE usuario_wizard_procesos SET area=?,cambio=?,contexto=?,estado=?,avance=?,conveniencia=?,confirmado_at=COALESCE(confirmado_at,NOW()),updated_at=NOW() WHERE id=? AND usuario_id=?');
        $stmt->bind_param('ssssssii', $area, $cambio, $contexto, $estado, $avance, $conveniencia, $anterior['id'], $usuarioId);
        $stmt->execute(); $stmt->close();
        $cambios = [];
        if ($anterior['cambio'] !== $cambio) $cambios[] = 'el texto del cambio';
        if ($anterior['area'] !== $area) $cambios[] = 'el área («' . $area . '»)';
        if ((string)$anterior['contexto'] !== $contexto) $cambios[] = 'el contexto';
        if ($anterior['estado'] !== $estado) $cambios[] = 'el estado del proceso (' . wizard_procesos_etiqueta('estado_todos', $estado) . ')';
        if ($anterior['avance'] !== $avance) $cambios[] = 'el avance (' . wizard_procesos_etiqueta('avance', $avance) . ')';
        if ($anterior['conveniencia'] !== $conveniencia) $cambios[] = 'la conveniencia (' . wizard_procesos_etiqueta('conveniencia', $conveniencia) . ')';
        if ($cambios) wizard_procesos_registrar($conn, (int)$anterior['id'], $usuarioId, 'Se actualizó ' . implode(', ', $cambios) . '.');
    } elseif ($operacion === 'actualizar_para_que') {
        throw new RuntimeException('Abre el Wizard desde el detalle del cambio para confirmar el para qué.');
    } elseif ($operacion === 'valor_rapido') {
        $anterior = $procesoPropio((int)($_POST['proceso_id'] ?? 0));
        $campo = (string)($_POST['campo'] ?? '');
        if (!in_array($campo, ['avance', 'conveniencia', 'estado'], true)) throw new RuntimeException('Operación no válida.');
        $valor = $campo === 'estado' ? $leerOpcion('valor', 'estado', false) : $leerOpcion('valor', $campo);
        $stmt = $conn->prepare("UPDATE usuario_wizard_procesos SET $campo=?,updated_at=NOW() WHERE id=? AND usuario_id=?");
        $stmt->bind_param('sii', $valor, $anterior['id'], $usuarioId); $stmt->execute(); $stmt->close();
        if ($anterior[$campo] !== $valor) {
            $nombres = ['avance' => 'Avance del cambio: ', 'conveniencia' => 'Conveniencia percibida: ', 'estado' => 'Estado del proceso: '];
            wizard_procesos_registrar($conn, (int)$anterior['id'], $usuarioId, $nombres[$campo] . wizard_procesos_etiqueta($campo === 'estado' ? 'estado_todos' : $campo, $valor) . '.');
            $respuesta['historial'] = ['fecha' => wizard_procesos_fecha_hora(date('Y-m-d H:i:s')), 'valor' => wizard_procesos_etiqueta($campo === 'estado' ? 'estado_todos' : $campo, $valor)];
        }
        $respuesta['etiqueta'] = wizard_procesos_etiqueta($campo === 'estado' ? 'estado_todos' : $campo, $valor);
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
        $tipo = $leerOpcion('tipo', 'accion_tipo') ?? 'tarea';
        $fecha = $leerFecha('fecha');
        $hora = $fecha ? $leerHora('hora') : null;
        // Sin fecha queda «En consideración»; con fecha, «Pendiente» (misma
        // automatización que al programar una acción existente).
        $estado = $leerOpcion('estado', 'accion_estado') ?? ($fecha ? 'pendiente' : 'en_consideracion');
        if ($fecha && $estado === 'en_consideracion') $estado = 'pendiente';
        $stmt = $conn->prepare("INSERT INTO usuario_wizard_acciones(proceso_id,descripcion,estado,efectividad,tipo,fecha,hora) VALUES(?,?,?,'sin_evaluar',?,?,?)");
        $stmt->bind_param('isssss', $proceso['id'], $descripcion, $estado, $tipo, $fecha, $hora); $stmt->execute(); $accionId=(int)$stmt->insert_id; $stmt->close();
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
        $tipo = isset($_POST['tipo']) ? $leerOpcion('tipo', 'accion_tipo', false) : (string)$anterior['tipo'];
        $fecha = array_key_exists('fecha', $_POST) ? $leerFecha('fecha') : $anterior['fecha'];
        $hora = array_key_exists('hora', $_POST) ? $leerHora('hora') : $anterior['hora'];
        if ($fecha === null) $hora = null;
        if ($descripcion === '') throw new RuntimeException('Escribe una acción concreta.');
        // Automatizaciones (wireframe Mi Proceso · Acciones): al asignar o cambiar
        // la fecha de una acción «En consideración» pasa a «Pendiente»; no toca
        // las que están En curso, Realizadas o Descartadas.
        $automatica = false;
        if ($fecha !== null && (string)$anterior['fecha'] !== (string)$fecha && $estado === 'en_consideracion' && !isset($_POST['estado'])) {
            $estado = 'pendiente';
            $automatica = true;
        }
        // Si deja de estar realizada, su efecto vuelve a «Todavía no sé».
        if ($anterior['estado'] === 'realizada' && $estado !== 'realizada' && !isset($_POST['efectividad'])) $efectividad = 'sin_evaluar';
        $stmt = $conn->prepare("UPDATE usuario_wizard_acciones SET descripcion=?,estado=?,efectividad=?,notas=?,tipo=?,fecha=?,hora=?,completada_at=CASE WHEN ?='realizada' THEN COALESCE(completada_at,NOW()) ELSE NULL END WHERE id=?");
        $stmt->bind_param('ssssssssi', $descripcion, $estado, $efectividad, $notas, $tipo, $fecha, $hora, $estado, $accionId); $stmt->execute(); $stmt->close();
        if ((string)$anterior['fecha'] !== (string)$fecha || (string)$anterior['hora'] !== (string)$hora) {
            // Elegir día y luego hora son dos guardados seguidos: una sola línea en el historial.
            $prefijo = 'Acción «' . mb_strimwidth($descripcion, 0, 60, '…') . '» programada:%';
            $stmt = $conn->prepare('DELETE FROM usuario_wizard_procesos_historial WHERE proceso_id=? AND usuario_id=? AND descripcion LIKE ? AND created_at >= NOW() - INTERVAL 2 MINUTE');
            $stmt->bind_param('iis', $anterior['proceso_id'], $usuarioId, $prefijo); $stmt->execute(); $stmt->close();
            wizard_procesos_registrar($conn, (int)$anterior['proceso_id'], $usuarioId, $fecha
                ? 'Acción «' . mb_strimwidth($descripcion, 0, 60, '…') . '» programada: ' . wizard_procesos_fecha_accion(['fecha' => $fecha, 'hora' => $hora]) . '.'
                : 'Se quitó la fecha de la acción «' . mb_strimwidth($descripcion, 0, 60, '…') . '».');
        }
        $respuesta['fecha_texto'] = wizard_procesos_fecha_accion(['fecha' => $fecha, 'hora' => $hora]);
        $respuesta['estado'] = $estado;
        $respuesta['estado_texto'] = wizard_procesos_etiqueta('accion_estado', $estado);
        $respuesta['efectividad'] = $efectividad;
        $respuesta['efecto_texto'] = wizard_procesos_etiqueta('accion_efecto', $efectividad);
        $respuesta['tipo'] = $tipo;
        $respuesta['tipo_texto'] = wizard_procesos_etiqueta('accion_tipo', $tipo);
        $respuesta['automatica'] = $automatica;
        if ($anterior['estado'] !== $estado || $anterior['efectividad'] !== $efectividad || trim((string)$anterior['notas']) !== $notas) {
            $stmt = $conn->prepare('INSERT INTO usuario_wizard_acciones_historial(accion_id,usuario_id,estado_anterior,estado_nuevo,efectividad_anterior,efectividad_nueva,notas) VALUES(?,?,?,?,?,?,?)');
            $stmt->bind_param('iisssss', $accionId, $usuarioId, $anterior['estado'], $estado, $anterior['efectividad'], $efectividad, $notas); $stmt->execute(); $stmt->close();
        }
        if ($anterior['descripcion'] !== $descripcion) {
            wizard_procesos_registrar($conn, (int)$anterior['proceso_id'], $usuarioId, 'Se reescribió la acción «' . mb_strimwidth($descripcion, 0, 80, '…') . '».');
        }
        $tocar((int)$anterior['proceso_id']);
    } elseif ($operacion === 'ideas_acciones') {
        // «Pedir ideas a Arjuna»: solo sugiere, no guarda. Límite por sesión
        // para no disparar la API sin control.
        $proceso = $procesoPropio((int)($_POST['proceso_id'] ?? 0));
        $ahora = time();
        $_SESSION['mp_ideas'] = array_values(array_filter((array)($_SESSION['mp_ideas'] ?? []), static fn($t) => $t > $ahora - 3600));
        if (count($_SESSION['mp_ideas']) >= 12) throw new RuntimeException('Ya pediste muchas ideas en la última hora. Intenta un poco más tarde.');
        $_SESSION['mp_ideas'][] = $ahora;
        $conAcciones = wizard_procesos_usuario($conn, $usuarioId);
        foreach ($conAcciones as $c) if ((int)$c['id'] === (int)$proceso['id']) { $proceso = $c; break; }
        // Un fallo pasajero de la API (límite, 5xx, tiempo de espera) se
        // reintenta una vez antes de avisar; el motivo real queda en
        // logs/errores.log (antes solo iba al log de PHP del hosting).
        $respuesta['ideas'] = null;
        for ($intento = 1; $intento <= 2 && $respuesta['ideas'] === null; $intento++) {
            try {
                $respuesta['ideas'] = wizard_procesos_sugerir_acciones($conn, $proceso);
            } catch (Throwable $e) {
                $archivoLog = defined('RA_ERROR_LOG_FILE') ? RA_ERROR_LOG_FILE : __DIR__ . '/../../logs/errores.log';
                @file_put_contents($archivoLog, '[' . date('Y-m-d H:i:s') . '] MiProceso ideas (intento ' . $intento . ', proceso ' . (int) $proceso['id'] . '): '
                    . get_class($e) . ': ' . mb_strimwidth($e->getMessage(), 0, 400, '…') . "\n", FILE_APPEND | LOCK_EX);
                if ($intento === 2) throw new RuntimeException('Arjuna no pudo generar ideas en este momento. Intenta de nuevo en un momento.');
                usleep(800000);
            }
        }
        $respuesta['message'] = '';
    } elseif ($operacion === 'crear_acciones') {
        // Ideas elegidas: se añaden todas juntas como «En consideración».
        $proceso = $procesoPropio((int)($_POST['proceso_id'] ?? 0));
        $descripciones = array_slice((array)($_POST['descripcion'] ?? []), 0, 10);
        $tipos = (array)($_POST['tipo'] ?? []);
        $n = 0;
        foreach ($descripciones as $i => $d) {
            $descripcion = mb_strimwidth(trim((string)$d), 0, 700, '…');
            if ($descripcion === '') continue;
            $tipo = ($tipos[$i] ?? '') === 'evento' ? 'evento' : 'tarea';
            $stmt = $conn->prepare("INSERT INTO usuario_wizard_acciones(proceso_id,descripcion,estado,efectividad,tipo) VALUES(?,?,'en_consideracion','sin_evaluar',?)");
            $stmt->bind_param('iss', $proceso['id'], $descripcion, $tipo); $stmt->execute(); $accionId=(int)$stmt->insert_id; $stmt->close();
            $stmt = $conn->prepare("INSERT INTO usuario_wizard_acciones_historial(accion_id,usuario_id,estado_nuevo,efectividad_nueva) VALUES(?,?,'en_consideracion','sin_evaluar')");
            $stmt->bind_param('ii', $accionId, $usuarioId); $stmt->execute(); $stmt->close();
            wizard_procesos_registrar($conn, (int)$proceso['id'], $usuarioId, 'Se añadió la acción «' . mb_strimwidth($descripcion, 0, 80, '…') . '» (idea de Arjuna).');
            $n++;
        }
        if (!$n) throw new RuntimeException('Selecciona al menos una idea.');
        $tocar((int)$proceso['id']);
        $respuesta['creadas'] = $n;
    } else {
        throw new RuntimeException('Operación no válida.');
    }
    echo json_encode($respuesta, JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    http_response_code(422);
    error_log('[MiProceso] ' . $e->getMessage());
    echo json_encode(['success' => false, 'message' => ($e instanceof RuntimeException && !($e instanceof mysqli_sql_exception)) ? $e->getMessage() : 'No se pudo guardar.'], JSON_UNESCAPED_UNICODE);
}
