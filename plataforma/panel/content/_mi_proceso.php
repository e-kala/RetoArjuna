<?php
// «Mi Proceso»: los cambios del estudiante como centro de la vista (wireframe
// v4 de Srivas, reunión 2026-11). Tres pantallas por URL:
//   lista   ?action=mis_quizzes                 cambios + filtro por área + acciones rápidas
//   área    ?action=mis_quizzes&area=Nombre      satisfacción del área + sus cambios
//   detalle ?action=mis_quizzes&cambio=ID        métricas, contexto, para qué, acciones, historial
// Espera $conn y $usuarioPerfilId. Guarda vía backend/wizard_proceso_guardar.php.
require_once __DIR__ . '/../../backend/wizard_procesos.php';

$mpProcesos = wizard_procesos_usuario($conn, $usuarioPerfilId);
$mpAreasValoradas = wizard_procesos_areas_usuario($conn, $usuarioPerfilId);
$mpCambioId = (int) ($_GET['cambio'] ?? 0);
$mpArea = trim((string) ($_GET['area'] ?? ''));
$mpDesde = ($_GET['desde'] ?? '') === 'area';
$mpBase = '?action=mis_quizzes';
$mpH = static fn($t) => htmlspecialchars((string) $t, ENT_QUOTES, 'UTF-8');

$mpPorId = [];
foreach ($mpProcesos as $p) $mpPorId[(int) $p['id']] = $p;
$mpCambio = $mpCambioId ? ($mpPorId[$mpCambioId] ?? null) : null;

$mpSatisfaccion = static function (string $area) use ($mpAreasValoradas): ?string {
    return $mpAreasValoradas[wizard_procesos_area_clave($area)]['satisfaccion'] ?? null;
};
$mpUrlArea = static fn(string $area) => $mpBase . '&area=' . rawurlencode($area);
$mpUrlCambio = static fn(int $id, bool $desdeArea = false) => $mpBase . '&cambio=' . $id . ($desdeArea ? '&desde=area' : '');
$mpAcciones = static function (array $p): string {
    $n = count(array_filter($p['acciones'], static fn($a) => $a['estado'] !== 'descartada'));
    return $n . ($n === 1 ? ' acción contemplada' : ' acciones contempladas');
};
$mpChipEstado = static function (array $p) use ($mpH): string {
    $clase = ['activo' => 'text-bg-primary', 'pausado' => 'text-bg-secondary', 'soltado' => 'text-bg-light border', 'completado' => 'text-bg-success'][$p['estado']] ?? 'text-bg-light border';
    return '<span class="badge rounded-pill ' . $clase . '">Proceso: ' . $mpH(wizard_procesos_etiqueta('estado_todos', $p['estado'])) . '</span>';
};
$mpOpciones = static function (string $dimension, ?string $actual, bool $sinValorar = true) use ($mpH): string {
    $html = $sinValorar ? '<option value="">Sin valorar</option>' : '';
    foreach (wizard_procesos_opciones($dimension) as $valor => $texto) {
        $html .= '<option value="' . $mpH($valor) . '"' . ((string) $actual === (string) $valor ? ' selected' : '') . '>' . $mpH($texto) . '</option>';
    }
    return $html;
};
/** Selector de área: lista oficial + «Otra» con nombre propio. */
$mpCampoArea = static function (string $actual, string $idBase) use ($mpH): string {
    $oficiales = wizard_procesos_opciones('areas');
    $esPropia = $actual !== '' && !in_array($actual, $oficiales, true);
    $html = '<select class="form-select pf-mp-area-select" name="area_opcion" id="' . $idBase . '" required>';
    if ($actual === '') $html .= '<option value="" selected disabled>Elige un área…</option>';
    foreach ($oficiales as $area) $html .= '<option' . ($area === $actual ? ' selected' : '') . '>' . $mpH($area) . '</option>';
    $html .= '<option value="__otra"' . ($esPropia ? ' selected' : '') . '>Otra' . ($esPropia ? ' — ' . $mpH($actual) : '') . '</option></select>';
    $html .= '<input class="form-control mt-2 pf-mp-area-otra" name="area_otra" maxlength="180" placeholder="Nombre específico (ej. El automóvil)" value="' . ($esPropia ? $mpH($actual) : '') . '"' . ($esPropia ? '' : ' hidden') . '>';
    return $html;
};
?>
<style>
  .pf-mp { --mp-azul: var(--bs-primary); }
  .pf-mp-kicker { color: var(--bs-primary); font-size: .75rem; font-weight: 800; letter-spacing: .08em; text-transform: uppercase; }
  .pf-mp-fila { border: 1px solid var(--bs-border-color); border-radius: 14px; background: var(--bs-body-bg); box-shadow: 0 4px 14px rgba(60,43,23,.04); }
  .pf-mp-fila-titulo { font-size: 1.1rem; font-weight: 800; color: var(--bs-body-color); text-decoration: none; overflow-wrap: anywhere; }
  .pf-mp-fila-titulo:hover, .pf-mp-area-link:hover { text-decoration: underline; }
  .pf-mp-area-link { color: var(--bs-secondary-color); text-decoration: none; }
  .pf-mp-icono { width: 40px; height: 40px; display: inline-grid; place-items: center; border-radius: 9px; font-size: 1.35rem; line-height: 1; color: var(--bs-secondary-color); text-decoration: none; border: 1px solid transparent; background: transparent; }
  .pf-mp-icono:hover, .pf-mp-icono[aria-expanded="true"] { border-color: var(--bs-border-color); background: var(--bs-tertiary-bg); color: var(--bs-primary); }
  .pf-mp-metrica { background: var(--bs-tertiary-bg); border-radius: 11px; padding: .8rem; height: 100%; }
  .pf-mp-metrica small { display: block; color: var(--bs-secondary-color); font-weight: 700; font-size: .75rem; }
  .pf-mp-metrica strong { display: block; margin-top: .3rem; }
  .pf-mp-panel { background: #f6faff; border: 1px solid #c8dcef; border-radius: 14px; padding: 1rem; }
  .pf-mp-titulo-detalle { font-size: clamp(1.5rem, 4vw, 2.2rem); font-weight: 800; letter-spacing: -.02em; overflow-wrap: anywhere; }
  .pf-mp-aviso { min-height: 1.3rem; }
</style>

<div class="pf-mp" id="pfMiProceso">
<?php if ($mpCambioId && !$mpCambio): ?>
  <div class="alert alert-warning">No encontramos ese cambio. <a href="<?= $mpBase ?>">Volver a Mi Proceso</a></div>

<?php elseif ($mpCambio):
  /* ------------------------------ DETALLE ------------------------------ */
  $p = $mpCambio;
  $historial = wizard_procesos_historial($conn, (int) $p['id'], $usuarioPerfilId);
?>
  <a class="btn btn-link px-0 fw-semibold" href="<?= $mpDesde ? $mpH($mpUrlArea($p['area'])) : $mpBase ?>">← Volver<?= $mpDesde ? ' al área' : ' a Mi Proceso' ?></a>
  <article class="pf-mp-fila p-3 p-md-4 mt-2">
    <div class="d-flex flex-wrap align-items-center gap-2 small">
      <a class="badge rounded-pill text-bg-light border text-decoration-none" href="<?= $mpH($mpUrlArea($p['area'])) ?>"><?= $mpH($p['area']) ?></a>
      <?= $mpChipEstado($p) ?>
      <?php if (empty($p['confirmado_at'])): ?><span class="badge text-bg-warning">Por confirmar</span><?php endif; ?>
      <span class="text-muted"><?= $mpH($mpAcciones($p)) ?></span>
    </div>
    <div class="d-flex align-items-start justify-content-between gap-3 mt-3">
      <div>
        <div class="pf-mp-kicker">Detalle del cambio</div>
        <h2 class="pf-mp-titulo-detalle mb-0 mt-1"><?= $mpH($p['cambio']) ?></h2>
      </div>
      <div class="dropdown flex-shrink-0">
        <button class="btn btn-outline-secondary" type="button" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Más opciones del cambio">⋯</button>
        <ul class="dropdown-menu dropdown-menu-end">
          <li><button class="dropdown-item" type="button" data-mp-panel="mpEditar">Editar cambio</button></li>
          <li><button class="dropdown-item" type="button" data-mp-panel="mpOrigen">Editar cómo llegó este cambio a mi atención</button></li>
          <li><button class="dropdown-item" type="button" data-mp-panel="mpHistorial">Ver historial</button></li>
        </ul>
      </div>
    </div>

    <form class="pf-mp-panel pf-mp-form mt-3" id="mpEditar" data-operacion="actualizar_proceso" hidden>
      <input type="hidden" name="proceso_id" value="<?= (int) $p['id'] ?>">
      <h3 class="h6 fw-bold">Editar cambio</h3>
      <div class="row g-3">
        <div class="col-md-6"><label class="form-label small fw-semibold" for="mpArea">Área</label><?= $mpCampoArea((string) $p['area'], 'mpArea') ?></div>
        <div class="col-md-6"><label class="form-label small fw-semibold" for="mpEstado">Estado de mi proceso</label>
          <select class="form-select" name="estado" id="mpEstado"><?php
            $estados = wizard_procesos_opciones('estado');
            if (!isset($estados[$p['estado']])) $estados[$p['estado']] = wizard_procesos_etiqueta('estado_todos', $p['estado']);
            foreach ($estados as $v => $t): ?><option value="<?= $mpH($v) ?>"<?= $p['estado'] === $v ? ' selected' : '' ?>><?= $mpH($t) ?></option><?php endforeach; ?></select></div>
        <div class="col-md-6"><label class="form-label small fw-semibold" for="mpAvance">¿En qué estado considero que está este cambio?</label><select class="form-select" name="avance" id="mpAvance"><?= $mpOpciones('avance', $p['avance']) ?></select></div>
        <div class="col-md-6"><label class="form-label small fw-semibold" for="mpConv">¿Qué tan conveniente me parece este cambio?</label><select class="form-select" name="conveniencia" id="mpConv"><?= $mpOpciones('conveniencia', $p['conveniencia']) ?></select></div>
        <div class="col-12"><label class="form-label small fw-semibold" for="mpCambioTxt">Cambio</label><input class="form-control" name="cambio" id="mpCambioTxt" maxlength="500" required value="<?= $mpH($p['cambio']) ?>"></div>
        <div class="col-12"><label class="form-label small fw-semibold" for="mpParaQue">Para qué quiero este cambio</label><textarea class="form-control" name="motivacion" id="mpParaQue" rows="2" maxlength="2000"><?= $mpH($p['motivacion']) ?></textarea></div>
        <div class="col-12"><label class="form-label small fw-semibold" for="mpContexto">Contexto adicional <span class="text-muted fw-normal">(opcional)</span></label><textarea class="form-control" name="contexto" id="mpContexto" rows="2" maxlength="2000"><?= $mpH($p['contexto']) ?></textarea></div>
      </div>
      <div class="d-flex gap-2 mt-3"><button class="btn btn-primary" type="submit">Guardar cambios</button><button class="btn btn-outline-secondary" type="button" data-mp-cerrar>Cancelar</button></div>
    </form>

    <form class="pf-mp-panel pf-mp-form mt-3" id="mpOrigen" data-operacion="actualizar_origen" hidden>
      <input type="hidden" name="proceso_id" value="<?= (int) $p['id'] ?>">
      <h3 class="h6 fw-bold mb-1">Cómo llegó este cambio a mi atención</h3>
      <p class="small text-muted">Describe el inicio del foco. No sustituye el origen del Wizard o del instrumento.</p>
      <label class="form-label small fw-semibold" for="mpOrigenFoco">Contexto de inicio</label>
      <select class="form-select mb-2" name="origen_foco" id="mpOrigenFoco"><option value="">Sin indicar</option><?php foreach (wizard_procesos_opciones('origen_foco') as $v => $t): ?><option value="<?= $mpH($v) ?>"<?= $p['origen_foco'] === $v ? ' selected' : '' ?>><?= $mpH($t) ?></option><?php endforeach; ?></select>
      <label class="form-label small fw-semibold" for="mpOrigenNota">Nota sobre el inicio <span class="text-muted fw-normal">(opcional)</span></label>
      <textarea class="form-control" name="origen_foco_nota" id="mpOrigenNota" rows="2" maxlength="2000"><?= $mpH($p['origen_foco_nota']) ?></textarea>
      <div class="d-flex gap-2 mt-3"><button class="btn btn-primary" type="submit">Guardar contexto</button><button class="btn btn-outline-secondary" type="button" data-mp-cerrar>Cancelar</button></div>
    </form>

    <div class="row g-2 mt-3">
      <div class="col-md-4"><div class="pf-mp-metrica"><small>Satisfacción con esta área de mi vida</small><strong><?= $mpH(wizard_procesos_etiqueta('satisfaccion', $mpSatisfaccion((string) $p['area']))) ?></strong></div></div>
      <div class="col-md-4"><div class="pf-mp-metrica"><small>¿En qué estado considero que está este cambio?</small><strong><?= $mpH(wizard_procesos_etiqueta('avance', $p['avance'])) ?></strong></div></div>
      <div class="col-md-4"><div class="pf-mp-metrica"><small>¿Qué tan conveniente me parece este cambio?</small><strong><?= $mpH(wizard_procesos_etiqueta('conveniencia', $p['conveniencia'])) ?></strong></div></div>
    </div>
  </article>

  <section class="mt-4" id="mpHistorial" hidden>
    <div class="d-flex flex-wrap justify-content-between align-items-baseline gap-2 mb-2"><h3 class="h5 fw-bold mb-0">Historial del cambio</h3><span class="small text-muted">Las valoraciones pueden cambiar con el tiempo.</span></div>
    <?php if (!$historial): ?><p class="text-muted small">Todavía no hay movimientos registrados.</p><?php endif; ?>
    <ul class="list-group list-group-flush">
      <?php foreach ($historial as $h): ?>
        <li class="list-group-item px-0 d-flex flex-column flex-sm-row gap-sm-3"><strong class="small text-nowrap" style="min-width:7rem"><?= $mpH(date('d/m/Y', strtotime($h['created_at']))) ?></strong><span class="small text-muted"><?= $mpH($h['descripcion']) ?></span></li>
      <?php endforeach; ?>
    </ul>
  </section>

  <section class="mt-4">
    <h3 class="h5 fw-bold mb-2">Para qué quiero este cambio</h3>
    <?php if (trim((string) $p['motivacion']) !== ''): ?>
      <p class="mb-0"><?= nl2br($mpH($p['motivacion'])) ?></p>
    <?php else: ?>
      <p class="text-muted small mb-0">Aún no lo has nombrado. Puedes escribirlo en «Editar cambio» o en los instrumentos del curso que lo piden.</p>
    <?php endif; ?>
  </section>

  <section class="mt-4">
    <div class="d-flex flex-wrap justify-content-between align-items-baseline gap-2 mb-2"><h3 class="h5 fw-bold mb-0">Contexto del cambio</h3><span class="small text-muted">Dos fuentes distintas, visibles por separado.</span></div>
    <div class="pf-mp-fila p-3 d-flex flex-wrap justify-content-between gap-2">
      <div>
        <div class="small text-uppercase fw-bold text-muted">Cómo llegó este cambio a mi atención</div>
        <p class="fw-semibold mb-0 mt-1"><?= $p['origen_foco'] ? $mpH(wizard_procesos_etiqueta('origen_foco', $p['origen_foco'])) : '<span class="text-muted fw-normal">Sin indicar</span>' ?></p>
        <?php if (trim((string) $p['origen_foco_nota']) !== ''): ?><p class="small text-muted mb-0 mt-1"><?= nl2br($mpH($p['origen_foco_nota'])) ?></p><?php endif; ?>
      </div>
      <button class="btn btn-outline-secondary btn-sm align-self-start" type="button" data-mp-panel="mpOrigen">Editar</button>
    </div>
    <div class="pf-mp-fila p-3 mt-2">
      <div class="small text-uppercase fw-bold text-muted">Origen</div>
      <p class="fw-semibold mb-0 mt-1"><?php
        if (!empty($p['fuentes'])) {
            foreach ($p['fuentes'] as $i => $f) echo ($i ? ', ' : '') . '<a href="' . $mpBase . '&amp;sesion=' . (int) $f['sesion_id'] . '">' . $mpH($f['wizard_titulo']) . '</a>';
        } else {
            echo $mpH($p['origen'] ?: 'Sin registro');
        }
      ?></p>
      <p class="small text-muted mb-0 mt-1">Dónde se registró el cambio; no es la respuesta a cómo apareció en tu vida.</p>
    </div>
    <?php if (trim((string) $p['contexto']) !== ''): ?>
      <div class="pf-mp-fila p-3 mt-2"><div class="small text-uppercase fw-bold text-muted">Contexto adicional</div><p class="mb-0 mt-1"><?= nl2br($mpH($p['contexto'])) ?></p></div>
    <?php endif; ?>
  </section>

  <section class="mt-4">
    <div class="d-flex flex-wrap justify-content-between align-items-baseline gap-2 mb-2"><h3 class="h5 fw-bold mb-0">Acciones específicas</h3><span class="small text-muted">Cada acción conserva su estado y su efecto percibido.</span></div>
    <?php if (!$p['acciones']): ?><p class="small text-muted">Todavía no hay acciones registradas.</p><?php endif; ?>
    <div class="d-grid gap-2">
      <?php foreach ($p['acciones'] as $a): ?>
        <div class="pf-mp-fila p-3 row g-2 align-items-center mx-0">
          <div class="col-lg-6"><p class="fw-semibold mb-0"><?= $mpH($a['descripcion']) ?></p></div>
          <div class="col-sm-6 col-lg-3"><label class="form-label small fw-bold text-muted mb-1" for="mpAccE<?= (int) $a['id'] ?>">Estado de la acción</label>
            <select class="form-select form-select-sm" id="mpAccE<?= (int) $a['id'] ?>" data-mp-auto="actualizar_accion" data-accion-id="<?= (int) $a['id'] ?>" name="estado"><?= $mpOpciones('accion_estado', $a['estado'], false) ?></select></div>
          <div class="col-sm-6 col-lg-3"><label class="form-label small fw-bold text-muted mb-1" for="mpAccF<?= (int) $a['id'] ?>">Efecto percibido sobre el cambio</label>
            <select class="form-select form-select-sm" id="mpAccF<?= (int) $a['id'] ?>" data-mp-auto="actualizar_accion" data-accion-id="<?= (int) $a['id'] ?>" name="efectividad"><?= $mpOpciones('accion_efecto', $a['efectividad'], false) ?></select></div>
        </div>
      <?php endforeach; ?>
    </div>
    <form class="pf-mp-form d-flex gap-2 mt-3" data-operacion="crear_accion">
      <input type="hidden" name="proceso_id" value="<?= (int) $p['id'] ?>">
      <input class="form-control" name="descripcion" required maxlength="700" placeholder="Añadir una acción concreta" aria-label="Nueva acción">
      <button class="btn btn-outline-primary flex-shrink-0" type="submit">+ Añadir acción</button>
    </form>
  </section>

<?php elseif ($mpArea !== ''):
  /* -------------------------------- ÁREA -------------------------------- */
  $normal = wizard_procesos_normalizar($mpArea);
  $enArea = array_values(array_filter($mpProcesos, static fn($p) => wizard_procesos_normalizar((string) $p['area']) === $normal));
  $nombreArea = $enArea ? (string) $enArea[0]['area'] : $mpArea;
  $satisfaccion = $mpSatisfaccion($nombreArea);
?>
  <a class="btn btn-link px-0 fw-semibold" href="<?= $mpBase ?>">← Volver a Mi Proceso</a>
  <div class="pf-mp-fila p-3 p-md-4 mt-2">
    <div class="d-flex align-items-start justify-content-between gap-3">
      <div><div class="pf-mp-kicker">Vista del área</div><h2 class="pf-mp-titulo-detalle mb-0 mt-1"><?= $mpH($nombreArea) ?></h2></div>
      <div class="dropdown flex-shrink-0">
        <button class="btn btn-outline-secondary" type="button" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Más opciones del área">⋯</button>
        <ul class="dropdown-menu dropdown-menu-end">
          <li><button class="dropdown-item" type="button" data-mp-panel="mpValorar">Valorar el área</button></li>
          <?php if ($enArea): ?><li><button class="dropdown-item" type="button" data-mp-panel="mpRenombrar">Editar área</button></li><?php endif; ?>
        </ul>
      </div>
    </div>
    <div class="d-flex flex-wrap gap-4 mt-3 small text-muted">
      <div>Satisfacción con esta área de mi vida<strong class="d-block text-body fs-6"><?= $mpH(wizard_procesos_etiqueta('satisfaccion', $satisfaccion)) ?></strong></div>
      <div>Cambios en esta área<strong class="d-block text-body fs-6"><?= count($enArea) ?></strong></div>
    </div>
  </div>

  <form class="pf-mp-panel pf-mp-form mt-3" id="mpValorar" data-operacion="valorar_area" hidden>
    <input type="hidden" name="area" value="<?= $mpH($nombreArea) ?>">
    <h3 class="h6 fw-bold mb-1">Valorar el área</h3>
    <p class="small text-muted">Esta valoración pertenece al área y la comparten todos sus cambios.</p>
    <label class="form-label small fw-semibold" for="mpSatisf">Satisfacción con esta área de mi vida</label>
    <select class="form-select" name="satisfaccion" id="mpSatisf"><?= $mpOpciones('satisfaccion', $satisfaccion) ?></select>
    <div class="d-flex gap-2 mt-3"><button class="btn btn-primary" type="submit">Guardar valoración</button><button class="btn btn-outline-secondary" type="button" data-mp-cerrar>Cancelar</button></div>
  </form>
  <?php if ($enArea): ?>
  <form class="pf-mp-panel pf-mp-form mt-3" id="mpRenombrar" data-operacion="renombrar_area" data-mp-ir-area hidden>
    <input type="hidden" name="area_anterior" value="<?= $mpH($nombreArea) ?>">
    <h3 class="h6 fw-bold mb-1">Editar área</h3>
    <p class="small text-muted">Usa las áreas de la lista o elige «Otra» para una situación más específica. Se actualizan todos los cambios de esta área.</p>
    <label class="form-label small fw-semibold" for="mpAreaNueva">Área</label>
    <?= $mpCampoArea($nombreArea, 'mpAreaNueva') ?>
    <div class="d-flex gap-2 mt-3"><button class="btn btn-primary" type="submit">Guardar área</button><button class="btn btn-outline-secondary" type="button" data-mp-cerrar>Cancelar</button></div>
  </form>
  <?php endif; ?>

  <h3 class="small text-uppercase fw-bold text-muted mt-4 mb-2">Cambios en los que estoy trabajando</h3>
  <?php if (!$enArea): ?><div class="border border-dashed rounded-4 p-4 text-center text-muted">Todavía no hay cambios en esta área.</div><?php endif; ?>
  <div class="d-grid gap-2">
    <?php foreach ($enArea as $p): ?>
      <a class="pf-mp-fila p-3 d-flex justify-content-between align-items-center gap-3 text-decoration-none text-body" href="<?= $mpH($mpUrlCambio((int) $p['id'], true)) ?>">
        <div>
          <div class="fw-bold"><?= $mpH($p['cambio']) ?></div>
          <div class="d-flex flex-wrap gap-2 mt-2 small">
            <span class="badge rounded-pill text-bg-light border">Avance: <?= $mpH(wizard_procesos_etiqueta('avance', $p['avance'])) ?></span>
            <?= $mpChipEstado($p) ?>
          </div>
        </div>
        <span class="fs-3 text-primary" aria-hidden="true">›</span>
      </a>
    <?php endforeach; ?>
  </div>

<?php else:
  /* -------------------------------- LISTA ------------------------------- */
  $areasLista = [];
  foreach ($mpProcesos as $p) $areasLista[(string) $p['area']] = true;
?>
  <div class="pf-mp-kicker">Mi espacio</div>
  <h1 class="h2 fw-bold mt-1 mb-2">Mi Proceso</h1>
  <p class="text-muted mb-4">Reúne los cambios en los que estás trabajando y las acciones que has considerado para hacerlos posibles.</p>

  <div class="d-flex flex-wrap justify-content-between align-items-start gap-3 border-top pt-4">
    <div>
      <h2 class="h4 fw-bold mb-1">Cambios en los que estoy trabajando</h2>
      <p class="text-muted small mb-0">Abre un cambio para ver su detalle, o usa ⋮ para valorarlo rápido.</p>
    </div>
    <button class="btn btn-primary" type="button" data-bs-toggle="collapse" data-bs-target="#mpNuevo" aria-expanded="false" aria-controls="mpNuevo">+ Añadir cambio</button>
  </div>

  <div class="collapse mt-3" id="mpNuevo">
    <form class="pf-mp-panel pf-mp-form" data-operacion="crear_proceso" data-mp-ir-cambio>
      <div class="row g-3">
        <div class="col-md-5"><label class="form-label small fw-semibold" for="mpNuevoArea">Área de mi vida</label><?= $mpCampoArea('', 'mpNuevoArea') ?></div>
        <div class="col-md-7"><label class="form-label small fw-semibold" for="mpNuevoCambio">Cambio específico</label><input class="form-control" name="cambio" id="mpNuevoCambio" required maxlength="500" placeholder="¿Qué quieres poner en marcha o transformar?"></div>
        <div class="col-12"><label class="form-label small fw-semibold" for="mpNuevoPara">Para qué quiero este cambio <span class="text-muted fw-normal">(opcional)</span></label><textarea class="form-control" name="motivacion" id="mpNuevoPara" rows="2" maxlength="2000"></textarea></div>
      </div>
      <button class="btn btn-primary mt-3" type="submit">Guardar cambio</button>
    </form>
  </div>

  <div class="d-flex flex-wrap justify-content-between align-items-end gap-3 border-top border-bottom py-3 my-3">
    <div style="min-width:min(100%,300px)">
      <label class="form-label small fw-bold text-muted mb-1" for="mpFiltro">Filtrar por área</label>
      <select class="form-select" id="mpFiltro">
        <option value="">Todas las áreas</option>
        <?php foreach (array_keys($areasLista) as $a): ?><option value="<?= $mpH($a) ?>"><?= $mpH($a) ?></option><?php endforeach; ?>
      </select>
    </div>
    <span class="small text-muted" id="mpConteo"><?= count($mpProcesos) ?> <?= count($mpProcesos) === 1 ? 'cambio visible' : 'cambios visibles' ?></span>
  </div>

  <?php if (!$mpProcesos): ?>
    <div class="border rounded-4 p-4 text-center text-muted">Cuando un instrumento o un Wizard identifique un área, un cambio y acciones, aparecerán aquí. También puedes registrar un cambio con «+ Añadir cambio».</div>
  <?php endif; ?>
  <div class="d-grid gap-2" id="mpLista">
    <?php foreach ($mpProcesos as $p): $id = (int) $p['id']; ?>
      <article class="pf-mp-fila p-3" id="proceso-<?= $id ?>" data-area="<?= $mpH($p['area']) ?>" style="scroll-margin-top:7rem">
        <div class="d-flex align-items-start justify-content-between gap-2">
          <div style="min-width:0">
            <a class="pf-mp-fila-titulo" href="<?= $mpH($mpUrlCambio($id)) ?>"><?= $mpH($p['cambio']) ?></a>
            <div class="d-flex flex-wrap align-items-center column-gap-2 row-gap-1 mt-1 small">
              <a class="pf-mp-area-link" href="<?= $mpH($mpUrlArea((string) $p['area'])) ?>"><?= $mpH($p['area']) ?></a>
              <span class="text-muted" aria-hidden="true">·</span>
              <span class="text-muted text-nowrap"><?= $mpH($mpAcciones($p)) ?></span>
              <?php if ($p['estado'] !== 'activo'): ?><?= $mpChipEstado($p) ?><?php endif; ?>
              <?php if (empty($p['confirmado_at'])): ?><span class="badge text-bg-warning">Por confirmar</span><?php endif; ?>
            </div>
          </div>
          <div class="d-flex flex-shrink-0 gap-1">
            <button class="pf-mp-icono" type="button" data-bs-toggle="collapse" data-bs-target="#mpRapido<?= $id ?>" aria-expanded="false" aria-controls="mpRapido<?= $id ?>" aria-label="Acciones rápidas para <?= $mpH($p['cambio']) ?>">⋮</button>
            <a class="pf-mp-icono text-primary fs-3" href="<?= $mpH($mpUrlCambio($id)) ?>" aria-label="Abrir <?= $mpH($p['cambio']) ?>">›</a>
          </div>
        </div>
        <div class="collapse" id="mpRapido<?= $id ?>">
          <div class="border-top mt-3 pt-3 row g-2">
            <div class="small text-uppercase fw-bold text-muted col-12">Acciones rápidas</div>
            <div class="col-md-6"><label class="form-label small fw-semibold mb-1" for="mpRA<?= $id ?>">¿En qué estado considero que está este cambio?</label>
              <select class="form-select form-select-sm" id="mpRA<?= $id ?>" data-mp-auto="valor_rapido" data-proceso-id="<?= $id ?>" data-campo="avance"><?= $mpOpciones('avance', $p['avance']) ?></select></div>
            <div class="col-md-6"><label class="form-label small fw-semibold mb-1" for="mpRC<?= $id ?>">¿Qué tan conveniente me parece este cambio?</label>
              <select class="form-select form-select-sm" id="mpRC<?= $id ?>" data-mp-auto="valor_rapido" data-proceso-id="<?= $id ?>" data-campo="conveniencia"><?= $mpOpciones('conveniencia', $p['conveniencia']) ?></select></div>
          </div>
        </div>
      </article>
    <?php endforeach; ?>
  </div>
  <p class="form-text mt-3">Lo que propone un Wizard o un instrumento conserva su origen. Tú puedes corregirlo; tus cambios no alteran las respuestas originales.</p>
<?php endif; ?>
  <div class="pf-mp-aviso small mt-2" id="mpAviso" role="status" aria-live="polite"></div>
</div>

<script>
(function () {
  var raiz = document.getElementById('pfMiProceso');
  if (!raiz) return;
  var aviso = document.getElementById('mpAviso');
  var csrf = <?= json_encode(csrf_token()) ?>;
  var base = <?= json_encode($mpBase) ?>;

  function avisar(texto, error) {
    aviso.textContent = texto;
    aviso.className = 'pf-mp-aviso small mt-2 ' + (error ? 'text-danger' : 'text-success');
  }
  function enviar(datos) {
    datos.set('csrf_token', csrf);
    return fetch('../backend/wizard_proceso_guardar.php', { method: 'POST', body: datos, credentials: 'same-origin' })
      .then(function (r) { return r.json().then(function (j) { if (!r.ok || !j.success) throw new Error(j.message || 'No se pudo guardar.'); return j; }); });
  }

  // Paneles del menú ⋯ (editar, origen, historial, valorar, renombrar): uno a la vez.
  raiz.addEventListener('click', function (e) {
    var abrir = e.target.closest('[data-mp-panel]');
    if (abrir) {
      raiz.querySelectorAll('form.pf-mp-panel[id], #mpHistorial').forEach(function (p) { if (p.id !== abrir.dataset.mpPanel) p.hidden = true; });
      var panel = document.getElementById(abrir.dataset.mpPanel);
      panel.hidden = panel.id === 'mpHistorial' ? !panel.hidden : false;
      if (!panel.hidden) { panel.scrollIntoView({ behavior: 'smooth', block: 'nearest' }); var f = panel.querySelector('select, input:not([type=hidden]), textarea'); if (f) f.focus({ preventScroll: true }); }
      return;
    }
    var cerrar = e.target.closest('[data-mp-cerrar]');
    if (cerrar) cerrar.closest('form').hidden = true;
  });

  // Área «Otra»: muestra el nombre específico.
  raiz.addEventListener('change', function (e) {
    var sel = e.target.closest('.pf-mp-area-select');
    if (!sel) return;
    var otra = sel.parentNode.querySelector('.pf-mp-area-otra');
    otra.hidden = sel.value !== '__otra';
    otra.required = sel.value === '__otra';
    if (!otra.hidden) otra.focus();
  });

  // Formularios: guardan y recargan (o van al cambio/área nuevos).
  raiz.querySelectorAll('form.pf-mp-form').forEach(function (form) {
    form.addEventListener('submit', function (e) {
      e.preventDefault();
      var boton = form.querySelector('button[type=submit]');
      if (boton) boton.disabled = true;
      var datos = new FormData(form);
      datos.set('operacion', form.dataset.operacion);
      enviar(datos).then(function (j) {
        if (form.hasAttribute('data-mp-ir-cambio') && j.proceso_id) location.href = base + '&cambio=' + j.proceso_id;
        else if (form.hasAttribute('data-mp-ir-area') && j.area) location.href = base + '&area=' + encodeURIComponent(j.area);
        else location.reload();
      }).catch(function (err) {
        if (boton) boton.disabled = false;
        avisar(err.message || 'No se pudo guardar.', true);
        aviso.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
      });
    });
  });

  // Selectores que se guardan solos (acciones rápidas y acciones del cambio).
  raiz.querySelectorAll('[data-mp-auto]').forEach(function (sel) {
    var previo = sel.value;
    sel.addEventListener('change', function () {
      var datos = new FormData();
      datos.set('operacion', sel.dataset.mpAuto);
      if (sel.dataset.mpAuto === 'valor_rapido') {
        datos.set('proceso_id', sel.dataset.procesoId); datos.set('campo', sel.dataset.campo); datos.set('valor', sel.value);
      } else {
        datos.set('accion_id', sel.dataset.accionId); datos.set(sel.name, sel.value);
      }
      sel.disabled = true;
      enviar(datos).then(function () {
        previo = sel.value; sel.disabled = false;
        avisar('Guardado: ' + sel.options[sel.selectedIndex].text + '.', false);
      }).catch(function (err) {
        sel.value = previo; sel.disabled = false;
        avisar(err.message || 'No se pudo guardar.', true);
      });
    });
  });

  // Filtro por área (pantalla principal).
  var filtro = document.getElementById('mpFiltro');
  if (filtro) filtro.addEventListener('change', function () {
    var n = 0;
    raiz.querySelectorAll('#mpLista > article').forEach(function (a) {
      var ver = !filtro.value || a.dataset.area === filtro.value;
      a.hidden = !ver; if (ver) n++;
    });
    document.getElementById('mpConteo').textContent = n + (n === 1 ? ' cambio visible' : ' cambios visibles');
  });
})();
</script>
