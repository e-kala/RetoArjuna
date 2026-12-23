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
    $stmt = $conn->prepare("SELECT s.id,s.pregunta_actual_id,s.proceso_id FROM quiz_dinamico_sesiones s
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
?>
<div class="container" style="margin-top: 143px; margin-bottom: 60px; max-width:720px;">
  <?php if ($cambioWizard && !$sesionCompletadaId): ?>
    <p class="small mb-2" id="wzCambioSeleccionado"><strong>Cambio seleccionado:</strong> <?= htmlspecialchars($cambioWizard['cambio']) ?></p>
    <?php if (!$embebido && !$esVistaPrevia): ?>
      <a class="btn btn-link btn-sm px-0 mb-2" href="<?= htmlspecialchars(BASE_URL) ?>/panel/dashboard.php?action=mis_quizzes&amp;cambio=<?= $cambioId ?>">← Volver a mi cambio</a>
    <?php endif; ?>
  <?php endif; ?>
  <?php if ($esVistaPrevia): ?>
    <div class="alert alert-warning d-flex flex-wrap justify-content-between align-items-center gap-2">
      <span><strong>Vista previa de administrador.</strong> Puedes probar este Wizard sin publicarlo; esta sesión no aparecerá en historiales ni modificará tu perfil.</span>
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
    $iaEnCurso = (int) ($quiz['ia_activa'] ?? 0) === 1 && !empty($detalle['consentimiento_ia_at'])
        && !in_array(($detalle['ia_estado'] ?? ''), ['completada', 'error', 'no_configurada'], true);
    ?>
    <?php if ($iaEnCurso): ?>
      <div class="alert alert-warning d-flex align-items-start gap-2" id="pfWzIaEnCurso" data-sesion-id="<?= (int) $sesionCompletadaId ?>">
        <div class="spinner-border spinner-border-sm mt-1 flex-shrink-0" aria-hidden="true"></div>
        <div><strong>Tus respuestas ya quedaron guardadas.</strong> <span id="pfWzIaEnCursoTxt">Arjuna está preparando tu resumen y los cambios para tu Mi proceso; esto toma unos segundos…</span></div>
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
    <?php elseif (!$esVistaPrevia && ($detalle['ia_estado'] ?? '') === 'completada' && empty($detalle['para_que_guardado']) && !wizard_operacion_propuesta($conn, $detalle)): ?>
      <div class="alert alert-light border small">
        En tus respuestas no identificamos un cambio concreto para guardar en Mi proceso. Puedes <a href="<?= htmlspecialchars(BASE_URL) ?>/panel/dashboard.php?action=mis_quizzes"<?= $mpDestino ?>>añadirlo tú en Mi proceso</a> o usar «Editar mis respuestas» para precisarlo.
      </div>
    <?php endif; ?>
    <?php if (($detalle['ia_estado'] ?? '') === 'completada' && !empty($detalle['ia_resumen'])): ?>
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
    <?php if ($siguienteCadena && !$embebido): ?>
      <div class="alert alert-light border d-flex flex-wrap justify-content-between align-items-center gap-2">
        <span>Siguiente punto de esta cadena: <strong>Lección <?= (int) $siguienteCadena['numero'] ?> · <?= htmlspecialchars($siguienteCadena['leccion_titulo']) ?></strong> <span class="badge text-bg-light border fw-normal">Wizard ID <?= (int) $siguienteCadena['quiz_id'] ?></span></span>
        <a class="btn btn-sm btn-outline-primary" href="<?= htmlspecialchars(wizard_url_leccion_cambio((int) $siguienteCadena['leccion_id'], (int) $detalle['proceso_id'])) ?>">Abrir lección y continuar</a>
      </div>
    <?php elseif ($siguienteCadena): ?>
      <p class="small text-muted">Siguiente punto de esta cadena: Lección <?= (int) $siguienteCadena['numero'] ?> · <?= htmlspecialchars($siguienteCadena['leccion_titulo']) ?>. Lo encuentras en Mis Wizards.</p>
    <?php endif; ?>
    <p class="text-muted">Tus respuestas guardadas:</p>
    <div class="list-group mb-4">
      <?php foreach ($detalle['respuestas'] as $r): ?>
        <div class="list-group-item">
          <div class="fw-semibold"><?= htmlspecialchars($r['pregunta_enunciado']) ?></div>
          <?php $respuestaVisible = $r['texto_respuesta'] ?: ($r['opcion_texto'] ?? ''); ?>
          <div class="text-muted"><?= htmlspecialchars($respuestaVisible) ?></div>
          <?php if (!empty($r['texto_reformulado']) && $r['texto_reformulado'] !== $respuestaVisible): ?>
            <div class="small mt-2"><span class="badge text-bg-light border me-1">Clarificada por IA</span><?= htmlspecialchars($r['texto_reformulado']) ?></div>
          <?php endif; ?>
        </div>
      <?php endforeach; ?>
      <?php if (!$detalle['respuestas']): ?>
        <div class="list-group-item text-muted">Esta sesión no tiene respuestas registradas.</div>
      <?php endif; ?>
    </div>
    <?php $preguntasIa = json_decode((string)($detalle['ia_preguntas_json'] ?? '[]'), true) ?: []; ?>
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
    <p class="small text-muted mt-2 mb-0">«Editar mis respuestas» abre el Wizard con lo que ya contestaste para que cambies solo lo que quieras. Tus respuestas anteriores se conservan en tu historial.</p>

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
<script src="assets/quiz_voz.js?v=4"></script>
<script>
(function(){
  const CSRF_TOKEN = <?= json_encode(csrf_token()) ?>;
  const VOZ_DISPONIBLE = <?= wizard_voz_realtime_disponible() ? 'true' : 'false' ?>;
  let vozActiva = null;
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
          body: new URLSearchParams({ operacion: 'crear_proceso', area_opcion: q('area').value, area_otra: q('otra').value, cambio: q('cambio').value, csrf_token: CSRF_TOKEN })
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
    if (!confirm('¿Agregar la acción «' + texto + '» a este cambio en Mi proceso?')) return;
    try {
      const res = await fetch('backend/wizard_proceso_guardar.php', { method: 'POST', credentials: 'same-origin',
        body: new URLSearchParams({ operacion: 'crear_accion', proceso_id: selCambio.value, descripcion: texto, csrf_token: CSRF_TOKEN }) });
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
      CAMBIO_ID = Number(d.cambio_id) || CAMBIO_ID;
      const op = sel.querySelector('option[value="' + cambioId + '"]');
      pintarFocoCambio(op ? { id: cambioId, cambio: op.dataset.cambio, area: op.dataset.area } : null);
      // El servidor suelta la acción al cambiar de cambio: el menú de acciones lo refleja.
      const selAccion = document.getElementById('wzSelAccion');
      const opAccion = selAccion?.selectedOptions[0];
      if (opAccion && opAccion.dataset.cambioId && Number(opAccion.dataset.cambioId) !== Number(cambioId)) selAccion.value = '';
      const campo = document.getElementById('respuestaTexto');
      if (op && campo && campo.dataset.llenaConCambio === '1' && (campo.type === 'hidden' || !campo.value || campo.dataset.autollenado === '1')) {
        campo.value = op.dataset.cambio; campo.dataset.autollenado = '1';
      }
      if (!ES_EMBEBIDO && REQUIERE_CAMBIO) {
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

  function montarSelectorAcciones(sesionId){
    const sel = document.getElementById('wzSelAccion');
    if (!sel) return;
    const form = document.getElementById('wzFormAccion');
    const aviso = document.getElementById('wzAccionAviso');
    const mostrar = (txt, ok) => { aviso.textContent = txt; aviso.className = 'small mt-2 ' + (ok ? 'text-success' : 'text-danger'); };
    let previo = sel.value;
    const aplicar = d => {
      CAMBIO_ID = Number(d.cambio.id) || CAMBIO_ID;
      pintarFocoCambio(d.cambio);
      const selCambio = document.getElementById('wzSelCambio');
      if (selCambio && selCambio.querySelector('option[value="' + Number(d.cambio.id) + '"]')) selCambio.value = String(d.cambio.id);
      const campo = document.getElementById('respuestaTexto');
      if (campo && campo.dataset.llenaConAccion === '1' && (campo.type === 'hidden' || !campo.value || campo.dataset.autollenado === '1')) {
        campo.value = d.accion.descripcion; campo.dataset.autollenado = '1';
      }
      if (!ES_EMBEBIDO && REQUIERE_CAMBIO) {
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
    return '<div class="alert alert-warning border-warning py-2 px-3 mb-0 d-flex align-items-center gap-2">' +
      '<i class="bi bi-bullseye" aria-hidden="true"></i><div class="small"><span class="text-muted">Trabajando en:</span> ' +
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

  function pintarPregunta(sesionId, pregunta, puedeRegresar){
    // Pregunta de opciones sin opciones (mal configurada): se responde con texto
    // para no dejar a la persona sin cómo avanzar (el servidor hace lo mismo).
    if (['opcion_unica', 'opcion_multiple', 'lista'].includes(pregunta.tipo) && !(pregunta.opciones || []).length) {
      pregunta.tipo = 'texto_corto';
      pregunta.comoTexto = true;
    }
    // Pregunta de opciones cuyas opciones son los cambios de la persona (sin
    // opciones propias + menú de cambios): el desplegable ES la respuesta, dentro
    // de la pregunta, en vez de mostrar el menú y además un campo de texto.
    const preguntaDeCambio = Boolean(pregunta.comoTexto && Array.isArray(pregunta.cambios));
    // Igual con el menú de acciones: la acción elegida es la respuesta.
    const preguntaDeAccion = Boolean(pregunta.comoTexto && !preguntaDeCambio && Array.isArray(pregunta.acciones));
    audioNarracion.pause();
    const tieneTexto = !preguntaDeCambio && !preguntaDeAccion && (pregunta.tipo === 'texto_libre' || pregunta.tipo === 'texto_corto');
    const bloqueTxt = progresoBloque.bloque && progresoBloque.total
      ? 'Bloque ' + Math.min(progresoBloque.bloque, progresoBloque.total) + ' de ' + progresoBloque.total + (progresoBloque.extra ? ' · pregunta extra' : '')
      : '';
    let html = '<div class="pf-wz-foco mb-3' + (pregunta.cambio_actual ? '' : ' d-none') + '" id="wzFocoCambio">' + htmlFocoCambio(pregunta.cambio_actual) + '</div>' +
      '<div class="card border-0 shadow-sm p-3 mb-3 pf-wz-cabecera">' +
      '<div class="fw-semibold mb-2">Asistente Arjuna para ' + escapeHtml(QUIZ_TITULO) + '</div>' +
      '<div class="d-flex align-items-center gap-3">' +
        '<button type="button" class="btn btn-warning rounded-circle pf-wz-play" id="btnWzPlay" style="width:52px;height:52px"' + (pregunta.narrar ? '' : ' disabled') + ' aria-label="Reproducir narración"><i class="bi bi-play-fill"></i></button>' +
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
    html += '<div class="card border-0 shadow-sm p-3 mb-3">';
    if (pregunta.orientacion) html += '<div class="alert alert-light border mb-3 pf-quiz-orientacion"><i class="bi bi-compass me-1"></i>' + escapeHtml(pregunta.orientacion) + '</div>';
    html += '<h2 class="h5 mb-3">' + escapeHtml(pregunta.enunciado) + '</h2>';
    if (pregunta.ayuda) html += '<p class="text-muted">' + escapeHtml(pregunta.ayuda) + '</p>';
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
      html += '<input class="form-control mb-3" id="respuestaTexto" type="text" autocomplete="off"' + (pregunta.valor_inicial != null ? ' maxlength="2000"' : '') + '>';
      html += '<button class="btn btn-primary" id="btnResponder" style="background:#f7931e;border-color:#f7931e;">Continuar</button>';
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
    html += '</div>';
    if (VOZ_DISPONIBLE && tieneTexto) {
      html += '<div class="mt-2"><button type="button" class="btn btn-outline-primary" id="btnRespuestaVoz"><i class="bi bi-mic"></i> Responder hablando</button></div>';
    }
    contenedorEnCurso.innerHTML = html;
    montarSelectorCambiosPregunta(sesionId);
    montarSelectorAcciones(sesionId);
    precargarRespuesta(pregunta);
    if (preguntaDeAccion) {
      const campo = document.getElementById('respuestaTexto');
      campo.dataset.llenaConAccion = '1';
      const op = document.getElementById('wzSelAccion')?.selectedOptions[0];
      if (!campo.value && op && op.dataset.descripcion) campo.value = op.dataset.descripcion;
    }
    pintarFocoCambio(pregunta.cambio_actual || null);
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
    btnPlay?.addEventListener('click', async () => {
      if (!audioNarracion.paused && narracionCargadaPara === pregunta.id) { audioNarracion.pause(); return; }
      if (narracionCargadaPara === pregunta.id && audioNarracion.src) { audioNarracion.play(); return; }
      btnPlay.disabled = true;
      estadoNarracion.textContent = 'Preparando la narración…';
      try {
        const res = await fetch('backend/quiz_dinamico_narracion.php', {
          method: 'POST',
          headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
          body: new URLSearchParams({ sesion_id: sesionId, pregunta_id: pregunta.id, csrf_token: CSRF_TOKEN }),
        });
        const datos = await res.json();
        if (!datos.success) throw new Error(datos.message || 'No se pudo preparar la narración.');
        audioNarracion.src = datos.url;
        narracionCargadaPara = pregunta.id;
        await audioNarracion.play();
      } catch (e) {
        estadoNarracion.textContent = e.message || 'No se pudo reproducir la narración.';
      } finally {
        btnPlay.disabled = false;
      }
    });
    audioNarracion.onplay = () => { estadoNarracion.textContent = 'Narrando…'; };
    audioNarracion.onpause = () => { if (narracionCargadaPara === pregunta.id && !audioNarracion.ended) estadoNarracion.textContent = 'Narración en pausa'; };
    audioNarracion.onended = () => { estadoNarracion.textContent = 'Narración terminada'; };

    document.getElementById('btnWzVerTexto')?.addEventListener('click', () => document.getElementById('wzTextoCompleto').classList.toggle('d-none'));
    document.getElementById('btnWzSalir')?.addEventListener('click', () => {
      audioNarracion.pause();
      if (vozActiva) vozActiva.cerrar();
      // Las respuestas ya se guardaron una por una al tocar «Continuar»;
      // salir solo navega. Antes era irA('?action=mis_quizzes'), relativo: desde
      // index.php caía en index.php?action=mis_quizzes (no existe) y mostraba un
      // código de error (E-261212-98C5). Dentro de una lección solo se cierra el panel.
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
    });
    document.getElementById('btnWzPreguntar')?.addEventListener('click', () => document.getElementById('btnRespuestaVoz')?.click());

    const btnVoz = document.getElementById('btnRespuestaVoz');
    if (btnVoz) {
      btnVoz.addEventListener('click', function () {
        if (vozActiva) return;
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
          alCerrar: function () { vozActiva = null; if (btnVoz.isConnected) btnVoz.disabled = false; },
          alConfirmar: function (resumen) { vozActiva = null; enviarRespuesta(sesionId, pregunta.id, null, resumen, []); }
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
        if (vozActiva) vozActiva.cerrar(); enviarRespuesta(sesionId, pregunta.id, null, document.getElementById('respuestaTexto').value, []);
      };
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

  async function enviarRespuesta(sesionId, preguntaId, opcionId, texto, opcionIds = [], confirmado = ''){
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
        body: new URLSearchParams({ sesion_id: sesionId, pregunta_id: preguntaId, opcion_id: opcionId || '', opcion_ids: JSON.stringify(opcionIds), texto_respuesta: texto || '', para_que_confirmado: confirmado, csrf_token: CSRF_TOKEN }),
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
        avisoIa.innerHTML = '<div class="flex-grow-1"><strong>Tus respuestas ya quedaron guardadas.</strong> El resumen con IA está tardando más de lo normal.</div>'
          + '<button type="button" class="btn btn-sm btn-outline-primary flex-shrink-0" id="btnReintentarIa" data-sesion-id="' + Number(sesionIa) + '">Generar resumen</button>';
        enlazarReintento();
        return;
      }
      setTimeout(revisarIa, 4000);
    };
    setTimeout(revisarIa, 3000);
  }

  if (contenedorEnCurso) {
    cargarPregunta(contenedorEnCurso.dataset.sesionId, contenedorEnCurso.dataset.preguntaId);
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
