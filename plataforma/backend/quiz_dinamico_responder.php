<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/quiz_dinamico.php';
require_once __DIR__ . '/wizard_ia.php';
quiz_dinamico_asegurar_esquema($conn);
header('Content-Type: application/json');
requerir_csrf_json();

if (!is_logged_in()) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Debes iniciar sesión.']);
    exit;
}

/**
 * Última respuesta del Wizard: contesta de inmediato y arma el resumen con IA
 * (e importa a Mi proceso) DESPUÉS de cerrar la conexión. Antes se esperaba a
 * la IA para contestar; si tardaba más de lo que aguanta la conexión, la
 * pantalla se quedaba en «Guardando tu respuesta…» aunque todo se guardara.
 * La pantalla de «¡Terminaste!» muestra «Arjuna está preparando tu resumen…»
 * y consulta backend/quiz_dinamico_estado.php hasta que termina.
 */
function quiz_dinamico_responder_y_procesar(mysqli $conn, array $respuesta, int $sesionId, int $usuarioId): void
{
    $respuesta['ia_estado'] = 'en_segundo_plano';
    $cuerpo = json_encode($respuesta);
    ignore_user_abort(true);
    @set_time_limit(300);
    // Liberar el candado de la sesión PHP: si no, la pantalla de resultado
    // (misma sesión) esperaría a que la IA termine.
    if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
    while (ob_get_level() > 0) ob_end_clean();
    header('Content-Length: ' . strlen($cuerpo));
    header('Connection: close');
    echo $cuerpo;
    flush();
    if (function_exists('fastcgi_finish_request')) fastcgi_finish_request();
    elseif (function_exists('litespeed_finish_request')) litespeed_finish_request();
    try {
        wizard_ia_procesar_sesion($conn, $sesionId, $usuarioId);
    } catch (Throwable $e) {
        error_log('Wizard: resumen en segundo plano falló (sesión ' . $sesionId . '): ' . $e->getMessage());
    }
}

$sesionId = (int) ($_POST['sesion_id'] ?? 0);
$preguntaId = (int) ($_POST['pregunta_id'] ?? 0);
$opcionId = isset($_POST['opcion_id']) && $_POST['opcion_id'] !== '' ? (int) $_POST['opcion_id'] : null;
$opcionIds = json_decode((string)($_POST['opcion_ids'] ?? '[]'), true);
$opcionIds = is_array($opcionIds) ? array_values(array_unique(array_filter(array_map('intval', $opcionIds), static fn($id) => $id > 0))) : [];
$texto = isset($_POST['texto_respuesta']) ? trim((string) $_POST['texto_respuesta']) : null;
$usuarioId = (int) $_SESSION['usuario_perfil_id'];

$stmt = $conn->prepare("SELECT s.id,s.quiz_id,s.es_preview,s.proceso_id,s.pregunta_actual_id,s.ia_estado,s.pausa_texto_hash,p.tipo,p.permite_omitir,p.solo_informativa,q.pregunta_para_que_id,q.presentacion,s.config_json
    FROM quiz_dinamico_sesiones s JOIN quiz_dinamico_preguntas p ON p.id=s.pregunta_actual_id
    JOIN quiz_dinamico q ON q.id=s.quiz_id WHERE s.id=? AND s.usuario_id=? AND s.estado='en_progreso'");
$stmt->bind_param('ii', $sesionId, $usuarioId);
$stmt->execute();
$sesion = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$sesion || (int) $sesion['pregunta_actual_id'] !== $preguntaId) {
    echo json_encode(['success' => false, 'message' => 'Esta sesión ya no coincide con la pregunta actual.']);
    exit;
}

$tipo = (string)$sesion['tipo'];
// Pregunta de opciones sin opciones (mal configurada): se responde como texto
// para que la persona pueda seguir (igual que la muestra la página).
if (in_array($tipo, ['opcion_unica','lista','opcion_multiple'], true)) {
    $stmtOp = $conn->prepare('SELECT 1 FROM quiz_dinamico_opciones WHERE pregunta_id=? LIMIT 1');
    $stmtOp->bind_param('i', $preguntaId);
    $stmtOp->execute();
    if (!$stmtOp->get_result()->fetch_row()) $tipo = 'texto_corto';
    $stmtOp->close();
}
$permiteOmitir = (int) ($sesion['permite_omitir'] ?? 0) === 1
    && in_array($tipo, ['texto_libre', 'texto_corto'], true);
$omitir = $permiteOmitir && (((int) ($_POST['omitir'] ?? 0) === 1) || wizard_respuesta_es_paso($texto));
$informativa = (int) ($sesion['solo_informativa'] ?? 0) === 1;
if ($informativa) {
    $opcionId = null;
    $opcionIds = [];
    $texto = null;
    $omitir = false;
} elseif (in_array($tipo, ['opcion_unica','lista'], true)) {
    if ($opcionId === null || quiz_dinamico_valor_respuesta($conn, $preguntaId, $opcionId, null) === '') {
        echo json_encode(['success' => false, 'message' => 'Selecciona una opción antes de continuar.']); exit;
    }
    $opcionIds = [];
    $texto = null;
} elseif ($tipo === 'opcion_multiple') {
    $seleccionadas = quiz_dinamico_opciones_seleccionadas($conn, $preguntaId, $opcionIds);
    if (!$opcionIds || count($seleccionadas) !== count($opcionIds)) {
        echo json_encode(['success' => false, 'message' => 'Selecciona al menos una opción válida.']); exit;
    }
    $opcionId = null;
    $texto = null;
} elseif ($omitir) {
    $opcionId = null;
    $opcionIds = [];
    $texto = null;
} else {
    $opcionId = null;
    $opcionIds = [];
    if ($texto === null || $texto === '') {
        echo json_encode(['success' => false, 'message' => 'Escribe una respuesta antes de continuar.']); exit;
    }
    if ($tipo === 'numero' && !is_numeric($texto)) {
        echo json_encode(['success' => false, 'message' => 'Escribe un número válido.']); exit;
    }
    if ($tipo === 'fecha') {
        $fecha = DateTimeImmutable::createFromFormat('!Y-m-d', $texto);
        if (!$fecha || $fecha->format('Y-m-d') !== $texto) {
            echo json_encode(['success' => false, 'message' => 'Selecciona una fecha válida.']); exit;
        }
    }
}

$textoNormalizado = $texto !== '' ? $texto : null;
if ($informativa) {
    $siguienteId = quiz_dinamico_responder($conn, $sesionId, $preguntaId, null, null, []);
    if ($siguienteId === null) {
        quiz_dinamico_responder_y_procesar($conn, ['success' => true, 'siguiente_pregunta_id' => null, 'completado' => true], $sesionId, $usuarioId);
        exit;
    }
    echo json_encode(['success' => true, 'siguiente_pregunta_id' => $siguienteId, 'completado' => false, 'ia_estado' => 'no_aplica']);
    exit;
}
if (!$omitir && wizard_respuesta_es_salir($textoNormalizado)) {
    echo json_encode(['success' => true, 'salir' => true]);
    exit;
}
if (!$omitir && wizard_respuesta_pide_terminar($textoNormalizado)) {
    echo json_encode(['success' => true, 'terminar' => true,
        'mensaje' => '¿Quieres terminar por hoy? Con «Salir y guardar» tu avance queda guardado y puedes retomarlo después. Si solo quieres saltar esta pregunta, escribe «paso». Si prefieres, sigue respondiendo.'], JSON_UNESCAPED_UNICODE);
    exit;
}
$seguirPausa = (int) ($_POST['pausa_continuar'] ?? 0) === 1;
if (!$omitir && $textoNormalizado && wizard_respuesta_pide_pausa($textoNormalizado)) {
    $hash = wizard_pausa_hash($textoNormalizado);
    $yaSiguio = (string) ($sesion['pausa_texto_hash'] ?? '') === $hash;
    if (!$seguirPausa && !$yaSiguio) {
        echo json_encode([
            'success' => true,
            'pausa' => true,
            'mensaje' => 'Si prefieres descansar, puedes guardar tu avance y continuar después. Si prefieres, podemos explorar lo que estás viviendo ahora mismo.',
        ]);
        exit;
    }
    if ($seguirPausa) {
        $up = $conn->prepare('UPDATE quiz_dinamico_sesiones SET pausa_texto_hash=? WHERE id=? AND usuario_id=?');
        $up->bind_param('sii', $hash, $sesionId, $usuarioId);
        $up->execute();
        $up->close();
    }
}
// Ruta del preset «para qué» (sin IA). Un cambio elegido por el menú general
// o recibido como contexto de una cadena sigue la ruta normal (con o sin IA).
// Con IA (sesión iniciada con la IA activa) el «para qué» también sigue la ruta
// normal y se confirma al terminar como operación pendiente (wizard_cadenas.php).
if (empty($sesion['es_preview']) && !empty($sesion['pregunta_para_que_id']) && ($sesion['ia_estado'] ?? 'no_aplica') === 'no_aplica') {
    if (!quiz_dinamico_acceso_cambio($conn, (int) $sesion['quiz_id'], current_user())) {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'Ya no tienes acceso a este Wizard.']);
        exit;
    }
    try {
        $confirmado = is_string($_POST['para_que_confirmado'] ?? null) ? $_POST['para_que_confirmado'] : null;
        $resultado = quiz_dinamico_responder_cambio($conn, $sesionId, $usuarioId, $preguntaId, $opcionId, $textoNormalizado, $opcionIds, $confirmado);
        if (isset($resultado['confirmar_para_que']) && $confirmado === null) {
            http_response_code(409);
            echo json_encode(['success' => false, 'message' => 'Vuelve a abrir el Wizard para confirmar tu para qué. Tus respuestas anteriores siguen guardadas.']);
            exit;
        }
        echo json_encode(['success' => true] + $resultado);
    } catch (DomainException $e) {
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
    exit;
}
if ($omitir) {
    $siguienteId = quiz_dinamico_responder($conn, $sesionId, $preguntaId, null, null, [], 1);
    if ($siguienteId === null) {
        quiz_dinamico_responder_y_procesar($conn, ['success' => true, 'siguiente_pregunta_id' => null, 'completado' => true], $sesionId, $usuarioId);
        exit;
    }
    echo json_encode(['success' => true, 'siguiente_pregunta_id' => $siguienteId, 'completado' => false, 'ia_estado' => 'no_aplica']);
    exit;
}
$pasoIa = wizard_ia_preparar_paso($conn, $sesionId, $usuarioId, $preguntaId, $opcionId, $textoNormalizado, '', $opcionIds);
if (($pasoIa['estado'] ?? '') === 'error') {
    echo json_encode(['success' => false, 'message' => $pasoIa['mensaje'] ?? 'No se pudo interpretar la respuesta.']);
    exit;
}
if (($pasoIa['estado'] ?? '') === 'pendiente') {
    $conversa = in_array(wizard_presentacion_sesion($sesion['config_json'] ?? null, $sesion['presentacion'] ?? null), ['conversacion', 'hibrida'], true);
    if ($conversa) {
        $confirmacion = $pasoIa['confirmacion'];
        echo json_encode(['success' => true, 'requiere_confirmacion' => true, 'confirmacion' => [
            'interpretacion' => $confirmacion['interpretacion'],
            'accion' => $confirmacion['accion'],
            'pregunta' => $confirmacion['pregunta'],
            'respuesta' => (string) (($confirmacion['texto_respuesta'] ?? '') ?: ($confirmacion['respuesta_valor'] ?? '')),
        ]]);
        exit;
    }
    // En formulario la orientación sigue sola: la interpretación no interrumpe.
    $resultado = wizard_ia_confirmar_paso($conn, $sesionId, $usuarioId, false);
    if (($resultado['success'] ?? false) && ($resultado['completado'] ?? false)) {
        quiz_dinamico_responder_y_procesar($conn, $resultado, $sesionId, $usuarioId);
        exit;
    }
    echo json_encode($resultado);
    exit;
}

// IA no aplicable, no configurada, con límite alcanzado o temporalmente
// indisponible: guardar la respuesta y continuar por la ruta de respaldo.
$siguienteId = quiz_dinamico_responder($conn, $sesionId, $preguntaId, $opcionId, $textoNormalizado, $opcionIds);
if ($siguienteId === null) {
    quiz_dinamico_responder_y_procesar($conn, ['success' => true, 'siguiente_pregunta_id' => null, 'completado' => true], $sesionId, $usuarioId);
    exit;
}
echo json_encode(['success' => true, 'siguiente_pregunta_id' => $siguienteId, 'completado' => false, 'ia_estado' => 'no_aplica']);
