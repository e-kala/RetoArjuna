<?php
// «Mi trayectoria» (Mi espacio): recorrido de Facilitador(a) Arjuna —
// completar el Reto, solicitar formación, formación y práctica, acreditación
// y asignación. Lógica: backend/trayectoria_facilitacion.php; acciones:
// backend/trayectoria_api.php. El rol nunca se asigna automáticamente.
require_once __DIR__ . '/../../backend/trayectoria_facilitacion.php';
trayectoria_asegurar_esquema($conn);
$tH = static fn($t) => htmlspecialchars((string) $t, ENT_QUOTES, 'UTF-8');
$tFecha = static fn($d) => $d ? date('d/m/Y', strtotime((string) $d)) : '';
$tProg = trayectoria_programa_de_usuario($conn, $usuarioPerfilId);
$tSol = trayectoria_solicitud($conn, $usuarioPerfilId);
$tEst = $tProg ? trayectoria_estado($conn, $usuarioPerfilId, $tProg['programa_tipo'], (int) $tProg['programa_id']) : null;
$tEvid = trayectoria_evidencias_elegibles($conn, $usuarioPerfilId);
$tElegidas = $tSol ? $tSol['evidencias'] : [];
$tForm = trayectoria_formacion($conn, $usuarioPerfilId);
$tAsig = $tSol ? trayectoria_asignacion($conn, $tSol['asignacion_id'] ? (int) $tSol['asignacion_id'] : null) : null;
$tApi = BASE_URL . '/backend/trayectoria_api.php';
$tEstado = $tSol['estado'] ?? null;
// Etapa actual (1-5) para el recorrido visual.
$tEtapa = match ($tEstado) {
    null => 1, 'enviada', 'orientacion' => 3, 'aceptada', 'practica' => 4, 'acreditada', 'asignada' => 5,
};
if ($tEstado === null && $tEst && $tEst['elegible']) $tEtapa = 2;
$tPasos = [
    1 => ['Completar el Reto', 'Sesiones obligatorias y evidencia de cada reto requerido.'],
    2 => ['Solicitar formación', 'La solicitud presenta solo las evidencias que eliges.'],
    3 => ['Revisión del admin', 'Acepta o indica qué evidencia falta completar.'],
    4 => ['Formación y práctica', 'Módulos formativos y práctica supervisada.'],
    5 => ['Acreditación y rol', 'El admin confirma la acreditación y asigna el rol.'],
];
$tEtiquetaEv = static function (array $e): string {
    if ($e['categoria'] === 'evaluacion') return $e['subtipo'] === 'examen_formal' ? 'Evaluación · Examen formal' : 'Evaluación · Revisión';
    return ['linea_meta' => 'Línea de meta', 'wizard' => 'Evidencia de Wizard', 'instrumento' => 'Resultado de instrumento interactivo'][$e['categoria']] ?? '';
};
$tSelector = static function (array $elegidas) use ($tEvid, $tH, $tEtiquetaEv): string {
    if (!$tEvid) return '<p class="small text-muted mb-2">Aún no tienes evidencias privadas registradas. Puedes enviar la solicitud sin ellas.</p>';
    $h = '<div class="d-grid gap-1 mb-2">';
    foreach ($tEvid as $e) {
        $id = (int) $e['id'];
        $h .= '<label class="form-check border rounded-3 px-3 py-2 mb-0"><input class="form-check-input ms-0 me-2" type="checkbox" name="evidencias[]" value="' . $id . '"' . (in_array($id, $elegidas, true) ? ' checked' : '') . '>'
            . '<span class="form-check-label"><strong>' . $tH($e['titulo']) . '</strong> <span class="text-muted small">· ' . $tH($tEtiquetaEv($e)) . ' · ' . $tH(evidencias_clasificacion($e)) . '</span></span></label>';
    }
    return $h . '</div>';
};
include __DIR__ . '/_roles_flash.php';
?>
<div id="trayectoriaFacilitacion">
<h2 class="h4 mb-1">Mi trayectoria de facilitación</h2>
<p class="text-muted">Completa el Reto, presenta tu solicitud y avanza por la formación. La Academia revisa cada etapa; el rol de Facilitador(a) Arjuna no se asigna automáticamente.</p>

<?php if (!$tProg || !$tEst): ?>
  <div class="alert alert-light border">Todavía no tienes acceso a un curso o evento habilitado para esta trayectoria.</div>
<?php else: ?>
<div class="card border-0 shadow-sm mb-3"><div class="card-body">
  <div class="small text-muted text-uppercase fw-semibold"><?= $tH(ROLES_PROGRAMAS[$tProg['programa_tipo']] ?? '') ?> habilitado</div>
  <div class="h5 mb-3"><?= $tH($tProg['titulo']) ?></div>
  <ol class="list-unstyled row row-cols-1 row-cols-md-5 g-2 mb-0" aria-label="Etapas de la trayectoria">
    <?php foreach ($tPasos as $n => [$titulo, $texto]): $hecho = $n < $tEtapa || ($n === 5 && $tEstado === 'asignada'); $actual = $n === $tEtapa && !$hecho; ?>
      <li class="col"><div class="border rounded-3 p-2 h-100 <?= $hecho ? 'border-success bg-success-subtle' : ($actual ? 'border-warning bg-warning-subtle' : '') ?>"<?= $actual ? ' aria-current="step"' : '' ?>>
        <div class="small fw-semibold"><?= $hecho ? '✓' : $n ?> · <?= $tH($titulo) ?></div>
        <div class="small text-muted"><?= $tH($texto) ?></div>
      </div></li>
    <?php endforeach; ?>
  </ol>
</div></div>

<?php
$tAviso = match ($tEstado) {
    null => $tEst['elegible'] ? ['success', 'Completaste los hitos de esta edición. Ya puedes solicitar la formación.'] : ['warning', 'Aún hay hitos pendientes; la solicitud se habilita cuando completes las sesiones y la evidencia de cada reto.'],
    'enviada' => ['info', 'Solicitud enviada el ' . $tFecha($tSol['consentimiento_at']) . '. El admin revisará tu avance y las evidencias que elegiste.'],
    'orientacion' => ['warning', 'El admin te orientó a completar un hito. Revisa el detalle, complétalo y vuelve a enviar la solicitud.'],
    'aceptada' => ['success', 'Solicitud aceptada para la formación. Recorre los módulos y después pide la valoración de tu práctica.'],
    'practica' => ['info', 'Práctica enviada para valoración. El admin la revisa con la rúbrica de observación.'],
    'acreditada' => ['success', 'Acreditación registrada. El rol todavía requiere una asignación explícita del admin.'],
    'asignada' => ['success', 'El admin te asignó como Facilitador(a) Arjuna. Tu función está vinculada al alcance de abajo y continúa hasta que el admin la cambie.'],
};
?>
<div class="alert alert-<?= $tAviso[0] ?>" role="status"><?= $tH($tAviso[1]) ?></div>

<div class="row g-3 mb-3">
  <div class="col-md-6"><div class="card border-0 shadow-sm h-100"><div class="card-body">
    <div class="d-flex justify-content-between gap-2"><h3 class="h6 mb-1">Reconocimiento de participación</h3><span class="badge <?= $tEst['participacion'] ? 'text-bg-success' : 'text-bg-light border' ?>"><?= $tEst['participacion'] ? 'Emitido ' . $tH($tFecha($tEst['participacion'])) : 'Pendiente' ?></span></div>
    <p class="small text-muted mb-0">Se genera al registrar todas las sesiones (o con la asistencia que confirma la Academia). Es independiente del cumplimiento pedagógico y no habilita por sí solo la solicitud. <a href="?action=reconocimientos">Mis reconocimientos</a></p>
  </div></div></div>
  <div class="col-md-6"><div class="card border-0 shadow-sm h-100"><div class="card-body">
    <div class="d-flex justify-content-between gap-2"><h3 class="h6 mb-1">Reconocimiento de cumplimiento del Reto</h3><span class="badge <?= $tEst['cumplimiento'] ? 'text-bg-success' : 'text-bg-light border' ?>"><?= $tEst['cumplimiento'] ? '★ Otorgado ' . $tH($tFecha($tEst['cumplimiento'])) : ($tEst['lineas_meta'] ? $tEst['lineas_corroboradas'] . ' de ' . $tEst['lineas_meta'] : 'No aplica') ?></span></div>
    <p class="small text-muted mb-0">Se concede cuando un(a) facilitador(a) corrobora tu Línea de meta pública y pertinente de cada reto.</p>
  </div></div></div>
</div>

<div class="card border-0 shadow-sm mb-3"><div class="card-body">
  <h3 class="h5 mb-1">Requisitos de esta edición</h3>
  <p class="small text-muted">Se configuran para cada curso o evento; no hay un examen único. La asistencia en vivo o el tiempo de reproducción no sustituyen estos hitos.</p>
  <details class="border rounded-3 p-2 mb-2">
    <summary class="d-flex justify-content-between gap-2"><span>Sesiones obligatorias finalizadas</span><strong><?= $tEst['sesiones_hechas'] ?> de <?= $tEst['sesiones_total'] ?></strong></summary>
    <ul class="list-unstyled small mt-2 mb-0">
      <?php foreach ($tEst['sesiones'] as $s): ?><li><?= $s['hecha'] ? '<span class="text-success">✓</span>' : '<span class="text-muted">○</span>' ?> <a href="<?= $tH(BASE_URL . '/index.php?action=leccion&id=' . $s['id']) ?>"><?= $tH($s['titulo']) ?></a></li><?php endforeach; ?>
    </ul>
  </details>
  <details class="border rounded-3 p-2"<?= $tEst['retos_cumplidos'] < $tEst['retos_total'] ? ' open' : '' ?>>
    <summary class="d-flex justify-content-between gap-2"><span>Retos obligatorios con evidencia validada</span><strong><?= $tEst['retos_cumplidos'] ?> de <?= $tEst['retos_total'] ?></strong></summary>
    <?php if (!$tEst['retos']): ?><p class="small text-muted mt-2 mb-0">Esta edición no tiene retos obligatorios configurados.</p><?php endif; ?>
    <ul class="list-unstyled small mt-2 mb-0">
      <?php foreach ($tEst['retos'] as $r): ?>
        <li class="mb-2"><?= $r['cumplido'] ? '<span class="text-success">✓</span>' : '<span class="text-warning">!</span>' ?>
          <a href="<?= $tH(BASE_URL . '/index.php?action=leccion&id=' . $r['leccion_id']) ?>"><?= $tH($r['titulo']) ?></a>
          <span class="text-muted">· <?= $r['modo'] === 'linea_meta' ? 'Línea de meta' : 'Resultado validado' ?></span>
          <div class="text-muted ms-3"><?= $tH($r['detalle']) ?>
            <?php if ($r['publicacion']): ?> <a href="<?= $tH(BASE_URL . '/foro/tema.php?id=' . (int) $r['publicacion']['tema_id'] . ($r['publicacion']['tipo'] === 'foro_respuesta' ? '#respuesta-' . (int) $r['publicacion']['id'] : '')) ?>">Ver publicación ↗</a><?php endif; ?>
          </div>
        </li>
      <?php endforeach; ?>
    </ul>
  </details>
</div></div>

<?php if ($tEstado === null || $tEstado === 'orientacion'): ?>
  <div class="card border-0 shadow-sm mb-3" id="trayectoriaSolicitud"><div class="card-body">
    <?php if ($tEstado === 'orientacion'): ?>
      <div class="alert alert-warning small"><strong><?= $tH(TRAYECTORIA_HITOS[$tSol['orientacion_hito']] ?? 'Hito pendiente') ?></strong><br><?= nl2br($tH($tSol['orientacion_mensaje'])) ?></div>
    <?php endif; ?>
    <h3 class="h5 mb-1"><?= $tEstado === 'orientacion' ? 'Completa lo indicado y actualiza tu solicitud' : 'Solicitar participar en la formación para facilitadores' ?></h3>
    <p class="small text-muted">Completar el Reto habilita la solicitud; no equivale a ser aceptado(a), acreditado(a) ni asignado(a). El admin verá tus marcas de sesiones, los hitos y tus publicaciones públicas pertinentes. <strong>De lo privado, solo verá lo que elijas aquí</strong>; el resto de Mi proceso sigue privado.</p>
    <?php if (!$tEst['elegible']): ?>
      <button type="button" class="btn btn-outline-secondary" disabled>Completa los hitos primero</button>
    <?php else: ?>
      <form method="post" action="<?= $tH($tApi) ?>">
        <?= csrf_field() ?><input type="hidden" name="accion" value="enviar">
        <div class="fw-semibold small mb-1">Evidencias privadas que eliges compartir (opcional)</div>
        <?= $tSelector($tElegidas) ?>
        <label class="form-label small fw-semibold w-100">Mensaje para la Academia (opcional)<textarea class="form-control" name="mensaje" rows="2" maxlength="2000"><?= $tH($tSol['mensaje'] ?? '') ?></textarea></label>
        <label class="form-check small my-2"><input class="form-check-input" type="checkbox" name="consentimiento" value="1" required> <span class="form-check-label">Confirmo que esta solicitud incluye solo las evidencias privadas que seleccioné. Entiendo que el admin decidirá si me admite a formación o me orienta para completar algo más.</span></label>
        <button class="btn btn-warning"><?= $tEstado === 'orientacion' ? 'Enviar actualización →' : 'Enviar solicitud →' ?></button>
      </form>
    <?php endif; ?>
  </div></div>
<?php elseif ($tEstado === 'enviada'): ?>
  <div class="card border-0 shadow-sm mb-3" id="trayectoriaSolicitud"><div class="card-body">
    <h3 class="h5 mb-1">Evidencias que presentas</h3>
    <p class="small text-muted">Puedes cambiar tu selección mientras la solicitud está en revisión. Las publicaciones públicas de Línea de meta se consideran mientras sigan visibles.</p>
    <form method="post" action="<?= $tH($tApi) ?>"><?= csrf_field() ?><input type="hidden" name="accion" value="evidencias">
      <?= $tSelector($tElegidas) ?>
      <?php if ($tEvid): ?><button class="btn btn-sm btn-outline-secondary">Guardar mi selección</button><?php endif; ?>
    </form>
  </div></div>
<?php endif; ?>

<?php if (in_array($tEstado, ['aceptada', 'practica', 'acreditada', 'asignada'], true)): ?>
  <div class="card border-0 shadow-sm mb-3" id="trayectoriaFormacion"><div class="card-body">
    <h3 class="h5 mb-1">Formación para facilitar</h3>
    <p class="small text-muted">La formación y la práctica preceden a la acreditación y a cualquier asignación de rol.</p>
    <?php if ($tForm['curso']): ?>
      <div class="d-flex justify-content-between flex-wrap gap-2 mb-2"><strong><?= $tH($tForm['curso']['titulo']) ?></strong><span class="small">Módulos completados: <?= $tForm['hechos'] ?> de <?= count($tForm['modulos']) ?></span></div>
      <ul class="list-unstyled small mb-3">
        <?php foreach ($tForm['modulos'] as $m): ?><li><?= $m['hecho'] ? '<span class="text-success">✓</span>' : '<span class="text-muted">○</span>' ?> <a href="<?= $tH(BASE_URL . '/index.php?action=leccion&id=' . $m['id']) ?>"><?= $tH($m['titulo']) ?></a></li><?php endforeach; ?>
      </ul>
    <?php else: ?>
      <p class="small text-muted">La Academia te indicará cómo recorrer los módulos formativos.</p>
    <?php endif; ?>
    <h4 class="h6">Práctica supervisada</h4>
    <p class="small text-muted">Observas o cofacilitas y luego conduces una parte de la actividad con retroalimentación. Se valora claridad, alineación pedagógica, escucha, orientación y cuidado de la privacidad; no es un examen teórico aislado.</p>
    <?php if ($tEstado === 'aceptada'): ?>
      <?php $tModsListos = !$tForm['curso'] || $tForm['hechos'] >= count($tForm['modulos']); ?>
      <form method="post" action="<?= $tH($tApi) ?>"><?= csrf_field() ?><input type="hidden" name="accion" value="practica">
        <label class="form-label small fw-semibold w-100">¿Qué práctica realizaste? (cuándo, con qué grupo y qué parte condujiste)<textarea class="form-control" name="practica_nota" rows="3" maxlength="2000" required<?= $tModsListos ? '' : ' disabled' ?>></textarea></label>
        <button class="btn btn-warning mt-2"<?= $tModsListos ? '' : ' disabled' ?>>Solicitar valoración de práctica →</button>
        <?php if (!$tModsListos): ?><div class="small text-muted mt-1">Completa primero los módulos.</div><?php endif; ?>
      </form>
    <?php else: ?>
      <p class="small mb-0"><strong>Tu práctica:</strong> <?= nl2br($tH($tSol['practica_nota'])) ?></p>
    <?php endif; ?>
  </div></div>
<?php endif; ?>

<?php if ($tAsig): ?>
  <div class="card border-0 shadow-sm mb-3" id="trayectoriaAsignacion"><div class="card-body">
    <div class="d-flex justify-content-between gap-2"><h3 class="h5 mb-1">Mi asignación actual</h3><span class="badge <?= $tAsig['estado'] === 'vigente' ? 'text-bg-success' : 'text-bg-secondary' ?>"><?= $tAsig['estado'] === 'vigente' ? 'Rol activo' : 'Finalizada' ?></span></div>
    <dl class="row small mb-1">
      <dt class="col-sm-4">Función</dt><dd class="col-sm-8">Facilitador(a) Arjuna</dd>
      <dt class="col-sm-4"><?= $tH(ROLES_PROGRAMAS[$tAsig['tipo']] ?? '') ?></dt><dd class="col-sm-8"><?= $tH($tAsig['titulo']) ?><?= $tAsig['alcance'] ? ' · ' . $tH($tAsig['alcance']) : '' ?></dd>
      <dt class="col-sm-4">Vigencia</dt><dd class="col-sm-8">Continúa hasta que el admin la cambie</dd>
    </dl>
    <a class="btn btn-sm btn-outline-secondary" href="?action=facilitacion">Ir a Facilitación</a>
  </div></div>
<?php endif; ?>
<?php endif; ?>
</div>
