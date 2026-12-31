<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/quiz_dinamico.php';
require_once __DIR__ . '/wizard_ia.php';
require_once __DIR__ . '/wizard_procesos.php';
quiz_dinamico_asegurar_esquema($conn);
header('Content-Type: application/json');

if (!is_logged_in()) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Debes iniciar sesión.']);
    exit;
}

$sesionId = (int) ($_GET['sesion_id'] ?? 0);
$preguntaId = (int) ($_GET['pregunta_id'] ?? 0);
$usuarioId = (int) $_SESSION['usuario_perfil_id'];

$stmt = $conn->prepare("SELECT quiz_id,es_preview,pregunta_actual_id,ia_paso_pendiente_json,proceso_id,accion_id,pregunta_para_que_id,sesion_base_id,config_json,(SELECT q.presentacion FROM quiz_dinamico q WHERE q.id=quiz_id) AS presentacion FROM quiz_dinamico_sesiones WHERE id = ? AND usuario_id = ? AND estado='en_progreso'");
$stmt->bind_param('ii', $sesionId, $usuarioId);
$stmt->execute();
$sesion = $stmt->get_result()->fetch_assoc();
$stmt->close();
if (!$sesion) {
    echo json_encode(['success' => false, 'message' => 'Sesión no encontrada.']);
    exit;
}
wizard_ensayo_permitir(!empty($sesion['es_preview']));
if ((int)$sesion['pregunta_actual_id'] !== $preguntaId) {
    echo json_encode(['success' => false, 'message' => 'Esta ya no es la pregunta actual.']);
    exit;
}
$valorInicial = null;
$cambio = null;
if (!empty($sesion['proceso_id'])) {
    $cambio = quiz_dinamico_cambio_propio($conn, $usuarioId, (int) $sesion['proceso_id']);
    // La vista previa (solo admins) también funciona con Wizards sin publicar.
    if (!$cambio || (empty($sesion['es_preview']) && !quiz_dinamico_acceso_cambio($conn, (int) $sesion['quiz_id'], current_user()))) {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'Este cambio o Wizard ya no está disponible.']);
        exit;
    }
    if ((int) $sesion['pregunta_para_que_id'] === $preguntaId) $valorInicial = (string) $cambio['motivacion'];
}
$confirmacion = json_decode((string)($sesion['ia_paso_pendiente_json'] ?? ''), true);
$confirmacionPendiente = null;
$enChat = in_array(wizard_presentacion_sesion($sesion['config_json'] ?? null, $sesion['presentacion'] ?? null), ['conversacion', 'hibrida'], true);
if ($confirmacion && (int)($confirmacion['pregunta_id'] ?? 0) === $preguntaId && $enChat) {
    // W03: al recargar en Chat no se repite el turno ni se acepta en silencio:
    // vuelve la misma interpretación pendiente, bajo la respuesta de la persona.
    $confirmacionPendiente = [
        'interpretacion' => (string) ($confirmacion['interpretacion'] ?? ''),
        'accion' => (string) ($confirmacion['accion'] ?? ''),
        'pregunta' => (string) ($confirmacion['pregunta'] ?? ''),
        'respuesta' => (string) (($confirmacion['texto_respuesta'] ?? '') ?: ($confirmacion['respuesta_valor'] ?? '')),
    ];
} elseif ($confirmacion && (int)($confirmacion['pregunta_id'] ?? 0) === $preguntaId) {
    // Compatibilidad con sesiones que quedaron justo en el antiguo paso
    // "Entendí": se confirman en silencio y continúan sin mostrarlo.
    $resultado = wizard_ia_confirmar_paso($conn, $sesionId, $usuarioId, false);
    if (($resultado['success'] ?? false) && ($resultado['completado'] ?? false)) {
        $resultado['ia_estado'] = wizard_ia_procesar_sesion($conn, $sesionId, $usuarioId);
    }
    echo json_encode($resultado);
    exit;
}

$stmt = $conn->prepare('SELECT * FROM quiz_dinamico_preguntas WHERE id = ? AND quiz_id = ? AND (sesion_id IS NULL OR sesion_id = ?)');
$stmt->bind_param('iii', $preguntaId, $sesion['quiz_id'], $sesionId);
$stmt->execute();
$pregunta = $stmt->get_result()->fetch_assoc();
$stmt->close();
if (!$pregunta) {
    echo json_encode(['success' => false, 'message' => 'Pregunta no encontrada.']);
    exit;
}

$stmt = $conn->prepare('SELECT id, texto FROM quiz_dinamico_opciones WHERE pregunta_id = ? ORDER BY orden, id');
$stmt->bind_param('i', $preguntaId);
$stmt->execute();
$opciones = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// «Editar mis respuestas»: precarga lo que contestó en la sesión base. El
// para qué de un cambio (valor_inicial de arriba) tiene prioridad.
$opcionesIniciales = [];
if (!empty($sesion['sesion_base_id'])) {
    $base = quiz_dinamico_respuesta_base($conn, (int) $sesion['sesion_base_id'], $pregunta, $opciones);
    if ($base) {
        if ($valorInicial === null && $base['texto'] !== null && !in_array($pregunta['tipo'], ['opcion_unica', 'opcion_multiple', 'lista'], true)) {
            $valorInicial = (string) $base['texto'];
        }
        $opcionesIniciales = $base['opciones'];
    }
}

$stmt = $conn->prepare('SELECT COUNT(*) FROM quiz_dinamico_respuestas WHERE sesion_id=?');
$stmt->bind_param('i', $sesionId);
$stmt->execute();
$puedeRegresar = (int)$stmt->get_result()->fetch_row()[0] > 0;
$stmt->close();

// «Bloque N de T»: T = preguntas base del Wizard. Antes N era el campo
// `orden`, pero las preguntas que agrega Arjuna toman MAX(orden)+1 de TODO el
// Wizard (de todas las sesiones), así que salía «Bloque 9 de 8» y crecía con
// el uso. Ahora N es la posición de la pregunta base: la que Arjuna adapta de
// una base usa la de esa base; una pregunta nueva de Arjuna se queda en el
// bloque donde va la persona y se marca como pregunta extra.
$stmt = $conn->prepare('SELECT id FROM quiz_dinamico_preguntas WHERE quiz_id = ? AND sesion_id IS NULL ORDER BY orden, id');
$stmt->bind_param('i', $sesion['quiz_id']);
$stmt->execute();
$posicionBase = [];
foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $i => $filaBase) $posicionBase[(int) $filaBase['id']] = $i + 1;
$stmt->close();
$totalBloques = count($posicionBase);
$origenPregunta = (int) ($pregunta['pregunta_origen_id'] ?: ($pregunta['sesion_id'] === null ? $pregunta['id'] : 0));
$bloque = $posicionBase[$origenPregunta] ?? 0;
$preguntaExtra = $bloque === 0;
if ($preguntaExtra) {
    $stmt = $conn->prepare('SELECT DISTINCT COALESCE(p.pregunta_origen_id, IF(p.sesion_id IS NULL, p.id, NULL)) AS base
        FROM quiz_dinamico_respuestas r JOIN quiz_dinamico_preguntas p ON p.id = r.pregunta_id WHERE r.sesion_id = ?');
    $stmt->bind_param('i', $sesionId);
    $stmt->execute();
    foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $filaResp) {
        $bloque = max($bloque, $posicionBase[(int) $filaResp['base']] ?? 0);
    }
    $stmt->close();
    $bloque = max(1, $bloque);
}
$bloque = min($bloque, max(1, $totalBloques));

// W02: sin vínculo, lo marcado como «actual» es la referencia temporal elegida.
$referencia = wizard_sesion_referencia($sesion);
$marcaCambio = (int) ($referencia['cambio_id'] ?? $sesion['proceso_id'] ?? 0);
$marcaAccion = (int) ($referencia ? ($referencia['accion_id'] ?? 0) : ($sesion['accion_id'] ?? 0));
$cambiosUsuario = null;
if ((int) ($pregunta['mostrar_cambios'] ?? 0) === 1) {
    $cambiosUsuario = [];
    foreach (wizard_procesos_usuario($conn, $usuarioId) as $c) {
        if (!in_array($c['estado'], ['activo', 'pausado'], true)) continue;
        $cambiosUsuario[] = ['id' => (int) $c['id'], 'cambio' => $c['cambio'], 'area' => $c['area'], 'actual' => (int) $c['id'] === $marcaCambio];
    }
}

// «Tus acciones»: las acciones de TODOS sus cambios activos/pausados, agrupadas por cambio.
$accionesUsuario = null;
if ((int) ($pregunta['mostrar_acciones'] ?? 0) === 1) {
    $accionesUsuario = [];
    foreach (wizard_procesos_usuario($conn, $usuarioId) as $c) {
        if (!in_array($c['estado'], ['activo', 'pausado'], true)) continue;
        $lista = [];
        foreach ($c['acciones'] as $a) {
            if ($a['estado'] === 'descartada') continue;
            $lista[] = ['id' => (int) $a['id'], 'descripcion' => (string) $a['descripcion'], 'estado' => wizard_procesos_etiqueta('accion_estado', $a['estado']),
                'actual' => (int) $a['id'] === $marcaAccion];
        }
        $accionesUsuario[] = ['cambio_id' => (int) $c['id'], 'cambio' => $c['cambio'], 'area' => $c['area'], 'actual' => (int) $c['id'] === $marcaCambio, 'acciones' => $lista];
    }
}

echo json_encode([
    'success' => true,
    'puede_regresar' => $puedeRegresar,
    'total_bloques' => $totalBloques,
    'bloque' => $bloque,
    'pregunta_extra' => $preguntaExtra,
    'pregunta' => [
        'cambios' => $cambiosUsuario,
        'confirmacion_pendiente' => $confirmacionPendiente,
        'acciones' => $accionesUsuario,
        // Cambio con el que se trabaja: se muestra fijo arriba durante todo el recorrido.
        'cambio_actual' => !empty($cambio) ? ['id' => (int) $cambio['id'], 'cambio' => (string) $cambio['cambio'], 'area' => (string) $cambio['area']] : null,
        // W02: referencia temporal (sin vínculo): se muestra aparte del cambio de trabajo.
        'referencia' => ($referencia && ($refCambio = quiz_dinamico_cambio_propio($conn, $usuarioId, $referencia['cambio_id'])))
            ? ['id' => (int) $refCambio['id'], 'cambio' => (string) $refCambio['cambio'], 'area' => (string) $refCambio['area']] : null,
        'id' => (int) $pregunta['id'],
        'tipo' => $pregunta['tipo'],
        'enunciado' => $pregunta['enunciado'],
        'valor_inicial' => $valorInicial,
        'opciones_iniciales' => $opcionesIniciales,
        'editando' => !empty($sesion['sesion_base_id']),
        'ayuda' => $pregunta['ayuda'],
        'narrar' => (int) $pregunta['narrar_pregunta'] === 1,
        'narracion_modo' => ($pregunta['narracion_modo'] ?? 'esencia') === 'literal' ? 'literal' : 'esencia',
        'solo_informativa' => (int) ($pregunta['solo_informativa'] ?? 0) === 1,
        'comparar' => !empty((json_decode((string) ($pregunta['comparar_json'] ?? ''), true) ?: [])['activa']),
        'historial' => wizard_historial_chat($conn, $sesionId, $usuarioId),
        'permite_omitir' => (int) ($pregunta['permite_omitir'] ?? 0) === 1 && in_array($pregunta['tipo'], ['texto_libre', 'texto_corto'], true),
        'es_ultima' => quiz_dinamico_siguiente_predefinida($conn, $preguntaId, null) === null,
        'orientacion' => (int) $pregunta['orientar_pregunta'] === 1 ? ($pregunta['orientacion_texto'] ?: null) : null,
        'opciones' => array_map(static fn ($o) => ['id' => (int) $o['id'], 'texto' => $o['texto']], $opciones),
    ],
]);
