<?php
require_once __DIR__ . '/../backend/wizard_procesos.php';
require_once __DIR__ . '/../backend/quiz_dinamico.php';
require_once __DIR__ . '/../backend/wizard_voz_realtime.php';
require_once __DIR__ . '/../backend/wizard_cadenas.php';
quiz_dinamico_asegurar_esquema($conn);
wizard_cadenas_asegurar_esquema($conn);

$quizId = (int) ($_GET['id'] ?? 0);
$usuario = current_user();
$previewSolicitada = ($_GET['preview'] ?? '') === '1';
$esVistaPrevia = $previewSolicitada && (($usuario['rol'] ?? '') === 'admin');
$previewValor = $esVistaPrevia ? 1 : 0;
wizard_ensayo_permitir($esVistaPrevia); // W08: lo que se agregue al probar no toca Mi proceso
$stmt = $conn->prepare("SELECT * FROM quiz_dinamico WHERE id = ? AND (estado = 'publicado' OR ?=1)");
$stmt->bind_param('ii', $quizId, $previewValor);
$stmt->execute();
$quiz = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$quiz || ($previewSolicitada && !$esVistaPrevia)) {
    echo '<div class="container" style="margin-top:143px;margin-bottom:60px"><p>Wizard no encontrado.</p></div>';
    return;
}

$volverActual = urlencode((string) ($_SERVER['REQUEST_URI'] ?? ''));
// Cuando se abre desde el modal de leccion.php (ver _quiz_dinamico_contexto.php)
// este fragmento se pide por fetch con ?embebido=1 — el JS de abajo evita
// entonces cualquier location.href/reload (eso navegaría la ventana completa
// y detendría el audio en reproducción) y en su lugar dispara un evento que
// el modal escucha para recargarse a sí mismo sin salir de la página.
$embebido = ($_GET['embebido'] ?? '') === '1';
// W04: regreso al origen (curso, sesión de evento, Mi proceso, Mis Wizards o
// evidencia). Solo rutas propias (volver_validado). Se recuerda por Wizard
// para que siga disponible al recargar o al pasar de pregunta.
if (isset($_GET['volver'])) {
    $volverWz = volver_validado((string) $_GET['volver']);
    if ($volverWz !== '') $_SESSION['wizard_volver'][(int) ($_GET['id'] ?? 0)] = $volverWz;
}
$volverWizard = $embebido ? '' : (string) ($_SESSION['wizard_volver'][(int) ($_GET['id'] ?? 0)] ?? '');

if (!$usuario) {
    ?>
    <div class="container" style="margin-top: 143px; margin-bottom: 60px;">
      <div class="card p-4 text-center" style="max-width:480px;margin:0 auto;">
        <h1 class="h4 mt-2"><?= htmlspecialchars($quiz['titulo']) ?></h1>
        <p class="text-muted">Crea tu Cuenta Arjuna (o inicia sesión) para realizar este Wizard y guardar tus respuestas.</p>
        <a href="?action=registro&volver=<?= $volverActual ?>" class="btn btn-primary mb-2" style="background:#f7931e;border-color:#f7931e;">Crear mi cuenta</a>
        <a href="?action=ingreso&volver=<?= $volverActual ?>" class="btn btn-outline-secondary">Ya tengo cuenta</a>
      </div>
    </div>
    <?php
    return;
}

$usuarioId = (int) $usuario['id'];
// La vista previa muestra el mismo selector de cambio que verá la persona
// (con los cambios del admin); no escribe en Mi proceso.
$requiereCambio = wizard_usa_selector_cambio($quiz);
$cambioId = $requiereCambio ? (int) ($_GET['cambio'] ?? 0) : 0;
// Sin selector, el cambio puede llegar como contexto de una cadena (?cambio=).
if (!$requiereCambio && !$esVistaPrevia && (int) ($_GET['cambio'] ?? 0) > 0
    && quiz_dinamico_cambio_propio($conn, $usuarioId, (int) $_GET['cambio'])) {
    $cambioId = (int) $_GET['cambio'];
}
// Cadenas: curso/evento y lección de este Wizard (si es inequívoca).
$ubicacionesQuiz = wizard_ubicaciones_de($conn, $quizId);
$leccionQuiz = count($ubicacionesQuiz) === 1 ? $ubicacionesQuiz[0] : null;
$destinosCambio = [];
if ($requiereCambio && !$esVistaPrevia && $leccionQuiz) {
    $padreQuiz = wizard_padre_de_leccion($conn, (int) $leccionQuiz['leccion_id']);
    if ($padreQuiz && $padreQuiz['id']) {
        foreach (wizard_selector_cambios($conn, $usuarioId, $padreQuiz['tipo'], (int) $padreQuiz['id']) as $op) {
            $d = $op['destino'];
            $aqui = !$d || (int) $d['leccion_id'] === (int) $leccionQuiz['leccion_id'];
            $destinosCambio[$op['proceso_id']] = ['texto' => wizard_selector_texto($op), 'aqui' => $aqui,
                'url' => $d && !$aqui ? wizard_url_leccion_cambio((int) $d['leccion_id'], $op['proceso_id']) : null];
        }
    }
}
$esParaQue = !empty($quiz['pregunta_para_que_id']);
$permiteNuevoCambio = $esParaQue || ($quiz['menu_cambio'] ?? '') === 'permitir_nuevo';
$menuAreaInicio = ($quiz['menu_area'] ?? '') === 'inicio';
$menuAcciones = (string) ($quiz['menu_acciones'] ?? 'ninguno');
$cambioWizard = null;
$opcionesCambio = [];
if ($requiereCambio) {
    if (!$esVistaPrevia && !quiz_dinamico_acceso_cambio($conn, $quizId, $usuario)) {
        echo '<p class="container mt-5 py-5">Necesitas acceso a la lección o sesión de este Wizard.</p>';
        return;
    }
    if (isset($_GET['cambio'])) {
        $cambioWizard = quiz_dinamico_cambio_propio($conn, $usuarioId, $cambioId);
        if (!$cambioWizard) {
            echo '<p class="container mt-5 py-5">Este cambio no está disponible en tu Mi proceso.</p>';
            return;
        }
    } else {
        $opcionesCambio = array_filter(wizard_procesos_usuario($conn, $usuarioId), static fn($p) => $p['estado'] === 'activo');
    }
}

$sesionActiva = (!$requiereCambio || $cambioWizard)
    ? quiz_dinamico_sesion_activa($conn, $quizId, $usuarioId, $esVistaPrevia, $cambioId ?: null) : null;
if (!$sesionActiva && !$requiereCambio && !$cambioId) {
    // Sin cambio en la URL: retomar el recorrido en curso más reciente, tenga o no cambio de contexto.
    $stmt = $conn->prepare("SELECT s.id,s.pregunta_actual_id,s.proceso_id,s.retoma_pendiente FROM quiz_dinamico_sesiones s
        JOIN quiz_dinamico_preguntas p ON p.id=s.pregunta_actual_id AND p.quiz_id=s.quiz_id
        WHERE s.usuario_id=? AND s.quiz_id=? AND s.estado='en_progreso' AND s.es_preview=? ORDER BY s.id DESC LIMIT 1");
    $stmt->bind_param('iii', $usuarioId, $quizId, $previewValor);
    $stmt->execute();
    $sesionActiva = $stmt->get_result()->fetch_assoc() ?: null;
    $stmt->close();
}

$sesionIdParam = (int) ($_GET['sesion'] ?? 0);
$sesionCompletadaId = 0;
if ($sesionIdParam) {
    $detalle = quiz_dinamico_sesion_detalle($conn, $sesionIdParam, $usuarioId);
    if ($detalle && (int) $detalle['quiz_id'] === $quizId
        && (int) ($detalle['es_preview'] ?? 0) === $previewValor
        && (!$cambioId || (int) $detalle['proceso_id'] === $cambioId)) {
        if ($detalle['estado'] === 'completada') $sesionCompletadaId = $sesionIdParam;
        if ($detalle['estado'] === 'en_progreso' && $detalle['pregunta_actual_id'] && (!$requiereCambio || $cambioWizard)) {
            $sesionActiva = $detalle;
        }
    }
}
// W02: un recorrido iniciado se muestra en su modalidad aunque el Wizard cambie después.
$presentacionVista = (string) ($quiz['presentacion'] ?? 'formulario');
$sesionVistaId = $sesionActiva ? (int) $sesionActiva['id'] : $sesionCompletadaId;
if ($sesionVistaId) {
    $stmt = $conn->prepare('SELECT config_json FROM quiz_dinamico_sesiones WHERE id=? AND usuario_id=?');
    $stmt->bind_param('ii', $sesionVistaId, $usuarioId);
    $stmt->execute();
    $presentacionVista = wizard_presentacion_sesion($stmt->get_result()->fetch_row()[0] ?? null, $presentacionVista);
    $stmt->close();
}
$retoma = null;
if ($sesionActiva && (int) ($sesionActiva['retoma_pendiente'] ?? 0) === 1) {
    $detalleRetoma = quiz_dinamico_sesion_detalle($conn, (int) $sesionActiva['id'], $usuarioId);
    $textoRetoma = wizard_retoma_texto($detalleRetoma['respuestas'] ?? []);
    if ($textoRetoma !== '') $retoma = ['sesion_id' => (int) $sesionActiva['id'], 'texto' => $textoRetoma];
}
?>
<div class="container" style="margin-top: 143px; margin-bottom: 60px; max-width:720px;">
  <?php if ($volverWizard !== '' && !$esVistaPrevia): ?>
    <a class="btn btn-link btn-sm px-0 mb-2" id="wzVolverOrigen" href="<?= htmlspecialchars($volverWizard) ?>">← Volver a donde estabas</a>
  <?php endif; ?>
  <?php if ($cambioWizard && !$sesionCompletadaId): ?>
    <p class="small mb-2" id="wzCambioSeleccionado"><strong>Cambio seleccionado:</strong> <?= htmlspecialchars($cambioWizard['cambio']) ?></p>
    <?php if (!$embebido && !$esVistaPrevia): ?>
      <a class="btn btn-link btn-sm px-0 mb-2" href="<?= htmlspecialchars(BASE_URL) ?>/panel/dashboard.php?action=mis_quizzes&amp;cambio=<?= $cambioId ?>">← Volver a mi cambio</a>
    <?php endif; ?>
  <?php endif; ?>
  <?php if ($esVistaPrevia): ?>
    <div class="alert alert-warning d-flex flex-wrap justify-content-between align-items-center gap-2">
      <span><strong>Vista previa de administrador.</strong> Puedes probar este Wizard sin publicarlo; esta sesión no aparecerá en historiales ni modificará tu perfil ni tu Mi proceso. Las propuestas se simulan, y lo que agregues a mano con «Agregar…» existe solo en esta prueba.</span>
      <a class="btn btn-sm btn-outline-dark" href="panel/admin/quiz_dinamico_form.php?id=<?= $quizId ?>">Volver a editar</a>
    </div>
  <?php endif; ?>
  <?php if ($sesionCompletadaId): ?>
    <h1 class="h4 mb-3">¡Terminaste "<?= htmlspecialchars($quiz['titulo']) ?>"!</h1>
    <?php if (!empty($detalle['para_que_guardado'])): ?>
      <?php $cambioGuardado = $cambioWizard ?? quiz_dinamico_cambio_propio($conn, $usuarioId, (int) $detalle['proceso_id']); ?>
      <?php if ($cambioGuardado): ?>
        <div class="alert alert-success d-flex flex-wrap align-items-center justify-content-between gap-2">
          <span>Tu para qué quedó guardado en <strong><?= htmlspecialchars($cambioGuardado['cambio']) ?></strong>.</span>
          <a class="btn btn-sm btn-success" href="<?= htmlspecialchars(BASE_URL) ?>/panel/dashboard.php?action=mis_quizzes&amp;cambio=<?= (int) $cambioGuardado['id'] ?>#mpParaQue">Ver mi para qué</a>
        </div>
      <?php endif; ?>
    <?php endif; ?>
    <?php
    // Qué cambios de Mi proceso salieron (o se actualizaron) con esta sesión.
    // Antes no se mostraba y, si la IA no extraía ninguno, la persona no sabía
    // por qué no aparecía nada en Mi proceso.
    $cambiosSesion = [];
    if (!$esVistaPrevia) {
        require_once __DIR__ . '/../backend/wizard_procesos.php';
        wizard_procesos_asegurar_esquema($conn);
        $stmt = $conn->prepare("SELECT DISTINCT p.id,p.area,p.cambio FROM usuario_wizard_fuentes f JOIN usuario_wizard_procesos p ON p.id=f.proceso_id WHERE f.sesion_id=? AND p.usuario_id=? AND p.estado<>'archivado'");
        $stmt->bind_param('ii', $sesionCompletadaId, $usuarioId);
        $stmt->execute();
        $cambiosSesion = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
    }
    $mpDestino = $embebido ? ' target="_blank" rel="noopener"' : '';
    // El resumen y la importación a Mi proceso se arman en segundo plano
    // (backend/quiz_dinamico_responder.php): mientras, se avisa y se consulta
    // backend/quiz_dinamico_estado.php hasta que termine.
    $generarResumen = (int) ($quiz['ia_generar_resumen'] ?? 1) === 1;
    $generarPreguntas = (int) ($quiz['ia_generar_preguntas'] ?? 1) === 1;
    $mostrarRespuestas = (int) ($quiz['mostrar_respuestas'] ?? 1) === 1;
    $iaEnCurso = (int) ($quiz['ia_activa'] ?? 0) === 1 && !empty($detalle['consentimiento_ia_at'])
        && !in_array(($detalle['ia_estado'] ?? ''), ['completada', 'error', 'no_configurada'], true);
    $propuestaAcciones = null;
    if (($detalle['ia_propuesta_estado'] ?? '') === 'pendiente') {
        $decodificada = json_decode((string) ($detalle['ia_propuesta_json'] ?? ''), true);
        if (is_array($decodificada) && !empty($decodificada['grupos'])) $propuestaAcciones = $decodificada;
    }
    ?>
    <?php if ($iaEnCurso): ?>
      <div class="alert alert-warning d-flex align-items-start gap-2" id="pfWzIaEnCurso" data-sesion-id="<?= (int) $sesionCompletadaId ?>">
        <div class="spinner-border spinner-border-sm mt-1 flex-shrink-0" aria-hidden="true"></div>
        <?php if ($esVistaPrevia): ?>
        <div><strong>Prueba terminada.</strong> <span id="pfWzIaEnCursoTxt"><?= $generarResumen ? 'Preparando tu resumen de prueba; esto toma unos segundos…' : 'Revisando qué propondría Arjuna para Mi proceso; esto toma unos segundos…' ?></span> <span class="d-block small">Esta prueba no modificará tu perfil ni aparecerá en el historial del alumno.</span></div>
        <?php else: ?>
        <div><strong>Tus respuestas ya quedaron guardadas.</strong> <span id="pfWzIaEnCursoTxt"><?= $generarResumen ? 'Arjuna está preparando tu resumen y los cambios para tu Mi proceso; esto toma unos segundos…' : 'Arjuna está revisando si hay cambios para tu Mi proceso; esto toma unos segundos…' ?></span></div>
        <?php endif; ?>
      </div>
    <?php endif; ?>
    <?php if ($cambiosSesion): ?>
      <div class="alert alert-success">
        <div class="fw-semibold mb-1"><i class="bi bi-signpost-split" aria-hidden="true"></i> Quedó en tu Mi proceso:</div>
        <ul class="mb-0">
          <?php foreach ($cambiosSesion as $cs): ?>
            <li><a href="<?= htmlspecialchars(BASE_URL) ?>/panel/dashboard.php?action=mis_quizzes&amp;cambio=<?= (int) $cs['id'] ?>"<?= $mpDestino ?>><?= htmlspecialchars($cs['cambio']) ?></a> <span class="text-muted small">· <?= htmlspecialchars($cs['area']) ?></span></li>
          <?php endforeach; ?>
        </ul>
      </div>
    <?php elseif (!$esVistaPrevia && !$propuestaAcciones && ($detalle['ia_estado'] ?? '') === 'completada' && empty($detalle['para_que_guardado']) && !wizard_operacion_propuesta($conn, $detalle)): ?>
      <div class="alert alert-light border small">
        En tus respuestas no identificamos un cambio concreto para guardar en Mi proceso. Puedes <a href="<?= htmlspecialchars(BASE_URL) ?>/panel/dashboard.php?action=mis_quizzes"<?= $mpDestino ?>>añadirlo tú en Mi proceso</a> o usar «Editar mis respuestas» para precisarlo.
      </div>
    <?php endif; ?>
    <?php if ($generarResumen && ($detalle['ia_estado'] ?? '') === 'completada' && !empty($detalle['ia_resumen'])): ?>
      <div class="card border-primary-subtle bg-primary-subtle p-3 mb-4">
        <div class="small text-uppercase fw-semibold text-primary mb-1">Resumen personal</div>
        <p class="mb-0"><?= nl2br(htmlspecialchars((string)$detalle['ia_resumen'])) ?></p>
      </div>
    <?php elseif (in_array(($detalle['ia_estado'] ?? ''), ['error','no_configurada'], true)): ?>
      <div class="alert alert-light border d-flex justify-content-between align-items-center gap-3">
        <span>Guardamos todas tus respuestas. El resumen con IA aún está pendiente.</span>
        <button type="button" class="btn btn-sm btn-outline-primary flex-shrink-0" id="btnReintentarIa" data-sesion-id="<?= (int)$sesionCompletadaId ?>">Generar resumen</button>
      </div>
    <?php endif; ?>
    <?php
      $propuestaOp = $esVistaPrevia ? null : wizard_operacion_propuesta($conn, $detalle);
      $siguienteCadena = (!$esVistaPrevia && !empty($detalle['cadena_id'])) ? wizard_cadena_siguiente($conn, (int) $detalle['cadena_id']) : null;
    ?>
    <?php if ($propuestaOp): ?>
      <div class="card border-warning p-3 mb-3" id="wzOperacion" data-sesion-id="<?= (int) $sesionCompletadaId ?>">
        <div class="fw-semibold mb-1"><i class="bi bi-journal-check me-1" aria-hidden="true"></i>¿Lo guardamos en Mi proceso?</div>
        <p class="mb-2"><?= htmlspecialchars($propuestaOp['texto']) ?></p>
        <?php if ($propuestaOp['pide_area']): ?>
          <label class="form-label small fw-semibold" for="wzOperacionArea">Área de tu vida</label>
          <select class="form-select form-select-sm mb-2" id="wzOperacionArea" style="max-width:22rem"><option value="">Elige un área</option><?php foreach (wizard_procesos_opciones('areas') as $a): ?><option><?= htmlspecialchars($a) ?></option><?php endforeach; ?></select>
        <?php endif; ?>
        <div class="d-flex flex-wrap gap-2">
          <button type="button" class="btn btn-sm btn-primary" style="background:#f7931e;border-color:#f7931e;" data-op="confirmar">Sí, guardarlo</button>
          <button type="button" class="btn btn-sm btn-outline-secondary" data-op="descartar">No guardar</button>
        </div>
        <div class="small mt-2" data-op-msg aria-live="polite"></div>
      </div>
    <?php endif; ?>
    <?php if ($propuestaAcciones): ?>
      <div class="card border-warning p-3 mb-3" id="wzAcciones" data-sesion-id="<?= (int) $sesionCompletadaId ?>" data-preview="<?= $esVistaPrevia ? '1' : '0' ?>">
        <div class="fw-semibold mb-1"><i class="bi bi-journal-check me-1" aria-hidden="true"></i>¿Agregamos alguna de estas acciones a Mi proceso?</div>
        <p class="small text-muted mb-2">Elige las que quieras. Puedes corregir el texto antes de guardar.<?= $esVistaPrevia ? ' Vista previa: la simulación no escribe en Mi proceso.' : '' ?></p>
        <?php foreach ($propuestaAcciones['grupos'] as $grupo): ?>
          <div class="border rounded p-2 mb-2">
            <div class="fw-semibold"><?= htmlspecialchars((string) $grupo['cambio']) ?></div>
            <div class="small text-muted mb-2"><?= htmlspecialchars((string) $grupo['area']) ?> · <?= !empty($grupo['ya_existia']) ? 'Este cambio ya está en Mi proceso' : 'Cambio nuevo' ?></div>
            <?php foreach ($grupo['acciones'] as $accion): ?>
              <?php $claveAccion = (int) $grupo['indice'] . '-' . (int) $accion['indice']; ?>
              <?php if (!empty($accion['ya_existia'])): ?>
                <div class="d-flex gap-2 align-items-start mb-2">
                  <input class="form-check-input mt-1" type="checkbox" disabled>
                  <div>
                    <div><?= htmlspecialchars((string) $accion['descripcion']) ?></div>
                    <span class="badge text-bg-light border">Ya tienes esta acción</span>
                  </div>
                </div>
              <?php else: ?>
                <label class="d-flex gap-2 align-items-start mb-2">
                  <input class="form-check-input mt-1" type="checkbox" checked data-accion-check data-grupo="<?= (int) $grupo['indice'] ?>" data-accion="<?= (int) $accion['indice'] ?>">
                  <input class="form-control form-control-sm" type="text" maxlength="700" data-accion-texto="<?= htmlspecialchars($claveAccion) ?>" value="<?= htmlspecialchars((string) $accion['descripcion'], ENT_QUOTES) ?>">
                </label>
              <?php endif; ?>
            <?php endforeach; ?>
          </div>
        <?php endforeach; ?>
        <div class="d-flex flex-wrap gap-2">
          <button type="button" class="btn btn-sm btn-primary" style="background:#f7931e;border-color:#f7931e;" data-op="confirmar">Agregar acciones seleccionadas</button>
          <button type="button" class="btn btn-sm btn-outline-secondary" data-op="descartar">Continuar sin guardar</button>
        </div>
        <div class="small mt-2" data-op-msg aria-live="polite"></div>
      </div>
    <?php endif; ?>
    <?php if ($siguienteCadena && !$embebido): ?>
      <div class="alert alert-light border d-flex flex-wrap justify-content-between align-items-center gap-2">
        <span>Siguiente punto de esta cadena: <strong>Lección <?= (int) $siguienteCadena['numero'] ?> · <?= htmlspecialchars($siguienteCadena['leccion_titulo']) ?></strong> <span class="badge text-bg-light border fw-normal">Wizard ID <?= (int) $siguienteCadena['quiz_id'] ?></span></span>
        <a class="btn btn-sm btn-outline-primary" href="<?= htmlspecialchars(wizard_url_leccion_cambio((int) $siguienteCadena['leccion_id'], (int) $detalle['proceso_id'])) ?>">Abrir lección y continuar</a>
      </div>
    <?php elseif ($siguienteCadena): ?>
      <p class="small text-muted">Siguiente punto de esta cadena: Lección <?= (int) $siguienteCadena['numero'] ?> · <?= htmlspecialchars($siguienteCadena['leccion_titulo']) ?>. Lo encuentras en Mis Wizards.</p>
    <?php endif; ?>
    <?php if ($mostrarRespuestas): ?>
    <p class="text-muted"><?= $esVistaPrevia ? 'Tus respuestas de esta prueba:' : 'Tus respuestas guardadas:' ?></p>
    <div class="list-group mb-4">
      <?php $respuestasVisibles = 0; foreach ($detalle['respuestas'] as $r):
        $omitidaFila = (int) ($r['omitida'] ?? 0) === 1;
        $respuestaVisible = $omitidaFila ? '' : trim((string) (($r['texto_respuesta'] ?? '') ?: ($r['opcion_texto'] ?? '')));
        if (!$omitidaFila && $respuestaVisible === '') continue;
        $respuestasVisibles++;
      ?>
        <div class="list-group-item">
          <div class="fw-semibold"><?= nl2br(htmlspecialchars(str_replace('**', '', (string) $r['pregunta_enunciado']))) ?></div>
          <?php if ($omitidaFila): ?>
          <div class="text-muted">Omitida</div>
          <?php else: ?>
          <div class="text-muted"><?= htmlspecialchars($respuestaVisible) ?></div>
          <?php if (!empty($r['texto_reformulado']) && $r['texto_reformulado'] !== $respuestaVisible): ?>
            <div class="small mt-2"><span class="badge text-bg-light border me-1">Clarificada por IA</span><?= htmlspecialchars($r['texto_reformulado']) ?></div>
          <?php endif; ?>
          <?php endif; ?>
        </div>
      <?php endforeach; ?>
      <?php if (!$respuestasVisibles): ?>
        <div class="list-group-item text-muted">Esta sesión no tiene respuestas registradas.</div>
      <?php endif; ?>
    </div>
    <?php endif; ?>
    <?php $preguntasIa = $generarPreguntas ? (json_decode((string)($detalle['ia_preguntas_json'] ?? '[]'), true) ?: []) : []; ?>
    <?php if ($preguntasIa): ?>
      <div class="card border-0 shadow-sm p-3 mb-4">
        <h2 class="h6">Preguntas para seguir avanzando</h2>
        <ul class="mb-0"><?php foreach ($preguntasIa as $preguntaIa): ?><li class="mb-1"><?=htmlspecialchars((string)$preguntaIa)?></li><?php endforeach;?></ul>
      </div>
    <?php endif; ?>
    <div class="d-flex flex-wrap gap-2">
      <?php if ($detalle['respuestas']): ?>
        <button type="button" class="btn btn-primary" id="btnEditarRespuestas" data-sesion-id="<?= (int) $sesionCompletadaId ?>" style="background:#f7931e;border-color:#f7931e;"><i class="bi bi-pencil" aria-hidden="true"></i> Editar mis respuestas</button>
      <?php endif; ?>
      <a href="?action=quiz_dinamico&id=<?= $quizId ?><?= $esVistaPrevia?'&preview=1':'' ?><?= $cambioId ? '&amp;cambio=' . $cambioId : '' ?>" id="btnHacerDeNuevo" class="btn btn-outline-primary"><?= $esVistaPrevia?'Probar de nuevo':'Hacerlo de nuevo (en blanco)' ?></a>
      <?php if (!$esVistaPrevia): ?><a href="<?= htmlspecialchars(BASE_URL) ?>/panel/dashboard.php?action=mis_quizzes&amp;sesion=<?= $sesionCompletadaId ?>" class="btn btn-outline-secondary"<?= $embebido ? ' target="_blank" rel="noopener"' : '' ?>>Ver esta sesión en Mis Wizards</a><?php endif; ?>
    </div>
    <?php if ($esVistaPrevia): ?>
    <p class="small text-muted mt-2 mb-0">«Editar mis respuestas» abre esta prueba con lo que ya contestaste para que cambies solo lo que quieras. Esta prueba no modificará tu perfil ni aparecerá en el historial del alumno.</p>
    <?php else: ?>
    <p class="small text-muted mt-2 mb-0">«Editar mis respuestas» abre el Wizard con lo que ya contestaste para que cambies solo lo que quieras. Tus respuestas anteriores se conservan en tu historial.</p>
    <?php endif; ?>

  <?php elseif (!$sesionActiva): ?>
    <h1 class="h4 mb-2"><?= htmlspecialchars($quiz['titulo']) ?></h1>
    <?php if ($quiz['descripcion']): ?><p class="text-muted"><?= nl2br(htmlspecialchars($quiz['descripcion'])) ?></p><?php endif; ?>
    <?php if ((int)($quiz['ia_activa']??0) === 1): ?>
      <div class="form-check border rounded p-3 ps-5 mb-3">
        <input class="form-check-input" type="checkbox" value="1" id="consentimientoIa">
        <label class="form-check-label" for="consentimientoIa">Acepto que mis respuestas se procesen con IA durante este recorrido para personalizar las preguntas y crear mi resumen de aprendizaje.</label>
        <div class="form-text">No es un chat ni una evaluación médica. La IA usará tus respuestas para adaptar las siguientes preguntas de este ejercicio.</div>
      </div>
    <?php endif; ?>
    <?php if ($requiereCambio && !$cambioWizard && ($opcionesCambio || $permiteNuevoCambio)): ?>
      <div class="mb-3">
        <?php if ($menuAreaInicio): $areasOpc = array_values(array_unique(array_column($opcionesCambio, 'area'))); ?>
          <label class="form-label fw-semibold" for="quizAreaId">Área de tu vida</label>
          <select class="form-select mb-3" id="quizAreaId"><option value="">Todas las áreas</option><?php foreach ($areasOpc as $a): ?><option value="<?= htmlspecialchars($a) ?>"><?= htmlspecialchars($a) ?></option><?php endforeach; ?></select>
        <?php endif; ?>
        <label class="form-label fw-semibold" for="quizCambioId">¿Con qué cambio quieres continuar?</label>
        <select class="form-select" id="quizCambioId">
          <option value=""><?= $opcionesCambio ? 'Selecciona uno de tus cambios activos' : 'Aún no tienes cambios activos: elige «Otro»' ?></option>
          <?php foreach ($opcionesCambio as $opcion): $dc = $destinosCambio[(int) $opcion['id']] ?? null; ?>
            <option value="<?= (int) $opcion['id'] ?>" data-area="<?= htmlspecialchars($opcion['area']) ?>"<?php if ($dc): ?> data-destino="<?= htmlspecialchars($dc['texto']) ?>"<?php if ($dc['url']): ?> data-url="<?= htmlspecialchars($dc['url']) ?>"<?php endif; endif; ?>><?= htmlspecialchars($opcion['cambio'] . ' · ' . $opcion['area']) ?></option>
          <?php endforeach; ?>
          <?php if ($permiteNuevoCambio): ?><option value="__nuevo">Otro: crear un cambio nuevo…</option><?php endif; ?>
        </select>
        <div class="form-text"><?= $esParaQue ? 'Al completar el Wizard, tu para qué final se guardará en ese cambio.' : 'Cada cambio conserva su propia cadena y sus respuestas.' ?></div>
        <div class="alert alert-light border small mt-2 mb-0 d-none" id="quizDestinoCambio" aria-live="polite"><span></span>
          <div class="d-flex flex-wrap gap-2 mt-2 d-none" data-destino-botones><a class="btn btn-sm btn-primary" style="background:#f7931e;border-color:#f7931e;" data-destino-ir href="#">Abrir lección correspondiente</a><button type="button" class="btn btn-sm btn-outline-secondary" data-destino-aqui>Continuar aquí</button></div>
        </div>
        <?php if ($menuAcciones !== 'ninguno'): ?>
          <div class="mt-3 d-none" id="quizAccionesBloque">
            <label class="form-label fw-semibold" for="quizAccionId">Acción del cambio <span class="fw-normal text-muted">(opcional)</span></label>
            <select class="form-select" id="quizAccionId"><option value="">Sin elegir una acción</option></select>
            <?php if ($menuAcciones === 'existentes_y_agregar'): ?>
              <div class="input-group input-group-sm mt-2"><input class="form-control" id="quizAccionNueva" maxlength="700" placeholder="Agregar una acción a este cambio"><button type="button" class="btn btn-outline-secondary" id="quizAccionAgregar">Agregar…</button></div>
            <?php endif; ?>
          </div>
        <?php endif; ?>
        <?php if ($permiteNuevoCambio): ?><div class="mt-2" id="quizAgregarCambio"></div><?php endif; ?>
      </div>
    <?php elseif ($requiereCambio && !$cambioWizard): ?>
      <p>Necesitas un cambio activo para comenzar.</p>
      <a class="btn btn-outline-primary" href="<?= htmlspecialchars(BASE_URL) ?>/panel/dashboard.php?action=mis_quizzes">Abrir Mi proceso</a>
    <?php endif; ?>
    <?php if (!$requiereCambio || $cambioWizard || $opcionesCambio || $permiteNuevoCambio): ?>
      <button class="btn btn-primary" id="btnComenzarQuiz" style="background:#f7931e;border-color:#f7931e;"><?= $esVistaPrevia?'Iniciar vista previa':'Comenzar' ?></button>
    <?php endif; ?>

  <?php else: ?>
    <div id="pfQuizEnCurso" data-sesion-id="<?= (int) $sesionActiva['id'] ?>" data-pregunta-id="<?= (int) $sesionActiva['pregunta_actual_id'] ?>"></div>
  <?php endif; ?>
</div>

<style>
  /* Barra «Trabajando en»: fija arriba durante todo el recorrido (foco).
     overflow:hidden en un ancestro anula sticky; clip recorta igual sin anularlo. */
  .pf-leccion-card:has(.pf-wz-foco) { overflow: clip; }
  .pf-wz-foco { position: sticky; top: 80px; z-index: 5; }
  .pf-wz-foco .alert { box-shadow: 0 5px 18px rgba(0,0,0,.08); overflow-wrap: anywhere; }
</style>
<script src="assets/quiz_voz.js?v=5"></script>
<script>
(function(){
  const CSRF_TOKEN = <?= json_encode(csrf_token()) ?>;
  const VOZ_DISPONIBLE = <?= wizard_voz_realtime_disponible() ? 'true' : 'false' ?>;
  const PRESENTACION = <?= json_encode($presentacionVista) ?>;
  const IA_ACTIVA = <?= (int) ($quiz['ia_activa'] ?? 0) === 1 ? 'true' : 'false' ?>;
  const RETOMA = <?= json_encode($retoma, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
  let vozActiva = null;
  let narracionCola = [];
  let narracionIndice = 0;
  let narracionTimer = null;
  let narracionEscuchada = false;
  let narracionReiniciar = false;
  let avisoRetoma = '';
  const QUIZ_ID = <?= (int) $quizId ?>;
  const QUIZ_TITULO = <?= json_encode((string) ($quiz['titulo'] ?? '')) ?>;
  let progresoBloque = { bloque: null, total: null };
  const audioNarracion = new Audio();
  let narracionCargadaPara = null;
  const ES_PREVIEW = <?= $esVistaPrevia?'true':'false' ?>;
  const ES_EMBEBIDO = <?= $embebido ? 'true' : 'false' ?>;
  const REQUIERE_CAMBIO = <?= $requiereCambio ? 'true' : 'false' ?>;
  let CAMBIO_ID = <?= $cambioId ?>;
  const AREAS_CAMBIO = <?= json_encode(array_values(wizard_procesos_opciones('areas')), JSON_UNESCAPED_UNICODE) ?>;

  // «Agregar más cambios»: formulario en línea que usa el mismo guardado de Mi proceso
  // (operacion=crear_proceso). Lo comparten la pantalla de inicio y las preguntas
  // que muestran la lista de cambios. No cambia el cambio con el que se trabaja.
  function montarAgregarCambio(cont, onCreado, opciones){
    if (!cont) return null;
    opciones = opciones || {};
    cont.innerHTML = '<button type="button" class="btn btn-sm btn-outline-secondary" data-ac="abrir"><i class="bi bi-plus-lg me-1"></i>Agregar más cambios</button>' +
      '<form class="border rounded-3 bg-light p-3 mt-2 d-none" data-ac="form">' +
        '<div class="mb-2"><label class="form-label small fw-semibold">Área de tu vida</label><select class="form-select form-select-sm" data-ac="area"><option value="">Elige un área</option>' +
          AREAS_CAMBIO.map(a => '<option value="' + escapeHtml(a) + '">' + escapeHtml(a) + '</option>').join('') + '<option value="__otra">Otra…</option></select>' +
          '<input class="form-control form-control-sm mt-2 d-none" data-ac="otra" maxlength="180" placeholder="Escribe el área"></div>' +
        '<div class="mb-2"><label class="form-label small fw-semibold">Cambio específico</label><input class="form-control form-control-sm" data-ac="cambio" maxlength="500" placeholder="¿Qué quieres cambiar?"></div>' +
        (ES_PREVIEW ? '<p class="small text-muted mb-2"><i class="bi bi-eye me-1"></i>Vista previa: este cambio solo existe en esta prueba y no se guarda en tu Mi proceso.</p>' : '') +
        '<div class="small text-danger d-none" data-ac="error"></div>' +
        '<div class="d-flex gap-2 mt-2"><button type="submit" class="btn btn-sm btn-primary" style="background:#f7931e;border-color:#f7931e;">Guardar cambio</button><button type="button" class="btn btn-sm btn-outline-secondary" data-ac="cancelar">Cancelar</button></div>' +
      '</form>';
    const q = k => cont.querySelector('[data-ac="' + k + '"]');
    const form = q('form'), error = q('error');
    q('abrir').onclick = () => { form.classList.remove('d-none'); q('abrir').classList.add('d-none'); q('cambio').focus(); };
    q('cancelar').onclick = () => { form.classList.add('d-none'); if (!opciones.sinBoton) q('abrir').classList.remove('d-none'); error.classList.add('d-none'); if (opciones.alCancelar) opciones.alCancelar(); };
    if (opciones.sinBoton) q('abrir').classList.add('d-none');
    q('area').onchange = () => q('otra').classList.toggle('d-none', q('area').value !== '__otra');
    form.onsubmit = async ev => {
      ev.preventDefault();
      const boton = form.querySelector('[type="submit"]');
      const mostrarError = m => { error.textContent = m; error.classList.remove('d-none'); };
      error.classList.add('d-none');
      boton.disabled = true;
      try {
        const res = await fetch('backend/wizard_proceso_guardar.php', {
          method: 'POST', credentials: 'same-origin',
          body: new URLSearchParams({ operacion: 'crear_proceso', area_opcion: q('area').value, area_otra: q('otra').value, cambio: q('cambio').value, ensayo_quiz: ES_PREVIEW ? QUIZ_ID : '', csrf_token: CSRF_TOKEN })
        });
        const datos = await res.json();
        if (!datos.success) { mostrarError(datos.message || 'No se pudo guardar el cambio.'); return; }
        const area = q('area').value === '__otra' ? q('otra').value.trim() : q('area').value;
        onCreado({ id: datos.proceso_id, cambio: q('cambio').value.trim(), area: area });
        form.reset(); q('otra').classList.add('d-none');
        form.classList.add('d-none'); if (!opciones.sinBoton) q('abrir').classList.remove('d-none');
      } catch (e) { mostrarError('Error de red al guardar el cambio.'); }
      finally { boton.disabled = false; }
    };
    return {
      abrir: () => { form.classList.remove('d-none'); q('abrir').classList.add('d-none'); q('cambio').focus(); },
      // Cierra sin avisar «cancelar» (cuando en el selector se eligió otra opción).
      cerrar: () => { form.classList.add('d-none'); error.classList.add('d-none'); if (!opciones.sinBoton) q('abrir').classList.remove('d-none'); },
    };
  }
  // En el selector de inicio, «Otro: crear un cambio nuevo…» abre el formulario en línea.
  const selInicio = document.getElementById('quizCambioId');
  const agregarInicio = montarAgregarCambio(document.getElementById('quizAgregarCambio'), nuevo => {
    const op = document.createElement('option');
    op.value = nuevo.id; op.textContent = nuevo.cambio + ' · ' + nuevo.area; op.dataset.area = nuevo.area;
    const otro = selInicio.querySelector('option[value="__nuevo"]');
    selInicio.insertBefore(op, otro);
    selInicio.value = String(nuevo.id);
    selInicio.dispatchEvent(new Event('change'));
  }, { sinBoton: Boolean(selInicio && selInicio.querySelector('option[value="__nuevo"]')), alCancelar: () => { if (selInicio && selInicio.value === '__nuevo') { selInicio.value = ''; selInicio.dispatchEvent(new Event('change')); } } });
  if (selInicio && agregarInicio) selInicio.addEventListener('change', () => { if (selInicio.value === '__nuevo') agregarInicio.abrir(); else agregarInicio.cerrar(); });
  const btnComenzar = document.getElementById('btnComenzarQuiz');

  // «Salir y guardar» regresa a donde se abrió el Wizard en página completa
  // (lección, curso, evento o Mi proceso). Se recuerda en sessionStorage porque
  // al iniciar/avanzar la página se recarga y el referrer pasa a ser el propio
  // Wizard. Abierto directo (sin origen reconocido) conserva la salida general.
  const CLAVE_VOLVER = 'pfWizardVolver:' + QUIZ_ID;
  function origenReconocido(url) {
    if (!url) return null;
    let u;
    try { u = new URL(url); } catch (e) { return null; }
    if (u.origin !== location.origin) return null;
    const accion = u.searchParams.get('action') || '';
    if (/\/index\.php$|\/plataforma\/?$/.test(u.pathname) && ['leccion', 'curso', 'evento'].includes(accion)) return u;
    if (/\/panel\/dashboard\.php$/.test(u.pathname) && accion === 'mis_quizzes') return u;
    return null;
  }
  if (!ES_EMBEBIDO) {
    try {
      const ref = origenReconocido(document.referrer);
      const esElMismoWizard = /[?&]action=quiz_dinamico(&|$)/.test(document.referrer || '');
      if (ref) {
        if (ref.searchParams.get('action') === 'leccion') ref.hash = 'pfWizardTarjeta';
        sessionStorage.setItem(CLAVE_VOLVER, ref.href);
      } else if (!esElMismoWizard) {
        sessionStorage.removeItem(CLAVE_VOLVER);
      }
    } catch (e) { /* sin sessionStorage: salida general */ }
  }
  function urlVolver() {
    try { return origenReconocido(sessionStorage.getItem(CLAVE_VOLVER))?.href || null; } catch (e) { return null; }
  }
  const contenedorEnCurso = document.getElementById('pfQuizEnCurso');

  // Dentro del modal de leccion.php (ES_EMBEBIDO) nunca se navega la ventana
  // completa — eso detendría el audio en reproducción. En su lugar se avisa
  // al modal (pf:wizard-recargar) con la URL que habría cargado, y es él
  // quien vuelve a pedir el fragmento por fetch dentro de sí mismo.
  function irA(url){
    if (ES_EMBEBIDO) {
      document.dispatchEvent(new CustomEvent('pf:wizard-recargar', { detail: { url } }));
    } else {
      location.href = url;
    }
  }

  async function iniciar(){
    const selector = document.getElementById('quizCambioId');
    const cambio = CAMBIO_ID || Number(selector?.value);
    if (REQUIERE_CAMBIO && !cambio) {
      selector?.focus();
      alert(selector?.value === '__nuevo' ? 'Guarda primero tu cambio nuevo (o cancélalo) y después comienza.' : 'Selecciona un cambio antes de comenzar.');
      return;
    }
    btnComenzar.disabled = true;
    try {
      const res = await fetch('backend/quiz_dinamico_iniciar.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: new URLSearchParams({ quiz_id: QUIZ_ID, cambio_id: cambio || '', accion_id: document.getElementById('quizAccionId')?.value || '', area: document.getElementById('quizAreaId')?.value || '', preview: ES_PREVIEW ? '1' : '0', consentimiento_ia: document.getElementById('consentimientoIa')?.checked ? '1' : '0', csrf_token: CSRF_TOKEN }),
      });
      const datos = await res.json();
      if (!datos.success) { alert(datos.message || 'No se pudo iniciar el Wizard.'); return; }
      if (REQUIERE_CAMBIO) {
        irA('?action=quiz_dinamico&id=' + QUIZ_ID + (ES_PREVIEW ? '&preview=1' : '') + '&cambio=' + datos.cambio_id);
      } else if (ES_EMBEBIDO) {
        document.dispatchEvent(new CustomEvent('pf:wizard-recargar', { detail: { url: null } }));
      } else {
        location.reload();
      }
    } catch (e) { alert('Error de red al iniciar el Wizard.'); }
    finally { btnComenzar.disabled = false; }
  }
  if (btnComenzar) btnComenzar.onclick = iniciar;

  // Selector de cambio: destino de su cadena, filtro por área y acciones del cambio.
  const ACCIONES_POR_CAMBIO = <?= json_encode((object) array_map(static fn($p) => array_values(array_map(static fn($a) => ['id' => (int) $a['id'], 'descripcion' => $a['descripcion']], array_filter($p['acciones'] ?? [], static fn($a) => $a['estado'] !== 'descartada'))), array_column($opcionesCambio, null, 'id')), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
  const selCambio = document.getElementById('quizCambioId');
  const cajaDestino = document.getElementById('quizDestinoCambio');
  let destinoAceptadoAqui = false;
  function actualizarDestino() {
    if (!selCambio || !cajaDestino) return;
    const op = selCambio.selectedOptions[0];
    destinoAceptadoAqui = false;
    const texto = op && op.dataset.destino;
    cajaDestino.classList.toggle('d-none', !texto);
    cajaDestino.querySelector('span').textContent = texto || '';
    const botones = cajaDestino.querySelector('[data-destino-botones]');
    botones.classList.toggle('d-none', !(op && op.dataset.url));
    if (op && op.dataset.url) cajaDestino.querySelector('[data-destino-ir]').href = op.dataset.url;
    if (btnComenzar) btnComenzar.disabled = Boolean(op && op.dataset.url);
    const bloque = document.getElementById('quizAccionesBloque');
    if (bloque) {
      const lista = (op && ACCIONES_POR_CAMBIO[op.value]) || [];
      bloque.classList.toggle('d-none', !(op && op.value && op.value !== '__nuevo'));
      const sel = document.getElementById('quizAccionId');
      sel.innerHTML = '<option value="">Sin elegir una acción</option>' + lista.map(a => '<option value="' + a.id + '">' + escapeHtml(a.descripcion) + '</option>').join('');
    }
  }
  if (selCambio) {
    selCambio.addEventListener('change', actualizarDestino);
    cajaDestino?.querySelector('[data-destino-aqui]')?.addEventListener('click', () => { destinoAceptadoAqui = true; cajaDestino.querySelector('[data-destino-botones]').classList.add('d-none'); if (btnComenzar) btnComenzar.disabled = false; });
    const selArea = document.getElementById('quizAreaId');
    selArea?.addEventListener('change', () => {
      Array.from(selCambio.options).forEach(o => { if (o.value && o.value !== '__nuevo') o.hidden = Boolean(selArea.value && o.dataset.area !== selArea.value); });
      if (selCambio.selectedOptions[0]?.hidden) { selCambio.value = ''; actualizarDestino(); }
    });
  }
  document.getElementById('quizAccionAgregar')?.addEventListener('click', async () => {
    const input = document.getElementById('quizAccionNueva');
    const texto = input.value.trim();
    if (!texto || !selCambio.value) { input.focus(); return; }
    if (!confirm(ES_PREVIEW ? '¿Agregar la acción «' + texto + '» solo a esta prueba? (No se guarda en Mi proceso.)' : '¿Agregar la acción «' + texto + '» a este cambio en Mi proceso?')) return;
    try {
      const res = await fetch('backend/wizard_proceso_guardar.php', { method: 'POST', credentials: 'same-origin',
        body: new URLSearchParams({ operacion: 'crear_accion', proceso_id: selCambio.value, descripcion: texto, ensayo_quiz: ES_PREVIEW ? QUIZ_ID : '', csrf_token: CSRF_TOKEN }) });
      const datos = await res.json();
      if (!datos.success) { alert(datos.message || 'No se pudo agregar la acción.'); return; }
      location.reload();
    } catch (e) { alert('Error de red al agregar la acción.'); }
  });

  // Operación del Wizard al terminar: nada se escribe sin confirmación.
  document.querySelectorAll('#wzOperacion [data-op]').forEach(b => b.addEventListener('click', async () => {
    const caja = document.getElementById('wzOperacion');
    const msg = caja.querySelector('[data-op-msg]');
    caja.querySelectorAll('[data-op]').forEach(x => x.disabled = true);
    try {
      const res = await fetch('backend/wizard_operacion.php', { method: 'POST', credentials: 'same-origin',
        body: new URLSearchParams({ sesion_id: caja.dataset.sesionId, decision: b.dataset.op, area: document.getElementById('wzOperacionArea')?.value || '', csrf_token: CSRF_TOKEN }) });
      const datos = await res.json();
      msg.textContent = datos.message || '';
      msg.className = 'small mt-2 ' + (datos.success ? 'text-success' : 'text-danger');
      if (!datos.success) caja.querySelectorAll('[data-op]').forEach(x => x.disabled = false);
    } catch (e) { msg.textContent = 'Error de red. Intenta de nuevo.'; caja.querySelectorAll('[data-op]').forEach(x => x.disabled = false); }
  }));

  document.querySelectorAll('#wzAcciones [data-op]').forEach(b => b.addEventListener('click', async () => {
    const caja = document.getElementById('wzAcciones');
    const msg = caja.querySelector('[data-op-msg]');
    const seleccion = [];
    if (b.dataset.op === 'confirmar') {
      caja.querySelectorAll('[data-accion-check]:checked').forEach(chk => {
        const campo = caja.querySelector('[data-accion-texto="' + chk.dataset.grupo + '-' + chk.dataset.accion + '"]');
        seleccion.push({ grupo: Number(chk.dataset.grupo), accion: Number(chk.dataset.accion), descripcion: campo ? campo.value : '' });
      });
      if (!seleccion.length) {
        msg.textContent = 'Elige al menos una acción nueva.';
        msg.className = 'small mt-2 text-danger';
        return;
      }
    }
    caja.querySelectorAll('button,[data-accion-check],input').forEach(x => x.disabled = true);
    try {
      const res = await fetch('backend/wizard_acciones_confirmar.php', { method: 'POST', credentials: 'same-origin',
        body: new URLSearchParams({ sesion_id: caja.dataset.sesionId, decision: b.dataset.op, seleccion: JSON.stringify(seleccion), csrf_token: CSRF_TOKEN }) });
      const datos = await res.json();
      msg.textContent = datos.message || '';
      msg.className = 'small mt-2 ' + (datos.success ? 'text-success' : 'text-danger');
      if (datos.success) setTimeout(() => location.reload(), 700);
      else caja.querySelectorAll('button,[data-accion-check],input').forEach(x => x.disabled = false);
    } catch (e) {
      msg.textContent = 'Error de red. Intenta de nuevo.';
      msg.className = 'small mt-2 text-danger';
      caja.querySelectorAll('button,[data-accion-check],input').forEach(x => x.disabled = false);
    }
  }));

  async function cargarPregunta(sesionId, preguntaId){
    try {
      const res = await fetch('backend/quiz_dinamico_pregunta.php?sesion_id=' + sesionId + '&pregunta_id=' + preguntaId);
      const datos = await res.json();
      if (!datos.success) { contenedorEnCurso.innerHTML = '<p class="text-danger">' + escapeHtml(datos.message || 'No se pudo cargar la pregunta.') + '</p>'; return; }
      if (Object.prototype.hasOwnProperty.call(datos, 'completado')) { continuarConRespuesta(sesionId, datos); return; }
      progresoBloque = { bloque: datos.bloque ?? null, total: datos.total_bloques ?? null, extra: datos.pregunta_extra === true };
      pintarPregunta(sesionId, datos.pregunta, datos.puede_regresar === true);
    } catch (e) { contenedorEnCurso.innerHTML = '<p class="text-danger">Error de red.</p>'; }
  }

  function continuarConRespuesta(sesionId, datos){
    if (datos.completado) {
      irA(urlResultado(sesionId));
    } else {
      cargarPregunta(sesionId, datos.siguiente_pregunta_id);
    }
  }

  async function consultarEstado(sesionId) {
    try {
      const res = await fetch('backend/quiz_dinamico_estado.php?sesion_id=' + encodeURIComponent(sesionId), { cache: 'no-store' });
      const datos = await res.json();
      return datos.success ? datos : null;
    } catch (e) { return null; }
  }

  // Si la respuesta tardó o se cortó, el estado real dice qué sigue:
  // devuelve true si pudo continuar (resultado o siguiente pregunta).
  async function continuarSegunEstado(sesionId, preguntaId) {
    const est = await consultarEstado(sesionId);
    if (!est) return false;
    if (est.estado === 'completada') { irA(urlResultado(sesionId)); return true; }
    if (est.estado === 'en_progreso' && est.pregunta_actual_id && est.pregunta_actual_id !== Number(preguntaId)) {
      cargarPregunta(sesionId, est.pregunta_actual_id); return true;
    }
    return false;
  }

  function urlResultado(sesionId) {
    return '?action=quiz_dinamico&id=' + QUIZ_ID + '&sesion=' + sesionId
      + (ES_PREVIEW ? '&preview=1' : '') + (CAMBIO_ID ? '&cambio=' + CAMBIO_ID : '');
  }

  // «Editar mis respuestas» (y el para qué de un cambio): deja escrita o
  // marcada la respuesta anterior para que solo se cambie lo necesario.
  function precargarRespuesta(pregunta){
    const ids = (pregunta.opciones_iniciales || []).map(String);
    const campo = document.getElementById('respuestaTexto');
    if (campo && pregunta.valor_inicial != null) campo.value = pregunta.valor_inicial;
    const lista = document.getElementById('respuestaLista');
    if (lista && ids.length) lista.value = ids[0];
    contenedorEnCurso.querySelectorAll('.respuesta-check').forEach(ch => { if (ids.includes(ch.value)) ch.checked = true; });
    contenedorEnCurso.querySelectorAll('.btn-opcion-quiz').forEach(b => {
      if (ids.includes(b.dataset.opcionId)) {
        b.classList.add('active');
        b.insertAdjacentHTML('beforeend', ' <span class="badge text-bg-light border ms-1">Tu respuesta anterior</span>');
      }
    });
    if (pregunta.editando) {
      const tarjeta = contenedorEnCurso.querySelectorAll('.card')[1];
      tarjeta?.insertAdjacentHTML('afterbegin', '<div class="alert alert-info small py-2 mb-3"><i class="bi bi-pencil" aria-hidden="true"></i> Estás editando: tu respuesta anterior ya está puesta. Cámbiala si quieres o toca «Continuar».</div>');
    }
  }

  // «Tus cambios»: cada cambio se puede elegir como el cambio con el que se
  // trabaja este Wizard (proceso_id de la sesión).
  // «Tus cambios» en una pregunta: el mismo desplegable que el selector de
  // inicio; el cambio elegido queda como el cambio con el que se trabaja
  // este Wizard (proceso_id de la sesión).
  function opcionCambio(c){
    return '<option value="' + Number(c.id) + '" data-cambio="' + escapeHtml(c.cambio).replace(/"/g, '&quot;') + '" data-area="' + escapeHtml(c.area).replace(/"/g, '&quot;') + '"' + (c.actual ? ' selected' : '') + '>' + escapeHtml(c.cambio + ' · ' + c.area) + '</option>';
  }

  function elegirCambioSesion(sesionId, cambioId, alFallar){
    const sel = document.getElementById('wzSelCambio');
    const aviso = document.getElementById('wzCambioAviso');
    if (!sel || !cambioId) return;
    sel.disabled = true;
    const mostrar = (txt, ok) => { if (!aviso) return; aviso.textContent = txt; aviso.className = 'small mt-2 ' + (ok ? 'text-success' : 'text-danger'); };
    fetch('backend/quiz_dinamico_elegir_cambio.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
      body: new URLSearchParams({ sesion_id: sesionId, cambio_id: cambioId, csrf_token: CSRF_TOKEN }),
    }).then(r => r.json()).then(d => {
      if (!d.success) { mostrar(d.message || 'No se pudo elegir el cambio.', false); if (alFallar) alFallar(); return; }
      // W02: otro cambio = otra práctica; la actual queda en pausa en el servidor.
      if (d.redirigir) { mostrar(d.message, true); irA(d.redirigir); return; }
      if (!d.referencia) CAMBIO_ID = Number(d.cambio_id) || CAMBIO_ID;
      const op = sel.querySelector('option[value="' + cambioId + '"]');
      pintarFocoCambio(op ? { id: cambioId, cambio: op.dataset.cambio, area: op.dataset.area, esReferencia: !!d.referencia } : null);
      // El servidor suelta la acción al cambiar de cambio: el menú de acciones lo refleja.
      const selAccion = document.getElementById('wzSelAccion');
      const opAccion = selAccion?.selectedOptions[0];
      if (opAccion && opAccion.dataset.cambioId && Number(opAccion.dataset.cambioId) !== Number(cambioId)) selAccion.value = '';
      const campo = document.getElementById('respuestaTexto');
      if (op && campo && campo.dataset.llenaConCambio === '1' && (campo.type === 'hidden' || !campo.value || campo.dataset.autollenado === '1')) {
        campo.value = op.dataset.cambio; campo.dataset.autollenado = '1';
      }
      if (!d.referencia && !ES_EMBEBIDO && REQUIERE_CAMBIO) {
        const u = new URL(location.href); u.searchParams.set('cambio', CAMBIO_ID); history.replaceState(null, '', u);
      }
      mostrar(d.message, true);
    }).catch(() => { mostrar('No se pudo elegir el cambio. Revisa tu conexión e inténtalo de nuevo.', false); if (alFallar) alFallar(); })
      .finally(() => { sel.disabled = false; });
  }

  function montarSelectorCambiosPregunta(sesionId){
    const sel = document.getElementById('wzSelCambio');
    if (!sel) return;
    let previo = sel.value;
    const agregar = montarAgregarCambio(document.getElementById('wzAgregarCambio'), nuevo => {
      sel.querySelector('option[value=""]').textContent = 'Selecciona uno de tus cambios activos';
      sel.querySelector('option[value="__nuevo"]').insertAdjacentHTML('beforebegin', opcionCambio(nuevo));
      sel.value = String(nuevo.id);
      sel.dispatchEvent(new Event('change'));
    }, { sinBoton: true, alCancelar: () => { sel.value = previo; } });
    sel.addEventListener('change', () => {
      if (sel.value === '__nuevo') { agregar?.abrir(); return; }
      agregar?.cerrar();
      if (!sel.value) { sel.value = previo; return; }
      const elegido = sel.value;
      elegirCambioSesion(sesionId, Number(elegido), () => { sel.value = previo; });
      previo = elegido;
    });
  }

  // «Tus acciones»: desplegable con las acciones de TODOS sus cambios
  // (agrupadas por cambio) y «Agregar una acción nueva…» vinculada al cambio
  // que la persona elija. Elegir una acción también fija su cambio en la sesión.
  function htmlSelectorAcciones(grupos, dentro){
    const hayCambios = grupos.length > 0;
    const hayActual = grupos.some(g => g.acciones.some(a => a.actual));
    const totalAcciones = grupos.reduce((n, g) => n + g.acciones.length, 0);
    const attr = t => escapeHtml(t).replace(/"/g, '&quot;');
    let h = (dentro ? '' : '<label class="form-label fw-semibold" for="wzSelAccion">¿Con qué acción quieres trabajar?</label>') +
      '<select class="form-select" id="wzSelAccion"' + (dentro ? ' aria-label="Tu acción"' : '') + '>' +
      '<option value=""' + (hayActual ? '' : ' selected') + '>' + (totalAcciones ? 'Selecciona una de tus acciones' : (hayCambios ? 'Aún no tienes acciones: agrega una' : 'Aún no tienes cambios en Mi proceso')) + '</option>';
    grupos.forEach(g => {
      h += '<optgroup label="' + attr(g.cambio + ' · ' + g.area) + '">';
      if (!g.acciones.length) h += '<option disabled>(sin acciones todavía)</option>';
      g.acciones.forEach(a => {
        h += '<option value="' + Number(a.id) + '" data-descripcion="' + attr(a.descripcion) + '" data-cambio-id="' + Number(g.cambio_id) + '"' + (a.actual ? ' selected' : '') + '>' +
          escapeHtml(a.descripcion) + (a.estado ? ' (' + escapeHtml(a.estado) + ')' : '') + '</option>';
      });
      h += '</optgroup>';
    });
    if (hayCambios) h += '<option value="__nueva">＋ Agregar una acción nueva…</option>';
    h += '</select>';
    h += '<div class="form-text">' + (hayCambios ? 'Están las acciones de todos tus cambios, agrupadas por cambio.' : 'Para agregar acciones primero necesitas un cambio en Mi proceso.') + '</div>';
    h += '<div class="small d-none" id="wzAccionAviso" role="status"></div>';
    if (hayCambios) {
      const actual = grupos.find(g => g.actual) || grupos[0];
      h += '<form class="border rounded-3 bg-light p-3 mt-2 d-none" id="wzFormAccion">' +
        '<div class="mb-2"><label class="form-label small fw-semibold" for="wzAccionDesc">Nueva acción</label>' +
        '<textarea class="form-control form-control-sm" id="wzAccionDesc" rows="2" maxlength="700" placeholder="¿Qué vas a hacer?"></textarea></div>' +
        '<div class="mb-2"><label class="form-label small fw-semibold" for="wzAccionCambio">¿A qué cambio la vinculas?</label>' +
        '<select class="form-select form-select-sm" id="wzAccionCambio">' +
        grupos.map(g => '<option value="' + Number(g.cambio_id) + '"' + (g === actual ? ' selected' : '') + '>' + escapeHtml(g.cambio + ' · ' + g.area) + '</option>').join('') +
        '</select></div>' +
        '<div class="small text-danger d-none" id="wzAccionError"></div>' +
        '<div class="d-flex gap-2 mt-2"><button type="submit" class="btn btn-sm btn-primary" style="background:#f7931e;border-color:#f7931e;">Guardar acción</button>' +
        '<button type="button" class="btn btn-sm btn-outline-secondary" id="wzAccionCancelar">Cancelar</button></div></form>';
    }
    return h;
  }

  // Tarjeta comparativa: perspectivas lado a lado (una debajo de otra en el celular).
  function montarTarjeta(sesionId, preguntaId){
    const caja = document.getElementById('wzTarjeta');
    if (!caja) return;
    const enviar = datos => fetch('backend/quiz_dinamico_tarjeta.php', {
      method: 'POST', credentials: 'same-origin',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
      body: new URLSearchParams(Object.assign({ sesion_id: sesionId, pregunta_id: preguntaId, csrf_token: CSRF_TOKEN }, datos)),
    }).then(r => r.json());
    const valorHtml = (v, p, c) => {
      const editar = '<button type="button" class="btn btn-link btn-sm p-0 ms-1 align-baseline wz-tarjeta-editar" data-p="' + p + '" data-c="' + c + '">' + (v.tipo === 'vacio' ? 'Agregar' : 'Corregir') + '</button>';
      if (v.tipo === 'cita') return '<span>«' + escapeHtml(v.texto) + '»</span> <span class="badge text-bg-light border fw-normal">Tus palabras</span>';
      if (v.tipo === 'interpretacion') return '<span class="fst-italic">' + escapeHtml(v.texto) + '</span> <span class="badge text-bg-warning fw-normal">Interpretación de Arjuna</span>' + editar;
      if (v.tipo === 'corregido') return '<span>' + escapeHtml(v.texto) + '</span> <span class="badge text-bg-success fw-normal">Corregido por ti</span>' + editar;
      return '<span class="text-muted">Sin información todavía</span>' + editar;
    };
    // W06: en pantallas angostas se compara por aspecto (sin desplazamiento
    // horizontal); se puede alternar a «por perspectiva». El esquema es opcional.
    let vistaTarjeta = window.matchMedia('(max-width: 767.98px)').matches ? 'aspecto' : 'perspectiva';
    let ultimaTarjeta = null;
    const pintar = t => {
      ultimaTarjeta = t;
      const pers = t.perspectivas || [], campos = t.campos || [], n = pers.length;
      const valor = (p, c) => (pers[p].valores || [])[c] || { tipo: 'vacio', texto: '' };
      const celda = (p, c, etiqueta) => '<div class="mb-2 wz-tarjeta-valor" data-p="' + p + '" data-c="' + c + '" style="overflow-wrap:anywhere"><div class="small text-muted">' + escapeHtml(etiqueta) + '</div><div>' + valorHtml(valor(p, c), p, c) + '</div></div>';
      let h = '<div class="d-flex flex-wrap align-items-center gap-2 mb-2"><i class="bi bi-layout-split" aria-hidden="true"></i><strong class="me-auto">Tus perspectivas, lado a lado</strong>'
        + (campos.length > 1 || n > 1 ? '<button type="button" class="btn btn-sm btn-outline-secondary wz-tarjeta-vista" aria-pressed="' + (vistaTarjeta === 'aspecto') + '">' + (vistaTarjeta === 'aspecto' ? 'Ver por perspectiva' : 'Ver por aspecto') + '</button>' : '') + '</div>';
      if (vistaTarjeta === 'aspecto') {
        campos.forEach((campo, c) => {
          h += '<div class="border rounded p-2 mb-2 bg-body"><div class="fw-semibold mb-2">' + escapeHtml(campo) + '</div>';
          pers.forEach((per, p) => { h += celda(p, c, per.titulo); });
          h += '</div>';
        });
      } else {
        h += '<div class="row row-cols-1 ' + (n >= 3 ? 'row-cols-lg-3' : 'row-cols-md-2') + ' g-2">';
        pers.forEach((per, p) => {
          h += '<div class="col"><div class="border rounded p-2 h-100 bg-body"><div class="fw-semibold mb-2">' + escapeHtml(per.titulo) + '</div>';
          campos.forEach((campo, c) => { h += celda(p, c, campo); });
          h += '</div></div>';
        });
        h += '</div>';
      }
      if (t.esquema && n > 1 && t.con_ia) {
        // Esquema: cada aspecto como recorrido entre perspectivas; el texto equivalente va debajo.
        const txt = v => v.tipo === 'vacio' ? 'sin información' : v.texto;
        let figura = '', texto = '';
        campos.forEach((campo, c) => {
          figura += '<div class="mb-2"><div class="small fw-semibold mb-1">' + escapeHtml(campo) + '</div><div class="d-flex flex-wrap align-items-center gap-1">'
            + pers.map((per, p) => '<span class="badge rounded-pill ' + (valor(p, c).tipo === 'vacio' ? 'text-bg-light border text-muted' : 'text-bg-light border') + ' text-wrap text-start fw-normal" style="max-width:100%">' + escapeHtml(per.titulo) + ': ' + escapeHtml(txt(valor(p, c))) + '</span>').join('<i class="bi bi-arrow-right text-muted" aria-hidden="true"></i>')
            + '</div></div>';
          texto += '<li>' + escapeHtml(campo) + ': ' + pers.map((per, p) => escapeHtml(per.titulo) + ', ' + escapeHtml(txt(valor(p, c)))).join('; luego ') + '.</li>';
        });
        h += '<div class="border-top mt-2 pt-2 wz-tarjeta-esquema"><div class="small text-muted mb-2"><i class="bi bi-diagram-3 me-1" aria-hidden="true"></i>Esquema</div><div aria-hidden="true">' + figura + '</div>'
          + '<details class="small"><summary>Ver el esquema como texto</summary><ul class="mb-0 mt-1">' + texto + '</ul></details></div>';
      }
      h += '<div class="small text-muted mt-2">«Tus palabras» son citas de lo que escribiste. Lo marcado como interpretación lo resumió Arjuna: corrígelo si no es exacto. «Agregar» completa lo que falta.</div>';
      caja.innerHTML = h;
    };
    caja.addEventListener('click', ev => {
      if (ev.target.closest('.wz-tarjeta-vista')) { vistaTarjeta = vistaTarjeta === 'aspecto' ? 'perspectiva' : 'aspecto'; if (ultimaTarjeta) pintar(ultimaTarjeta); return; }
      const btn = ev.target.closest('.wz-tarjeta-editar');
      if (!btn) return;
      const celda = caja.querySelector('.wz-tarjeta-valor[data-p="' + btn.dataset.p + '"][data-c="' + btn.dataset.c + '"] > div:last-child');
      const actual = celda.querySelector('span')?.textContent.replace(/^«|»$/g, '') || '';
      celda.innerHTML = '<textarea class="form-control form-control-sm mb-1" rows="2" maxlength="300"></textarea><div class="d-flex gap-2"><button type="button" class="btn btn-sm btn-primary wz-tarjeta-guardar">Guardar</button><button type="button" class="btn btn-sm btn-outline-secondary wz-tarjeta-cancelar">Cancelar</button></div><div class="small text-danger d-none"></div>';
      const area = celda.querySelector('textarea');
      area.value = btn.textContent === 'Agregar' ? '' : actual;
      area.focus();
      celda.querySelector('.wz-tarjeta-cancelar').onclick = () => cargar();
      celda.querySelector('.wz-tarjeta-guardar').onclick = ev2 => {
        ev2.target.disabled = true;
        enviar({ operacion: 'corregir', perspectiva: btn.dataset.p, campo: btn.dataset.c, texto: area.value })
          .then(d => { if (!d.success) throw new Error(d.message || ''); pintar(d.tarjeta); })
          .catch(err => { const e = celda.querySelector('.text-danger'); e.textContent = err.message || 'No se pudo guardar. Revisa tu conexión.'; e.classList.remove('d-none'); ev2.target.disabled = false; });
      };
    });
    const cargar = () => enviar({ operacion: 'obtener' })
      .then(d => { if (!d.success) throw new Error(d.message || ''); pintar(d.tarjeta); })
      .catch(err => { caja.innerHTML = '<div class="small text-danger">' + escapeHtml(err.message || 'No se pudo preparar la tarjeta comparativa.') + ' <button type="button" class="btn btn-link btn-sm p-0 align-baseline" id="wzTarjetaReintentar">Reintentar</button></div>'; document.getElementById('wzTarjetaReintentar').onclick = cargar; });
    cargar();
  }

  function montarSelectorAcciones(sesionId){
    const sel = document.getElementById('wzSelAccion');
    if (!sel) return;
    const form = document.getElementById('wzFormAccion');
    const aviso = document.getElementById('wzAccionAviso');
    const mostrar = (txt, ok) => { aviso.textContent = txt; aviso.className = 'small mt-2 ' + (ok ? 'text-success' : 'text-danger'); };
    let previo = sel.value;
    const aplicar = d => {
      if (d.redirigir) { mostrar(d.message, true); irA(d.redirigir); return; }
      if (!d.referencia) CAMBIO_ID = Number(d.cambio.id) || CAMBIO_ID;
      pintarFocoCambio(Object.assign({ esReferencia: !!d.referencia }, d.cambio));
      const selCambio = document.getElementById('wzSelCambio');
      if (selCambio && selCambio.querySelector('option[value="' + Number(d.cambio.id) + '"]')) selCambio.value = String(d.cambio.id);
      const campo = document.getElementById('respuestaTexto');
      if (campo && campo.dataset.llenaConAccion === '1' && (campo.type === 'hidden' || !campo.value || campo.dataset.autollenado === '1')) {
        campo.value = d.accion.descripcion; campo.dataset.autollenado = '1';
      }
      if (!d.referencia && !ES_EMBEBIDO && REQUIERE_CAMBIO) {
        const u = new URL(location.href); u.searchParams.set('cambio', CAMBIO_ID); history.replaceState(null, '', u);
      }
      mostrar(d.message, true);
    };
    const enviar = datos => fetch('backend/quiz_dinamico_elegir_accion.php', {
      method: 'POST', credentials: 'same-origin',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
      body: new URLSearchParams(Object.assign({ sesion_id: sesionId, csrf_token: CSRF_TOKEN }, datos)),
    }).then(r => r.json());
    const cerrarForm = () => { form?.classList.add('d-none'); document.getElementById('wzAccionError')?.classList.add('d-none'); };
    sel.addEventListener('change', () => {
      if (sel.value === '__nueva') { form?.classList.remove('d-none'); document.getElementById('wzAccionDesc')?.focus(); return; }
      cerrarForm();
      if (!sel.value) { sel.value = previo; return; }
      const elegido = sel.value;
      sel.disabled = true;
      enviar({ operacion: 'elegir', accion_id: elegido })
        .then(d => { if (!d.success) { mostrar(d.message || 'No se pudo elegir la acción.', false); sel.value = previo; return; } previo = elegido; aplicar(d); })
        .catch(() => { mostrar('No se pudo elegir la acción. Revisa tu conexión e inténtalo de nuevo.', false); sel.value = previo; })
        .finally(() => { sel.disabled = false; });
    });
    document.getElementById('wzAccionCancelar')?.addEventListener('click', () => { cerrarForm(); sel.value = previo; });
    form?.addEventListener('submit', ev => {
      ev.preventDefault();
      const error = document.getElementById('wzAccionError');
      const desc = document.getElementById('wzAccionDesc').value.trim();
      const cambioId = document.getElementById('wzAccionCambio').value;
      if (!desc) { error.textContent = 'Escribe la acción.'; error.classList.remove('d-none'); return; }
      const boton = form.querySelector('[type="submit"]');
      boton.disabled = true;
      enviar({ operacion: 'crear', descripcion: desc, cambio_id: cambioId })
        .then(d => {
          if (!d.success) { error.textContent = d.message || 'No se pudo guardar la acción.'; error.classList.remove('d-none'); return; }
          const grupo = [...sel.querySelectorAll('optgroup')].find(g => g.querySelector('option[data-cambio-id="' + Number(d.cambio.id) + '"]') || g.label === d.cambio.cambio + ' · ' + d.cambio.area);
          const op = document.createElement('option');
          op.value = d.accion.id; op.textContent = d.accion.descripcion + ' (En consideración)';
          op.dataset.descripcion = d.accion.descripcion; op.dataset.cambioId = d.cambio.id;
          if (grupo) { grupo.querySelector('option[disabled]')?.remove(); grupo.appendChild(op); }
          else sel.querySelector('option[value="__nueva"]').before(op);
          sel.querySelector('option[value=""]').textContent = 'Selecciona una de tus acciones';
          sel.value = String(d.accion.id); previo = sel.value;
          form.reset(); cerrarForm();
          aplicar(d);
        })
        .catch(() => { error.textContent = 'Error de red al guardar la acción.'; error.classList.remove('d-none'); })
        .finally(() => { boton.disabled = false; });
    });
  }

  // Barra fija «Trabajando en: …» con el cambio elegido (o null si no hay).
  function htmlFocoCambio(c){
    if (!c) return '';
    // W02: una referencia temporal se distingue del cambio con el que se trabaja.
    return '<div class="alert ' + (c.esReferencia ? 'alert-light border' : 'alert-warning border-warning') + ' py-2 px-3 mb-0 d-flex align-items-center gap-2">' +
      '<i class="bi ' + (c.esReferencia ? 'bi-signpost' : 'bi-bullseye') + '" aria-hidden="true"></i><div class="small"><span class="text-muted">' + (c.esReferencia ? 'Referencia de esta práctica (no se guarda nada en ese cambio):' : 'Trabajando en:') + '</span> ' +
      '<strong>' + escapeHtml(c.cambio) + '</strong>' + (c.area ? ' <span class="text-muted">· ' + escapeHtml(c.area) + '</span>' : '') + '</div></div>';
  }
  function pintarFocoCambio(c){
    const foco = document.getElementById('wzFocoCambio');
    if (!foco) return;
    foco.innerHTML = htmlFocoCambio(c);
    foco.classList.toggle('d-none', !c);
    if (c) document.getElementById('wzCambioSeleccionado')?.classList.add('d-none');
    ajustarFocoCambio();
  }
  // Se coloca justo debajo del menú del sitio (que se oculta/reaparece al hacer scroll).
  function ajustarFocoCambio(){
    const foco = document.getElementById('wzFocoCambio');
    if (!foco) return;
    let tope = 8;
    const nav = document.getElementById('navbar');
    if (nav) { const r = nav.getBoundingClientRect(); if (r.bottom > 0) tope += r.bottom; }
    foco.style.top = tope + 'px';
  }
  if (!window.pfWzFocoScroll) {
    window.pfWzFocoScroll = true;
    let pendiente = false, final = null;
    window.addEventListener('scroll', () => {
      clearTimeout(final); final = setTimeout(() => window.pfWzAjustarFoco?.(), 400);
      if (pendiente) return; pendiente = true;
      requestAnimationFrame(() => { pendiente = false; window.pfWzAjustarFoco?.(); });
    }, { passive: true });
    window.addEventListener('resize', () => window.pfWzAjustarFoco?.());
  }
  window.pfWzAjustarFoco = ajustarFocoCambio;

  function detenerNarracion() {
    if (narracionTimer) clearTimeout(narracionTimer);
    narracionTimer = null;
    audioNarracion.onended = null;
    audioNarracion.pause();
    try { audioNarracion.currentTime = 0; } catch (e) {}
  }

  async function reproducirNarracion() {
    const seg = narracionCola[narracionIndice];
    const estadoNarracion = document.getElementById('wzEstadoNarracion');
    if (!seg) {
      if (estadoNarracion) estadoNarracion.textContent = 'Narración terminada';
      return;
    }
    narracionEscuchada = true;
    audioNarracion.src = seg.url;
    audioNarracion.onended = () => {
      const pausa = Number(seg.pausa_despues || 0);
      narracionIndice += 1;
      if (pausa > 0 && narracionCola[narracionIndice]) {
        if (estadoNarracion) estadoNarracion.textContent = 'Pausa…';
        narracionTimer = setTimeout(() => { narracionTimer = null; reproducirNarracion(); }, pausa * 1000);
      } else {
        reproducirNarracion();
      }
    };
    if (estadoNarracion) estadoNarracion.textContent = 'Narrando…';
    // W07: sin doble reproducción. El audio de un documento se pausa (no se toca nada más).
    document.querySelectorAll('audio, video').forEach(m => { if (!m.paused) m.pause(); });
    await audioNarracion.play();
  }
  // Si se reproduce el audio de un documento, la narración solo se pausa: el Wizard no cambia.
  if (!window.pfWzGuardiaAudio) {
    window.pfWzGuardiaAudio = true;
    document.addEventListener('play', ev => {
      if (ev.target === audioNarracion || audioNarracion.paused) return;
      if (narracionTimer) { clearTimeout(narracionTimer); narracionTimer = null; }
      audioNarracion.pause();
      const estado = document.getElementById('wzEstadoNarracion');
      if (estado) estado.textContent = 'Narración en pausa';
    }, true);
  }

  // W07: dictado editable. Detiene la lectura, escribe en el campo y nunca envía
  // ni avanza: la persona revisa, corrige y pulsa Continuar. «Cancelar» deshace.
  const Reconocimiento = window.SpeechRecognition || window.webkitSpeechRecognition;
  function montarDictado(campo){
    if (!Reconocimiento || !campo || campo.type === 'hidden') return;
    const barra = document.createElement('div');
    barra.className = 'd-flex flex-wrap align-items-center gap-2 mb-3';
    barra.innerHTML = '<button type="button" class="btn btn-sm btn-outline-secondary" data-dictar aria-pressed="false"><i class="bi bi-mic me-1" aria-hidden="true"></i>Dictar</button>'
      + '<button type="button" class="btn btn-sm btn-link d-none" data-dictar-cancelar>Cancelar dictado</button>'
      + '<span class="small text-muted" data-dictar-estado role="status" aria-live="polite"></span>';
    campo.after(barra);
    const btn = barra.querySelector('[data-dictar]'), cancelar = barra.querySelector('[data-dictar-cancelar]'), estado = barra.querySelector('[data-dictar-estado]');
    let rec = null, base = '', previo = '';
    const terminar = (msg) => { if (rec) { try { rec.stop(); } catch (e) {} } rec = null; btn.setAttribute('aria-pressed', 'false'); btn.innerHTML = '<i class="bi bi-mic me-1" aria-hidden="true"></i>Dictar'; cancelar.classList.add('d-none'); estado.textContent = msg || ''; };
    btn.onclick = () => {
      if (rec) { terminar('Listo. Revisa el texto y pulsa Continuar cuando quieras.'); campo.focus(); return; }
      detenerNarracion();
      const estadoN = document.getElementById('wzEstadoNarracion'); if (estadoN) estadoN.textContent = 'Narración en pausa';
      previo = campo.value; base = campo.value ? campo.value.replace(/\s*$/, ' ') : '';
      rec = new Reconocimiento();
      rec.lang = 'es-MX'; rec.interimResults = true; rec.continuous = true;
      rec.onresult = ev => {
        let final = '', parcial = '';
        for (let i = 0; i < ev.results.length; i++) (ev.results[i].isFinal ? (final += ev.results[i][0].transcript) : (parcial += ev.results[i][0].transcript));
        campo.value = (base + final + parcial).replace(/\s+/g, ' ').trimStart();
        campo.dispatchEvent(new Event('input', { bubbles: true }));
      };
      rec.onerror = ev => terminar(ev.error === 'not-allowed' || ev.error === 'service-not-allowed' ? 'No hay permiso para usar el micrófono. Puedes escribir tu respuesta.' : 'El dictado se detuvo. Puedes seguir escribiendo.');
      rec.onend = () => { if (rec) terminar('Listo. Revisa el texto y pulsa Continuar cuando quieras.'); };
      try { rec.start(); } catch (e) { terminar('No se pudo iniciar el dictado.'); return; }
      btn.setAttribute('aria-pressed', 'true'); btn.innerHTML = '<i class="bi bi-stop-fill me-1" aria-hidden="true"></i>Terminar dictado';
      cancelar.classList.remove('d-none'); estado.textContent = 'Escuchando… lo que digas aparece en el campo.';
    };
    cancelar.onclick = () => { const r = rec; rec = null; if (r) { try { r.abort(); } catch (e) {} } campo.value = previo; terminar('Dictado cancelado.'); campo.focus(); };
  }

  function pintarPregunta(sesionId, pregunta, puedeRegresar){
    // Pregunta de opciones sin opciones (mal configurada): se responde con texto
    // para no dejar a la persona sin cómo avanzar (el servidor hace lo mismo).
    if (['opcion_unica', 'opcion_multiple', 'lista'].includes(pregunta.tipo) && !(pregunta.opciones || []).length) {
      pregunta.tipo = 'texto_corto';
      pregunta.comoTexto = true;
    }
    if (pregunta.solo_informativa) {
      pregunta.tipo = 'texto_corto';
      pregunta.comoTexto = false;
    }
    // Pregunta de opciones cuyas opciones son los cambios de la persona (sin
    // opciones propias + menú de cambios): el desplegable ES la respuesta, dentro
    // de la pregunta, en vez de mostrar el menú y además un campo de texto.
    const preguntaDeCambio = Boolean(pregunta.comoTexto && Array.isArray(pregunta.cambios));
    // Igual con el menú de acciones: la acción elegida es la respuesta.
    const preguntaDeAccion = Boolean(pregunta.comoTexto && !preguntaDeCambio && Array.isArray(pregunta.acciones));
    detenerNarracion();
    narracionCola = [];
    narracionIndice = 0;
    narracionEscuchada = false;
    narracionCargadaPara = null;
    narracionReiniciar = false;
    const tieneTexto = !pregunta.solo_informativa && !preguntaDeCambio && !preguntaDeAccion && (pregunta.tipo === 'texto_libre' || pregunta.tipo === 'texto_corto');
    const bloqueTxt = progresoBloque.bloque && progresoBloque.total
      ? 'Bloque ' + Math.min(progresoBloque.bloque, progresoBloque.total) + ' de ' + progresoBloque.total + (progresoBloque.extra ? ' · pregunta extra' : '')
      : '';
    let html = '';
    // W03: el historial conserva la bienvenida (con párrafos y negritas). En
    // Chat se ve como conversación; en Bloques, plegado sobre la tarea activa.
    if (Array.isArray(pregunta.historial) && pregunta.historial.length) {
      const turnos = pregunta.historial.map(turno => {
        const propio = turno.rol === 'tu';
        return '<div class="rounded-3 p-2 small' + (turno.bienvenida ? ' border' : '') + '" style="max-width:92%;overflow-wrap:anywhere;' + (propio ? 'margin-left:auto;background:#fff4e5' : 'background:#f4f6f8') + '"><div class="fw-semibold">' + (propio ? 'Tú' : (turno.bienvenida ? 'Arjuna · Bienvenida' : 'Arjuna')) + '</div>' + formatoTexto(turno.texto) + '</div>';
      }).join('');
      if (PRESENTACION === 'formulario') {
        const respondidas = pregunta.historial.filter(t => t.rol === 'tu').length;
        html += '<details class="card border-0 shadow-sm p-3 mb-3" id="wzHistorialBloques"><summary class="small fw-semibold">Ver la introducción y lo que ya respondiste' + (respondidas ? ' (' + respondidas + ')' : '') + '</summary><div class="d-grid gap-2 mt-3">' + turnos + '</div></details>';
      } else {
        html += '<div class="d-grid gap-2 mb-3" id="wzChat">' + turnos + '</div>';
      }
    }
    if (avisoRetoma) {
      html += '<div class="alert alert-light border small">' + escapeHtml(avisoRetoma) + '</div>';
      avisoRetoma = '';
    }
    const focoInicial = pregunta.cambio_actual || (pregunta.referencia ? Object.assign({ esReferencia: true }, pregunta.referencia) : null);
    html += '<div class="pf-wz-foco mb-3' + (focoInicial ? '' : ' d-none') + '" id="wzFocoCambio">' + htmlFocoCambio(focoInicial) + '</div>' +
      '<div class="card border-0 shadow-sm p-3 mb-3 pf-wz-cabecera">' +
      '<div class="fw-semibold mb-2">Asistente Arjuna para ' + escapeHtml(QUIZ_TITULO) + '</div>' +
      '<div class="d-flex flex-wrap align-items-center gap-2 gap-sm-3">' +
        '<button type="button" class="btn btn-warning rounded-circle pf-wz-play" id="btnWzPlay" style="width:52px;height:52px"' + (pregunta.narrar ? '' : ' disabled') + ' aria-label="Reproducir narración"><i class="bi bi-play-fill"></i></button>' +
        '<button type="button" class="btn btn-outline-secondary btn-sm" id="btnWzRepetir"' + (pregunta.narrar ? '' : ' disabled') + '>Repetir</button>' +
        '<button type="button" class="btn btn-outline-secondary btn-sm" id="btnWzDetener"' + (pregunta.narrar ? '' : ' disabled') + '>Detener</button>' +
        '<div class="flex-grow-1 small fw-semibold" id="wzEstadoNarracion">' + (pregunta.narrar ? 'Narración en pausa' : 'Esta pregunta no tiene narración') + '</div>' +
        '<div class="small text-muted">' + escapeHtml(bloqueTxt) + '</div>' +
      '</div>' +
      '<div class="d-flex flex-wrap gap-2 mt-3">' +
        '<button type="button" class="btn btn-outline-dark flex-fill" id="btnWzPreguntar"' + (tieneTexto && VOZ_DISPONIBLE ? '' : ' disabled') + '>Preguntar</button>' +
        '<button type="button" class="btn btn-outline-dark flex-fill" id="btnWzVerTexto">Ver texto</button>' +
        '<button type="button" class="btn btn-outline-dark flex-fill" id="btnWzSalir">Salir y guardar</button>' +
      '</div>' +
      '<div class="small text-muted mt-2 d-none" id="wzTextoCompleto">' + (pregunta.orientacion ? escapeHtml(pregunta.orientacion) : 'Esta pregunta no tiene texto de orientación.') + (pregunta.ayuda ? '<div class="mt-1">' + escapeHtml(pregunta.ayuda) + '</div>' : '') + '</div>' +
    '</div>';
    let selectorCambiosHtml = '';
    if (Array.isArray(pregunta.cambios)) {
      const hayActual = pregunta.cambios.some(c => c.actual);
      selectorCambiosHtml = (preguntaDeCambio ? '' : '<label class="form-label fw-semibold" for="wzSelCambio">¿Con qué cambio quieres continuar?</label>') +
        '<select class="form-select" id="wzSelCambio"' + (preguntaDeCambio ? ' aria-label="Tu cambio"' : '') + '>' +
        '<option value=""' + (hayActual ? '' : ' selected') + '>' + (pregunta.cambios.length ? 'Selecciona uno de tus cambios activos' : 'Aún no tienes cambios activos: elige «Otro»') + '</option>' +
        pregunta.cambios.map(opcionCambio).join('') +
        '<option value="__nuevo">Otro: crear un cambio nuevo…</option></select>' +
        '<div class="form-text">Este Wizard se trabajará con el cambio que elijas.</div>' +
        '<div class="small d-none" id="wzCambioAviso" role="status"></div><div class="mt-2" id="wzAgregarCambio"></div>';
      if (!preguntaDeCambio) html += '<div class="card border-0 shadow-sm p-3 mb-3 pf-wz-mis-cambios">' + selectorCambiosHtml + '</div>';
    }
    const selectorAccionesHtml = Array.isArray(pregunta.acciones) ? htmlSelectorAcciones(pregunta.acciones, preguntaDeAccion) : '';
    if (selectorAccionesHtml && !preguntaDeAccion) html += '<div class="card border-0 shadow-sm p-3 mb-3 pf-wz-mis-acciones">' + selectorAccionesHtml + '</div>';
    if (pregunta.comparar) html += '<div class="card border-0 shadow-sm p-3 mb-3 pf-wz-tarjeta" id="wzTarjeta" aria-live="polite"><div class="d-flex align-items-center gap-2 text-muted small"><span class="spinner-border spinner-border-sm" aria-hidden="true"></span> Arjuna está juntando tus respuestas para compararlas…</div></div>';
    html += '<div class="card border-0 shadow-sm p-3 mb-3">';
    if (pregunta.orientacion) html += '<div class="alert alert-light border mb-3 pf-quiz-orientacion"><i class="bi bi-compass me-1"></i>' + formatoTexto(pregunta.orientacion) + '</div>';
    // Un texto largo (enseñanza, instrucción) se lee como párrafo, no como título.
    if (String(pregunta.enunciado || '').length > 280) html += '<div class="mb-3 lh-base fs-6">' + formatoTexto(pregunta.enunciado) + '</div>';
    else html += '<h2 class="h5 mb-3">' + formatoTexto(pregunta.enunciado) + '</h2>';
    if (pregunta.ayuda) html += '<p class="text-muted">' + formatoTexto(pregunta.ayuda) + '</p>';
    // W03: los controles de respuesta van juntos; al confirmar una interpretación
    // se ocultan y la confirmación queda como la única tarea activa.
    html += '<div id="wzZonaRespuesta">';
    if (pregunta.tipo === 'texto_libre') {
      html += '<textarea class="form-control mb-3" id="respuestaTexto" rows="4"' + (pregunta.valor_inicial != null ? ' maxlength="2000"' : '') + '></textarea>';
      html += '<button class="btn btn-primary" id="btnResponder" style="background:#f7931e;border-color:#f7931e;">Continuar</button>';
    } else if (preguntaDeCambio) {
      html += '<div class="mb-3 pf-wz-mis-cambios">' + selectorCambiosHtml + '</div><input type="hidden" id="respuestaTexto">';
      html += '<button class="btn btn-primary" id="btnResponder" style="background:#f7931e;border-color:#f7931e;">Continuar</button>';
    } else if (preguntaDeAccion) {
      html += '<div class="mb-3 pf-wz-mis-acciones">' + selectorAccionesHtml + '</div><input type="hidden" id="respuestaTexto">';
      html += '<button class="btn btn-primary" id="btnResponder" style="background:#f7931e;border-color:#f7931e;">Continuar</button>';
    } else if (pregunta.tipo === 'texto_corto') {
      if (!pregunta.solo_informativa) html += '<input class="form-control mb-3" id="respuestaTexto" type="text" autocomplete="off"' + (pregunta.valor_inicial != null ? ' maxlength="2000"' : '') + '>';
      html += '<button class="btn btn-primary" id="btnResponder" style="background:#f7931e;border-color:#f7931e;">' + (pregunta.solo_informativa ? 'Continuar' : 'Continuar') + '</button>';
    } else if (pregunta.tipo === 'numero') {
      html += '<input class="form-control mb-3" id="respuestaTexto" type="number" step="any" inputmode="decimal">';
      html += '<button class="btn btn-primary" id="btnResponder" style="background:#f7931e;border-color:#f7931e;">Continuar</button>';
    } else if (pregunta.tipo === 'fecha') {
      html += '<input class="form-control mb-3" id="respuestaTexto" type="date">';
      html += '<button class="btn btn-primary" id="btnResponder" style="background:#f7931e;border-color:#f7931e;">Continuar</button>';
    } else if (pregunta.tipo === 'lista') {
      html += '<select class="form-select mb-3" id="respuestaLista"><option value="">Selecciona una opción</option>';
      pregunta.opciones.forEach(op => { html += '<option value="' + op.id + '">' + escapeHtml(op.texto) + '</option>'; });
      html += '</select><button class="btn btn-primary" id="btnResponderLista" style="background:#f7931e;border-color:#f7931e;">Continuar</button>';
    } else if (pregunta.tipo === 'opcion_multiple') {
      html += '<div class="d-grid gap-2 mb-3">';
      pregunta.opciones.forEach(op => {
        html += '<label class="form-check border rounded-3 p-3 ps-5 mb-0"><input class="form-check-input respuesta-check" type="checkbox" value="' + op.id + '"><span class="form-check-label">' + escapeHtml(op.texto) + '</span></label>';
      });
      html += '</div><button class="btn btn-primary" id="btnResponderChecks" style="background:#f7931e;border-color:#f7931e;">Continuar</button>';
    } else {
      html += '<div class="list-group mb-3">';
      pregunta.opciones.forEach(op => {
        html += '<button type="button" class="list-group-item list-group-item-action btn-opcion-quiz" data-opcion-id="' + op.id + '">' + escapeHtml(op.texto) + '</button>';
      });
      html += '</div>';
    }
    if (puedeRegresar) {
      html += '<div class="mt-3"><button type="button" class="btn btn-link text-muted px-0" id="btnRegresarPregunta">← Regresar</button></div>';
    }
    html += '</div></div>';
    if (PRESENTACION === 'conversacion' || PRESENTACION === 'hibrida') {
      html += '<div class="card border-0 shadow-sm p-3 mb-3" id="wzAclarar">' +
        '<label class="form-label small fw-semibold" for="wzDuda">Preguntar a Arjuna sin avanzar</label>' +
        '<div class="input-group"><input class="form-control" id="wzDuda" maxlength="500" autocomplete="off" placeholder="Por ejemplo: ¿qué alternativas ves tú?">' +
        '<button type="button" class="btn btn-outline-secondary" id="btnWzAclarar">Aclarar</button></div>' +
        '<div class="mt-2 d-grid gap-2" id="wzAclaraciones"></div></div>';
    }
    if (VOZ_DISPONIBLE && tieneTexto) {
      html += '<div class="mt-2"><button type="button" class="btn btn-outline-primary" id="btnRespuestaVoz"><i class="bi bi-mic"></i> Responder hablando</button></div>';
    }
    contenedorEnCurso.innerHTML = html;
    montarSelectorCambiosPregunta(sesionId);
    montarSelectorAcciones(sesionId);
    if (pregunta.comparar) montarTarjeta(sesionId, pregunta.id);
    precargarRespuesta(pregunta);
    if (tieneTexto) montarDictado(document.getElementById('respuestaTexto'));
    // W03: recargar con una interpretación pendiente la vuelve a mostrar (no repite el turno).
    if (pregunta.confirmacion_pendiente) tarjetaConfirmacion(sesionId, pregunta.confirmacion_pendiente);
    if (preguntaDeAccion) {
      const campo = document.getElementById('respuestaTexto');
      campo.dataset.llenaConAccion = '1';
      const op = document.getElementById('wzSelAccion')?.selectedOptions[0];
      if (!campo.value && op && op.dataset.descripcion) campo.value = op.dataset.descripcion;
    }
    pintarFocoCambio(pregunta.cambio_actual || (pregunta.referencia ? Object.assign({ esReferencia: true }, pregunta.referencia) : null));
    // Si la pregunta pide el cambio (menú de cambios + respuesta de texto), el
    // cambio elegido llena la respuesta; la persona puede ajustarla.
    if (pregunta.comoTexto && Array.isArray(pregunta.cambios)) {
      const campo = document.getElementById('respuestaTexto');
      if (campo) {
        campo.dataset.llenaConCambio = '1';
        campo.addEventListener('input', () => { delete campo.dataset.autollenado; });
        if (!campo.value && pregunta.cambio_actual) { campo.value = pregunta.cambio_actual.cambio; campo.dataset.autollenado = '1'; }
      }
    }

    const btnPlay = document.getElementById('btnWzPlay');
    const estadoNarracion = document.getElementById('wzEstadoNarracion');
    async function asegurarColaNarracion() {
      if (narracionCargadaPara === pregunta.id && narracionCola.length) return true;
      if (btnPlay) btnPlay.disabled = true;
      if (estadoNarracion) estadoNarracion.textContent = 'Preparando la narración…';
      try {
        const res = await fetch('backend/quiz_dinamico_narracion.php', {
          method: 'POST',
          headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
          body: new URLSearchParams({ sesion_id: sesionId, pregunta_id: pregunta.id, csrf_token: CSRF_TOKEN }),
        });
        const datos = await res.json();
        if (!datos.success) throw new Error(datos.message || 'No se pudo preparar la narración.');
        const segmentos = Array.isArray(datos.segmentos) && datos.segmentos.length
          ? datos.segmentos
          : (datos.url ? [{ url: datos.url, pausa_despues: 0 }] : []);
        if (!segmentos.length || !segmentos[0].url) throw new Error('No se pudo preparar la narración.');
        narracionCola = segmentos;
        narracionCargadaPara = pregunta.id;
        return true;
      } catch (e) {
        if (estadoNarracion) estadoNarracion.textContent = e.message || 'No se pudo reproducir la narración.';
        return false;
      } finally {
        if (btnPlay) btnPlay.disabled = false;
      }
    }
    btnPlay?.addEventListener('click', async () => {
      if (!pregunta.narrar) return;
      const enCurso = narracionCargadaPara === pregunta.id && ((!audioNarracion.paused && !audioNarracion.ended) || narracionTimer);
      if (enCurso) {
        if (narracionTimer) { clearTimeout(narracionTimer); narracionTimer = null; }
        audioNarracion.pause();
        if (estadoNarracion) estadoNarracion.textContent = 'Narración en pausa';
        return;
      }
      if (!(await asegurarColaNarracion())) return;
      if (!narracionReiniciar && audioNarracion.src && audioNarracion.paused && !audioNarracion.ended) {
        narracionEscuchada = true;
        if (estadoNarracion) estadoNarracion.textContent = 'Narrando…';
        await audioNarracion.play();
        return;
      }
      narracionReiniciar = false;
      await reproducirNarracion();
    });
    document.getElementById('btnWzRepetir')?.addEventListener('click', async () => {
      if (!pregunta.narrar) return;
      detenerNarracion();
      narracionIndice = 0;
      narracionReiniciar = false;
      if (!(await asegurarColaNarracion())) return;
      await reproducirNarracion();
    });
    document.getElementById('btnWzDetener')?.addEventListener('click', () => {
      detenerNarracion();
      narracionIndice = 0;
      narracionReiniciar = true;
      if (estadoNarracion) estadoNarracion.textContent = pregunta.narrar ? 'Narración en pausa' : 'Esta pregunta no tiene narración';
    });
    audioNarracion.onplay = () => { if (estadoNarracion && narracionCargadaPara === pregunta.id) estadoNarracion.textContent = 'Narrando…'; };
    audioNarracion.onpause = () => {
      if (narracionCargadaPara === pregunta.id && !audioNarracion.ended && !narracionTimer && estadoNarracion) estadoNarracion.textContent = 'Narración en pausa';
    };

    document.getElementById('btnWzVerTexto')?.addEventListener('click', () => document.getElementById('wzTextoCompleto').classList.toggle('d-none'));
    document.getElementById('btnWzSalir')?.addEventListener('click', () => { marcarYSalir(sesionId); });
    document.getElementById('btnWzAclarar')?.addEventListener('click', async () => {
      const campo = document.getElementById('wzDuda');
      const duda = (campo?.value || '').trim();
      if (!duda) { campo?.focus(); return; }
      const btn = document.getElementById('btnWzAclarar');
      if (btn) btn.disabled = true;
      try {
        const res = await fetch('backend/wizard_aclaracion.php', {
          method: 'POST',
          headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
          body: new URLSearchParams({ sesion_id: sesionId, duda: duda, csrf_token: CSRF_TOKEN }),
        });
        const datos = await res.json();
        const caja = document.getElementById('wzAclaraciones');
        if (caja) {
          const burbuja = document.createElement('div');
          burbuja.className = 'rounded-3 p-2 small';
          burbuja.style.background = '#f4f6f8';
          burbuja.innerHTML = '<div class="fw-semibold">Arjuna</div>' + escapeHtml(datos.success ? (datos.respuesta || '') : (datos.message || 'No pude aclararlo ahora. Puedes responder la pregunta.'));
          caja.appendChild(burbuja);
        }
        if (datos.success && campo) campo.value = '';
      } catch (e) {
        alert('No pude aclararlo ahora. Puedes responder la pregunta.');
      } finally {
        if (btn) btn.disabled = false;
      }
    });
    document.getElementById('btnWzPreguntar')?.addEventListener('click', () => document.getElementById('btnRespuestaVoz')?.click());

    const btnVoz = document.getElementById('btnRespuestaVoz');
    if (btnVoz) {
      btnVoz.addEventListener('click', function () {
        if (vozActiva) return;
        if (narracionTimer) { clearTimeout(narracionTimer); narracionTimer = null; }
        if (!audioNarracion.paused) audioNarracion.pause();
        btnVoz.disabled = true;
        const contenedorVoz = document.createElement('div');
        contenedorVoz.className = 'mt-3';
        contenedorEnCurso.appendChild(contenedorVoz);
        const etiquetaVoz = document.createElement('div');
        etiquetaVoz.className = 'mb-2';
        etiquetaVoz.innerHTML = '<span class="badge rounded-pill text-uppercase" style="background:#fff0d6;color:#8a4b00">Consulta de voz</span>';
        contenedorVoz.appendChild(etiquetaVoz);
        const volverEjercicio = document.createElement('button');
        volverEjercicio.type = 'button';
        volverEjercicio.className = 'btn w-100 mt-3';
        volverEjercicio.style.cssText = 'background:#ffb04d;border-color:#f7931e;color:#171717;font-weight:600';
        volverEjercicio.textContent = 'Volver al ejercicio';
        volverEjercicio.addEventListener('click', () => { if (vozActiva) vozActiva.cerrar(); contenedorVoz.remove(); volverEjercicio.remove(); });
        contenedorEnCurso.appendChild(volverEjercicio);
        vozActiva = QuizVoz.iniciar({
          contenedor: contenedorVoz,
          urlToken: 'backend/quiz_dinamico_voz.php',
          sesionId: sesionId,
          preguntaId: pregunta.id,
          csrf: CSRF_TOKEN,
          yaNarrada: narracionEscuchada,
          alCerrar: function () { vozActiva = null; if (btnVoz.isConnected) btnVoz.disabled = false; },
          // W07: lo hablado no se envía solo; queda en el campo para revisarlo y pulsar Continuar.
          alConfirmar: function (resumen) {
            vozActiva = null;
            const campo = document.getElementById('respuestaTexto');
            if (!campo) { enviarRespuesta(sesionId, pregunta.id, null, resumen, []); return; }
            campo.value = resumen; campo.dispatchEvent(new Event('input', { bubbles: true }));
            contenedorVoz.remove(); volverEjercicio.remove();
            if (btnVoz.isConnected) btnVoz.disabled = false;
            let nota = document.getElementById('wzVozNota');
            if (!nota) { nota = document.createElement('div'); nota.id = 'wzVozNota'; nota.className = 'small text-success mb-2'; nota.setAttribute('role', 'status'); campo.after(nota); }
            nota.textContent = 'Pasamos tu respuesta hablada al campo. Revísala, corrígela si hace falta y pulsa Continuar.';
            campo.focus();
          }
        });
      });
    }

    document.getElementById('btnRegresarPregunta')?.addEventListener('click', () => regresarPregunta(sesionId));

    const btnResponder = document.getElementById('btnResponder');
    if (btnResponder) {
      btnResponder.onclick = () => {
        if (preguntaDeCambio && !document.getElementById('respuestaTexto').value) {
          const aviso = document.getElementById('wzCambioAviso');
          if (aviso) { aviso.textContent = 'Elige tu cambio (o «Otro» para crear uno) antes de continuar.'; aviso.className = 'small mt-2 text-danger'; }
          document.getElementById('wzSelCambio')?.focus();
          return;
        }
        if (preguntaDeAccion && !document.getElementById('respuestaTexto').value) {
          const aviso = document.getElementById('wzAccionAviso');
          if (aviso) { aviso.textContent = 'Elige una de tus acciones (o agrega una nueva) antes de continuar.'; aviso.className = 'small mt-2 text-danger'; }
          document.getElementById('wzSelAccion')?.focus();
          return;
        }
        if (vozActiva) vozActiva.cerrar();
        const escrito = pregunta.solo_informativa ? '' : (document.getElementById('respuestaTexto')?.value || '');
        enviarRespuesta(sesionId, pregunta.id, null, escrito, []);
      };
      if (pregunta.permite_omitir && tieneTexto) {
        if (pregunta.es_ultima) btnResponder.textContent = 'Conservar mi reflexión';
        const pasar = document.createElement('button');
        pasar.type = 'button';
        pasar.className = 'btn btn-outline-secondary ms-2';
        pasar.id = 'btnOmitir';
        pasar.textContent = pregunta.es_ultima ? 'Terminar sin añadir nada' : 'Pasar';
        pasar.onclick = () => { if (vozActiva) vozActiva.cerrar(); enviarRespuesta(sesionId, pregunta.id, null, '', [], '', true); };
        btnResponder.after(pasar);
      }
    }
    document.getElementById('btnResponderLista')?.addEventListener('click', () => {
      enviarRespuesta(sesionId, pregunta.id, document.getElementById('respuestaLista').value, null, []);
    });
    document.getElementById('btnResponderChecks')?.addEventListener('click', () => {
      const ids = Array.from(contenedorEnCurso.querySelectorAll('.respuesta-check:checked')).map(el => Number(el.value));
      enviarRespuesta(sesionId, pregunta.id, null, null, ids);
    });
    contenedorEnCurso.querySelectorAll('.btn-opcion-quiz').forEach(btn => {
      btn.onclick = () => enviarRespuesta(sesionId, pregunta.id, btn.dataset.opcionId, null, []);
    });
  }

  async function regresarPregunta(sesionId){
    contenedorEnCurso.querySelectorAll('button, textarea, input, select').forEach(el => el.disabled = true);
    try {
      const res = await fetch('backend/quiz_dinamico_regresar.php', {
        method: 'POST',
        headers: {'Content-Type':'application/x-www-form-urlencoded'},
        body: new URLSearchParams({sesion_id:sesionId,csrf_token:CSRF_TOKEN}),
      });
      const datos = await res.json();
      if (!datos.success) {
        alert(datos.message || 'No se pudo regresar.');
        contenedorEnCurso.querySelectorAll('button, textarea, input, select').forEach(el => el.disabled = false);
        return;
      }
      cargarPregunta(sesionId, datos.pregunta_id);
    } catch(e) {
      alert('Error de red al regresar.');
      contenedorEnCurso.querySelectorAll('button, textarea, input, select').forEach(el => el.disabled = false);
    }
  }

  async function marcarYSalir(sesionId) {
    detenerNarracion();
    if (vozActiva) vozActiva.cerrar();
    try {
      await fetch('backend/quiz_dinamico_retoma.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: new URLSearchParams({ sesion_id: String(sesionId), accion: 'marcar', csrf_token: CSRF_TOKEN }),
      });
    } catch (e) {}
    if (ES_EMBEBIDO) {
      document.getElementById('pfWizardCerrar')?.click();
      const tarjeta = document.getElementById('pfWizardTarjeta');
      if (tarjeta) {
        if (!document.getElementById('pfWizardGuardado')) {
          tarjeta.insertAdjacentHTML('afterbegin', '<div class="alert alert-success small py-2 mb-2" id="pfWizardGuardado" role="status"><i class="bi bi-check2-circle" aria-hidden="true"></i> Tu avance en el Wizard quedó guardado. Toca «Comenzar →» cuando quieras continuar donde te quedaste.</div>');
        }
        tarjeta.scrollIntoView({ behavior: 'smooth', block: 'center' });
      }
      return;
    }
    const volver = urlVolver();
    if (volver) { location.href = volver; return; }
    location.href = <?= json_encode(BASE_URL . '/panel/dashboard.php?action=mis_quizzes&wizard=guardado', JSON_HEX_TAG | JSON_HEX_AMP) ?> + (CAMBIO_ID ? '&cambio=' + CAMBIO_ID : '');
  }

  function tarjetaPausa(mensaje, alContinuar, etiquetaSeguir) {
    document.getElementById('wzPausa')?.remove();
    const card = document.createElement('div');
    card.id = 'wzPausa';
    card.className = 'card border-0 shadow-sm p-3 mt-3';
    card.innerHTML = '<div class="rounded-3 p-2 small mb-3" style="background:#f4f6f8"><div class="fw-semibold">Arjuna</div>' + escapeHtml(mensaje) + '</div>'
      + '<div class="d-flex flex-wrap gap-2"><button type="button" class="btn btn-outline-dark" id="btnPausaSalir">Salir y guardar</button>'
      + '<button type="button" class="btn btn-primary" id="btnPausaSeguir" style="background:#f7931e;border-color:#f7931e;">' + escapeHtml(etiquetaSeguir || 'Continuar explorando') + '</button></div>';
    contenedorEnCurso.appendChild(card);
    card.querySelector('#btnPausaSalir').onclick = () => marcarYSalir(contenedorEnCurso.dataset.sesionId);
    card.querySelector('#btnPausaSeguir').onclick = () => { card.remove(); alContinuar(); };
  }

  function tarjetaConfirmacion(sesionId, conf) {
    document.getElementById('wzConfirmacion')?.remove();
    // W03: una sola tarea activa. El formulario de la pregunta se oculta y la
    // confirmación aparece justo bajo la respuesta, dentro de la misma tarjeta.
    const zona = document.getElementById('wzZonaRespuesta');
    zona?.classList.add('d-none');
    ['wzAclarar'].forEach(id => document.getElementById(id)?.classList.add('d-none'));
    document.getElementById('btnRespuestaVoz')?.parentElement?.classList.add('d-none');
    const card = document.createElement('div');
    card.id = 'wzConfirmacion';
    card.className = zona ? 'mt-1' : 'card border-0 shadow-sm p-3 mt-3';
    card.setAttribute('role', 'group');
    card.setAttribute('aria-label', 'Confirma cómo te entendió Arjuna');
    card.innerHTML = (conf.respuesta ? '<div class="rounded-3 p-2 small mb-2" style="max-width:92%;margin-left:auto;background:#fff4e5;overflow-wrap:anywhere"><div class="fw-semibold">Tú</div>' + formatoTexto(conf.respuesta) + '</div>' : '')
      + '<div class="rounded-3 p-2 small mb-3" style="background:#f4f6f8;overflow-wrap:anywhere"><div class="fw-semibold">Arjuna</div>Así lo entendí: ' + formatoTexto(conf.interpretacion || '')
      + (conf.pregunta ? '<div class="mt-2">' + formatoTexto(conf.pregunta) + '</div>' : '') + '</div>'
      + '<div class="d-flex flex-wrap gap-2"><button type="button" class="btn btn-primary" style="background:#f7931e;border-color:#f7931e;">Confirmar</button>'
      + '<button type="button" class="btn btn-outline-secondary">Corregir</button></div>'
      + '<div class="mt-2 d-none"><label class="form-label small" for="wzCorreccion">Cuéntame cómo lo ves tú</label><textarea class="form-control mb-2" id="wzCorreccion" rows="2" maxlength="500"></textarea>'
      + '<button type="button" class="btn btn-outline-dark btn-sm">Enviar corrección</button></div>';
    const [aceptar, corregir, enviar] = card.querySelectorAll('button');
    const caja = card.querySelector('div.d-none');
    const campo = card.querySelector('textarea');
    if (zona) zona.after(card); else contenedorEnCurso.appendChild(card);
    card.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
    aceptar.focus({ preventScroll: true });
    // El borrador de la corrección se conserva si la persona recarga.
    const claveBorrador = 'wzCorreccion:' + sesionId;
    try { const previo = sessionStorage.getItem(claveBorrador); if (previo) { campo.value = previo; caja.classList.remove('d-none'); } } catch (e) {}
    campo.addEventListener('input', () => { try { sessionStorage.setItem(claveBorrador, campo.value); } catch (e) {} });
    corregir.onclick = () => { caja.classList.remove('d-none'); campo.focus(); campo.scrollIntoView({ block: 'nearest' }); };
    aceptar.onclick = () => enviarPaso('confirmar', '');
    enviar.onclick = () => {
      const aclaracion = campo.value.trim();
      if (!aclaracion) { campo.focus(); return; }
      enviarPaso('corregir', aclaracion);
    };
    async function enviarPaso(accion, aclaracion) {
      card.querySelectorAll('button, textarea').forEach(el => { el.disabled = true; });
      try {
        const res = await fetch('backend/wizard_ia_paso.php', {
          method: 'POST',
          headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
          body: new URLSearchParams({ sesion_id: String(sesionId), accion: accion, aclaracion: aclaracion, csrf_token: CSRF_TOKEN }),
        });
        const datos = await res.json();
        if (datos.success) { try { sessionStorage.removeItem(claveBorrador); } catch (e) {} }
        if (!datos.success) {
          alert(datos.message || 'No se pudo confirmar la interpretación.');
          card.querySelectorAll('button, textarea').forEach(el => { el.disabled = false; });
          return;
        }
        if (datos.requiere_confirmacion && datos.confirmacion) {
          tarjetaConfirmacion(sesionId, datos.confirmacion);
          return;
        }
        if (datos.completado) { irA(urlResultado(sesionId)); return; }
        cargarPregunta(sesionId, datos.siguiente_pregunta_id);
      } catch (e) {
        alert('Error de red al confirmar la interpretación.');
        card.querySelectorAll('button, textarea').forEach(el => { el.disabled = false; });
      }
    }
  }

  async function enviarRespuesta(sesionId, preguntaId, opcionId, texto, opcionIds = [], confirmado = '', omitir = false, pausaContinuar = false){
    contenedorEnCurso.querySelectorAll('button, textarea, input, select').forEach(el => el.disabled = true);
    const aviso = document.createElement('p');
    aviso.className = 'small text-muted mt-3 mb-0';
    aviso.textContent = 'Guardando tu respuesta…';
    contenedorEnCurso.appendChild(aviso);
    // Si el servidor tarda, se consulta el estado real cada pocos segundos:
    // si la respuesta ya quedó guardada, se continúa sin esperar más.
    let resuelto = false;
    let vigilante = null;
    const reabrir = () => { contenedorEnCurso.querySelectorAll('button, textarea, input, select').forEach(el => el.disabled = false); aviso.remove(); };
    const tardanza = setTimeout(() => {
      if (resuelto) return;
      aviso.textContent = 'Está tardando un poco más de lo normal… seguimos guardando tu respuesta.';
      vigilante = setInterval(async () => {
        if (resuelto) return;
        if (await continuarSegunEstado(sesionId, preguntaId)) { resuelto = true; clearInterval(vigilante); }
      }, 4000);
    }, 15000);
    const terminar = () => { resuelto = true; clearTimeout(tardanza); if (vigilante) clearInterval(vigilante); };
    try {
      const res = await fetch('backend/quiz_dinamico_responder.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: new URLSearchParams({ sesion_id: sesionId, pregunta_id: preguntaId, opcion_id: opcionId || '', opcion_ids: JSON.stringify(opcionIds), texto_respuesta: texto || '', omitir: omitir ? '1' : '0', pausa_continuar: pausaContinuar ? '1' : '0', para_que_confirmado: confirmado, csrf_token: CSRF_TOKEN }),
      });
      let datos = null;
      try { datos = await res.json(); } catch (e) { datos = null; }
      if (resuelto) return;
      terminar();
      if (!datos) {
        // Respuesta cortada o página de error del servidor: ¿se guardó?
        if (await continuarSegunEstado(sesionId, preguntaId)) return;
        alert('No pudimos confirmar tu respuesta. Revisa tu conexión e intenta de nuevo.'); reabrir(); return;
      }
      if (!datos.success) { alert(datos.message || 'No se pudo registrar tu respuesta.'); reabrir(); return; }
      if (datos.salir) { aviso.remove(); await marcarYSalir(sesionId); return; }
      // W05: «quiero terminar» no cierra el recorrido; se aclara qué quiere la persona.
      if (datos.terminar) { reabrir(); tarjetaPausa(datos.mensaje, () => document.getElementById('respuestaTexto')?.focus(), 'Seguir con esta pregunta'); return; }
      if (datos.pausa) {
        reabrir();
        tarjetaPausa(datos.mensaje || 'Si prefieres descansar, puedes guardar tu avance y continuar después. Si prefieres, podemos explorar lo que estás viviendo ahora mismo.', () => enviarRespuesta(sesionId, preguntaId, opcionId, texto, opcionIds, confirmado, omitir, true));
        return;
      }
      if (datos.requiere_confirmacion) { aviso.remove(); tarjetaConfirmacion(sesionId, datos.confirmacion || {}); return; }
      if (typeof datos.confirmar_para_que === 'string') {
        aviso.remove();
        const card = document.createElement('div');
        card.className = 'card border-primary-subtle p-3 mt-3';
        card.innerHTML = '<h2 class="h5">¿Confirmas este para qué como vigente?</h2>'
          + '<p style="white-space:pre-wrap;overflow-wrap:anywhere">' + escapeHtml(datos.confirmar_para_que) + '</p>'
          + '<div class="d-flex flex-wrap gap-2"><button type="button" class="btn btn-primary">Confirmar para qué</button>'
          + '<button type="button" class="btn btn-outline-secondary">Cancelar</button></div>';
        const [aceptar, cancelar] = card.querySelectorAll('button');
        aceptar.onclick = () => {
          card.remove();
          enviarRespuesta(sesionId, preguntaId, opcionId, texto, opcionIds, datos.confirmar_para_que);
        };
        cancelar.onclick = () => {
          card.remove();
          contenedorEnCurso.querySelectorAll('button, textarea, input, select').forEach(el => el.disabled = false);
        };
        contenedorEnCurso.appendChild(card);
        aceptar.focus();
      } else if (datos.completado) {
        aviso.textContent = REQUIERE_CAMBIO ? 'Guardando tu para qué…' : 'Preparando tu resumen…';
        irA(urlResultado(sesionId));
      } else {
        cargarPregunta(sesionId, datos.siguiente_pregunta_id);
      }
    } catch (e) {
      if (resuelto) return;
      terminar();
      if (await continuarSegunEstado(sesionId, preguntaId)) return;
      alert('Error de red al enviar tu respuesta.'); reabrir();
    }
  }

  // Formato sencillo que escribe el admin: saltos de línea y **negritas**. Primero se escapa todo.
  function formatoTexto(s){
    return escapeHtml(s).replace(/\*\*([^*\n][^*]*?)\*\*/g, '<strong>$1</strong>').replace(/\r?\n/g, '<br>');
  }
  function escapeHtml(s){
    const d = document.createElement('div');
    d.textContent = s || '';
    return d.innerHTML;
  }

  const avisoIa = document.getElementById('pfWzIaEnCurso');
  if (avisoIa) {
    const sesionIa = avisoIa.dataset.sesionId;
    const inicioIa = Date.now();
    const revisarIa = async () => {
      const est = await consultarEstado(sesionIa);
      if (est && ['completada', 'error', 'no_configurada'].includes(est.ia_estado)) { irA(urlResultado(sesionIa)); return; }
      if (Date.now() - inicioIa > 150000) {
        // Más de 2½ minutos: se ofrece generarlo a mano (wizard_ia_reintentar.php).
        avisoIa.classList.replace('alert-warning', 'alert-light');
        avisoIa.classList.add('border');
        avisoIa.innerHTML = '<div class="flex-grow-1"><strong>' + (ES_PREVIEW ? 'Prueba terminada.' : 'Tus respuestas ya quedaron guardadas.') + '</strong> El resumen con IA está tardando más de lo normal.</div>'
          + '<button type="button" class="btn btn-sm btn-outline-primary flex-shrink-0" id="btnReintentarIa" data-sesion-id="' + Number(sesionIa) + '">Generar resumen</button>';
        enlazarReintento();
        return;
      }
      setTimeout(revisarIa, 4000);
    };
    setTimeout(revisarIa, 3000);
  }

  async function decidirRetoma(modo) {
    if (!RETOMA || !RETOMA.sesion_id) return;
    try {
      await fetch('backend/quiz_dinamico_retoma.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: new URLSearchParams({ sesion_id: String(RETOMA.sesion_id), accion: 'decidir', modo: modo, csrf_token: CSRF_TOKEN }),
      });
    } catch (e) {}
  }

  function mostrarRetoma() {
    const sesionId = contenedorEnCurso.dataset.sesionId;
    const preguntaId = contenedorEnCurso.dataset.preguntaId;
    contenedorEnCurso.innerHTML = '<div class="card border-0 shadow-sm p-3"><div class="rounded-3 p-2 small mb-3" style="background:#f4f6f8"><div class="fw-semibold">Arjuna</div>'
      + escapeHtml(RETOMA.texto) + '</div><p class="mb-3">¿Te gustaría retomar aquella experiencia o explorar lo que tienes presente ahora?</p><div class="d-grid gap-2">'
      + '<button type="button" class="btn btn-primary" id="btnRetomar" style="background:#f7931e;border-color:#f7931e;">Retomar la experiencia anterior</button>'
      + '<button type="button" class="btn btn-outline-dark" id="btnActualizar">Actualizar lo que estoy viviendo</button>'
      + '<button type="button" class="btn btn-outline-dark" id="btnCambiarRef">Cambiar la referencia de la exploración</button></div></div>';
    document.getElementById('btnRetomar').onclick = async () => { await decidirRetoma('retomar'); cargarPregunta(sesionId, preguntaId); };
    document.getElementById('btnActualizar').onclick = async () => {
      avisoRetoma = 'Cuéntame lo que tienes presente ahora.';
      await decidirRetoma('actualizar');
      cargarPregunta(sesionId, preguntaId);
    };
    document.getElementById('btnCambiarRef').onclick = async () => {
      await decidirRetoma('cambiar');
      await cargarPregunta(sesionId, preguntaId);
      const sel = document.getElementById('wzSelCambio');
      if (sel) { sel.focus(); return; }
      const aviso = document.createElement('div');
      aviso.className = 'alert alert-light border small';
      aviso.textContent = 'Cuando aparezca el selector de cambios, elige la referencia con la que quieres continuar.';
      contenedorEnCurso.prepend(aviso);
    };
  }

  if (contenedorEnCurso) {
    if (RETOMA && RETOMA.texto) mostrarRetoma();
    else cargarPregunta(contenedorEnCurso.dataset.sesionId, contenedorEnCurso.dataset.preguntaId);
  }
  const btnHacerDeNuevo = document.getElementById('btnHacerDeNuevo');
  if (btnHacerDeNuevo && ES_EMBEBIDO) {
    btnHacerDeNuevo.addEventListener('click', function (e) {
      e.preventDefault();
      irA(this.getAttribute('href'));
    });
  }
  document.getElementById('btnEditarRespuestas')?.addEventListener('click', async function(){
    this.disabled = true;
    try {
      const res = await fetch('backend/quiz_dinamico_iniciar.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: new URLSearchParams({ quiz_id: QUIZ_ID, base_sesion_id: this.dataset.sesionId, cambio_id: CAMBIO_ID || '', preview: ES_PREVIEW ? '1' : '0', csrf_token: CSRF_TOKEN }),
      });
      const datos = await res.json();
      if (!datos.success) { alert(datos.message || 'No se pudo abrir la edición.'); this.disabled = false; return; }
      irA('?action=quiz_dinamico&id=' + QUIZ_ID + (ES_PREVIEW ? '&preview=1' : '') + (CAMBIO_ID ? '&cambio=' + CAMBIO_ID : ''));
    } catch (e) { alert('Error de red al abrir la edición. Intenta de nuevo.'); this.disabled = false; }
  });
  function enlazarReintento(){ document.getElementById('btnReintentarIa')?.addEventListener('click', async function(){
    this.disabled = true;
    this.textContent = 'Generando…';
    try {
      const res = await fetch('backend/wizard_ia_reintentar.php', {method:'POST',headers:{'Content-Type':'application/x-www-form-urlencoded'},body:new URLSearchParams({sesion_id:this.dataset.sesionId,csrf_token:CSRF_TOKEN})});
      const datos = await res.json();
      if (datos.success) irA(urlResultado(this.dataset.sesionId)); else { alert(datos.message || 'El resumen sigue pendiente.'); this.disabled=false; this.textContent='Generar resumen'; }
    } catch(e) { alert('No fue posible conectar con la IA.'); this.disabled=false; this.textContent='Generar resumen'; }
  }); }
  enlazarReintento();
})();
</script>
