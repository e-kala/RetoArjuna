<?php
// «Mi Proceso»: los cambios del estudiante como centro de la vista (wireframe
// v4 de Srivas, reunión 2026-11). Tres pantallas por URL:
//   lista   ?action=mis_quizzes                 cambios + filtro por área + acciones rápidas
//   área    ?action=mis_quizzes&area=Nombre      satisfacción del área + sus cambios
//   detalle ?action=mis_quizzes&cambio=ID        para qué, menú de acciones (fecha/hora/estado), valoraciones, contexto
//   calendario ?action=mis_quizzes&vista=calendario[&mes=AAAA-MM]  acciones con fecha, .ics y Google Calendar
// Espera $conn y $usuarioPerfilId. Guarda vía backend/wizard_proceso_guardar.php.
require_once __DIR__ . '/../../backend/wizard_procesos.php';

$mpProcesos = wizard_procesos_usuario($conn, $usuarioPerfilId);
$mpAreasValoradas = wizard_procesos_areas_usuario($conn, $usuarioPerfilId);
$mpCambioId = (int) ($_GET['cambio'] ?? 0);
$mpArea = trim((string) ($_GET['area'] ?? ''));
$mpDesde = ($_GET['desde'] ?? '') === 'area';
$mpVista = ($_GET['vista'] ?? '') === 'calendario' ? 'calendario' : '';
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
$mpFuenteParaQue = static function (array $proceso): ?array {
    foreach ($proceso['fuentes'] as $fuente) {
        if (!empty($fuente['aporto_para_que']) && !empty($fuente['completada_at'])) return $fuente;
    }
    return null;
};
$mpAcciones = static function (array $p): string {
    $n = count(array_filter($p['acciones'], static fn($a) => $a['estado'] !== 'descartada'));
    return $n . ($n === 1 ? ' acción contemplada' : ' acciones contempladas');
};
$mpChipEstado = static function (array $p) use ($mpH): string {
    $clase = ['activo' => 'text-bg-primary', 'pausado' => 'text-bg-secondary', 'soltado' => 'text-bg-light border', 'completado' => 'text-bg-success'][$p['estado']] ?? 'text-bg-light border';
    return '<span class="badge rounded-pill ' . $clase . '">' . $mpH(wizard_procesos_etiqueta('estado_todos', $p['estado'])) . '</span>';
};
$mpOpciones = static function (string $dimension, ?string $actual, bool $sinValorar = true) use ($mpH): string {
    $html = $sinValorar ? '<option value="">Sin valorar</option>' : '';
    foreach (wizard_procesos_opciones($dimension) as $valor => $texto) {
        $html .= '<option value="' . $mpH($valor) . '"' . ((string) $actual === (string) $valor ? ' selected' : '') . '>' . $mpH($texto) . '</option>';
    }
    return $html;
};
/** Opciones del estado de participación (sin «Sin valorar»; conserva estados viejos como Completado). */
$mpOpcionesEstado = static function (string $actual) use ($mpH): string {
    $estados = wizard_procesos_opciones('estado');
    if (!isset($estados[$actual])) $estados[$actual] = wizard_procesos_etiqueta('estado_todos', $actual);
    $html = '';
    foreach ($estados as $v => $t) $html .= '<option value="' . $mpH($v) . '"' . ($actual === $v ? ' selected' : '') . '>' . $mpH($t) . '</option>';
    return $html;
};
/** Botón «Ver historial…» + lista (fecha y hora — valor) de estado o conveniencia. */
$mpHistorialHtml = static function (string $campo, int $procesoId, array $lineas, string $boton) use ($mpH): string {
    $lista = '';
    foreach ($lineas as $l) $lista .= '<li>' . $mpH($l['fecha']) . ' — ' . $mpH($l['valor']) . '</li>';
    return '<button class="btn btn-link btn-sm p-0 mt-1" type="button" data-mp-hist-boton="' . $campo . '-' . $procesoId . '" aria-expanded="false">' . $mpH($boton) . '</button>'
        . '<ul class="pf-mp-hist list-unstyled small text-muted mb-0 mt-1" data-mp-hist="' . $campo . '-' . $procesoId . '" hidden>'
        . ($lista ?: '<li data-mp-hist-vacio>Sin cambios registrados todavía.</li>') . '</ul>';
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
  .pf-mp-aviso.pf-mp-toast { position: fixed; left: 50%; bottom: calc(1.25rem + env(safe-area-inset-bottom, 0px)); transform: translateX(-50%); z-index: 1085; max-width: min(92vw, 520px); background: #1f2328; color: #fff !important; padding: .65rem 1rem; border-radius: 12px; box-shadow: 0 10px 30px rgba(0,0,0,.25); min-height: 0; }
  .pf-mp-aviso.pf-mp-toast.pf-mp-toast-error { background: #b02a37; }
  .pf-mp-estado-chip { display: inline-flex; align-items: center; gap: .35rem; font-weight: 700; color: var(--bs-body-color); }
  .pf-mp-estado-chip::before { content: ""; width: .55rem; height: .55rem; border-radius: 50%; background: #2f9e5b; }
  .pf-mp-estado-chip[data-estado="pausado"]::before { background: #e0a800; }
  .pf-mp-estado-chip[data-estado="soltado"]::before, .pf-mp-estado-chip[data-estado="archivado"]::before { background: #adb5bd; }
  .pf-mp-hist li { padding: .1rem 0; }
  .pf-mp-efecto-pend { color: #9a6700; }
  .pf-mp-automatiza { background: #fff8e1; border: 1px solid #f3dca8; border-radius: 12px; }
  .pf-mp-idea { border: 1px solid var(--bs-border-color); border-radius: 10px; padding: .6rem .75rem; cursor: pointer; }
  .pf-mp-idea:has(input:checked) { border-color: var(--bs-primary); background: #f6faff; }
  .pf-mp-acciones td, .pf-mp-acciones th { font-size: .9rem; }
  .pf-mp-accion-nombre:hover { text-decoration: underline !important; text-decoration-color: #d9ac21 !important; }
  .pf-mp-accion-nombre::after { content: " ↗"; font-size: .75rem; color: var(--bs-secondary-color); opacity: .6; }
  .pf-mp-fecha-btn:hover { background: var(--bs-tertiary-bg); }
  .pf-mp-pop { position: absolute; z-index: 1060; width: min(320px, 88vw); background: var(--bs-body-bg); border: 1px solid var(--bs-border-color); border-radius: 12px; box-shadow: 0 12px 36px rgba(67,56,42,.18); padding: 12px; }
  .pf-mp-pop-dias { display: grid; grid-template-columns: repeat(7, 1fr); gap: 2px; text-align: center; }
  .pf-mp-pop-dias span { font-size: .7rem; color: var(--bs-secondary-color); padding: 3px 0; }
  .pf-mp-pop-dias button { border: 0; background: transparent; border-radius: 6px; min-height: 34px; font-size: .8rem; }
  .pf-mp-pop-dias button:hover { background: #fff0b5; }
  .pf-mp-pop-dias button.elegido { background: var(--bs-primary); color: #fff; font-weight: 800; }
  .pf-mp-pop-dias button.hoy { outline: 1px solid var(--bs-primary); }
  .pf-mp-cal { display: grid; grid-template-columns: repeat(7, minmax(0, 1fr)); gap: 4px; }
  .pf-mp-cal-cab { text-align: center; font-size: .75rem; font-weight: 700; color: var(--bs-secondary-color); padding: 4px 0; }
  .pf-mp-cal-dia { min-height: 78px; border: 1px solid var(--bs-border-color-translucent); border-radius: 8px; padding: 4px; font-size: .75rem; overflow: hidden; background: var(--bs-body-bg); }
  .pf-mp-cal-dia.vacio { background: transparent; border-color: transparent; }
  .pf-mp-cal-dia.hoy { border-color: var(--bs-primary); }
  .pf-mp-cal-num { font-weight: 700; color: var(--bs-secondary-color); }
  .pf-mp-cal-evento { display: block; margin-top: 3px; padding: 2px 4px; border-radius: 5px; background: #fff0ac; color: #6b501d; font-size: .68rem; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; text-decoration: none; }
  .pf-mp-cal-evento.hecha { background: #e2f1e6; color: #286840; text-decoration: line-through; }
  @media (max-width: 575.98px) { .pf-mp-cal-dia { min-height: 54px; padding: 2px; } .pf-mp-cal-evento { font-size: .6rem; } }
</style>

<div class="pf-mp" id="pfMiProceso">
<?php if ($mpCambioId && !$mpCambio): ?>
  <div class="alert alert-warning">No encontramos ese cambio. <a href="<?= $mpBase ?>">Volver a Mi Proceso</a></div>

<?php elseif ($mpVista === 'calendario'):
  /* ----------------------------- CALENDARIO ----------------------------- */
  $mes = preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', (string) ($_GET['mes'] ?? '')) ? (string) $_GET['mes'] : date('Y-m');
  $primero = new DateTime($mes . '-01');
  $diasMes = (int) $primero->format('t');
  $desfase = ((int) $primero->format('N')) - 1;
  $anterior = (clone $primero)->modify('-1 month')->format('Y-m');
  $siguiente = (clone $primero)->modify('+1 month')->format('Y-m');
  $mesesNombres = ['enero','febrero','marzo','abril','mayo','junio','julio','agosto','septiembre','octubre','noviembre','diciembre'];
  $programadas = wizard_procesos_acciones_programadas($mpProcesos);
  $porDia = [];
  foreach ($programadas as $a) if (substr((string) $a['fecha'], 0, 7) === $mes) $porDia[(int) substr((string) $a['fecha'], 8, 2)][] = $a;
  $proximas = array_values(array_filter($programadas, static fn($a) => $a['fecha'] >= date('Y-m-d') && $a['estado'] !== 'realizada'));
  $hoy = date('Y-m-d');
?>
  <div class="small text-muted mb-2"><a href="<?= $mpBase ?>">Mi Proceso</a> → Calendario</div>
  <div class="d-flex flex-wrap justify-content-between align-items-end gap-2 mb-3">
    <div><h1 class="h2 fw-bold mb-1">Calendario de acciones</h1><p class="text-muted mb-0">Tareas y eventos de tus cambios que tienen fecha.</p></div>
    <a class="btn btn-outline-secondary" href="<?= $mpBase ?>">← Mi Proceso</a>
  </div>
  <div class="row g-3">
    <div class="col-lg-8">
      <section class="pf-mp-fila p-3 p-md-4">
        <div class="d-flex justify-content-between align-items-center mb-3">
          <h2 class="h5 fw-bold mb-0 text-capitalize"><?= $mpH($mesesNombres[(int) $primero->format('n') - 1] . ' ' . $primero->format('Y')) ?></h2>
          <div class="btn-group">
            <a class="btn btn-sm btn-outline-secondary" href="<?= $mpBase ?>&amp;vista=calendario&amp;mes=<?= $anterior ?>" aria-label="Mes anterior">←</a>
            <a class="btn btn-sm btn-outline-secondary" href="<?= $mpBase ?>&amp;vista=calendario">Hoy</a>
            <a class="btn btn-sm btn-outline-secondary" href="<?= $mpBase ?>&amp;vista=calendario&amp;mes=<?= $siguiente ?>" aria-label="Mes siguiente">→</a>
          </div>
        </div>
        <div class="pf-mp-cal" role="grid" aria-label="Acciones del mes">
          <?php foreach (['L','M','M','J','V','S','D'] as $d): ?><div class="pf-mp-cal-cab" role="columnheader"><?= $d ?></div><?php endforeach; ?>
          <?php for ($i = 0; $i < $desfase; $i++): ?><div class="pf-mp-cal-dia vacio"></div><?php endfor; ?>
          <?php for ($d = 1; $d <= $diasMes; $d++): $fechaDia = $mes . '-' . str_pad((string) $d, 2, '0', STR_PAD_LEFT); ?>
            <div class="pf-mp-cal-dia<?= $fechaDia === $hoy ? ' hoy' : '' ?>" role="gridcell">
              <span class="pf-mp-cal-num"><?= $d ?></span>
              <?php foreach ($porDia[$d] ?? [] as $a): ?>
                <a class="pf-mp-cal-evento<?= $a['estado'] === 'realizada' ? ' hecha' : '' ?>" href="<?= $mpH($mpUrlCambio((int) $a['proceso_id'])) ?>" title="<?= $mpH($a['descripcion'] . ' · ' . $a['cambio']) ?>"><?= !empty($a['hora']) ? $mpH(substr((string) $a['hora'], 0, 5)) . ' ' : '' ?><?= $mpH($a['descripcion']) ?></a>
              <?php endforeach; ?>
            </div>
          <?php endfor; ?>
        </div>
      </section>
      <section class="pf-mp-fila p-3 p-md-4 mt-3">
        <h2 class="h5 fw-bold">Próximas acciones</h2>
        <?php if (!$proximas): ?><p class="text-muted small mb-0">No hay acciones con fecha por venir. Prográmalas desde el detalle de cada cambio, en la columna «Fecha y hora».</p><?php endif; ?>
        <?php foreach ($proximas as $a): ?>
          <div class="border rounded-3 p-3 mb-2">
            <div class="fw-semibold"><?= $mpH($a['descripcion']) ?><?= $a['tipo'] === 'evento' ? ' <span class="badge text-bg-light border">Evento</span>' : '' ?></div>
            <div class="small text-muted"><a class="text-muted" href="<?= $mpH($mpUrlCambio((int) $a['proceso_id'])) ?>"><?= $mpH($a['cambio']) ?></a> · <?= $mpH(wizard_procesos_fecha_accion($a)) ?></div>
            <div class="d-flex flex-wrap gap-2 mt-2">
              <a class="btn btn-sm btn-outline-secondary" href="../backend/mi_proceso_ics.php?accion_id=<?= (int) $a['id'] ?>">Descargar .ics</a>
              <a class="btn btn-sm btn-outline-secondary" href="<?= $mpH(wizard_procesos_google_calendar_url($a, (string) $a['cambio'])) ?>" target="_blank" rel="noopener">Abrir en Google Calendar</a>
            </div>
          </div>
        <?php endforeach; ?>
      </section>
    </div>
    <aside class="col-lg-4">
      <div class="pf-mp-fila p-3">
        <h2 class="h6 fw-bold">Llévalo a tu calendario</h2>
        <p class="small text-muted">Descarga tus acciones con fecha e impórtalas en Google Calendar, Apple o Outlook. Es una copia: si cambias una fecha aquí, vuelve a descargarla.</p>
        <?php if ($programadas): ?><a class="btn btn-sm btn-primary" href="../backend/mi_proceso_ics.php?todas=1">Descargar todas (.ics)</a><?php endif; ?>
      </div>
    </aside>
  </div>

<?php elseif ($mpCambio):
  /* ------------------------------ DETALLE ------------------------------ */
  $p = $mpCambio;
  require_once __DIR__ . '/../../backend/leccion_instrumento.php';
  $mpUsuario = current_user();
  $mpWizardsParaQue = $mpUsuario ? leccion_instrumento_enlaces_para_que($conn, $mpUsuario, (int) $p['id']) : [];
  if ($mpUsuario) $mpWizardsParaQue = array_merge($mpWizardsParaQue, quiz_dinamico_enlaces_para_que($conn, $mpUsuario, (int) $p['id']));
  $historial = wizard_procesos_historial($conn, (int) $p['id'], $usuarioPerfilId);
  $agenda = array_slice(array_values(array_filter(wizard_procesos_acciones_programadas([$p]), static fn($a) => $a['fecha'] >= date('Y-m-d') && $a['estado'] !== 'realizada')), 0, 4);
  $nAcciones = count(array_filter($p['acciones'], static fn($a) => $a['estado'] !== 'descartada'));
  require_once __DIR__ . '/../../backend/wizard_ia.php';
  $mpIaLista = wizard_ia_esta_lista();
  /** «Efecto: Ayudó» (realizada con efecto) / «Efecto pendiente de registrar» (realizada sin efecto) / nada. */
  $mpEfecto = static function (array $a) use ($mpH): string {
      $aid = (int) $a['id'];
      if ($a['estado'] !== 'realizada') return '<button class="btn btn-link btn-sm p-0 d-none small" type="button" data-mp-efecto="' . $aid . '"></button>';
      $pend = $a['efectividad'] === 'sin_evaluar';
      return '<button class="btn btn-link btn-sm p-0 d-block small text-start text-decoration-none' . ($pend ? ' pf-mp-efecto-pend' : ' text-muted') . '" type="button" data-mp-efecto="' . $aid . '" title="Registrar o cambiar el efecto">'
          . ($pend ? '<i class="bi bi-exclamation-circle" aria-hidden="true"></i> Efecto pendiente de registrar' : 'Efecto: ' . $mpH(wizard_procesos_etiqueta('accion_efecto', $a['efectividad']))) . '</button>';
  };
?>
  <div class="small text-muted mb-2">Mi Espacio → <a href="<?= $mpDesde ? $mpH($mpUrlArea($p['area'])) : $mpBase ?>"><?= $mpDesde ? $mpH($p['area']) : 'Mi Proceso' ?></a> → Detalle del cambio</div>
  <div class="row g-3">
    <div class="col-lg-8">
      <section class="pf-mp-fila p-3 p-md-4">
        <div class="d-flex flex-wrap justify-content-between align-items-start gap-3">
          <div style="min-width:0;max-width:44rem">
            <div class="pf-mp-kicker"><a class="text-reset text-decoration-none" href="<?= $mpH($mpUrlArea($p['area'])) ?>"><?= $mpH($p['area']) ?></a> <span class="text-muted">·</span> Detalle del cambio</div>
            <h1 class="pf-mp-titulo-detalle my-2"><?= $mpH($p['cambio']) ?></h1>
            <div class="d-flex flex-wrap align-items-center gap-2 small">
              <span class="text-muted">Proceso: <span data-mp-estado-texto="<?= (int) $p['id'] ?>"><?= $mpH(wizard_procesos_etiqueta('estado_todos', $p['estado'])) ?></span> · <?= $nAcciones ?> <?= $nAcciones === 1 ? 'acción contemplada' : 'acciones contempladas' ?></span>
              <?php // Antes decía «Por confirmar» (confirmado_at vacío). A pedido de un admin
              // (2026-12-12) la etiqueta amarilla solo marca que ya hay un «para qué».
              if (trim((string) $p['motivacion']) !== ''): ?><span class="badge text-bg-warning"><i class="bi bi-check2" aria-hidden="true"></i> Con para qué</span><?php endif; ?>
            </div>
          </div>
          <div class="d-flex flex-column align-items-stretch gap-2 flex-shrink-0">
            <label class="d-flex align-items-center gap-2 border rounded-pill ps-3 pe-1 py-1 small fw-semibold mb-0">
              <span class="text-nowrap">Mi estado:</span>
              <select class="form-select form-select-sm border-0 bg-transparent fw-semibold" aria-label="Mi estado en este proceso" data-mp-auto="valor_rapido" data-proceso-id="<?= (int) $p['id'] ?>" data-campo="estado"><?= $mpOpcionesEstado((string) $p['estado']) ?></select>
            </label>
            <div class="d-flex gap-2 justify-content-end">
              <button class="btn btn-sm btn-outline-secondary" type="button" data-mp-panel="mpEditar">Editar cambio</button>
              <a class="btn btn-sm btn-outline-secondary" href="<?= $mpDesde ? $mpH($mpUrlArea($p['area'])) : $mpBase ?>">← <?= $mpDesde ? 'Área' : 'Mi Proceso' ?></a>
            </div>
          </div>
        </div>

        <form class="pf-mp-panel pf-mp-form mt-3" id="mpEditar" data-operacion="actualizar_proceso" hidden>
          <input type="hidden" name="proceso_id" value="<?= (int) $p['id'] ?>">
          <input type="hidden" name="motivacion" value="<?= $mpH($p['motivacion']) ?>">
          <input type="hidden" name="avance" value="<?= $mpH($p['avance']) ?>">
          <input type="hidden" name="conveniencia" value="<?= $mpH($p['conveniencia']) ?>">
          <h2 class="h6 fw-bold">Editar cambio</h2>
          <div class="row g-3">
            <div class="col-12"><label class="form-label small fw-semibold" for="mpCambioTxt">Cambio</label><input class="form-control" name="cambio" id="mpCambioTxt" maxlength="500" required value="<?= $mpH($p['cambio']) ?>"></div>
            <div class="col-md-6"><label class="form-label small fw-semibold" for="mpArea">Área</label><?= $mpCampoArea((string) $p['area'], 'mpArea') ?></div>
            <div class="col-md-6 small text-muted align-self-end">Tu estado en este proceso se cambia arriba, en «Mi estado».</div>
            <div class="col-12"><label class="form-label small fw-semibold" for="mpContexto">Contexto adicional <span class="text-muted fw-normal">(opcional)</span></label><textarea class="form-control" name="contexto" id="mpContexto" rows="2" maxlength="2000"><?= $mpH($p['contexto']) ?></textarea></div>
          </div>
          <div class="d-flex gap-2 mt-3"><button class="btn btn-primary" type="submit">Guardar cambios</button><button class="btn btn-outline-secondary" type="button" data-mp-cerrar>Cancelar</button></div>
        </form>

        <div class="border-top mt-4 pt-3" id="mpParaQue">
          <div class="d-flex justify-content-between align-items-center gap-2">
            <h2 class="h6 fw-bold mb-0 text-secondary">Para qué quiero este cambio</h2>
            <button class="btn btn-link btn-sm p-0" type="button" data-mp-para-que>Editar</button>
          </div>
          <div data-mp-para-que-vista>
            <?php if (trim((string) $p['motivacion']) !== ''): ?>
              <p class="fs-6 mb-0 mt-2" style="white-space:pre-wrap"><?= $mpH($p['motivacion']) ?></p>
            <?php else: ?>
              <p class="small text-muted mb-0 mt-2">Aún no has nombrado el para qué de este cambio.</p>
            <?php endif; ?>
          </div>
          <?php if ($fuenteParaQue = $mpFuenteParaQue($p)): ?>
            <a class="small d-inline-block mt-2" href="<?= $mpBase ?>&amp;sesion=<?= (int) $fuenteParaQue['sesion_id'] ?>">Ver el Wizard de este para qué</a>
          <?php endif; ?>
          <?php if ($mpWizardsParaQue): ?>
            <div class="d-flex flex-wrap gap-2 mt-3">
              <?php foreach ($mpWizardsParaQue as $wizard): ?>
                <a class="btn btn-sm btn-outline-primary" href="<?= $mpH($wizard['url']) ?>">Abrir Wizard: <?= $mpH($wizard['titulo']) ?></a>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
          <form class="pf-mp-form mt-2" data-operacion="actualizar_para_que" data-mp-para-que-form hidden>
            <input type="hidden" name="proceso_id" value="<?= (int) $p['id'] ?>">
            <textarea class="form-control" name="motivacion" rows="3" maxlength="2000" aria-label="Para qué quiero este cambio"><?= $mpH($p['motivacion']) ?></textarea>
            <div class="d-flex gap-2 mt-2"><button class="btn btn-sm btn-primary" type="submit">Guardar para qué</button><button class="btn btn-sm btn-outline-secondary" type="button" data-mp-para-que>Cancelar</button></div>
          </form>
        </div>

        <div class="border-top mt-4 pt-3">
          <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-2">
            <div><h2 class="h5 fw-bold mb-1">Menú de acciones para participar</h2><p class="small text-muted mb-0">Toca el nombre para editar toda la acción; usa fecha y hora para programarla aquí mismo.</p></div>
            <div class="d-flex flex-wrap gap-2">
              <?php if ($mpIaLista): ?><button class="btn btn-outline-primary" type="button" id="mpPedirIdeas" aria-expanded="false" aria-controls="mpIdeas">✦ Pedir ideas a Arjuna</button><?php endif; ?>
              <button class="btn btn-primary" type="button" data-bs-toggle="collapse" data-bs-target="#mpNuevaAccion" aria-expanded="false" aria-controls="mpNuevaAccion">+ Añadir acción</button>
            </div>
          </div>
          <?php if ($mpIaLista): ?>
          <section class="pf-mp-panel mb-3" id="mpIdeas" data-proceso-id="<?= (int) $p['id'] ?>" hidden aria-labelledby="mpIdeasTitulo">
            <div class="d-flex justify-content-between align-items-start gap-2">
              <div>
                <h3 class="h6 fw-bold mb-1" id="mpIdeasTitulo">Ideas para participar en este cambio</h3>
                <p class="small text-muted mb-2">Selecciona una o varias. Solo se agregarán cuando confirmes.</p>
                <div class="d-flex flex-wrap gap-1 mb-2">
                  <span class="badge rounded-pill text-bg-light border"><?= $mpH($p['area']) ?></span>
                  <?php if (trim((string) $p['motivacion']) !== ''): ?><span class="badge rounded-pill text-bg-light border text-wrap text-start"><?= $mpH(mb_strimwidth(trim((string) $p['motivacion']), 0, 60, '…')) ?></span><?php endif; ?>
                  <span class="badge rounded-pill text-bg-light border"><?= $nAcciones ?> <?= $nAcciones === 1 ? 'acción actual' : 'acciones actuales' ?></span>
                </div>
              </div>
              <button class="btn btn-sm btn-outline-secondary" type="button" data-mp-ideas-cerrar>Cerrar</button>
            </div>
            <div class="d-grid gap-2" data-mp-ideas-lista></div>
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mt-3">
              <p class="small text-muted mb-0">Arjuna usa el cambio, su para qué y tus acciones actuales como contexto.</p>
              <div class="d-flex gap-2">
                <button class="btn btn-sm btn-outline-secondary" type="button" data-mp-ideas-otra>Otras ideas</button>
                <button class="btn btn-sm btn-primary" type="button" data-mp-ideas-anadir disabled>Añadir seleccionadas</button>
              </div>
            </div>
          </section>
          <?php endif; ?>
          <div class="pf-mp-automatiza small p-2 px-3 mb-3"><span aria-hidden="true">✦</span> <strong>Automatizaciones activas:</strong> al asignar fecha a una acción «En consideración» pasa a «Pendiente»; al marcarla como realizada se registra su efecto.</div>
          <div class="collapse" id="mpNuevaAccion">
            <form class="pf-mp-panel pf-mp-form mb-3" data-operacion="crear_accion">
              <input type="hidden" name="proceso_id" value="<?= (int) $p['id'] ?>">
              <label class="form-label small fw-semibold" for="mpNAccion">Acción que estás considerando</label>
              <input class="form-control" id="mpNAccion" name="descripcion" required maxlength="700" placeholder="Por ejemplo, invitar a una persona">
              <div class="row g-2 mt-1">
                <div class="col-sm-4"><label class="form-label small fw-semibold" for="mpNTipo">Tipo</label><select class="form-select" id="mpNTipo" name="tipo"><?= $mpOpciones('accion_tipo', 'tarea', false) ?></select></div>
                <div class="col-sm-4"><label class="form-label small fw-semibold" for="mpNFecha">Fecha (opcional)</label><input class="form-control" type="date" id="mpNFecha" name="fecha"></div>
                <div class="col-sm-4"><label class="form-label small fw-semibold" for="mpNHora">Hora (opcional)</label><input class="form-control" type="time" id="mpNHora" name="hora"></div>
              </div>
              <div class="d-flex gap-2 mt-3"><button class="btn btn-sm btn-primary" type="submit">Añadir al menú</button><button class="btn btn-sm btn-outline-secondary" type="button" data-bs-toggle="collapse" data-bs-target="#mpNuevaAccion">Cancelar</button></div>
            </form>
          </div>
          <?php if (!$p['acciones']): ?>
            <div class="border rounded-3 p-4 text-center text-muted small">Todavía no hay acciones registradas. Puedes añadir una sin programarla.</div>
          <?php else: ?>
          <div class="table-responsive border rounded-3 position-relative">
            <table class="table align-middle mb-0 pf-mp-acciones">
              <thead class="table-light"><tr><th style="width:38%">Acción considerada</th><th style="width:22%">Fecha y hora</th><th style="width:22%">Estado</th><th class="text-center" style="width:10%">Realizada</th><th class="text-center" style="width:8%"><span class="visually-hidden">Acciones</span></th></tr></thead>
              <tbody>
              <?php foreach ($p['acciones'] as $a): $aid = (int) $a['id']; $tieneFecha = !empty($a['fecha']); ?>
                <tr data-mp-accion="<?= $aid ?>" data-descripcion="<?= $mpH($a['descripcion']) ?>"<?= $a['estado'] === 'descartada' ? ' class="opacity-50"' : '' ?>>
                  <td>
                    <button class="btn btn-link p-0 text-start fw-semibold text-body text-decoration-none pf-mp-accion-nombre" type="button" data-mp-editar-accion="<?= $aid ?>" aria-expanded="false" aria-controls="mpAccEd<?= $aid ?>" title="Editar toda la acción"><?= $mpH($a['descripcion']) ?></button>
                    <div class="small text-muted" data-mp-tipo-texto><?= $mpH(wizard_procesos_etiqueta('accion_tipo', $a['tipo'])) ?></div>
                  </td>
                  <td class="position-relative">
                    <button class="btn btn-sm w-100 text-start pf-mp-fecha-btn<?= $tieneFecha ? '' : ' text-muted' ?>" type="button" data-mp-fecha="<?= $aid ?>" data-fecha="<?= $mpH($a['fecha']) ?>" data-hora="<?= $mpH($a['hora'] ? substr((string) $a['hora'], 0, 5) : '') ?>" data-tipo="<?= $mpH($a['tipo']) ?>" aria-haspopup="dialog" aria-expanded="false">
                      <i class="bi bi-calendar3 me-1" aria-hidden="true"></i><span data-mp-fecha-texto><?= $tieneFecha ? $mpH(wizard_procesos_fecha_accion($a)) : 'Asignar fecha' ?></span>
                    </button>
                  </td>
                  <td>
                    <select class="form-select form-select-sm border-0 bg-transparent ps-1" style="min-width:10.5rem" aria-label="Estado de <?= $mpH($a['descripcion']) ?>" data-mp-estado-accion="<?= $aid ?>"><?= $mpOpciones('accion_estado', $a['estado'], false) ?></select>
                    <?= $mpEfecto($a) ?>
                  </td>
                  <td class="text-center"><input class="form-check-input" type="checkbox" data-mp-realizada="<?= $aid ?>" aria-label="Marcar como realizada: <?= $mpH($a['descripcion']) ?>"<?= $a['estado'] === 'realizada' ? ' checked' : '' ?>></td>
                  <td class="text-center">
                    <div class="dropdown">
                      <button class="pf-mp-icono mx-auto" type="button" data-bs-toggle="dropdown" data-bs-popper-config='{"strategy":"fixed"}' aria-expanded="false" aria-label="Acciones rápidas para <?= $mpH($a['descripcion']) ?>" title="Acciones rápidas"><i class="bi bi-sliders" aria-hidden="true"></i></button>
                      <div class="dropdown-menu dropdown-menu-end p-2 shadow" style="min-width:240px">
                        <div class="small fw-bold px-2">Acciones rápidas</div>
                        <div class="small text-muted px-2 mb-1">Elige solo los cambios que requieren una decisión consciente.</div>
                        <button class="dropdown-item rounded" type="button" data-mp-menu="en_curso" data-accion-id="<?= $aid ?>"><i class="bi bi-play-fill me-2" aria-hidden="true"></i>Marcar en curso</button>
                        <button class="dropdown-item rounded text-danger" type="button" data-mp-menu="descartar" data-accion-id="<?= $aid ?>"><i class="bi bi-x-lg me-2" aria-hidden="true"></i>Descartar acción</button>
                        <button class="dropdown-item rounded" type="button" data-mp-editar-accion="<?= $aid ?>"><i class="bi bi-pencil me-2" aria-hidden="true"></i>Editar acción completa</button>
                      </div>
                    </div>
                  </td>
                </tr>
                <tr id="mpAccEd<?= $aid ?>" hidden>
                  <td colspan="5" class="bg-body-tertiary">
                    <form class="pf-mp-form" data-operacion="actualizar_accion">
                      <input type="hidden" name="accion_id" value="<?= $aid ?>">
                      <label class="form-label small fw-semibold" for="mpAccD<?= $aid ?>">Editar acción</label>
                      <input class="form-control" id="mpAccD<?= $aid ?>" name="descripcion" required maxlength="700" value="<?= $mpH($a['descripcion']) ?>">
                      <div class="row g-2 mt-1">
                        <div class="col-sm-4"><label class="form-label small fw-semibold" for="mpAccT<?= $aid ?>">Tipo</label><select class="form-select" id="mpAccT<?= $aid ?>" name="tipo"><?= $mpOpciones('accion_tipo', $a['tipo'], false) ?></select></div>
                        <div class="col-sm-4"><label class="form-label small fw-semibold" for="mpAccF<?= $aid ?>">Fecha</label><input class="form-control" type="date" id="mpAccF<?= $aid ?>" name="fecha" value="<?= $mpH($a['fecha']) ?>"></div>
                        <div class="col-sm-4"><label class="form-label small fw-semibold" for="mpAccH<?= $aid ?>">Hora</label><input class="form-control" type="time" id="mpAccH<?= $aid ?>" name="hora" value="<?= $mpH($a['hora'] ? substr((string) $a['hora'], 0, 5) : '') ?>"></div>
                      </div>
                      <p class="form-text mb-0">El efecto percibido se registra al marcar la acción como realizada.</p>
                      <div class="d-flex flex-wrap gap-2 mt-3">
                        <button class="btn btn-sm btn-primary" type="submit">Guardar cambios</button>
                        <button class="btn btn-sm btn-outline-secondary" type="button" data-mp-editar-accion="<?= $aid ?>">Cerrar</button>
                        <?php if ($tieneFecha): ?>
                          <a class="btn btn-sm btn-outline-secondary" href="../backend/mi_proceso_ics.php?accion_id=<?= $aid ?>">Exportar .ics</a>
                          <a class="btn btn-sm btn-outline-secondary" href="<?= $mpH(wizard_procesos_google_calendar_url($a, (string) $p['cambio'])) ?>" target="_blank" rel="noopener">Google Calendar</a>
                        <?php else: ?>
                          <span class="small text-muted align-self-center">Con fecha podrás llevarla a tu calendario.</span>
                        <?php endif; ?>
                      </div>
                    </form>
                  </td>
                </tr>
              <?php endforeach; ?>
              </tbody>
            </table>
          </div>
          <?php endif; ?>
        </div>

        <div class="border-top mt-4 pt-3">
          <button class="btn w-100 d-flex justify-content-between align-items-center px-0 fw-semibold text-secondary" type="button" data-bs-toggle="collapse" data-bs-target="#mpValoraciones" aria-expanded="false" aria-controls="mpValoraciones">
            <span>Valoraciones del cambio y del área <small class="fw-normal">· Opcional, revísalas cuando quieras</small></span><span aria-hidden="true">▾</span>
          </button>
          <div class="collapse" id="mpValoraciones">
            <div class="row g-3 mt-1">
              <div class="col-md-6"><label class="form-label small fw-semibold" for="mpVSat">Satisfacción con esta área de mi vida</label><select class="form-select" id="mpVSat" data-mp-auto="valorar_area" data-area="<?= $mpH($p['area']) ?>"><?= $mpOpciones('satisfaccion', $mpSatisfaccion((string) $p['area'])) ?></select></div>
              <div class="col-md-6"><label class="form-label small fw-semibold" for="mpVAv">¿Cómo veo este cambio ahora?</label><select class="form-select" id="mpVAv" data-mp-auto="valor_rapido" data-proceso-id="<?= (int) $p['id'] ?>" data-campo="avance"><?= $mpOpciones('avance', $p['avance']) ?></select></div>
              <div class="col-md-6"><label class="form-label small fw-semibold" for="mpVCo">¿Qué tan conveniente me parece este cambio ahora?</label><select class="form-select" id="mpVCo" data-mp-auto="valor_rapido" data-proceso-id="<?= (int) $p['id'] ?>" data-campo="conveniencia"><?= $mpOpciones('conveniencia', $p['conveniencia']) ?></select></div>
            </div>
          </div>
        </div>
      </section>

      <section class="pf-mp-fila p-3 p-md-4 mt-3">
        <button class="btn w-100 d-flex justify-content-between align-items-center px-0 fw-semibold text-secondary" type="button" data-bs-toggle="collapse" data-bs-target="#mpContextoCambio" aria-expanded="false" aria-controls="mpContextoCambio">
          <span>Contexto del cambio <small class="fw-normal">· Cómo llegó a mi atención e historial</small></span><span aria-hidden="true">▾</span>
        </button>
        <div class="collapse" id="mpContextoCambio">
          <form class="pf-mp-form mt-3" data-operacion="actualizar_origen">
            <input type="hidden" name="proceso_id" value="<?= (int) $p['id'] ?>">
            <label class="form-label small fw-semibold" for="mpOrigenFoco">Cómo llegó este cambio a mi atención</label>
            <select class="form-select mb-2" name="origen_foco" id="mpOrigenFoco"><option value="">Sin indicar</option><?php foreach (wizard_procesos_opciones('origen_foco') as $v => $t): ?><option value="<?= $mpH($v) ?>"<?= $p['origen_foco'] === $v ? ' selected' : '' ?>><?= $mpH($t) ?></option><?php endforeach; ?></select>
            <textarea class="form-control" name="origen_foco_nota" rows="2" maxlength="2000" placeholder="Nota sobre el inicio (opcional)" aria-label="Nota sobre el inicio"><?= $mpH($p['origen_foco_nota']) ?></textarea>
            <button class="btn btn-sm btn-outline-primary mt-2" type="submit">Guardar contexto</button>
          </form>
          <p class="small text-muted mt-3 mb-1">Origen: <?php
            if (!empty($p['fuentes'])) {
                foreach ($p['fuentes'] as $i => $f) echo ($i ? ', ' : '') . '<a href="' . $mpBase . '&amp;sesion=' . (int) $f['sesion_id'] . '">' . $mpH($f['wizard_titulo']) . '</a>';
            } else {
                echo $mpH($p['origen'] ?: 'Sin registro');
            }
          ?></p>
          <?php if (trim((string) $p['contexto']) !== ''): ?><p class="small mb-1"><strong>Contexto adicional:</strong> <?= nl2br($mpH($p['contexto'])) ?></p><?php endif; ?>
          <h3 class="h6 fw-bold mt-3">Historial del cambio</h3>
          <?php if (!$historial): ?><p class="text-muted small mb-0">Todavía no hay movimientos registrados.</p><?php endif; ?>
          <?php foreach ($historial as $h): ?>
            <div class="border-start border-3 border-warning-subtle ps-3 py-1 small text-muted"><strong class="text-body"><?= $mpH(date('d/m/Y', strtotime($h['created_at']))) ?></strong> — <?= $mpH($h['descripcion']) ?></div>
          <?php endforeach; ?>
        </div>
      </section>
    </div>

    <div class="modal fade" id="mpEfectoModal" tabindex="-1" aria-labelledby="mpEfectoTitulo" aria-hidden="true">
      <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
          <div class="modal-header border-0 pb-0">
            <h2 class="modal-title h5 fw-bold" id="mpEfectoTitulo">¿Qué efecto tuvo esta acción?</h2>
            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
          </div>
          <div class="modal-body">
            <p class="small text-muted" id="mpEfectoAccion"></p>
            <p class="small">Registrar el efecto ayuda a saber si la acción contribuyó al cambio que estás buscando.</p>
            <div class="d-grid gap-2">
              <?php foreach (['efectiva', 'parcial', 'no_efectiva', 'negativa', 'sin_evaluar'] as $ef): ?>
                <label class="pf-mp-idea d-flex align-items-center gap-2 mb-0"><input class="form-check-input m-0" type="radio" name="mpEfecto" value="<?= $ef ?>"> <?= $mpH(wizard_procesos_etiqueta('accion_efecto', $ef)) ?></label>
              <?php endforeach; ?>
            </div>
          </div>
          <div class="modal-footer border-0 pt-0">
            <button type="button" class="btn btn-outline-secondary" id="mpEfectoDespues">Registrar después</button>
            <button type="button" class="btn btn-primary" id="mpEfectoGuardar">Guardar efecto</button>
          </div>
        </div>
      </div>
    </div>

    <aside class="col-lg-4">
      <div class="pf-mp-fila p-3">
        <h2 class="h6 fw-bold">Agenda de acciones</h2>
        <?php if (!$agenda): ?><p class="small text-muted">Todavía no has programado acciones de este cambio. Si lo deseas, asígnales fecha y hora.</p><?php endif; ?>
        <?php foreach ($agenda as $a): ?>
          <div class="d-flex justify-content-between gap-2 border-top py-2 small"><span><?= $mpH($a['descripcion']) ?></span><span class="text-muted text-nowrap"><?= $mpH(wizard_procesos_fecha_accion($a)) ?></span></div>
        <?php endforeach; ?>
        <a class="btn btn-sm btn-outline-secondary mt-1" href="<?= $mpBase ?>&amp;vista=calendario"><i class="bi bi-calendar3" aria-hidden="true"></i> Ver calendario</a>
      </div>
      <div class="pf-mp-fila p-3 mt-3">
        <h2 class="h6 fw-bold">Continuar la reflexión</h2>
        <p class="small text-muted mb-0">Cuando un instrumento del curso te pida el «para qué», puedes elegir este cambio: tu respuesta se guarda aquí, sin sustituir la de otros cambios.</p>
      </div>
    </aside>
  </div>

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
  $nActivos = count(array_filter($mpProcesos, static fn($p) => $p['estado'] === 'activo'));
  $mpHistVal = wizard_procesos_historial_valores($conn, $usuarioPerfilId, array_column($mpProcesos, 'id'));
?>
  <div class="d-flex flex-wrap justify-content-between align-items-start gap-2">
    <div>
      <div class="pf-mp-kicker">Mi espacio</div>
      <h1 class="h2 fw-bold mt-1 mb-2">Mi Proceso</h1>
      <p class="text-muted mb-4">Los cambios en los que estás trabajando y las acciones disponibles para participar. <a class="text-nowrap" href="<?= $mpH(BASE_URL . '/index.php?action=tutorial_wizard') ?>"><i class="bi bi-question-circle"></i> Cómo usar el Wizard</a></p>
    </div>
    <span class="badge rounded-pill text-bg-light border fs-6 fw-semibold mt-2"><?= $nActivos ?> <?= $nActivos === 1 ? 'cambio activo' : 'cambios activos' ?></span>
  </div>

  <div class="d-flex flex-wrap justify-content-between align-items-start gap-3 border-top pt-4">
    <div>
      <h2 class="h4 fw-bold mb-1">Cambios en los que estoy trabajando</h2>
      <p class="text-muted small mb-0">Abre un cambio para ver su detalle, o usa <i class="bi bi-sliders" aria-hidden="true"></i> para valorarlo rápido.</p>
    </div>
    <div class="d-flex gap-2 flex-wrap">
      <?php if (!empty($misSesionesQuiz)): ?><a class="btn btn-outline-secondary" href="#mpMisWizards">Mis Wizards</a><?php endif; ?>
      <a class="btn btn-outline-secondary" href="<?= $mpBase ?>&amp;vista=calendario"><i class="bi bi-calendar3" aria-hidden="true"></i> Calendario</a>
      <button class="btn btn-primary" type="button" data-bs-toggle="collapse" data-bs-target="#mpNuevo" aria-expanded="false" aria-controls="mpNuevo">+ Añadir cambio</button>
    </div>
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
    <?php foreach ($mpProcesos as $p): $id = (int) $p['id']; $hv = $mpHistVal[$id] ?? [];
      $paraQue = trim(strtok((string) $p['motivacion'], "\n") ?: ''); ?>
      <article class="pf-mp-fila p-3" id="proceso-<?= $id ?>" data-area="<?= $mpH($p['area']) ?>" style="scroll-margin-top:7rem">
        <div class="d-flex align-items-start justify-content-between gap-2">
          <div style="min-width:0">
            <a class="pf-mp-area-link small fw-semibold" href="<?= $mpH($mpUrlArea((string) $p['area'])) ?>"><i class="bi bi-diamond-half" aria-hidden="true"></i> <?= $mpH($p['area']) ?></a>
            <a class="pf-mp-fila-titulo d-block mt-1" href="<?= $mpH($mpUrlCambio($id)) ?>"><?= $mpH($p['cambio']) ?></a>
            <div class="d-flex flex-wrap align-items-center column-gap-2 row-gap-1 mt-2 small">
              <span class="pf-mp-estado-chip" data-mp-estado-chip="<?= $id ?>" data-estado="<?= $mpH($p['estado']) ?>"><?= $mpH(wizard_procesos_etiqueta('estado_todos', $p['estado'])) ?></span>
              <span class="text-muted text-nowrap"><?= $mpH($mpAcciones($p)) ?></span>
              <?php if ($paraQue !== ''): ?><span class="text-muted" aria-hidden="true">·</span><span class="text-muted pf-mp-para-que-corto" title="<?= $mpH($p['motivacion']) ?>"><?= $mpH(mb_strimwidth($paraQue, 0, 70, '…')) ?></span><?php endif; ?>
              <?php // Antes decía «Por confirmar» (confirmado_at vacío). A pedido de un admin
              // (2026-12-12) la etiqueta amarilla solo marca que ya hay un «para qué».
              if (trim((string) $p['motivacion']) !== ''): ?><span class="badge text-bg-warning"><i class="bi bi-check2" aria-hidden="true"></i> Con para qué</span><?php endif; ?>
            </div>
            <?php if ($fuenteParaQue = $mpFuenteParaQue($p)): ?>
              <a class="small d-inline-block mt-2" href="<?= $mpBase ?>&amp;sesion=<?= (int) $fuenteParaQue['sesion_id'] ?>">Wizard completado: <?= $mpH($fuenteParaQue['wizard_titulo']) ?></a>
            <?php endif; ?>
          </div>
          <div class="d-flex flex-shrink-0 align-items-center gap-1">
            <button class="pf-mp-icono" type="button" data-bs-toggle="collapse" data-bs-target="#mpRapido<?= $id ?>" aria-expanded="false" aria-controls="mpRapido<?= $id ?>" aria-label="Acciones rápidas para <?= $mpH($p['cambio']) ?>" title="Acciones rápidas"><i class="bi bi-sliders" aria-hidden="true"></i></button>
            <a class="btn btn-sm btn-outline-secondary text-nowrap" href="<?= $mpH($mpUrlCambio($id)) ?>">Ver detalle <i class="bi bi-box-arrow-up-right" aria-hidden="true"></i></a>
          </div>
        </div>
        <div class="collapse" id="mpRapido<?= $id ?>">
          <div class="border-top mt-3 pt-3">
            <div class="small text-uppercase fw-bold text-muted">Acciones rápidas</div>
            <p class="small text-muted mb-2">Estas valoraciones se guardan sin abrir el detalle.</p>
            <div class="row g-3">
              <div class="col-md-4"><label class="form-label small fw-semibold mb-1" for="mpRE<?= $id ?>">Mi estado en este proceso</label>
                <select class="form-select form-select-sm" id="mpRE<?= $id ?>" data-mp-auto="valor_rapido" data-proceso-id="<?= $id ?>" data-campo="estado"><?= $mpOpcionesEstado($p['estado']) ?></select>
                <?= $mpHistorialHtml('estado', $id, $hv['estado'] ?? [], 'Ver historial del proceso') ?></div>
              <div class="col-md-4"><label class="form-label small fw-semibold mb-1" for="mpRA<?= $id ?>">¿Cómo veo este cambio ahora?</label>
                <select class="form-select form-select-sm" id="mpRA<?= $id ?>" data-mp-auto="valor_rapido" data-proceso-id="<?= $id ?>" data-campo="avance"><?= $mpOpciones('avance', $p['avance']) ?></select></div>
              <div class="col-md-4"><label class="form-label small fw-semibold mb-1" for="mpRC<?= $id ?>">¿Qué tan conveniente me parece este cambio ahora?</label>
                <select class="form-select form-select-sm" id="mpRC<?= $id ?>" data-mp-auto="valor_rapido" data-proceso-id="<?= $id ?>" data-campo="conveniencia"><?= $mpOpciones('conveniencia', $p['conveniencia']) ?></select>
                <?= $mpHistorialHtml('conveniencia', $id, $hv['conveniencia'] ?? [], 'Ver historial de conveniencia') ?></div>
            </div>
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

  // Aviso flotante (como el toast del wireframe): se ve aunque la acción esté lejos del pie.
  var avisoTimer = null;
  function avisar(texto, error) {
    aviso.textContent = texto;
    aviso.className = 'pf-mp-aviso small pf-mp-toast' + (error ? ' pf-mp-toast-error' : '');
    clearTimeout(avisoTimer);
    avisoTimer = setTimeout(function () { aviso.textContent = ''; aviso.className = 'pf-mp-aviso small mt-2'; }, error ? 6000 : 3500);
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
      } else if (sel.dataset.mpAuto === 'valorar_area') {
        datos.set('area', sel.dataset.area); datos.set('satisfaccion', sel.value);
      } else {
        datos.set('accion_id', sel.dataset.accionId); datos.set(sel.name, sel.value);
      }
      sel.disabled = true;
      enviar(datos).then(function (j) {
        previo = sel.value; sel.disabled = false;
        var texto = sel.options[sel.selectedIndex].text;
        if (sel.dataset.mpAuto === 'valor_rapido') sincronizarValor(sel.dataset.procesoId, sel.dataset.campo, sel.value, texto, j.historial, sel);
        avisar(sel.dataset.campo === 'estado' || sel.dataset.campo === 'conveniencia' ? 'Guardado con fecha y hora: ' + texto + '.' : 'Guardado: ' + texto + '.', false);
      }).catch(function (err) {
        sel.value = previo; sel.disabled = false;
        avisar(err.message || 'No se pudo guardar.', true);
      });
    });
  });

  // «Para qué» editable en línea.
  raiz.addEventListener('click', function (e) {
    var b = e.target.closest('[data-mp-para-que]');
    if (!b) return;
    var caja = document.getElementById('mpParaQue');
    var form = caja.querySelector('[data-mp-para-que-form]');
    var abrir = form.hidden;
    form.hidden = !abrir;
    caja.querySelector('[data-mp-para-que-vista]').hidden = abrir;
    caja.querySelector('button[data-mp-para-que]').textContent = abrir ? 'Cancelar' : 'Editar';
    if (abrir) form.querySelector('textarea').focus();
  });

  // Nombre de la acción → fila con la edición completa.
  raiz.addEventListener('click', function (e) {
    var b = e.target.closest('[data-mp-editar-accion]');
    if (!b) return;
    var fila = document.getElementById('mpAccEd' + b.dataset.mpEditarAccion);
    fila.hidden = !fila.hidden;
    raiz.querySelectorAll('[data-mp-editar-accion="' + b.dataset.mpEditarAccion + '"][aria-expanded]').forEach(function (x) { x.setAttribute('aria-expanded', fila.hidden ? 'false' : 'true'); });
    if (!fila.hidden) fila.querySelector('input[name=descripcion]').focus();
  });

  // Fecha y hora de una acción: selector propio (calendario del mes + hora opcional).
  var MESES = ['enero','febrero','marzo','abril','mayo','junio','julio','agosto','septiembre','octubre','noviembre','diciembre'];
  var pop = null, popBoton = null, popMes = null;
  function dos(n) { return (n < 10 ? '0' : '') + n; }
  function isoHoy() { var d = new Date(); return d.getFullYear() + '-' + dos(d.getMonth() + 1) + '-' + dos(d.getDate()); }
  function cerrarPop(devolverFoco) {
    if (!pop) return;
    pop.remove(); pop = null;
    if (popBoton) { popBoton.setAttribute('aria-expanded', 'false'); if (devolverFoco !== false) popBoton.focus(); }
    popBoton = null;
  }
  function guardarFecha(fecha, hora) {
    var b = popBoton;
    var datos = new FormData();
    datos.set('operacion', 'actualizar_accion');
    datos.set('accion_id', b.dataset.mpFecha);
    datos.set('fecha', fecha); datos.set('hora', fecha ? hora : '');
    return enviar(datos).then(function (j) {
      b.dataset.fecha = fecha; b.dataset.hora = fecha ? hora : '';
      b.querySelector('[data-mp-fecha-texto]').textContent = j.fecha_texto || 'Asignar fecha';
      b.classList.toggle('text-muted', !fecha);
      var fila = document.getElementById('mpAccEd' + b.dataset.mpFecha);
      if (fila) { fila.querySelector('input[name=fecha]').value = fecha; fila.querySelector('input[name=hora]').value = fecha ? hora : ''; }
      pintarAccion(b.dataset.mpFecha, j);
      avisar(j.automatica ? 'Fecha guardada: la acción pasó automáticamente a Pendiente.' : (fecha ? 'Acción programada: ' + j.fecha_texto + '.' : 'Se quitó la fecha.'), false);
    }).catch(function (err) { avisar(err.message || 'No se pudo guardar la fecha.', true); });
  }
  function pintarPop() {
    var b = popBoton, fecha = b.dataset.fecha || '', hora = b.dataset.hora || '';
    var y = +popMes.slice(0, 4), m = +popMes.slice(5, 7);
    var desfase = (new Date(y, m - 1, 1).getDay() + 6) % 7, dias = new Date(y, m, 0).getDate(), hoy = isoHoy();
    var celdas = ['lu','ma','mi','ju','vi','sá','do'].map(function (d) { return '<span>' + d + '</span>'; }).join('');
    for (var i = 0; i < desfase; i++) celdas += '<span></span>';
    for (var d = 1; d <= dias; d++) {
      var iso = y + '-' + dos(m) + '-' + dos(d);
      celdas += '<button type="button" data-dia="' + iso + '" class="' + (iso === fecha ? 'elegido ' : '') + (iso === hoy ? 'hoy' : '') + '" aria-label="' + d + ' de ' + MESES[m - 1] + '"' + (iso === fecha ? ' aria-pressed="true"' : '') + '>' + d + '</button>';
    }
    pop.innerHTML =
      '<input type="date" class="form-control form-control-sm mb-2" aria-label="Fecha de la acción" data-pop-fecha value="' + fecha + '">' +
      '<div class="d-flex justify-content-between align-items-center mb-1"><strong class="small text-capitalize">' + MESES[m - 1] + ' ' + y + '</strong>' +
      '<div class="btn-group btn-group-sm"><button type="button" class="btn btn-light" data-pop="hoy">Hoy</button><button type="button" class="btn btn-light" data-pop="prev" aria-label="Mes anterior">‹</button><button type="button" class="btn btn-light" data-pop="next" aria-label="Mes siguiente">›</button></div></div>' +
      '<div class="pf-mp-pop-dias">' + celdas + '</div>' +
      '<div class="border-top mt-2 pt-2 d-grid gap-2 small">' +
      '<label class="d-flex justify-content-between align-items-center">Incluir la hora <input type="checkbox" class="form-check-input m-0" data-pop-con-hora' + (hora ? ' checked' : '') + (fecha ? '' : ' disabled') + '></label>' +
      (hora ? '<div class="d-flex align-items-center gap-2"><span class="text-muted">Hora</span><input type="time" class="form-control form-control-sm" data-pop-hora value="' + hora + '"></div>' : '') +
      '<div><span class="text-muted d-block mb-1">Tipo</span><div class="btn-group btn-group-sm w-100" role="group" aria-label="Tipo de acción">' +
      '<button type="button" class="btn ' + (b.dataset.tipo === 'evento' ? 'btn-outline-secondary' : 'btn-dark') + '" data-pop-tipo="tarea" aria-pressed="' + (b.dataset.tipo !== 'evento') + '"><i class="bi bi-check2-square"></i> Tarea</button>' +
      '<button type="button" class="btn ' + (b.dataset.tipo === 'evento' ? 'btn-dark' : 'btn-outline-secondary') + '" data-pop-tipo="evento" aria-pressed="' + (b.dataset.tipo === 'evento') + '"><i class="bi bi-calendar-event"></i> Evento</button></div></div>' +
      '<div class="text-muted" style="font-size:.75rem">Al poner fecha a una acción en consideración, pasa automáticamente a pendiente.</div>' +
      '<div class="d-flex justify-content-between"><button type="button" class="btn btn-link btn-sm p-0" data-pop="borrar">Borrar fecha y hora</button><button type="button" class="btn btn-sm btn-outline-secondary" data-pop="cerrar">Cerrar</button></div></div>';
  }
  function ubicarPop() {
    var r = popBoton.getBoundingClientRect(), ancho = pop.offsetWidth;
    var izq = Math.max(8, Math.min(r.left + window.scrollX, window.scrollX + document.documentElement.clientWidth - ancho - 8));
    pop.style.left = izq + 'px';
    pop.style.top = (r.bottom + window.scrollY + 4) + 'px';
  }
  function clicEnPop(e) {
    var tipoBtn = e.target.closest('[data-pop-tipo]');
    if (tipoBtn) {
      var b = popBoton;
      guardarAccion(b.dataset.mpFecha, { tipo: tipoBtn.dataset.popTipo }).then(function () { if (pop) pintarPop(); });
      return;
    }
    var dia = e.target.closest('[data-dia]');
    if (dia) { guardarFecha(dia.dataset.dia, popBoton.dataset.hora).then(pintarPop); return; }
    var accion = e.target.closest('[data-pop]');
    if (!accion) return;
    var a = accion.dataset.pop, y = +popMes.slice(0, 4), m = +popMes.slice(5, 7);
    if (a === 'prev' || a === 'next') { var n = new Date(y, m - 1 + (a === 'next' ? 1 : -1), 1); popMes = n.getFullYear() + '-' + dos(n.getMonth() + 1); pintarPop(); }
    else if (a === 'hoy') { guardarFecha(isoHoy(), popBoton.dataset.hora).then(function () { popMes = isoHoy().slice(0, 7); pintarPop(); }); }
    else if (a === 'borrar') { guardarFecha('', '').then(function () { cerrarPop(); }); }
    else if (a === 'cerrar') cerrarPop();
  }
  function cambioEnPop(e) {
    var t = e.target;
    if (t.hasAttribute('data-pop-fecha')) { if (t.value) { popMes = t.value.slice(0, 7); guardarFecha(t.value, popBoton.dataset.hora).then(pintarPop); } }
    else if (t.hasAttribute('data-pop-con-hora')) { guardarFecha(popBoton.dataset.fecha, t.checked ? '09:00' : '').then(pintarPop); }
    else if (t.hasAttribute('data-pop-hora') && t.value) { guardarFecha(popBoton.dataset.fecha, t.value); }
  }
  raiz.addEventListener('click', function (e) {
    var b = e.target.closest('[data-mp-fecha]');
    if (!b) return;
    var mismo = popBoton === b;
    cerrarPop(false);
    if (mismo) return;
    popBoton = b;
    popMes = (b.dataset.fecha || isoHoy()).slice(0, 7);
    // Va en <body>: dentro de la tabla (con desplazamiento) quedaría recortado en celular.
    pop = document.createElement('div');
    pop.className = 'pf-mp-pop';
    pop.setAttribute('role', 'dialog');
    pop.setAttribute('aria-label', 'Programar acción');
    pop.addEventListener('click', clicEnPop);
    pop.addEventListener('change', cambioEnPop);
    pop.addEventListener('keydown', function (ev) { if (ev.key === 'Escape') cerrarPop(); });
    document.body.appendChild(pop);
    b.setAttribute('aria-expanded', 'true');
    pintarPop();
    ubicarPop();
    var foco = pop.querySelector('button.elegido') || pop.querySelector('button.hoy') || pop.querySelector('[data-pop-fecha]');
    if (foco) foco.focus();
  });
  window.addEventListener('resize', function () { if (pop) ubicarPop(); });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && pop) cerrarPop(); });
  // Clic fuera del selector: se cierra sin robar el foco.
  document.addEventListener('mousedown', function (e) {
    if (pop && !pop.contains(e.target) && !e.target.closest('[data-mp-fecha]')) cerrarPop(false);
  });

  // ---- Estado de participación y conveniencia: una sola fuente, todas las vistas al día ----
  function sincronizarValor(procesoId, campo, valor, texto, historial, origen) {
    raiz.querySelectorAll('[data-mp-auto="valor_rapido"][data-proceso-id="' + procesoId + '"][data-campo="' + campo + '"]').forEach(function (s) { if (s !== origen) s.value = valor; });
    if (campo === 'estado') {
      raiz.querySelectorAll('[data-mp-estado-chip="' + procesoId + '"]').forEach(function (c) { c.textContent = texto; c.dataset.estado = valor; });
      raiz.querySelectorAll('[data-mp-estado-texto="' + procesoId + '"]').forEach(function (c) { c.textContent = texto; });
    }
    if (historial) {
      var lista = raiz.querySelector('[data-mp-hist="' + campo + '-' + procesoId + '"]');
      if (lista) {
        var vacio = lista.querySelector('[data-mp-hist-vacio]'); if (vacio) vacio.remove();
        var li = document.createElement('li'); li.textContent = historial.fecha + ' — ' + historial.valor;
        lista.insertBefore(li, lista.firstChild);
      }
    }
  }
  raiz.addEventListener('click', function (e) {
    var b = e.target.closest('[data-mp-hist-boton]');
    if (!b) return;
    var lista = raiz.querySelector('[data-mp-hist="' + b.dataset.mpHistBoton + '"]');
    lista.hidden = !lista.hidden;
    b.setAttribute('aria-expanded', lista.hidden ? 'false' : 'true');
  });

  // ---- Acciones del cambio: estado, Realizada, efecto y menú rápido ----
  var ETIQ_EFECTO = <?= json_encode(wizard_procesos_opciones('accion_efecto'), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;
  function filaAccion(aid) { return raiz.querySelector('tr[data-mp-accion="' + aid + '"]'); }
  function guardarAccion(aid, campos) {
    var datos = new FormData();
    datos.set('operacion', 'actualizar_accion');
    datos.set('accion_id', aid);
    Object.keys(campos).forEach(function (k) { datos.set(k, campos[k]); });
    return enviar(datos).then(function (j) { pintarAccion(aid, j); return j; })
      .catch(function (err) { avisar(err.message || 'No se pudo guardar.', true); pintarAccion(aid, null); throw err; });
  }
  function pintarAccion(aid, j) {
    var tr = filaAccion(aid);
    if (!tr) return;
    var sel = tr.querySelector('[data-mp-estado-accion]'), chk = tr.querySelector('[data-mp-realizada]'), ef = tr.querySelector('[data-mp-efecto]');
    if (!j) { sel.value = tr.dataset.estado || sel.value; chk.checked = sel.value === 'realizada'; return; }
    tr.dataset.estado = j.estado; tr.dataset.efectividad = j.efectividad;
    sel.value = j.estado;
    chk.checked = j.estado === 'realizada';
    tr.classList.toggle('opacity-50', j.estado === 'descartada');
    var tipo = tr.querySelector('[data-mp-tipo-texto]'); if (tipo && j.tipo_texto) tipo.textContent = j.tipo_texto;
    var fb = tr.querySelector('[data-mp-fecha]'); if (fb && j.tipo) fb.dataset.tipo = j.tipo;
    if (ef) {
      var pend = j.efectividad === 'sin_evaluar';
      // d-none / d-block (Bootstrap usa !important: el atributo hidden no bastaría).
      ef.className = 'btn btn-link btn-sm p-0 small text-start text-decoration-none ' + (j.estado === 'realizada' ? 'd-block ' : 'd-none ') + (pend ? 'pf-mp-efecto-pend' : 'text-muted');
      ef.innerHTML = pend ? '<i class="bi bi-exclamation-circle" aria-hidden="true"></i> Efecto pendiente de registrar' : '';
      if (!pend) ef.textContent = 'Efecto: ' + j.efecto_texto;
    }
  }
  raiz.querySelectorAll('tr[data-mp-accion]').forEach(function (tr) {
    var sel = tr.querySelector('[data-mp-estado-accion]');
    tr.dataset.estado = sel.value;
  });

  var efectoModalEl = document.getElementById('mpEfectoModal'), efectoAid = null;
  function abrirEfecto(aid) {
    if (!efectoModalEl || !window.bootstrap) return;
    efectoAid = aid;
    var tr = filaAccion(aid);
    if (efectoModalEl.parentNode !== document.body) document.body.appendChild(efectoModalEl);
    document.getElementById('mpEfectoAccion').textContent = tr ? '«' + tr.dataset.descripcion + '»' : '';
    var actual = tr && tr.dataset.efectividad && tr.dataset.efectividad !== 'sin_evaluar' ? tr.dataset.efectividad : '';
    efectoModalEl.querySelectorAll('input[name=mpEfecto]').forEach(function (r) { r.checked = r.value === actual; });
    bootstrap.Modal.getOrCreateInstance(efectoModalEl).show();
  }
  if (efectoModalEl) {
    document.getElementById('mpEfectoGuardar').addEventListener('click', function () {
      var r = efectoModalEl.querySelector('input[name=mpEfecto]:checked');
      if (!r) { avisar('Elige un efecto, o usa «Registrar después».', true); return; }
      var aid = efectoAid;
      bootstrap.Modal.getOrCreateInstance(efectoModalEl).hide();
      guardarAccion(aid, { efectividad: r.value }).then(function () { avisar('Acción realizada y efecto registrado.', false); }).catch(function () {});
    });
    document.getElementById('mpEfectoDespues').addEventListener('click', function () {
      bootstrap.Modal.getOrCreateInstance(efectoModalEl).hide();
      avisar('Acción realizada; el efecto quedó pendiente de registrar.', false);
    });
  }
  function marcarRealizada(aid) {
    return guardarAccion(aid, { estado: 'realizada' }).then(function () { abrirEfecto(aid); }).catch(function () {});
  }
  raiz.addEventListener('change', function (e) {
    var chk = e.target.closest('[data-mp-realizada]');
    if (chk) {
      if (chk.checked) marcarRealizada(chk.dataset.mpRealizada);
      else guardarAccion(chk.dataset.mpRealizada, { estado: 'en_progreso' }).then(function () { avisar('La acción volvió a En curso.', false); }).catch(function () {});
      return;
    }
    var sel = e.target.closest('[data-mp-estado-accion]');
    if (!sel) return;
    var aid = sel.dataset.mpEstadoAccion, tr = filaAccion(aid);
    if (sel.value === 'descartada' && !confirm('¿Descartar esta acción? Seguirá en el historial.')) { sel.value = tr.dataset.estado; return; }
    if (sel.value === 'realizada') { marcarRealizada(aid); return; }
    guardarAccion(aid, { estado: sel.value }).then(function (j) { avisar('Estado actualizado: ' + j.estado_texto + '.', false); }).catch(function () {});
  });
  raiz.addEventListener('click', function (e) {
    var ef = e.target.closest('[data-mp-efecto]');
    if (ef) { abrirEfecto(ef.dataset.mpEfecto); return; }
    var m = e.target.closest('[data-mp-menu]');
    if (!m) return;
    var aid = m.dataset.accionId;
    if (m.dataset.mpMenu === 'en_curso') guardarAccion(aid, { estado: 'en_progreso' }).then(function () { avisar('Acción marcada como En curso.', false); }).catch(function () {});
    else if (m.dataset.mpMenu === 'descartar' && confirm('¿Descartar esta acción? Seguirá en el historial.')) guardarAccion(aid, { estado: 'descartada' }).then(function () { avisar('Acción descartada.', false); }).catch(function () {});
  });

  // ---- «Pedir ideas a Arjuna» ----
  var ideas = document.getElementById('mpIdeas'), pedir = document.getElementById('mpPedirIdeas');
  if (ideas && pedir) {
    var listaIdeas = ideas.querySelector('[data-mp-ideas-lista]'), anadir = ideas.querySelector('[data-mp-ideas-anadir]');
    var esc = function (t) { var d = document.createElement('div'); d.textContent = t; return d.innerHTML; };
    var cargarIdeas = function () {
      listaIdeas.innerHTML = '<div class="small text-muted py-2"><span class="spinner-border spinner-border-sm me-2" aria-hidden="true"></span>Arjuna está pensando ideas para este cambio…</div>';
      anadir.disabled = true;
      var datos = new FormData();
      datos.set('operacion', 'ideas_acciones');
      datos.set('proceso_id', ideas.dataset.procesoId);
      enviar(datos).then(function (j) {
        if (!j.ideas || !j.ideas.length) { listaIdeas.innerHTML = '<div class="small text-muted py-2">No surgieron ideas esta vez. Prueba «Otras ideas».</div>'; return; }
        listaIdeas.innerHTML = j.ideas.map(function (idea, i) {
          return '<label class="pf-mp-idea d-flex gap-2 align-items-start mb-0"><input class="form-check-input mt-1" type="checkbox" data-mp-idea data-tipo="' + (idea.tipo === 'evento' ? 'evento' : 'tarea') + '" value="' + esc(idea.descripcion) + '">' +
            '<span><strong class="d-block small">' + esc(idea.descripcion) + '</strong><small class="text-muted">' + (idea.tipo === 'evento' ? 'Evento' : 'Tarea pendiente') + (idea.categoria ? ' · ' + esc(idea.categoria) : '') + '</small></span></label>';
        }).join('');
      }).catch(function (err) {
        listaIdeas.innerHTML = '<div class="small text-danger py-2">' + esc(err.message || 'No se pudieron traer ideas.') + '</div>';
      });
    };
    pedir.addEventListener('click', function () {
      ideas.hidden = !ideas.hidden;
      pedir.setAttribute('aria-expanded', ideas.hidden ? 'false' : 'true');
      if (!ideas.hidden && !listaIdeas.querySelector('[data-mp-idea]')) cargarIdeas();
    });
    ideas.querySelector('[data-mp-ideas-cerrar]').addEventListener('click', function () { ideas.hidden = true; pedir.setAttribute('aria-expanded', 'false'); pedir.focus(); });
    ideas.querySelector('[data-mp-ideas-otra]').addEventListener('click', cargarIdeas);
    listaIdeas.addEventListener('change', function () { anadir.disabled = !listaIdeas.querySelector('[data-mp-idea]:checked'); });
    anadir.addEventListener('click', function () {
      var elegidas = [].slice.call(listaIdeas.querySelectorAll('[data-mp-idea]:checked'));
      if (!elegidas.length) return;
      anadir.disabled = true;
      var datos = new FormData();
      datos.set('operacion', 'crear_acciones');
      datos.set('proceso_id', ideas.dataset.procesoId);
      elegidas.forEach(function (c) { datos.append('descripcion[]', c.value); datos.append('tipo[]', c.dataset.tipo); });
      enviar(datos).then(function () { location.reload(); }).catch(function (err) { anadir.disabled = false; avisar(err.message || 'No se pudieron añadir.', true); });
    });
  }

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
