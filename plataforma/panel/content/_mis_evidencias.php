<?php
/**
 * Pestañas «Mis Wizards», «Experiencias y aprendizajes» y «Permisos para
 * compartir» de Mi proceso (3a Actualización Wizards y mis evidencias v1.4).
 * Lo incluye quiz_dinamico_resumen.php después de _mi_proceso.php.
 * Variables: $conn, $usuarioPerfilId, $misSesionesQuiz, $perfilWizard, $mpPorId.
 */
require_once __DIR__ . '/../../backend/wizard_cadenas.php';
require_once __DIR__ . '/../../backend/evidencias.php';
wizard_cadenas_asegurar_esquema($conn);
evidencias_asegurar_esquema($conn);

$wzH = static fn($t) => htmlspecialchars((string) $t, ENT_QUOTES, 'UTF-8');
$catFunciones = wizard_funciones_catalogo($conn);
$nombreFuncion = array_column(wizard_funciones_catalogo($conn, true), 'nombre_publico', 'id');
$cadenas = wizard_cadenas_usuario($conn, $usuarioPerfilId);
$evidencias = evidencias_usuario($conn, $usuarioPerfilId);
$evActivas = array_values(array_filter($evidencias, static fn($e) => $e['estado'] === 'activa'));
$evPropuestas = array_values(array_filter($evidencias, static fn($e) => $e['estado'] === 'propuesta'));
$afirmaciones = evidencias_perfil_sintesis($conn, $usuarioPerfilId, $evidencias);
$diagnosticos = evidencias_diagnosticos($conn, $usuarioPerfilId);

// Programas (curso/evento) presentes, para el filtro «Curso o evento».
$programas = [];
foreach ($cadenas as $c) $programas[$c['programa_tipo'] . ':' . $c['programa_id']] = $c['programa_titulo'];
foreach ($evidencias as $e) if ($e['programa_tipo'] && $e['programa_id']) $programas[$e['programa_tipo'] . ':' . $e['programa_id']] = $e['programa_titulo'];
// Sesiones: curso/evento solo si la sesión registró su lección (sin inferencias).
$sesionesSinCadena = [];
foreach ($misSesionesQuiz as $s) {
    $st = $conn->prepare('SELECT leccion_id, cadena_id FROM quiz_dinamico_sesiones WHERE id=?');
    $st->bind_param('i', $s['id']);
    $st->execute();
    $extra = $st->get_result()->fetch_assoc() ?: [];
    $st->close();
    if (!empty($extra['cadena_id'])) continue;
    [$pt, $pi] = evidencias_programa_de_leccion($conn, !empty($extra['leccion_id']) ? (int) $extra['leccion_id'] : null);
    $s['programa'] = $pt ? $pt . ':' . $pi : '';
    if ($pt) $programas[$s['programa']] = evidencias_programa_titulo($conn, $pt, $pi);
    $s['funciones'] = wizard_funciones_de_recursos($conn, 'wizard', [$s['quiz_id']]);
    $sesionesSinCadena[] = $s;
}
asort($programas);
$selectFunciones = static function (string $id) use ($catFunciones, $wzH): string {
    $h = '<select class="form-select form-select-sm pf-mp-control" id="' . $id . '" aria-label="Funciones"><option value="">Todas</option>';
    foreach ($catFunciones as $f) $h .= '<option value="' . (int) $f['id'] . '">' . $wzH($f['nombre_publico']) . '</option>';
    return $h . '</select>';
};
$selectProgramas = static function (string $id) use ($programas, $wzH): string {
    $h = '<select class="form-select form-select-sm pf-mp-control" id="' . $id . '" aria-label="Curso o evento"><option value="">Todos</option>';
    foreach ($programas as $k => $t) $h .= '<option value="' . $wzH($k) . '">' . $wzH($t) . '</option>';
    return $h . '</select>';
};
$seleccionada = null;
foreach ($cadenas as $c) if ($c['siguiente']) { $seleccionada = $c; break; }
$etiquetaEv = static function (array $e): string {
    if ($e['categoria'] === 'evaluacion') return $e['subtipo'] === 'examen_formal' ? 'Evaluación · Examen formal' : 'Evaluación · Revisión';
    return ['linea_meta' => 'Línea de meta', 'wizard' => 'Evidencia de Wizard', 'instrumento' => 'Resultado de instrumento interactivo'][$e['categoria']] ?? '';
};
$evParaJs = [];
foreach ($evidencias as $e) {
    $evParaJs[$e['id']] = [
        'id' => (int) $e['id'], 'estado' => $e['estado'], 'tipo' => $etiquetaEv($e), 'titulo' => $e['titulo'], 'clasificacion' => $e['clasificacion'],
        'programa' => $e['programa_titulo'], 'leccion' => $e['leccion_titulo'], 'fecha' => wizard_procesos_fecha_hora((string) $e['fecha']),
        'resumen' => (string) $e['resumen'], 'objetivo' => (string) $e['objetivo'], 'criterio' => (string) $e['criterio'],
        'metodo' => $e['metodo'] ? (EVIDENCIAS_METODOS[$e['metodo']] ?? $e['metodo']) : '', 'metodo_clave' => (string) $e['metodo'],
        'resultado' => EVIDENCIAS_RESULTADOS[$e['resultado']], 'resultado_clave' => $e['resultado'],
        'validado' => $e['validado_at'] ? wizard_procesos_fecha_hora((string) $e['validado_at']) . (!empty($e['validado_por_nombre']) && (int) $e['validado_por'] !== $usuarioPerfilId ? ' · ' . $e['validado_por_nombre'] : '') : '',
        'nota' => (string) $e['validacion_nota'], 'propuesta_por' => $e['propuesta_por_nombre'] ?? '',
        'contenido' => json_decode((string) $e['contenido_json'], true) ?: [],
        'origen_url' => $e['origen_url'], 'recurso' => $e['recurso_id'] ? (($e['categoria'] === 'instrumento' ? 'Instrumento ID ' : ($e['categoria'] === 'wizard' ? 'Wizard ID ' : 'Quiz ID ')) . (int) $e['recurso_id'] . ($e['recurso_version'] ? ' · versión ' . (int) $e['recurso_version'] : '')) : '',
        'funciones' => array_values(array_filter(array_map(static fn($f) => $nombreFuncion[$f] ?? null, $e['funciones']))),
        'vinculo' => !empty($e['accion']) ? 'Acción · ' . $e['accion'] : (!empty($e['cambio']) ? 'Cambio · ' . $e['cambio'] : ($e['area'] ? 'Área de vida · ' . $e['area'] : '')),
        'vinculo_valor' => $e['accion_id'] ? 'accion:' . $e['accion_id'] : ($e['proceso_id'] ? 'cambio:' . $e['proceso_id'] : ($e['area'] ? 'area:' . $e['area'] : 'ninguno')),
    ];
}
?>
<style>
  .pf-mp-ev-filtros { display: grid; grid-template-columns: repeat(auto-fit, minmax(11rem, 1fr)); gap: .6rem; align-items: end; }
  .pf-mp-ev-filtros label { font-size: .72rem; font-weight: 700; color: var(--mp-muted, #6c6459); margin-bottom: .2rem; }
  .pf-mp-pasos { list-style: none; padding: 0; margin: .5rem 0 0; display: grid; gap: .25rem; font-size: .85rem; }
  .pf-mp-pasos li { display: flex; gap: .5rem; align-items: baseline; }
  .pf-mp-badge-ap { font-size: .7rem; }
  @media (max-width: 575.98px) { .pf-mp-ev-filtros { grid-template-columns: 1fr; } }
</style>

<section class="pf-mp" id="mpMisWizards" role="tabpanel" aria-labelledby="mpTabBtnWizards" hidden style="scroll-margin-top:7rem">
  <div class="mb-3">
    <div class="pf-mp-kicker">Recorridos por curso o evento</div>
    <h2 class="pf-mp-h2">Mis Wizards</h2>
    <p class="pf-mp-desc">Consulta y continúa cada recorrido dentro del curso donde lo comenzaste.</p>
  </div>
  <div class="pf-mp-nota small mb-3"><i class="bi bi-info-circle" aria-hidden="true"></i> Esta superficie organiza tus recorridos. Para consultar evidencias, resultados y su contexto, abre <a href="#mpAprendizajes">«Experiencias y aprendizajes»</a>.</div>

  <?php if ($seleccionada): $sig = $seleccionada['siguiente']; ?>
    <div class="pf-mp-evid mb-3">
      <div class="pf-mp-kicker">● Recorrido seleccionado</div>
      <div class="fw-semibold mt-1"><?= $wzH($seleccionada['programa_titulo']) ?></div>
      <div class="small">Cambio: <strong><?= $wzH($seleccionada['cambio']) ?></strong></div>
      <div class="small mt-1">Siguiente punto: Lección <?= (int) $sig['numero'] ?> · <?= $wzH($sig['leccion_titulo']) ?> <span class="badge text-bg-light border fw-normal">Wizard ID <?= (int) $sig['quiz_id'] ?></span></div>
      <div class="d-flex flex-wrap gap-2 align-items-center mt-2">
        <a class="btn btn-sm pf-mp-btn-naranja" href="<?= $wzH(wizard_url_leccion_cambio((int) $sig['leccion_id'], (int) $seleccionada['proceso_id'])) ?>">Abrir lección y continuar</a>
        <button type="button" class="btn btn-sm pf-mp-btn" data-bs-toggle="modal" data-bs-target="#mpModalCambio" data-programa="<?= $wzH($seleccionada['programa_tipo'] . ':' . $seleccionada['programa_id']) ?>">Elegir otro cambio</button>
        <span class="small text-muted">Avance de esta cadena: <?= (int) $seleccionada['completados'] ?> de <?= (int) $seleccionada['total'] ?> Wizards</span>
      </div>
      <div class="small text-muted mt-1">Este cambio conserva sus propias respuestas y su avance.</div>
    </div>
  <?php endif; ?>

  <?php if ($cadenas || $sesionesSinCadena): ?>
    <div class="pf-mp-ev-filtros mb-3" id="mpWzFiltros">
      <div><label for="mpWzPrograma">Curso o evento</label><?= $selectProgramas('mpWzPrograma') ?></div>
      <div><label for="mpWzEstado">Estado del recorrido</label><select class="form-select form-select-sm pf-mp-control" id="mpWzEstado"><option value="">Todos</option><option value="en_curso">En curso</option><option value="completado">Completado</option></select></div>
      <div><label for="mpWzFuncion">Funciones</label><?= $selectFunciones('mpWzFuncion') ?></div>
      <div><button type="button" class="btn btn-sm pf-mp-btn w-100" data-limpiar="mpWzFiltros">Limpiar filtros</button></div>
    </div>
    <p class="small text-muted" id="mpWzVacio" hidden aria-live="polite">No hay recorridos con esos filtros.</p>
  <?php endif; ?>

  <div class="d-grid gap-2" id="mpWizardLista">
    <?php foreach ($cadenas as $c): $estado = $c['siguiente'] ? 'en_curso' : 'completado'; $sig = $c['siguiente']; ?>
      <article class="pf-mp-evid" data-filtro data-programa="<?= $wzH($c['programa_tipo'] . ':' . $c['programa_id']) ?>" data-estado="<?= $estado ?>" data-funciones="<?= $wzH(implode(',', $c['funciones'])) ?>">
        <div class="d-flex justify-content-between align-items-center gap-2 flex-wrap">
          <span class="pf-mp-evid-tipo<?= $estado === 'en_curso' ? ' en-curso' : '' ?>">Cadena · <?= $estado === 'en_curso' ? 'en curso' : 'completada' ?></span>
          <span class="small text-muted"><?= (int) $c['completados'] ?> de <?= (int) $c['total'] ?> Wizards</span>
        </div>
        <h3><?= $wzH($c['cambio']) ?></h3>
        <div class="pf-mp-evid-meta"><span><?= $c['programa_tipo'] === 'evento' ? 'Evento' : 'Curso' ?>: <?= $wzH($c['programa_titulo']) ?></span><span>Área: <?= $wzH($c['area']) ?></span></div>
        <ul class="pf-mp-pasos">
          <?php foreach (wizard_programa_secuencia($conn, $c['programa_tipo'], (int) $c['programa_id']) as $item): $paso = $c['pasos'][(int) $item['leccion_id']] ?? null; ?>
            <li><span aria-hidden="true"><?= $paso ? ($paso['estado'] === 'completado' ? '✓' : '◐') : '○' ?></span>
              <span>Lección <?= (int) $item['numero'] ?> · <?= $wzH($item['leccion_titulo']) ?> <span class="text-muted">· Wizard ID <?= (int) ($paso['quiz_id'] ?? $item['quiz_id']) ?><?= $paso ? ' v' . (int) $paso['quiz_version'] : '' ?> · <?= $paso ? ($paso['estado'] === 'completado' ? 'completado' : 'en curso') : 'pendiente' ?></span>
              <?php if ($paso): ?> <a class="small" href="?action=mis_quizzes&amp;sesion=<?= (int) $paso['sesion_id'] ?>">ver</a><?php endif; ?></span></li>
          <?php endforeach; ?>
        </ul>
        <div class="d-flex flex-wrap gap-3 mt-2">
          <?php if ($sig): ?><a class="pf-mp-liga" href="<?= $wzH(wizard_url_leccion_cambio((int) $sig['leccion_id'], (int) $c['proceso_id'])) ?>">Abrir lección <?= (int) $sig['numero'] ?> y continuar ↗</a><?php endif; ?>
          <button type="button" class="btn btn-link p-0 pf-mp-liga" data-bs-toggle="modal" data-bs-target="#mpModalCambio" data-programa="<?= $wzH($c['programa_tipo'] . ':' . $c['programa_id']) ?>">Elegir otro cambio</button>
        </div>
      </article>
    <?php endforeach; ?>
    <?php foreach ($sesionesSinCadena as $s): $completada = $s['estado'] === 'completada'; $fecha = $completada && !empty($s['completada_at']) ? $s['completada_at'] : $s['iniciada_at'];
      $cambio = $s['proceso_id'] && isset($mpPorId[(int) $s['proceso_id']]) ? $mpPorId[(int) $s['proceso_id']] : null;
      $urlWizard = BASE_URL . '/index.php?action=quiz_dinamico&id=' . (int) $s['quiz_id'] . ($s['proceso_id'] ? '&cambio=' . (int) $s['proceso_id'] : '') . '&volver=' . rawurlencode((string) ($_SERVER['REQUEST_URI'] ?? '')); ?>
      <article class="pf-mp-evid" data-filtro data-programa="<?= $wzH($s['programa']) ?>" data-estado="<?= $completada ? 'completado' : 'en_curso' ?>" data-funciones="<?= $wzH(implode(',', $s['funciones'])) ?>">
        <div class="d-flex justify-content-between align-items-center gap-2 flex-wrap">
          <span class="pf-mp-evid-tipo<?= $completada ? '' : ' en-curso' ?>"><?= $completada ? 'Recorrido completado' : 'Recorrido en progreso' ?></span>
          <time class="small text-muted" datetime="<?= $wzH($fecha) ?>"><?= $wzH(wizard_procesos_fecha_hora($fecha)) ?></time>
        </div>
        <h3><?= $wzH($s['quiz_titulo']) ?> <span class="badge text-bg-light border fw-normal">ID <?= (int) $s['quiz_id'] ?></span></h3>
        <div class="pf-mp-evid-meta">
          <span><?= $s['programa'] ? $wzH($programas[$s['programa']] ?? '') : 'Sin curso registrado' ?></span>
          <span>Cambio: <?= $cambio ? '<a class="text-reset" href="?action=mis_quizzes&amp;cambio=' . (int) $cambio['id'] . '">' . $wzH($cambio['cambio']) . '</a>' : 'sin cambio asociado' ?></span>
        </div>
        <div class="d-flex flex-wrap gap-3">
          <a class="pf-mp-liga" href="?action=mis_quizzes&amp;sesion=<?= (int) $s['id'] ?>">Ver recorrido ↗</a>
          <?php if ($s['quiz_estado'] === 'publicado'): ?><a class="pf-mp-liga" href="<?= $wzH($urlWizard . ($completada ? '' : '&sesion=' . (int) $s['id'])) ?>"><?= $completada ? 'Hacer otro recorrido ↗' : 'Continuar ↗' ?></a><?php endif; ?>
        </div>
      </article>
    <?php endforeach; ?>
    <?php if (!$cadenas && !$sesionesSinCadena): ?><div class="pf-mp-nota text-muted">Aún no has realizado ningún Wizard. Cuando hagas uno, aquí verás su recorrido y podrás continuarlo.</div><?php endif; ?>
  </div>
</section>

<?php // Selector «¿Con qué cambio quieres continuar?» por curso/evento. ?>
<div class="modal fade" id="mpModalCambio" tabindex="-1" aria-labelledby="mpModalCambioTitulo" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable"><div class="modal-content">
    <div class="modal-header"><div><div class="small text-muted" id="mpModalCambioPrograma"></div><h2 class="modal-title h5" id="mpModalCambioTitulo">¿Con qué cambio quieres continuar?</h2></div><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button></div>
    <div class="modal-body">
      <p class="small text-muted">Elige una cadena de este curso. El cambio anterior conserva su propio recorrido.</p>
      <?php foreach (array_unique(array_map(static fn($c) => $c['programa_tipo'] . ':' . $c['programa_id'], $cadenas)) as $clave): [$pt, $pi] = explode(':', $clave); ?>
        <div class="d-grid gap-2" data-programa-opciones="<?= $wzH($clave) ?>" data-titulo="<?= $wzH($programas[$clave] ?? '') ?>" hidden>
          <?php foreach (wizard_selector_cambios($conn, $usuarioPerfilId, $pt, (int) $pi) as $op): $d = $op['destino']; ?>
            <label class="border rounded-3 p-2 d-flex gap-2">
              <input class="form-check-input mt-1" type="radio" name="mpCambioElegido" value="<?= $d && !$op['completada'] ? $wzH(wizard_url_leccion_cambio((int) $d['leccion_id'], $op['proceso_id'])) : '' ?>"<?= (!$d || $op['completada']) ? ' disabled' : '' ?>>
              <span><strong><?= $wzH($op['cambio']) ?></strong> <span class="text-muted small">· <?= $wzH($op['area']) ?></span><br><span class="small text-muted"><?= $wzH(wizard_selector_texto($op)) ?></span></span>
            </label>
          <?php endforeach; ?>
        </div>
      <?php endforeach; ?>
      <p class="small text-muted mt-3 mb-0">Cada cambio conserva su propia cadena y sus respuestas. La selección conduce al Wizard y a la lección correspondientes.</p>
    </div>
    <div class="modal-footer"><button type="button" class="btn btn-sm pf-mp-btn" data-bs-dismiss="modal">Cancelar</button><a class="btn btn-sm pf-mp-btn-naranja disabled" id="mpCambioIr" href="#" aria-disabled="true">Abrir lección correspondiente</a></div>
  </div></div>
</div>

<section class="pf-mp" id="mpAprendizajes" role="tabpanel" aria-labelledby="mpTabBtnAprendizajes" hidden style="scroll-margin-top:7rem">
  <div class="mb-3">
    <div class="pf-mp-kicker">Registros vinculados a su origen</div>
    <h2 class="pf-mp-h2">Experiencias y aprendizajes</h2>
    <p class="pf-mp-desc">Consulta las evidencias reunidas y las síntesis de aprendizaje que se apoyan en ellas. <span class="text-muted"><?= count($evActivas) ?> <?= count($evActivas) === 1 ? 'evidencia' : 'evidencias' ?><?= $evPropuestas ? ' · ' . count($evPropuestas) . ' ' . (count($evPropuestas) === 1 ? 'propuesta' : 'propuestas') : '' ?></span></p>
  </div>
  <div class="pf-mp-nota small mb-3"><i class="bi bi-info-circle" aria-hidden="true"></i> Cada registro conserva su origen: curso o evento, fecha, contenido o resultado y, si lo eliges, su relación con Mi proceso. Una propuesta de tu facilitador(a) queda pendiente hasta que la aceptes; aceptarla no la comparte con nadie.</div>

  <?php foreach ($evPropuestas as $e): ?>
    <article class="pf-mp-evid border-warning mb-2" data-propuesta="<?= (int) $e['id'] ?>">
      <div class="d-flex justify-content-between flex-wrap gap-2"><span class="pf-mp-evid-tipo en-curso">Propuesta pendiente · <?= $wzH($etiquetaEv($e)) ?></span><span class="small text-muted"><?= $wzH(wizard_procesos_fecha_hora((string) $e['fecha'])) ?></span></div>
      <h3><?= $wzH($e['titulo']) ?></h3>
      <div class="pf-mp-evid-meta"><span>Propuesta por <?= $wzH($e['propuesta_por_nombre'] ?? '') ?></span><?php if ($e['programa_titulo']): ?><span><?= $wzH($e['programa_titulo']) ?></span><?php endif; ?></div>
      <p class="small mb-1"><strong>Criterio:</strong> <?= $wzH($e['criterio']) ?></p>
      <?php if ($e['resultado'] !== 'pendiente'): ?><p class="small mb-1"><strong>Revisión:</strong> <?= $wzH(EVIDENCIAS_RESULTADOS[$e['resultado']]) ?><?= $e['validacion_nota'] ? ' — ' . $wzH($e['validacion_nota']) : '' ?></p><?php endif; ?>
      <div class="d-flex flex-wrap gap-2 mt-2">
        <?php if ($e['origen_url']): ?><a class="pf-mp-liga" href="<?= $wzH($e['origen_url']) ?>" target="_blank" rel="noopener">Ver publicación original ↗</a><?php endif; ?>
        <button type="button" class="btn btn-sm pf-mp-btn-naranja" data-ev-accion="aceptar_propuesta" data-ev-id="<?= (int) $e['id'] ?>">Añadir a mis evidencias</button>
        <button type="button" class="btn btn-sm pf-mp-btn" data-ev-accion="rechazar_propuesta" data-ev-id="<?= (int) $e['id'] ?>">No añadir</button>
      </div>
    </article>
  <?php endforeach; ?>

  <div class="pf-mp-ev-filtros mb-3" id="mpEvFiltros">
    <div><label for="mpEvPrograma">Curso o evento</label><?= $selectProgramas('mpEvPrograma') ?></div>
    <div><label for="mpEvTipo">Tipo de evidencia</label><select class="form-select form-select-sm pf-mp-control" id="mpEvTipo"><option value="">Todos los tipos</option><?php foreach (EVIDENCIAS_CATEGORIAS as $k => $t): ?><option value="<?= $k ?>"><?= $wzH($t) ?></option><?php endforeach; ?></select></div>
    <div><label for="mpEvFuncion">Funciones</label><?= $selectFunciones('mpEvFuncion') ?></div>
    <div><button type="button" class="btn btn-sm pf-mp-btn w-100" data-limpiar="mpEvFiltros">Limpiar filtros</button></div>
  </div>
  <p class="small text-muted" id="mpEvVacio" hidden aria-live="polite">No hay evidencias con esos filtros.</p>
  <p class="small" id="mpEvRespaldo" hidden>Mostrando los registros que respaldan una afirmación. <button type="button" class="btn btn-link btn-sm p-0" id="mpEvRespaldoQuitar">Ver todas</button></p>
  <div class="d-grid gap-2" id="mpEvidLista">
    <?php foreach ($evActivas as $e): ?>
      <article class="pf-mp-evid" data-filtro data-ev-id="<?= (int) $e['id'] ?>" data-programa="<?= $wzH($e['programa_tipo'] ? $e['programa_tipo'] . ':' . $e['programa_id'] : '') ?>" data-tipo="<?= $wzH($e['categoria']) ?>" data-funciones="<?= $wzH(implode(',', $e['funciones'])) ?>">
        <div class="d-flex justify-content-between align-items-center gap-2 flex-wrap">
          <span class="pf-mp-evid-tipo"><?= $wzH($etiquetaEv($e)) ?></span>
          <span class="d-flex gap-2 align-items-center"><span class="badge pf-mp-badge-ap <?= $e['es_aprendizaje'] ? 'text-bg-success' : ($e['resultado'] === 'pendiente' ? 'text-bg-warning' : 'text-bg-light border') ?>"><?= $wzH($e['clasificacion']) ?></span><time class="small text-muted"><?= $wzH(wizard_procesos_fecha_hora((string) $e['fecha'])) ?></time></span>
        </div>
        <h3><?= $wzH($e['titulo']) ?></h3>
        <div class="pf-mp-evid-meta">
          <span><?= $e['programa_titulo'] ? $wzH($e['programa_titulo']) . ($e['leccion_titulo'] ? ' › ' . $wzH($e['leccion_titulo']) : '') : 'Sin curso registrado' ?></span>
          <?php if ($e['resultado'] !== 'participacion'): ?><span>Resultado: <?= $wzH(EVIDENCIAS_RESULTADOS[$e['resultado']]) ?></span><?php endif; ?>
          <?php if (!empty($evParaJs[$e['id']]['vinculo'])): ?><span>Mi proceso: <?= $wzH($evParaJs[$e['id']]['vinculo']) ?></span><?php endif; ?>
        </div>
        <button type="button" class="btn btn-link p-0 pf-mp-liga" data-ficha="<?= (int) $e['id'] ?>">Ver ficha ↗</button>
      </article>
    <?php endforeach; ?>
    <?php if (!$evActivas): ?><div class="pf-mp-nota text-muted">Todavía no hay evidencias. Aparecerán cuando completes un Wizard, un instrumento interactivo o una evaluación.</div><?php endif; ?>
  </div>

  <div class="pf-mp-evid mt-4" id="mpPerfilTrazable">
    <div class="pf-mp-kicker">Síntesis derivada de evidencia</div>
    <h3 class="h5 mt-1">Perfil de aprendizaje</h3>
    <p class="small text-muted">Las afirmaciones llevan a los registros que las sostienen.</p>
    <?php if ($afirmaciones): ?>
      <ul class="mb-2">
        <?php foreach ($afirmaciones as $a): ?>
          <li class="mb-1"><?= $wzH($a['texto']) ?> <button type="button" class="btn btn-link btn-sm p-0 align-baseline" data-respaldo="<?= $wzH(implode(',', $a['ids'])) ?>">Ver respaldo (<?= count($a['ids']) ?>)</button></li>
        <?php endforeach; ?>
      </ul>
    <?php else: ?><p class="small text-muted">Aún no hay registros suficientes para una síntesis.</p><?php endif; ?>
    <?php if ($perfilWizard && trim((string) ($perfilWizard['resumen'] ?? '')) !== ''): ?>
      <details class="small mt-2"><summary>Resumen anterior generado con IA a partir de tus Wizards</summary><p class="mt-2 mb-1"><?= nl2br($wzH((string) $perfilWizard['resumen'])) ?></p><span class="text-muted">Este resumen no enlaza registros individuales; las afirmaciones trazables están arriba.</span></details>
    <?php endif; ?>
    <hr>
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2">
      <div style="flex:1 1 20rem"><strong>Diagnóstico de aprendizaje · opcional</strong><p class="small text-muted mb-0">El Asistente Arjuna lo genera solo cuando tú lo solicitas y a partir de las evidencias que eliges. Cada inferencia enlaza los registros que la respaldan. No valida aprendizajes ni se comparte automáticamente.</p></div>
      <button type="button" class="btn btn-sm pf-mp-btn" data-bs-toggle="modal" data-bs-target="#mpModalDiagnostico"<?= $evActivas ? '' : ' disabled' ?>>Solicitar diagnóstico</button>
    </div>
    <?php foreach ($diagnosticos as $d): ?>
      <div class="border rounded-3 p-2 mt-2 small">
        <div class="text-muted"><?= $wzH(wizard_procesos_fecha_hora((string) $d['solicitado_at'])) ?> · <?= $d['estado'] === 'completado' ? 'Diagnóstico' : ($d['estado'] === 'error' ? 'No se pudo generar' : 'En proceso') ?></div>
        <?php if ($d['alcance']): ?><div class="fst-italic"><?= $wzH($d['alcance']) ?></div><?php endif; ?>
        <?php if ($d['inferencias']): ?><ul class="mb-0 mt-1"><?php foreach ($d['inferencias'] as $inf): ?><li><?= $wzH($inf['texto']) ?> <button type="button" class="btn btn-link btn-sm p-0 align-baseline" data-respaldo="<?= $wzH(implode(',', $inf['ids'])) ?>">Respaldo (<?= count($inf['ids']) ?>)</button></li><?php endforeach; ?></ul><?php endif; ?>
      </div>
    <?php endforeach; ?>
  </div>
</section>

<section class="pf-mp" id="mpPermisos" role="tabpanel" aria-labelledby="mpTabBtnPermisos" hidden style="scroll-margin-top:7rem">
  <div class="mb-3">
    <div class="pf-mp-kicker">Control de acceso por evidencia</div>
    <h2 class="pf-mp-h2">Permisos para compartir</h2>
    <p class="pf-mp-desc">Elige qué evidencia ve cada persona asignada y revoca el acceso cuando lo decidas.</p>
  </div>
  <div class="pf-mp-nota small mb-3"><i class="bi bi-shield-lock" aria-hidden="true"></i> El permiso se concede a una evidencia y a un destinatario. Los demás registros mantienen su propio permiso. La lista de personas depende de las asignaciones vigentes de tu curso o programa. Todo empieza desactivado.</div>
  <div class="d-grid gap-2">
    <?php foreach ($evActivas as $e): $dest = evidencias_destinatarios($conn, $e); $perm = evidencias_permisos_de($conn, (int) $e['id']); ?>
      <article class="pf-mp-evid" id="mpPermiso-<?= (int) $e['id'] ?>">
        <div class="small text-muted"><?= $wzH($etiquetaEv($e)) ?><?= $e['programa_titulo'] ? ' · ' . $wzH($e['programa_titulo']) : '' ?></div>
        <div class="fw-semibold"><?= $wzH($e['titulo']) ?></div>
        <?php if ($dest): ?>
          <?php foreach ($dest as $p): $activo = ($perm[$p['id']]['estado'] ?? '') === 'activo'; ?>
            <div class="form-check form-switch mt-1">
              <input class="form-check-input" type="checkbox" role="switch" id="perm-<?= (int) $e['id'] ?>-<?= (int) $p['id'] ?>" data-permiso data-ev-id="<?= (int) $e['id'] ?>" data-destinatario="<?= (int) $p['id'] ?>"<?= $activo ? ' checked' : '' ?>>
              <label class="form-check-label small" for="perm-<?= (int) $e['id'] ?>-<?= (int) $p['id'] ?>"><?= $wzH($p['nombre']) ?> <span class="text-muted">· <?= $wzH($p['papel']) ?></span></label>
            </div>
          <?php endforeach; ?>
        <?php else: ?><div class="small text-muted mt-1">No hay personas con una asignación vigente para esta evidencia.</div><?php endif; ?>
      </article>
    <?php endforeach; ?>
    <?php if (!$evActivas): ?><div class="pf-mp-nota text-muted">Cuando tengas evidencias, aquí decidirás con quién compartir cada una.</div><?php endif; ?>
  </div>
</section>

<div class="modal fade" id="mpModalFicha" tabindex="-1" aria-labelledby="mpFichaTitulo" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-lg"><div class="modal-content">
    <div class="modal-header"><div><div class="small text-muted" data-f="tipo"></div><h2 class="modal-title h5" id="mpFichaTitulo" data-f="titulo"></h2></div><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button></div>
    <div class="modal-body small" id="mpFichaCuerpo"></div>
    <div class="modal-footer"><button type="button" class="btn btn-sm pf-mp-btn" data-bs-dismiss="modal">Cerrar</button><a class="btn btn-sm pf-mp-btn-naranja" href="#mpPermisos" id="mpFichaPermiso">Administrar permiso</a></div>
  </div></div>
</div>

<div class="modal fade" id="mpModalDiagnostico" tabindex="-1" aria-labelledby="mpDiagTitulo" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable"><div class="modal-content">
    <div class="modal-header"><div><div class="small text-muted">Solicitud opcional</div><h2 class="modal-title h5" id="mpDiagTitulo">Diagnóstico de aprendizaje</h2></div><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button></div>
    <div class="modal-body small">
      <p>El motor del Asistente Arjuna prepara este análisis solo a partir de las evidencias que selecciones. Cada inferencia debe llevar a sus registros de respaldo. No valida por sí mismo el aprendizaje, no se comparte automáticamente y no es un diagnóstico psicológico ni médico.</p>
      <div class="d-grid gap-1 mb-3" id="mpDiagLista">
        <?php foreach ($evActivas as $e): ?><label class="form-check"><input class="form-check-input" type="checkbox" value="<?= (int) $e['id'] ?>"> <span class="form-check-label"><?= $wzH($e['titulo']) ?> <span class="text-muted">· <?= $wzH($etiquetaEv($e)) ?></span></span></label><?php endforeach; ?>
      </div>
      <label class="form-check"><input class="form-check-input" type="checkbox" id="mpDiagConsent"> <span class="form-check-label">Solicito este diagnóstico de aprendizaje sobre las evidencias seleccionadas.</span></label>
      <div class="text-danger mt-2" id="mpDiagError" aria-live="polite"></div>
    </div>
    <div class="modal-footer"><button type="button" class="btn btn-sm pf-mp-btn" data-bs-dismiss="modal">Cancelar</button><button type="button" class="btn btn-sm pf-mp-btn-naranja" id="mpDiagEnviar">Confirmar solicitud</button></div>
  </div></div>
</div>

<script>
(function () {
  var CSRF = <?= json_encode(csrf_token()) ?>;
  var API = <?= json_encode(BASE_URL . '/backend/evidencias_api.php') ?>;
  var EV = <?= json_encode((object) $evParaJs, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
  var CAMBIOS = <?= json_encode(array_values(array_map(static fn($p) => ['id' => (int) $p['id'], 'cambio' => $p['cambio'], 'area' => $p['area'], 'acciones' => array_values(array_map(static fn($a) => ['id' => (int) $a['id'], 'd' => $a['descripcion']], array_filter($p['acciones'] ?? [], static fn($a) => $a['estado'] !== 'descartada')))], array_filter($mpPorId, static fn($p) => $p['estado'] !== 'archivado'))), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
  function llamar(datos) {
    datos.csrf_token = CSRF;
    return fetch(API, { method: 'POST', credentials: 'same-origin', body: new URLSearchParams(datos) })
      .then(function (r) { return r.json(); })
      .catch(function () { return { success: false, message: 'Error de red. Intenta de nuevo.' }; });
  }
  function aviso(m, ok) { if (window.jQuery && jQuery.notify) jQuery.notify(m, ok ? 'success' : 'error'); else alert(m); }

  // Filtros (curso/evento, estado o tipo, Funciones) de ambas superficies.
  function filtros(contId, listaId, vacioId, campos) {
    var cont = document.getElementById(contId); if (!cont) return null;
    var aplicar = function (soloIds) {
      var n = 0;
      document.querySelectorAll('#' + listaId + ' > [data-filtro]').forEach(function (el) {
        var ok = campos.every(function (c) {
          var v = document.getElementById(c[0]).value; if (!v) return true;
          return c[1] === 'funciones' ? (el.dataset.funciones || '').split(',').indexOf(v) >= 0 : el.dataset[c[1]] === v;
        });
        if (soloIds) ok = ok && soloIds.indexOf(el.dataset.evId) >= 0;
        el.hidden = !ok; if (ok) n++;
      });
      var vacio = document.getElementById(vacioId); if (vacio) vacio.hidden = n > 0;
    };
    cont.addEventListener('change', function () { aplicar(); });
    cont.querySelector('[data-limpiar]').addEventListener('click', function () { cont.querySelectorAll('select').forEach(function (s) { s.value = ''; }); aplicar(); });
    return aplicar;
  }
  filtros('mpWzFiltros', 'mpWizardLista', 'mpWzVacio', [['mpWzPrograma', 'programa'], ['mpWzEstado', 'estado'], ['mpWzFuncion', 'funciones']]);
  var aplicarEv = filtros('mpEvFiltros', 'mpEvidLista', 'mpEvVacio', [['mpEvPrograma', 'programa'], ['mpEvTipo', 'tipo'], ['mpEvFuncion', 'funciones']]);
  document.querySelectorAll('[data-respaldo]').forEach(function (b) {
    b.addEventListener('click', function () {
      var ids = b.dataset.respaldo.split(',');
      document.getElementById('mpEvFiltros').querySelectorAll('select').forEach(function (s) { s.value = ''; });
      if (aplicarEv) aplicarEv(ids);
      document.getElementById('mpEvRespaldo').hidden = false;
      document.getElementById('mpEvidLista').scrollIntoView({ behavior: 'smooth', block: 'start' });
    });
  });
  var quitarResp = document.getElementById('mpEvRespaldoQuitar');
  if (quitarResp) quitarResp.addEventListener('click', function () { document.getElementById('mpEvRespaldo').hidden = true; if (aplicarEv) aplicarEv(); });

  // Selector de cambio por curso/evento.
  var modalCambio = document.getElementById('mpModalCambio');
  if (modalCambio) {
    var ir = document.getElementById('mpCambioIr');
    modalCambio.addEventListener('show.bs.modal', function (ev) {
      var prog = ev.relatedTarget && ev.relatedTarget.dataset.programa;
      modalCambio.querySelectorAll('[data-programa-opciones]').forEach(function (g) {
        var activo = g.dataset.programaOpciones === prog; g.hidden = !activo;
        if (activo) document.getElementById('mpModalCambioPrograma').textContent = g.dataset.titulo;
      });
      modalCambio.querySelectorAll('input[type=radio]').forEach(function (r) { r.checked = false; });
      ir.classList.add('disabled'); ir.setAttribute('aria-disabled', 'true'); ir.href = '#';
    });
    modalCambio.addEventListener('change', function (e) {
      if (e.target.name !== 'mpCambioElegido' || !e.target.value) return;
      ir.href = e.target.value; ir.classList.remove('disabled'); ir.removeAttribute('aria-disabled');
    });
  }

  // Ficha de evidencia.
  var modalFicha = document.getElementById('mpModalFicha');
  function fila(t, v) { return v ? '<div class="mb-2"><div class="text-muted">' + esc(t) + '</div><div>' + v + '</div></div>' : ''; }
  function pintarFicha(e) {
    modalFicha.querySelector('[data-f=tipo]').textContent = e.tipo;
    modalFicha.querySelector('[data-f=titulo]').textContent = e.titulo;
    var h = '<div class="mb-3"><span class="badge ' + (e.clasificacion === 'Evidencia de aprendizaje' ? 'text-bg-success' : 'text-bg-light border') + '">' + esc(e.clasificacion) + '</span></div>';
    h += fila('Origen', esc([e.programa, e.leccion].filter(Boolean).join(' › ') || 'Sin curso registrado') + (e.origen_url ? ' · <a href="' + esc(e.origen_url) + '">abrir origen ↗</a>' : ''));
    h += fila('Recurso', esc(e.recurso)) + fila('Fecha', esc(e.fecha));
    h += fila('Funciones', esc(e.funciones.join(', ')));
    h += fila('Resumen', esc(e.resumen).replace(/\n/g, '<br>'));
    if (e.contenido.length) h += fila('Respuestas registradas', '<ul class="mb-0">' + e.contenido.map(function (c) { return '<li><strong>' + esc(c.pregunta) + ':</strong> ' + esc(c.respuesta) + '</li>'; }).join('') + '</ul>');
    h += fila('Objetivo pedagógico', esc(e.objetivo)) + fila('Criterio observable', esc(e.criterio));
    h += fila('Resultado', esc(e.resultado) + (e.metodo ? ' · método: ' + esc(e.metodo) : '') + (e.validado ? ' · validado ' + esc(e.validado) : ''));
    h += fila('Nota de la revisión', esc(e.nota)) + fila('Propuesta por', esc(e.propuesta_por));
    if (e.metodo_clave === 'autoevaluacion') {
      h += '<div class="mb-3"><label class="text-muted d-block" for="mpFichaAuto">Autoevaluación explícita</label><div class="d-flex gap-2 flex-wrap"><select class="form-select form-select-sm w-auto" id="mpFichaAuto">'
        + [['pendiente', 'Pendiente de evaluación'], ['logrado', 'Logrado'], ['parcial', 'Parcial'], ['no_demostrado', 'No demostrado']].map(function (o) { return '<option value="' + o[0] + '"' + (o[0] === e.resultado_clave ? ' selected' : '') + '>' + o[1] + '</option>'; }).join('')
        + '</select><button type="button" class="btn btn-sm pf-mp-btn" id="mpFichaAutoGuardar">Guardar resultado</button></div></div>';
    }
    // Vínculo en dos pasos (categoría → elemento) para no mostrar todo Mi proceso de golpe.
    var areas = Array.from(new Set(CAMBIOS.map(function (c) { return c.area; })));
    var hayAcciones = CAMBIOS.some(function (c) { return c.acciones.length; });
    function opcionesDe(tipo) {
      if (tipo === 'area') return areas.map(function (a) { return '<option value="area:' + esc(a) + '">' + esc(a) + '</option>'; }).join('');
      if (tipo === 'cambio') return areas.map(function (a) {
        return '<optgroup label="' + esc(a) + '">' + CAMBIOS.filter(function (c) { return c.area === a; }).map(function (c) { return '<option value="cambio:' + c.id + '">' + esc(c.cambio) + '</option>'; }).join('') + '</optgroup>';
      }).join('');
      if (tipo === 'accion') return CAMBIOS.filter(function (c) { return c.acciones.length; }).map(function (c) {
        return '<optgroup label="' + esc(c.cambio) + '">' + c.acciones.map(function (a) { return '<option value="accion:' + a.id + '">' + esc(a.d) + '</option>'; }).join('') + '</optgroup>';
      }).join('');
      return '';
    }
    h += '<div class="mb-1"><label class="text-muted d-block" for="mpFichaVinculoTipo">Vínculo opcional con Mi proceso</label>'
      + '<div class="d-flex gap-2 flex-wrap align-items-center">'
      + '<select class="form-select form-select-sm w-auto" id="mpFichaVinculoTipo" aria-label="Tipo de vínculo"><option value="ninguno">Sin vínculo</option>'
      + '<option value="area"' + (areas.length ? '' : ' disabled') + '>Un área de vida</option>'
      + '<option value="cambio"' + (CAMBIOS.length ? '' : ' disabled') + '>Un cambio</option>'
      + '<option value="accion"' + (hayAcciones ? '' : ' disabled') + '>Una acción</option></select>'
      + '<select class="form-select form-select-sm d-none" style="max-width:24rem" id="mpFichaVinculo" aria-label="Elemento de Mi proceso"></select>'
      + '<button type="button" class="btn btn-sm pf-mp-btn" id="mpFichaVinculoGuardar">Guardar vínculo</button></div>'
      + '<div class="form-text">Elegir un vínculo no crea ni modifica cambios o acciones.</div></div>';
    document.getElementById('mpFichaCuerpo').innerHTML = h;
    var selTipo = document.getElementById('mpFichaVinculoTipo'), sel = document.getElementById('mpFichaVinculo');
    function pintarVinculo(tipo) {
      selTipo.value = tipo;
      sel.innerHTML = opcionesDe(tipo);
      sel.classList.toggle('d-none', tipo === 'ninguno');
    }
    var actual = String(e.vinculo_valor || 'ninguno'), tipoActual = actual.indexOf(':') < 0 ? 'ninguno' : actual.slice(0, actual.indexOf(':'));
    pintarVinculo(tipoActual);
    if (tipoActual !== 'ninguno') { sel.value = actual; if (sel.value !== actual) pintarVinculo('ninguno'); }
    selTipo.onchange = function () { pintarVinculo(selTipo.value); };
    document.getElementById('mpFichaVinculoGuardar').onclick = function () {
      var v = selTipo.value === 'ninguno' ? 'ninguno' : sel.value, i = v.indexOf(':'), tipo = i < 0 ? v : v.slice(0, i), ref = i < 0 ? '' : v.slice(i + 1);
      llamar({ accion: 'vincular', evidencia_id: e.id, tipo: tipo, ref_id: tipo === 'area' ? 0 : ref, area: tipo === 'area' ? ref : '' }).then(function (d) { aviso(d.message, d.success); if (d.success) location.reload(); });
    };
    var auto = document.getElementById('mpFichaAutoGuardar');
    if (auto) auto.onclick = function () { llamar({ accion: 'autoevaluar', evidencia_id: e.id, resultado: document.getElementById('mpFichaAuto').value }).then(function (d) { aviso(d.message, d.success); if (d.success) location.reload(); }); };
    document.getElementById('mpFichaPermiso').onclick = function () {
      bootstrap.Modal.getInstance(modalFicha).hide();
      location.hash = '#mpPermisos';
      setTimeout(function () { var c = document.getElementById('mpPermiso-' + e.id); if (c) c.scrollIntoView({ block: 'center' }); }, 150);
    };
  }
  document.addEventListener('click', function (ev) {
    var b = ev.target.closest('[data-ficha]'); if (!b) return;
    var e = EV[b.dataset.ficha]; if (!e) return;
    pintarFicha(e);
    bootstrap.Modal.getOrCreateInstance(modalFicha).show();
  });

  // Propuestas y permisos.
  document.querySelectorAll('[data-ev-accion]').forEach(function (b) {
    b.addEventListener('click', function () {
      b.disabled = true;
      llamar({ accion: b.dataset.evAccion, evidencia_id: b.dataset.evId }).then(function (d) { aviso(d.message, d.success); if (d.success) location.reload(); else b.disabled = false; });
    });
  });
  document.querySelectorAll('[data-permiso]').forEach(function (c) {
    c.addEventListener('change', function () {
      c.disabled = true;
      llamar({ accion: 'permiso', evidencia_id: c.dataset.evId, destinatario_id: c.dataset.destinatario, conceder: c.checked ? '1' : '0' }).then(function (d) {
        c.disabled = false; aviso(d.message, d.success); if (!d.success) c.checked = !c.checked;
      });
    });
  });

  // Diagnóstico a solicitud.
  var diagBtn = document.getElementById('mpDiagEnviar');
  if (diagBtn) diagBtn.addEventListener('click', function () {
    var ids = Array.from(document.querySelectorAll('#mpDiagLista input:checked')).map(function (i) { return Number(i.value); });
    var err = document.getElementById('mpDiagError');
    if (!ids.length) { err.textContent = 'Elige al menos una evidencia.'; return; }
    if (!document.getElementById('mpDiagConsent').checked) { err.textContent = 'Confirma que solicitas el diagnóstico.'; return; }
    err.textContent = ''; diagBtn.disabled = true; diagBtn.textContent = 'Preparando…';
    llamar({ accion: 'diagnostico', ids: JSON.stringify(ids), consentimiento: '1' }).then(function (d) {
      if (d.success) { location.hash = '#mpAprendizajes'; location.reload(); return; }
      err.textContent = d.message || 'No se pudo generar.'; diagBtn.disabled = false; diagBtn.textContent = 'Confirmar solicitud';
    });
  });
})();
</script>
