<?php
// Editor unificado de lecciones — todo el contenido (texto, imágenes, video
// de YouTube, audio protegido, PDFs/materiales) se construye dentro de un
// solo editor (Quill), en el orden que el admin quiera, en vez de varios
// formularios/listas separadas por tipo. El quiz sigue siendo su propio
// tipo aparte (panel/admin/quiz_form.php) — no encaja en "contenido que se
// escribe y se le insertan cosas", tiene su propia estructura de preguntas.
require_once __DIR__ . '/../../backend/auth.php';
require_once __DIR__ . '/../../backend/uploads.php';
require_once __DIR__ . '/../../foro/backend/foro_helpers.php';
require_once __DIR__ . '/../../backend/preventa_notificaciones.php';
require_once __DIR__ . '/../../backend/quiz_dinamico.php';
require_once __DIR__ . '/../../backend/wizard_ubicaciones.php';
require_once __DIR__ . '/../../backend/eventos_recurrentes.php';
require_once __DIR__ . '/../../backend/leccion_instrumento.php';
require_once __DIR__ . '/../../backend/sesiones_evento.php';
require_role('admin');
require_once __DIR__ . '/../../backend/trayectoria_facilitacion.php';
trayectoria_asegurar_esquema($conn);

// Log de diagnóstico temporal — "vista previa"/"guardar borrador"/
// autoguardado dejaron de funcionar en producción sin poder reproducirse en
// local. Se registra ANTES de requerir_csrf_form() a propósito: si la
// petición nunca llega a escribirse en logs/errores.log después de
// reproducir el problema en producción, es señal de que ni siquiera está
// llegando hasta PHP (bloqueo del servidor/WAF) — si SÍ aparece esta línea
// pero nada después, el problema está en el CSRF o en el guardado mismo.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    ra_registrar_error(sprintf(
        'leccion_form.php POST recibido — accion=%s accion_publicacion=%s id=%s evento_id=%s curso_id=%s content-length=%s csrf_token_presente=%s',
        $_POST['accion'] ?? '(ninguna)',
        $_POST['accion_publicacion'] ?? '(ninguna)',
        $_POST['id'] ?? '?',
        $_POST['evento_id'] ?? ($_GET['evento_id'] ?? '?'),
        $_POST['curso_id'] ?? ($_GET['curso_id'] ?? '?'),
        $_SERVER['CONTENT_LENGTH'] ?? '?',
        isset($_POST['csrf_token']) ? 'si' : 'NO'
    ));
}

requerir_csrf_form();
quiz_dinamico_asegurar_esquema($conn);
lecciones_grabaciones_asegurar_esquema($conn);
sesiones_evento_asegurar_esquema($conn);

// Una lección pertenece a un curso O a un evento, nunca ambos (ver
// schema_lecciones_compartidas.sql).
$cursoId = (int) ($_GET['curso_id'] ?? $_POST['curso_id'] ?? 0);
$eventoId = (int) ($_GET['evento_id'] ?? $_POST['evento_id'] ?? 0);
$esEvento = $eventoId > 0;
$padreId = $esEvento ? $eventoId : $cursoId;
$id = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);

$esGrabaciones = false;
if ($esEvento) {
    $stmt = $conn->prepare('SELECT id, titulo, recurrencia_activa FROM eventos WHERE id = ?');
    $stmt->bind_param('i', $padreId);
    $stmt->execute();
    $padre = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    $volverUrl = 'lecciones.php?evento_id=' . $padreId;
    $esGrabaciones = (int) ($padre['recurrencia_activa'] ?? 0) === 1;
} else {
    $stmt = $conn->prepare('SELECT id, titulo FROM cursos WHERE id = ?');
    $stmt->bind_param('i', $padreId);
    $stmt->execute();
    $padre = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    $volverUrl = 'lecciones.php?curso_id=' . $padreId;
}
if (!$padre) {
    header('Location: ' . ($esEvento ? 'eventos.php' : 'cursos.php'));
    exit;
}
// En un evento normal (no recurrente) cada "lección" es una sesión en vivo
// con su propia fecha, horario, zona, Zoom y grabación (backend/sesiones_evento.php).
$esSesion = $esEvento && !$esGrabaciones;
$nombreElemento = $esGrabaciones ? 'grabación' : ($esSesion ? 'sesión' : 'lección');

$leccion = ['titulo' => '', 'descripcion' => '', 'tipo_contenido' => 'contenido', 'contenido_texto' => '',
            'orden' => 0, 'duracion_min' => '', 'vista_previa' => 0, 'foro_url' => '', 'estado_publicacion' => 'borrador', 'fecha_sesion' => '',
            'sesion_inicio' => null, 'sesion_fin' => null, 'sesion_zona' => PF_ZONA_ORIGEN, 'zoom_url' => '', 'grabacion_url' => '', 'grabacion_posicion' => 'final'];

if ($id) {
    $stmt = $esEvento
        ? $conn->prepare('SELECT * FROM lecciones WHERE id = ? AND evento_id = ?')
        : $conn->prepare('SELECT * FROM lecciones WHERE id = ? AND curso_id = ?');
    $stmt->bind_param('ii', $id, $padreId);
    $stmt->execute();
    $leccion = $stmt->get_result()->fetch_assoc() ?: $leccion;
    $stmt->close();
} else {
    $columna = $esEvento ? 'evento_id' : 'curso_id';
    $max = $conn->query("SELECT COALESCE(MAX(orden),0) m FROM lecciones WHERE $columna = " . $padreId)->fetch_assoc()['m'];
    $leccion['orden'] = (int) $max + 1;
}

wizard_ubicaciones_asegurar_esquema($conn);
// Cada Wizard con el curso/evento al que ya pertenece (si lo tiene): uno de
// otro curso/evento no se puede elegir aquí (hay que clonarlo).
$quizzesDinamicos = $conn->query("SELECT q.id, q.titulo, q.estado,
    (SELECT GROUP_CONCAT(DISTINCT COALESCE(CONCAT('curso:', l.curso_id), CONCAT('evento:', l.evento_id))) FROM quiz_dinamico_contenidos qc JOIN lecciones l ON l.id=qc.contenido_id WHERE qc.quiz_id=q.id AND qc.tipo_contenido='leccion') AS padres
    FROM quiz_dinamico q ORDER BY q.titulo")->fetch_all(MYSQLI_ASSOC);
$clavePadreLeccion = ($cursoId ? 'curso:' . $cursoId : 'evento:' . $eventoId);
$quizzesDinamicosVinculados = [];
if ($id) {
    $stmt = $conn->prepare("SELECT quiz_id FROM quiz_dinamico_contenidos WHERE tipo_contenido = 'leccion' AND contenido_id = ?");
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $quizzesDinamicosVinculados = array_map('intval', array_column($stmt->get_result()->fetch_all(MYSQLI_ASSOC), 'quiz_id'));
    $stmt->close();
}

// Instrumento interactivo: se carga para el constructor y se valida antes de
// tocar la lección, para que un JSON inválido no deje la lección a medias.
leccion_instrumento_asegurar_esquema($conn);
$instrumentoActual = $id ? leccion_instrumento_obtener_por_leccion($conn, $id) : null;
// Se carga SIEMPRE el documento guardado, también si está desactivado: antes
// un instrumento desactivado aparecía vacío en el constructor y, al volver a
// activarlo y guardar, se reemplazaba por uno vacío.
$instrumentoJsonInicial = $instrumentoActual
    ? json_encode($instrumentoActual['documento'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
    : '';
$instrumentoActivoInicial = $instrumentoActual && $instrumentoActual['activo'];

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['accion'] ?? '') !== 'eliminar_leccion') {
    $esAjax = es_peticion_ajax();
    $titulo = trim($_POST['titulo'] ?? '');
    $descripcion = trim($_POST['descripcion'] ?? '');
    $tipo = ($_POST['tipo_contenido'] ?? 'contenido') === 'quiz' ? 'quiz' : 'contenido';
    $contenidoTexto = trim($_POST['contenido_texto'] ?? '');
    // El editor Quill vacío manda "<p><br></p>" en vez de una cadena vacía
    // — se normaliza para no guardar ese HTML como si fuera contenido real.
    if (trim(str_replace(['<p><br></p>', '<p><br/></p>'], '', $contenidoTexto)) === '') {
        $contenidoTexto = '';
    }
    // Una grabación no tiene campo "Orden" en el formulario (se oculta, ver
    // más abajo) — su valor se calcula aquí, nunca viene del POST, para no
    // depender de que el navegador mande un campo que ni siquiera se ve.
    if ($esGrabaciones) {
        if ($id) {
            $orden = (int) $leccion['orden'];
        } else {
            $columnaOrden = $esEvento ? 'evento_id' : 'curso_id';
            $orden = (int) $conn->query("SELECT COALESCE(MAX(orden),0)+1 m FROM lecciones WHERE $columnaOrden = $padreId")->fetch_assoc()['m'];
        }
    } else {
        $orden = (int) ($_POST['orden'] ?? 0);
    }
    $duracion = $_POST['duracion_min'] !== '' ? (int) $_POST['duracion_min'] : null;
    $vistaPrevia = isset($_POST['vista_previa']) ? 1 : 0;
    $foroUrl = trim($_POST['foro_url'] ?? '');
    $fechaSesion = $esGrabaciones && trim($_POST['fecha_sesion'] ?? '') !== '' ? trim($_POST['fecha_sesion']) : null;

    // Sesión en vivo: fecha + horas en la zona elegida, guardadas en hora de
    // CDMX. La duración se calcula sola a partir del inicio y el fin.
    $sesionZona = sesiones_zona_valida((string) ($_POST['sesion_zona'] ?? PF_ZONA_ORIGEN));
    $sesionInicio = $sesionFin = null;
    $zoomUrl = $grabacionUrl = '';
    $grabacionPosicion = (string) ($_POST['grabacion_posicion'] ?? 'final');
    if (!isset(sesiones_grabacion_posiciones()[$grabacionPosicion])) $grabacionPosicion = 'final';
    if ($esSesion) {
        $sesionFecha = trim((string) ($_POST['sesion_fecha'] ?? ''));
        $sesionInicio = sesiones_a_origen($sesionFecha, trim((string) ($_POST['sesion_hora_inicio'] ?? '')), $sesionZona);
        $sesionFin = $sesionInicio ? sesiones_a_origen($sesionFecha, trim((string) ($_POST['sesion_hora_fin'] ?? '')), $sesionZona) : null;
        // Termina después de medianoche (p. ej. 23:00 → 00:30): es al día siguiente.
        if ($sesionInicio && $sesionFin && strtotime($sesionFin) <= strtotime($sesionInicio)) {
            $sesionFin = date('Y-m-d H:i:s', strtotime($sesionFin . ' +1 day'));
        }
        if ($sesionInicio && $sesionFin) $duracion = (int) round((strtotime($sesionFin) - strtotime($sesionInicio)) / 60);
        if ($sesionInicio) $fechaSesion = substr($sesionInicio, 0, 10);
        $zoomUrl = trim((string) ($_POST['zoom_url'] ?? ''));
        $grabacionUrl = trim((string) ($_POST['grabacion_url'] ?? ''));
        foreach (['zoomUrl', 'grabacionUrl'] as $campoUrl) {
            if ($$campoUrl !== '' && !preg_match('~^https?://~i', $$campoUrl)) $$campoUrl = 'https://' . $$campoUrl;
        }
    }

    // "Guardar borrador" / "Guardar" (publicar) / "Vista previa" (guarda sin
    // tocar el estado de publicación que ya tenía) — ver el JS de los 3
    // botones, cada uno fija este campo antes de enviar.
    $accionPublicacion = $_POST['accion_publicacion'] ?? 'publicar';
    if ($accionPublicacion === 'borrador') {
        $estadoPublicacion = 'borrador';
    } elseif ($accionPublicacion === 'publicar') {
        $estadoPublicacion = 'publicado';
    } else {
        $estadoPublicacion = $leccion['estado_publicacion'] ?? 'borrador';
    }
    $sePublicaPorPrimeraVez = $estadoPublicacion === 'publicado'
        && ($leccion['estado_publicacion'] ?? 'borrador') !== 'publicado';

    $instrumentoJsonPost = trim((string) ($_POST['instrumento_json'] ?? ''));
    $errorInstrumento = null;
    try {
        if ($instrumentoJsonPost !== '') leccion_instrumento_normalizar($instrumentoJsonPost);
    } catch (RuntimeException $e) {
        $errorInstrumento = $e->getMessage();
    }

    if ($titulo === '') {
        $error = 'El título es obligatorio.';
    } elseif ($errorInstrumento !== null) {
        $error = 'Instrumento interactivo: ' . $errorInstrumento;
    } else {
        if ($id) {
            $stmt = $esEvento
                ? $conn->prepare('UPDATE lecciones SET titulo=?, descripcion=?, tipo_contenido=?, contenido_texto=?, orden=?, duracion_min=?, vista_previa=?, foro_url=?, estado_publicacion=?, fecha_sesion=? WHERE id=? AND evento_id=?')
                : $conn->prepare('UPDATE lecciones SET titulo=?, descripcion=?, tipo_contenido=?, contenido_texto=?, orden=?, duracion_min=?, vista_previa=?, foro_url=?, estado_publicacion=? WHERE id=? AND curso_id=?');
            if ($esEvento) {
                $stmt->bind_param('ssssiiisssii', $titulo, $descripcion, $tipo, $contenidoTexto, $orden, $duracion, $vistaPrevia, $foroUrl, $estadoPublicacion, $fechaSesion, $id, $padreId);
            } else {
                $stmt->bind_param('ssssiiissii', $titulo, $descripcion, $tipo, $contenidoTexto, $orden, $duracion, $vistaPrevia, $foroUrl, $estadoPublicacion, $id, $padreId);
            }
        } else {
            $stmt = $esEvento
                ? $conn->prepare('INSERT INTO lecciones (evento_id, titulo, descripcion, tipo_contenido, contenido_texto, orden, duracion_min, vista_previa, foro_url, estado_publicacion, fecha_sesion) VALUES (?,?,?,?,?,?,?,?,?,?,?)')
                : $conn->prepare('INSERT INTO lecciones (curso_id, titulo, descripcion, tipo_contenido, contenido_texto, orden, duracion_min, vista_previa, foro_url, estado_publicacion) VALUES (?,?,?,?,?,?,?,?,?,?)');
            if ($esEvento) {
                $stmt->bind_param('issssiiisss', $padreId, $titulo, $descripcion, $tipo, $contenidoTexto, $orden, $duracion, $vistaPrevia, $foroUrl, $estadoPublicacion, $fechaSesion);
            } else {
                $stmt->bind_param('issssiiiss', $padreId, $titulo, $descripcion, $tipo, $contenidoTexto, $orden, $duracion, $vistaPrevia, $foroUrl, $estadoPublicacion);
            }
        }
        if ($stmt->execute()) {
            $esNuevaLeccion = !$id;
            $leccionId = $id ?: $stmt->insert_id;
            $stmt->close();

            if ($esSesion) {
                $stmtSesion = $conn->prepare('UPDATE lecciones SET sesion_inicio=?, sesion_fin=?, sesion_zona=?, zoom_url=?, grabacion_url=?, grabacion_posicion=? WHERE id=? AND evento_id=?');
                $zoomGuardar = $zoomUrl !== '' ? $zoomUrl : null;
                $grabacionGuardar = $grabacionUrl !== '' ? $grabacionUrl : null;
                $stmtSesion->bind_param('ssssssii', $sesionInicio, $sesionFin, $sesionZona, $zoomGuardar, $grabacionGuardar, $grabacionPosicion, $leccionId, $padreId);
                $stmtSesion->execute();
                $stmtSesion->close();
            }

            // Trayectoria de facilitación: ¿esta lección es un reto obligatorio y qué evidencia pide?
            if (array_key_exists('reto_trayectoria', $_POST)) {
                $retoTray = (string) $_POST['reto_trayectoria'];
                if (!isset(TRAYECTORIA_RETOS[$retoTray])) $retoTray = 'no';
                $stmtReto = $conn->prepare('UPDATE lecciones SET reto_trayectoria=? WHERE id=?');
                $stmtReto->bind_param('si', $retoTray, $leccionId);
                $stmtReto->execute();
                $stmtReto->close();
            }

            // Un solo Wizard vigente por lección/sesión (3a Actualización).
            // Cambiarlo por otro es una sustitución explícita: se registra y
            // quien ya había empezado el anterior puede terminarlo.
            $avisoWizard = null;
            if (array_key_exists('quiz_dinamico_id', $_POST)) {
                $quizElegido = (int) $_POST['quiz_dinamico_id'];
                $vigenteActual = wizard_vigente_de_leccion($conn, (int) $leccionId);
                if ($quizElegido === 0) {
                    if ($vigenteActual) wizard_desvincular($conn, (int) $vigenteActual['id'], (int) $leccionId);
                } elseif (!$vigenteActual || (int) $vigenteActual['id'] !== $quizElegido) {
                    $resultadoWizard = wizard_vincular($conn, $quizElegido, (int) $leccionId, true, (int) ($_SESSION['usuario_perfil_id'] ?? 0) ?: null);
                    if (!$resultadoWizard['ok']) $avisoWizard = $resultadoWizard['mensaje'];
                }
            }

            // El instrumento se guarda con la lección. Desactivado (instrumento_activo=0)
            // conserva el documento; vacío = desactivado, sin borrar respuestas.
            try {
                leccion_instrumento_guardar_admin($conn, $leccionId, $instrumentoJsonPost, ($_POST['instrumento_activo'] ?? '1') !== '0');
                // Clasificación pedagógica y funciones del instrumento (3a Actualización).
                if (array_key_exists('instr_objetivo', $_POST)) {
                    leccion_instrumento_guardar_clasificacion($conn, (int) $leccionId,
                        trim((string) $_POST['instr_objetivo']) ?: null, trim((string) ($_POST['instr_criterio'] ?? '')) ?: null, (string) ($_POST['instr_metodo'] ?? 'pendiente'));
                    $instrGuardado = leccion_instrumento_obtener_por_leccion($conn, (int) $leccionId);
                    if ($instrGuardado && array_key_exists('instr_funcion_principal', $_POST)) {
                        require_once __DIR__ . '/../../backend/wizard_funciones.php';
                        recurso_funciones_guardar($conn, 'instrumento', (int) $instrGuardado['id'], (int) ($_POST['instr_funcion_principal'] ?? 0) ?: null, (array) ($_POST['instr_funcion_secundarias'] ?? []));
                    }
                }
            } catch (Throwable $e) {
                ra_registrar_error('leccion_form.php: no se pudo guardar el instrumento — ' . $e->getMessage(), __FILE__, __LINE__);
            }

            // Tema "ancla" de la lección en el foro — ver la misma nota junto
            // al INSERT de cursos/eventos en contenido_form.php.
            if ($esNuevaLeccion) {
                foro_crear_tema_ancla($esEvento ? null : $padreId, $esEvento ? $padreId : null, $leccionId, $titulo, (int) current_user()['id']);
            }

            // En cursos vendidos en preventa, el paso borrador -> publicado
            // avisa automáticamente a quienes precompraron. Editar y volver
            // a guardar una lección ya publicada no reenvía el aviso.
            $preventaNotificados = 0;
            if (!$esEvento && $sePublicaPorPrimeraVez) {
                $preventaNotificados = preventa_notificar_leccion_publicada($padreId, $leccionId, (string) $padre['titulo'], $titulo);
            }

            // Los audios protegidos se suben DESDE el editor (ver
            // backend/leccion_audio_embed_subir.php) antes incluso de que
            // exista la lección — nacen con leccion_id NULL. Aquí se
            // reclaman los que quedaron referenciados en el contenido final
            // (data-audio-id="N") y se liberan (borran el archivo también)
            // los que ya estaban ligados a esta lección pero el admin quitó
            // del texto — para no dejar audios protegidos huérfanos sin
            // dueño ni archivos sueltos en el servidor.
            preg_match_all('/data-audio-id="(\d+)"/', $contenidoTexto, $coincidencias);
            $idsReferenciados = array_values(array_unique(array_map('intval', $coincidencias[1])));

            if ($idsReferenciados) {
                $placeholders = implode(',', array_fill(0, count($idsReferenciados), '?'));
                $tipos = str_repeat('i', count($idsReferenciados));
                $stmt2 = $conn->prepare("UPDATE leccion_audios SET leccion_id = ? WHERE id IN ($placeholders) AND leccion_id IS NULL");
                $stmt2->bind_param('i' . $tipos, $leccionId, ...$idsReferenciados);
                $stmt2->execute();
                $stmt2->close();

                $stmtSel = $conn->prepare("SELECT id, ruta_archivo FROM leccion_audios WHERE leccion_id = ? AND id NOT IN ($placeholders)");
                $stmtSel->bind_param('i' . $tipos, $leccionId, ...$idsReferenciados);
            } else {
                $stmtSel = $conn->prepare('SELECT id, ruta_archivo FROM leccion_audios WHERE leccion_id = ?');
                $stmtSel->bind_param('i', $leccionId);
            }
            $stmtSel->execute();
            $huerfanos = $stmtSel->get_result()->fetch_all(MYSQLI_ASSOC);
            $stmtSel->close();
            foreach ($huerfanos as $h) {
                $rutaFisica = __DIR__ . '/../../' . $h['ruta_archivo'];
                if (is_file($rutaFisica)) {
                    @unlink($rutaFisica);
                }
            }
            if ($huerfanos) {
                $conn->query('DELETE FROM leccion_audios WHERE id IN (' . implode(',', array_column($huerfanos, 'id')) . ')');
            }

            ra_registrar_error(sprintf(
                'leccion_form.php guardado OK — leccion_id=%d accion_publicacion=%s estado_publicacion=%s',
                $leccionId,
                $accionPublicacion,
                $estadoPublicacion
            ));

            if ($esAjax) {
                // "Guardar borrador" y el autoguardado se quedan en el editor
                // (sin redirect) para poder seguir editando; solo "Guardar y
                // publicar" regresa al listado, como antes.
                $respuesta = ['success' => true, 'leccion_id' => $leccionId, 'estado_publicacion' => $estadoPublicacion, 'preventa_notificados' => $preventaNotificados];
                if ($avisoWizard !== null) {
                    // La lección sí se guardó; el Wizard elegido no. Se queda en
                    // el editor y el aviso se muestra arriba al recargar.
                    $_SESSION['aviso_wizard_leccion'] = $avisoWizard;
                    $respuesta['aviso_wizard'] = $avisoWizard;
                    if ($accionPublicacion === 'publicar') $respuesta['redirect'] = 'leccion_form.php?' . ($esEvento ? 'evento_id' : 'curso_id') . '=' . $padreId . '&id=' . $leccionId;
                } elseif ($accionPublicacion === 'publicar') {
                    $respuesta['redirect'] = $volverUrl;
                }
                echo json_encode($respuesta);
                exit;
            }
            header('Location: ' . $volverUrl);
            exit;
        }
        // Antes se asumía a ciegas "orden repetido" — se registra el error
        // real de MySQL para no seguir adivinando la causa.
        ra_registrar_error('leccion_form.php: $stmt->execute() falló — ' . $stmt->error, __FILE__, __LINE__);
        $error = '¿El orden ya está usado en ' . ($esEvento ? 'este evento' : 'este curso') . '?';
        $stmt->close();
    }
    if ($esAjax && $error !== '') {
        ra_registrar_error('leccion_form.php respondiendo error al cliente: ' . $error);
        echo json_encode(['success' => false, 'mensaje' => $error]);
        exit;
    }
}

$pageTitle = ($id ? 'Editar ' : 'Nueva ') . $nombreElemento;
$sesionZonaActual = sesiones_zona_valida((string) ($leccion['sesion_zona'] ?: PF_ZONA_ORIGEN));
$sesionIni = sesiones_desde_origen($leccion['sesion_inicio'] ?? null, $sesionZonaActual);
$sesionFinCampos = sesiones_desde_origen($leccion['sesion_fin'] ?? null, $sesionZonaActual);
include __DIR__ . '/_header.php';
?>
<h1 class="h4 mb-3"><?= htmlspecialchars($pageTitle) ?> — <?= htmlspecialchars($padre['titulo']) ?></h1>
<?php if (!empty($_SESSION['aviso_wizard_leccion'])): ?><div class="alert alert-warning">La <?= $nombreElemento ?> se guardó, pero el Wizard no se cambió: <?= htmlspecialchars($_SESSION['aviso_wizard_leccion']) ?></div><?php unset($_SESSION['aviso_wizard_leccion']); endif; ?>
<?php if ($error): ?><div class="alert alert-danger"><?= htmlspecialchars($error) ?></div><?php endif; ?>
<form method="post" class="row g-3" data-ajax-form id="formLeccion">
  <?= csrf_field() ?>
  <input type="hidden" name="<?= $esEvento ? 'evento_id' : 'curso_id' ?>" value="<?= $padreId ?>">
  <input type="hidden" name="id" id="leccionIdOculto" value="<?= (int) $id ?>">
  <input type="hidden" name="accion_publicacion" id="accionPublicacion" value="publicar">
  <div class="col-md-8"><label class="form-label">Título<?= $esSesion ? ' de la sesión' : '' ?></label><input class="form-control" name="titulo" value="<?= htmlspecialchars($leccion['titulo']) ?>" required></div>
  <?php if ($esGrabaciones): ?>
    <div class="col-md-4"><label class="form-label">Fecha de la sesión</label><input type="date" class="form-control" name="fecha_sesion" value="<?= htmlspecialchars((string) $leccion['fecha_sesion']) ?>"></div>
  <?php else: ?>
    <div class="col-md-4"><label class="form-label">Orden</label><input type="number" class="form-control" name="orden" value="<?= (int) $leccion['orden'] ?>"></div>
  <?php endif; ?>
  <div class="col-12"><label class="form-label">Descripción breve</label><textarea class="form-control" name="descripcion" rows="2"><?= htmlspecialchars((string) $leccion['descripcion']) ?></textarea></div>
  <?php if ($esSesion): ?>
    <div class="col-12">
      <div class="rounded-3 p-3" style="background:#fdf3e4;">
        <div class="row g-3">
          <div class="col-md-4 col-12"><label class="form-label fw-semibold" for="sesionFecha"><i class="bi bi-calendar3 me-1"></i>Fecha</label><input type="date" class="form-control" name="sesion_fecha" id="sesionFecha" value="<?= htmlspecialchars($sesionIni['fecha']) ?>"></div>
          <div class="col-md-4 col-6"><label class="form-label fw-semibold" for="sesionHoraInicio"><i class="bi bi-clock me-1"></i>Hora inicio</label><input type="time" class="form-control" name="sesion_hora_inicio" id="sesionHoraInicio" value="<?= htmlspecialchars($sesionIni['hora']) ?>"></div>
          <div class="col-md-4 col-6"><label class="form-label fw-semibold" for="sesionHoraFin"><i class="bi bi-clock-history me-1"></i>Hora fin</label><input type="time" class="form-control" name="sesion_hora_fin" id="sesionHoraFin" value="<?= htmlspecialchars($sesionFinCampos['hora']) ?>"></div>
          <div class="col-md-8 col-12"><label class="form-label fw-semibold" for="sesionZona"><i class="bi bi-globe2 me-1"></i>Zona horaria</label>
            <select class="form-select" name="sesion_zona" id="sesionZona">
              <?php foreach (sesiones_zonas() as $zonaId => $zonaNombre): ?>
                <option value="<?= htmlspecialchars($zonaId) ?>" <?= $zonaId === $sesionZonaActual ? 'selected' : '' ?>><?= htmlspecialchars(sesiones_zona_etiqueta($zonaId, $sesionIni['fecha'] ?: null)) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
        </div>
        <div class="form-text mt-2" id="sesionResumen">Cada participante verá la sesión convertida a su propia hora local.</div>
      </div>
    </div>
    <div class="col-md-8">
      <label class="form-label" for="zoomUrl">Enlace de Zoom (opcional)</label>
      <input type="url" class="form-control" name="zoom_url" id="zoomUrl" value="<?= htmlspecialchars((string) $leccion['zoom_url']) ?>" placeholder="https://us06web.zoom.us/j/...">
      <div class="form-text">Úsalo solo si esta sesión usa un enlace distinto al del evento. Solo lo ven quienes están inscritos.</div>
    </div>
    <div class="col-md-4">
      <label class="form-label" for="duracionMin">Duración (min)</label>
      <input type="number" class="form-control" name="duracion_min" id="duracionMin" value="<?= htmlspecialchars((string) $leccion['duracion_min']) ?>" readonly>
      <div class="form-text">Se calcula sola con la hora de inicio y de fin.</div>
    </div>
    <div class="col-12">
      <label class="form-label" for="grabacionUrl"><i class="bi bi-play-btn me-1"></i>Grabación de la sesión</label>
      <input type="url" class="form-control" name="grabacion_url" id="grabacionUrl" value="<?= htmlspecialchars((string) $leccion['grabacion_url']) ?>" placeholder="https://youtu.be/... · https://vimeo.com/... · https://drive.google.com/file/d/...">
      <div class="form-text">Pega aquí el enlace cuando la grabación esté lista (YouTube oculto, Vimeo o Google Drive compartido). Aparece en el bloque «Grabación de esta sesión» que ven los participantes; mientras esté vacío, ahí dice «Aún no disponible».</div>
    </div>
    <div class="col-md-6">
      <label class="form-label" for="grabacionPosicion">¿Dónde se muestra la grabación?</label>
      <select class="form-select" name="grabacion_posicion" id="grabacionPosicion">
        <?php foreach (sesiones_grabacion_posiciones() as $valorPos => $etiquetaPos): ?>
          <option value="<?= $valorPos ?>" <?= ($leccion['grabacion_posicion'] ?? 'final') === $valorPos ? 'selected' : '' ?>><?= htmlspecialchars($etiquetaPos) ?></option>
        <?php endforeach; ?>
      </select>
      <div class="form-text">Con la tercera opción escribe <code>[grabacion]</code> en una línea sola del contenido, en el lugar exacto donde quieres el video. Si no lo encuentra, la grabación se muestra al final.</div>
    </div>
  <?php endif; ?>
  <div class="col-md-4">
    <label class="form-label">Tipo</label>
    <select class="form-select" name="tipo_contenido" id="tipoContenido">
      <option value="contenido" <?= $leccion['tipo_contenido'] === 'contenido' ? 'selected' : '' ?>>Contenido (texto, video, audio, etc.)</option>
      <option value="quiz" <?= $leccion['tipo_contenido'] === 'quiz' ? 'selected' : '' ?>>Quiz</option>
    </select>
  </div>
  <?php if (!$esSesion): ?>
  <div class="col-md-4"><label class="form-label">Duración (min)</label><input type="number" class="form-control" name="duracion_min" value="<?= htmlspecialchars((string) $leccion['duracion_min']) ?>"></div>
  <?php endif; ?>
  <div class="col-md-4 form-check form-switch mt-4">
    <input type="checkbox" class="form-check-input" role="switch" name="vista_previa" id="vista_previa" <?= (int) $leccion['vista_previa'] === 1 ? 'checked' : '' ?>>
    <label class="form-check-label" for="vista_previa">Vista previa gratuita (demo)</label>
  </div>
  <?php
  $foroFieldId = 'leccion';
  $foroFieldValor = (string) $leccion['foro_url'];
  include __DIR__ . '/_foro_link_field.php';
  ?>

  <div class="col-12" id="wrapperEditorContenido">
    <label class="form-label"><?= $esSesion ? 'Contenido de la sesión' : 'Contenido (solo si el tipo es "Contenido")' ?></label>
    <div id="editorContenidoTexto" style="background:#fff;height:400px;"></div>
    <textarea name="contenido_texto" id="contenidoTextoOculta" class="d-none"></textarea>
    <div class="form-text">
      Usa la barra del editor para insertar imágenes, video de YouTube (🎬), audio protegido (🔊 — solo lo reproduce quien
      esté inscrito o sea vista previa), archivos adjuntos como PDF (📎) y secciones colapsables (▾ — Shift+Enter o Enter
      en una línea vacía sale de la sección; Enter al final del título crea el contenido), en el punto exacto donde quieras que aparezcan.
      Con ☑ insertas un <b>colapsable con check</b>: cada participante puede marcarlo como «Ya lo revisé» cuando sienta que aprendió ese recurso.
    </div>
  </div>

  <?php if ($id && $leccion['tipo_contenido'] === 'quiz'): ?>
    <div class="col-12">
      <p class="text-muted small mb-0">Las preguntas de este quiz se gestionan aparte. <a href="quiz_form.php?leccion_id=<?= (int) $id ?>">Gestionar preguntas</a>.</p>
    </div>
  <?php endif; ?>

  <div class="col-md-8">
    <label class="form-label" for="retoTrayectoria">Trayectoria de facilitación</label>
    <select class="form-select" name="reto_trayectoria" id="retoTrayectoria">
      <?php foreach (TRAYECTORIA_RETOS as $valorReto => $etiquetaReto): ?>
        <option value="<?= $valorReto ?>" <?= ($leccion['reto_trayectoria'] ?? 'no') === $valorReto ? 'selected' : '' ?>><?= htmlspecialchars($etiquetaReto) ?></option>
      <?php endforeach; ?>
    </select>
    <div class="form-text">Solo cuenta si este curso/evento tiene la trayectoria habilitada (Admin → Trayectoria de facilitación). «Resultado validado» pide objetivo, criterio y resultado «Logrado» en el Wizard o instrumento de esta <?= $nombreElemento ?>.</div>
  </div>

  <div class="col-12">
    <details class="pf-editor-collapsible">
      <summary><strong>🧭 Wizards</strong><span>El Wizard vigente de esta <?= $nombreElemento ?> (uno por ubicación)</span></summary>
      <div class="p-3">
        <?php $vigenteLeccionId = $quizzesDinamicosVinculados ? (int) end($quizzesDinamicosVinculados) : 0; ?>
        <label class="form-label" for="quizDinamicoVigente">Wizard vigente de esta <?= $nombreElemento ?></label>
        <select class="form-select mb-2" name="quiz_dinamico_id" id="quizDinamicoVigente" data-vigente-inicial="<?= $vigenteLeccionId ?>">
          <option value="0">— Sin Wizard —</option>
          <?php foreach ($quizzesDinamicos as $quizDinamico):
            $padresQuiz = array_filter(explode(',', (string) $quizDinamico['padres']));
            $deOtro = $padresQuiz && !in_array($clavePadreLeccion, $padresQuiz, true); ?>
            <option value="<?= (int) $quizDinamico['id'] ?>" <?= (int) $quizDinamico['id'] === $vigenteLeccionId ? 'selected' : '' ?> <?= $deOtro && (int) $quizDinamico['id'] !== $vigenteLeccionId ? 'disabled' : '' ?>>ID <?= (int) $quizDinamico['id'] ?> · <?= htmlspecialchars($quizDinamico['titulo']) ?> (<?= htmlspecialchars($quizDinamico['estado']) ?>)<?= $deOtro ? ' — ya pertenece a otro curso/evento' : '' ?></option>
          <?php endforeach; ?>
        </select>
        <div class="form-text mb-2" id="quizDinamicoAviso">Una lección o sesión tiene un solo Wizard vigente; puede convivir con el instrumento interactivo. Un Wizard de otro curso o evento se clona primero (recibe un ID nuevo). Si cambias el vigente por otro, quien ya había empezado el anterior lo puede terminar; las respuestas nunca pasan al nuevo.</div>
        <?php if (!$quizzesDinamicos): ?><p class="text-muted mb-0">Aún no hay wizards creados.</p><?php endif; ?>
        <div class="d-flex gap-2 flex-wrap">
          <a href="quiz_dinamico_form.php" target="_blank" class="btn btn-sm btn-outline-primary">+ Crear wizard</a>
          <a href="quiz_dinamico.php" target="_blank" class="btn btn-sm btn-outline-secondary">Abrir módulo de Wizards (clonar, vincular, sustituir)</a>
        </div>
      </div>
    </details>
  </div>

  <div class="col-12">
    <details class="pf-editor-collapsible" id="seccionInstrumento"<?= $instrumentoActual ? ' open' : '' ?>>
      <summary><strong>🧩 Instrumento interactivo</strong><span>Recorrido por páginas con preguntas, listas, condiciones e imagen de fondo</span></summary>
      <div class="p-3">
        <p class="small text-muted mb-3"><?= $esSesion ? 'El participante' : 'El estudiante' ?> responde paso a paso dentro de la <?= $nombreElemento ?> y su avance se guarda solo. Las condiciones solo pueden apuntar a preguntas anteriores, y las variables {{nombre}} solo pueden usarse en páginas posteriores a la que las define.</p>
        <?php if ($instrumentoActivoInicial && $leccion['estado_publicacion'] === 'publicado' && $leccion['tipo_contenido'] !== 'quiz'): ?>
          <a class="btn btn-sm btn-outline-secondary mb-3" href="<?= htmlspecialchars(leccion_instrumento_url($id), ENT_QUOTES) ?>">Liga directa al Wizard</a>
        <?php endif; ?>
        <div id="instrumentoBuilder" data-endpoint-imagen="../../backend/leccion_instrumento_imagen.php" data-endpoint-narracion="../../backend/leccion_instrumento_narracion.php" data-csrf="<?= htmlspecialchars(csrf_token(), ENT_QUOTES) ?>" data-imagen-base="../../" data-activo="<?= $instrumentoActivoInicial ? '1' : '0' ?>"></div>
        <div id="instrumentoEstado" class="small text-muted mt-2"></div>
        <?php require_once __DIR__ . '/../../backend/wizard_cadenas.php'; $instrF = $instrumentoActual ? recurso_funciones_de($conn, 'instrumento', (int) $instrumentoActual['id']) : ['principal' => null, 'secundarias' => []]; ?>
        <div class="border rounded p-3 mt-3" id="instrumentoClasificacion">
          <div class="fw-semibold mb-1">Clasificación pedagógica del instrumento<?php if ($instrumentoActual): ?> <span class="badge text-bg-light border fw-normal">ID <?= (int) $instrumentoActual['id'] ?> · versión <?= (int) $instrumentoActual['version'] ?></span><?php endif; ?></div>
          <p class="form-text mt-0">Se crea y edita solo aquí, en esta <?= $nombreElemento ?>. Cada resultado completado se registra en «Experiencias y aprendizajes»; solo cuenta como aprendizaje con objetivo, criterio y resultado validado. Cambiar el contenido, el objetivo o el criterio crea una versión nueva; las respuestas conservan la versión que las produjo.</p>
          <div class="row g-2">
            <div class="col-md-6"><label class="form-label small" for="instrObjetivo">Objetivo pedagógico</label><textarea class="form-control" rows="2" id="instrObjetivo" name="instr_objetivo"><?= htmlspecialchars((string) ($instrumentoActual['objetivo'] ?? '')) ?></textarea></div>
            <div class="col-md-6"><label class="form-label small" for="instrCriterio">Criterio observable</label><textarea class="form-control" rows="2" id="instrCriterio" name="instr_criterio"><?= htmlspecialchars((string) ($instrumentoActual['criterio'] ?? '')) ?></textarea></div>
            <div class="col-md-6"><label class="form-label small" for="instrMetodo">Método de validación</label><select class="form-select" id="instrMetodo" name="instr_metodo"><?php foreach (WIZARD_METODOS_VALIDACION as $k => $t): ?><option value="<?= $k ?>"<?= ($instrumentoActual['metodo'] ?? 'pendiente') === $k ? ' selected' : '' ?>><?= htmlspecialchars($t) ?></option><?php endforeach; ?></select></div>
          </div>
          <div class="fw-semibold small mt-3 mb-1">Funciones del discernimiento</div>
          <?= recurso_funciones_campos_html($conn, $instrF['principal'], $instrF['secundarias'], 'instr_funcion') ?>
          <p class="form-text mb-0">El vínculo de un resultado con Mi proceso es opcional y lo elige la persona; guardar un resultado no crea ni modifica cambios o acciones.</p>
        </div>
        <input type="hidden" name="instrumento_json" id="instrumentoJson" value="<?= htmlspecialchars($instrumentoJsonInicial, ENT_QUOTES) ?>">
        <input type="hidden" name="instrumento_activo" id="instrumentoActivo" value="<?= $instrumentoActivoInicial ? '1' : '0' ?>">
        <script type="application/json" id="instrumentoInicial"><?= json_encode($instrumentoActual ? $instrumentoActual['documento'] : null, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) ?></script>
      </div>
    </details>
  </div>

  <div class="col-12 d-flex gap-2 flex-wrap align-items-center">
    <button type="submit" class="btn btn-success" id="btnGuardarPublicar">Guardar y publicar</button>
    <button type="button" class="btn btn-outline-secondary" id="btnGuardarBorrador">Guardar borrador</button>
    <span id="wrapperVistaPrevia"<?= $id ? '' : ' class="d-none"' ?>>
      <button type="button" class="btn btn-outline-primary" id="btnVistaPrevia">Vista previa</button>
    </span>
    <span class="align-self-center small text-muted">
      Estado actual:
      <span class="badge <?= ($leccion['estado_publicacion'] ?? 'borrador') === 'publicado' ? 'bg-success' : 'bg-secondary' ?>" id="badgeEstadoPublicacion">
        <?= ($leccion['estado_publicacion'] ?? 'borrador') === 'publicado' ? 'Publicado' : 'Borrador' ?>
      </span>
    </span>
  </div>
</form>

<!-- Editor Quill unificado — mismo patrón que panel/admin/contenido_form.php,
     con dos botones propios: video de YouTube (embebido nativo de Quill,
     con normalización del link igual que antes hacía el backend) y audio
     protegido (blot personalizado: sube el archivo y deja un bloque no
     editable con data-audio-id, que content/leccion.php convierte en el
     reproductor real al mostrarse). -->
<script src="../../assets/pf_editor.js?v=34"></script>
<?php if ($esSesion): ?>
<script>
// Duración automática (fin − inicio; si el fin es menor, termina al día siguiente).
(function () {
  const ini = document.getElementById('sesionHoraInicio'), fin = document.getElementById('sesionHoraFin');
  const dur = document.getElementById('duracionMin'), fecha = document.getElementById('sesionFecha');
  const zona = document.getElementById('sesionZona'), resumen = document.getElementById('sesionResumen');
  const min = (v) => { const p = (v || '').split(':'); return p.length === 2 ? (+p[0]) * 60 + (+p[1]) : null; };
  function calcular() {
    const a = min(ini.value), b = min(fin.value);
    let texto = 'Cada participante verá la sesión convertida a su propia hora local.';
    if (a !== null && b !== null) {
      let d = b - a; if (d <= 0) d += 1440;
      dur.value = d;
      texto = 'Duración: ' + (d >= 60 ? Math.floor(d / 60) + ' h' + (d % 60 ? ' ' + (d % 60) + ' min' : '') : d + ' min')
        + (b <= a ? ' (termina al día siguiente)' : '') + '. ' + texto;
    }
    if (!fecha.value || a === null) texto = 'Captura la fecha y la hora de inicio para que la sesión aparezca como «Próximo encuentro». ' + texto;
    resumen.textContent = texto;
  }
  [ini, fin, fecha, zona].forEach((el) => el.addEventListener('input', calcular));
  calcular();
})();
</script>
<?php endif; ?>
<link rel="stylesheet" href="../../assets/leccion_instrumento_html.css?v=2">
<script src="../../assets/leccion_instrumento_admin.js?v=12"></script>
<script>
// Aviso VISIBLE de cualquier error de JS sin capturar en esta página — la
// vez pasada un bug real en el editor quedó invisible hasta que se abrió la
// consola a mano (F12) y se copió el error; con esto se nota de inmediato
// con un toast, en vez de fallar en silencio. Un solo aviso por carga de
// página, así no inunda de toasts si el mismo error se repite en cada tecla.
(function () {
  let avisadoDeError = false;
  window.addEventListener('error', function (e) {
    console.error('[Editor] Error no capturado:', e.error || e.message, e);
    if (avisadoDeError || !window.jQuery || !jQuery.notify) return;
    avisadoDeError = true;
    jQuery.notify(
      'Ocurrió un error inesperado en el editor. Abre la consola (F12) y copia el error para reportarlo: ' + (e.message || 'error desconocido'),
      { className: 'error', position: 'top right', autoHide: false }
    );
  });
})();

(function () {
  const editor = PfEditor.crear({
    contenedor: '#editorContenidoTexto',
    contexto: 'admin',
    placeholder: <?= json_encode('Escribe el contenido de la ' . $nombreElemento) ?> + ' — inserta imágenes, video, audio o archivos donde los necesites.',
    csrfToken: <?= json_encode(csrf_token()) ?>,
    endpointAudio: '../../backend/leccion_audio_embed_subir.php',
    endpointAdjunto: '../../backend/leccion_archivo_subir.php',
    contenidoInicialHtml: <?= json_encode((string) $leccion['contenido_texto']) ?>,
    capacidades: { video: true, audio: true, adjuntos: true, colapsables: true, colapsablesCheck: true, tamanoAlineacion: true, undoRedo: true, ajusteImagen: true },
  });
  const quillContenidoTexto = editor.quill;

  function sincronizarContenido() {
    document.getElementById('contenidoTextoOculta').value = editor.sincronizar();
  }

  function alternarSegunTipo() {
    document.getElementById('wrapperEditorContenido').classList.toggle('d-none', document.getElementById('tipoContenido').value === 'quiz');
  }
  document.getElementById('tipoContenido').addEventListener('change', alternarSegunTipo);
  alternarSegunTipo();

  const form = document.getElementById('formLeccion');
  // Fijado directo en el <form> (no delegado en document) para garantizar
  // que corra ANTES de que el handler de _footer.php arme el FormData.
  // stopImmediatePropagation() corta también a sincronizarContenido (el
  // siguiente listener de este mismo form) y al submit delegado de
  // _footer.php (que escucha en document, en la fase de burbujeo) — no
  // tiene caso guardar si todavía falta una imagen por subir.
  form.addEventListener('submit', function (e) {
    if (editor.bloquearSiHayCargasPendientes()) {
      e.preventDefault();
      e.stopImmediatePropagation();
    }
  });
  form.addEventListener('submit', sincronizarContenido);

  document.getElementById('btnGuardarPublicar').addEventListener('click', function () {
    document.getElementById('accionPublicacion').value = 'publicar';
  });

  function actualizarTrasGuardar(data) {
    if (data.aviso_wizard) $.notify('El Wizard no se cambió: ' + data.aviso_wizard, { className: 'error', position: 'top right', autoHide: false });
    document.getElementById('leccionIdOculto').value = data.leccion_id;
    const badge = document.getElementById('badgeEstadoPublicacion');
    badge.textContent = data.estado_publicacion === 'publicado' ? 'Publicado' : 'Borrador';
    badge.className = 'badge ' + (data.estado_publicacion === 'publicado' ? 'bg-success' : 'bg-secondary');
    document.getElementById('wrapperVistaPrevia').classList.remove('d-none');
  }

  // Un 403 aquí puede ser una sesión de verdad cerrada (res.redirected, ya
  // que require_login() hace un 302 a ingreso.php) o puede no serlo — un
  // csrf_token desincronizado, o en producción un bloqueo del servidor por
  // tamaño/contenido del POST (ver el paste-imagen del editor, pensado
  // justo para evitar esto). Antes cualquier 403 se trataba como sesión
  // cerrada a ciegas; ahora se confirma con session_check.php antes de
  // avisar, para no alarmar en falso ni interrumpir la edición cuando la
  // sesión sigue activa.
  async function pfSesionSigueActiva() {
    try {
      const res = await fetch('../../backend/session_check.php', { credentials: 'same-origin', cache: 'no-store' });
      const data = await res.json();
      return !!data.logged_in;
    } catch (e) {
      return false;
    }
  }

  // "Guardar borrador" ya no es un submit del formulario — es su propio POST
  // manual (mismo patrón que "Vista previa" abajo) para poder quedarse en el
  // editor sin redirigir a la lista, y así seguir editando sin interrupción.
  document.getElementById('btnGuardarBorrador').addEventListener('click', async function () {
    if (editor.bloquearSiHayCargasPendientes()) return;
    const boton = this;
    boton.disabled = true;
    try {
      sincronizarContenido();
      document.getElementById('accionPublicacion').value = 'borrador';
      const res = await fetch(form.getAttribute('action') || window.location.href, {
        method: 'POST',
        headers: { 'X-Requested-With': 'XMLHttpRequest' },
        body: new FormData(form),
      });
      if (res.redirected) {
        if (window.pfAvisarSesionCerrada) {
          window.pfAvisarSesionCerrada();
        } else {
          $.notify('Tu sesión se cerró automáticamente. Copia tu trabajo actual antes de continuar e inicia sesión de nuevo.', { className: 'warn', position: 'top right', autoHide: false });
        }
        return;
      }
      if (res.status === 403) {
        if (await pfSesionSigueActiva()) {
          $.notify('No se pudo guardar el borrador (el servidor rechazó la petición). Tu sesión sigue activa — intenta de nuevo en un momento.', { className: 'error', position: 'top right', autoHide: false });
        } else if (window.pfAvisarSesionCerrada) {
          window.pfAvisarSesionCerrada();
        } else {
          $.notify('Tu sesión se cerró automáticamente. Copia tu trabajo actual antes de continuar e inicia sesión de nuevo.', { className: 'warn', position: 'top right', autoHide: false });
        }
        return;
      }
      const data = await res.json();
      if (data.success) {
        actualizarTrasGuardar(data);
        $.notify('Borrador guardado.', { className: 'success', position: 'top right', autoHideDelay: 2000 });
      } else {
        $.notify(data.mensaje || 'No se pudo guardar.', { className: 'error', position: 'top right' });
      }
    } catch (e) {
      $.notify('Error de conexión.', { className: 'error', position: 'top right' });
    } finally {
      boton.disabled = false;
    }
  });

  const btnVistaPrevia = document.getElementById('btnVistaPrevia');
  btnVistaPrevia.addEventListener('click', async function () {
    if (editor.bloquearSiHayCargasPendientes()) return;
    sincronizarContenido();
    document.getElementById('accionPublicacion').value = 'preview';
    this.disabled = true;
    try {
      const res = await fetch(form.getAttribute('action') || window.location.href, {
        method: 'POST',
        headers: { 'X-Requested-With': 'XMLHttpRequest' },
        body: new FormData(form),
      });
      const data = await res.json();
      if (data.success) {
        window.open('../../index.php?action=leccion&id=' + data.leccion_id + '&preview=1', '_blank');
      } else {
        alert(data.mensaje || 'No se pudo guardar para la vista previa.');
      }
    } catch (e) {
      alert('Error de conexión.');
    }
    this.disabled = false;
  });

  // Se arranca con un pequeño retraso para que la asignación inicial de
  // contenidoInicialHtml (arriba) termine de disparar su propio
  // "text-change" antes de empezar a vigilar cambios reales del admin — si
  // no, el autoguardado se dispararía de inmediato al abrir un editor ya
  // existente.
  setTimeout(function () {
    PfEditor.conectarAutosaveServidor(editor, {
      formSelector: '#formLeccion',
      campoBandera: 'accion_publicacion',
      valorBandera: 'autosave',
      antesDeGuardar: sincronizarContenido,
      onGuardadoOk: actualizarTrasGuardar,
      verificarSesionUrl: '../../backend/session_check.php',
    });
  }, 300);
})();
</script>
<script src="_autosave.js"></script>
<?php include __DIR__ . '/_footer.php'; ?>
