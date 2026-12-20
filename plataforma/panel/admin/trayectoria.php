<?php
// Admin → Trayectoria de facilitación (prototipo v0.5). El admin admite u
// orienta, revisa la formación con rúbrica, acredita y asigna el rol
// existente «Facilitador(a)». Lógica: backend/trayectoria_facilitacion.php.
// El expediente muestra solo la evidencia pertinente: hitos, publicaciones
// públicas y las evidencias privadas que la persona eligió.
require_once __DIR__ . '/../../backend/auth.php';
require_once __DIR__ . '/../../backend/trayectoria_facilitacion.php';
require_role('admin');
requerir_csrf_form();
trayectoria_asegurar_esquema($conn);
$adminId = (int) $_SESSION['usuario_perfil_id'];
$mensaje = '';
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $mensaje = trayectoria_admin_accion($conn, (string) ($_POST['accion'] ?? ''), $_POST, $adminId);
    } catch (Throwable $e) {
        $error = $e instanceof RuntimeException ? $e->getMessage() : 'No se pudo guardar.';
        if (!$e instanceof RuntimeException) ra_registrar_error('trayectoria.php: ' . $e->getMessage(), __FILE__, __LINE__);
    }
}
$h = static fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$f = static fn($d) => $d ? date('d/m/Y H:i', strtotime((string) $d)) : '—';
$tab = (string) ($_POST['tab'] ?? $_GET['tab'] ?? 'solicitudes');
$filtro = (string) ($_GET['estado'] ?? '');
$sols = $conn->query('SELECT s.*, u.username_cache, u.email_cache FROM trayectoria_solicitudes s JOIN usuarios_perfil u ON u.id=s.usuario_id ORDER BY s.updated_at DESC LIMIT 300')->fetch_all(MYSQLI_ASSOC);
foreach ($sols as &$s) $s['evidencias'] = array_map('intval', json_decode((string) $s['evidencias_json'], true) ?: []);
unset($s);
$enRevision = array_values(array_filter($sols, fn($s) => in_array($s['estado'], ['enviada', 'orientacion'], true) || ($filtro === 'todas')));
if ($filtro && $filtro !== 'todas') $enRevision = array_values(array_filter($sols, fn($s) => $s['estado'] === $filtro));
$enFormacion = array_values(array_filter($sols, fn($s) => in_array($s['estado'], ['aceptada', 'practica'], true)));
$paraAsignar = array_values(array_filter($sols, fn($s) => in_array($s['estado'], ['acreditada', 'asignada'], true)));
$programas = trayectoria_programas($conn);
$cursos = $conn->query('SELECT id, titulo FROM cursos ORDER BY titulo')->fetch_all(MYSQLI_ASSOC);
$cursoFormacion = trayectoria_curso_formacion($conn);
$todosProgramas = roles_programas($conn);
$pend = ['solicitudes' => count(array_filter($sols, fn($s) => $s['estado'] === 'enviada')), 'formacion' => count(array_filter($sols, fn($s) => $s['estado'] === 'practica')), 'asignaciones' => count(array_filter($sols, fn($s) => $s['estado'] === 'acreditada'))];
$tabs = ['solicitudes' => 'Solicitudes', 'formacion' => 'Formación y acreditación', 'asignaciones' => 'Asignaciones', 'config' => 'Configuración'];
$etiquetaEv = static function (array $e): string {
    if ($e['categoria'] === 'evaluacion') return $e['subtipo'] === 'examen_formal' ? 'Evaluación · Examen formal' : 'Evaluación · Revisión';
    return ['linea_meta' => 'Línea de meta', 'wizard' => 'Evidencia de Wizard', 'instrumento' => 'Resultado de instrumento interactivo'][$e['categoria']] ?? '';
};
$badge = static fn(string $e) => '<span class="badge ' . (['enviada' => 'text-bg-primary', 'orientacion' => 'text-bg-warning', 'aceptada' => 'text-bg-info', 'practica' => 'text-bg-info', 'acreditada' => 'text-bg-success', 'asignada' => 'text-bg-success'][$e] ?? 'text-bg-light') . '">' . htmlspecialchars(TRAYECTORIA_ESTADOS[$e] ?? $e) . '</span>';
$persona = static fn(array $s) => '<strong>' . htmlspecialchars((string) $s['username_cache']) . '</strong> <span class="text-muted small">' . htmlspecialchars((string) $s['email_cache']) . '</span>';
$pageTitle = 'Trayectoria de facilitación';
include __DIR__ . '/_header.php';
?>
<h1 class="h4 mb-1">Trayectoria de Facilitador(a) Arjuna</h1>
<p class="text-muted small mb-3">El admin admite, acredita, asigna el rol y activa sus permisos. El sistema calcula el avance, muestra lo que falta y registra cada decisión. El admin no recibe acceso general a Mi proceso: solo a la evidencia pública pertinente y a lo que la persona eligió compartir.</p>
<?php if ($mensaje): ?><div class="alert alert-success"><?= $h($mensaje) ?></div><?php endif; ?>
<?php if ($error): ?><div class="alert alert-danger"><?= $h($error) ?></div><?php endif; ?>
<?php if (!$programas): ?><div class="alert alert-warning small">Aún no hay cursos o eventos habilitados: configúralos en la pestaña <strong>Configuración</strong> y marca los retos obligatorios en cada lección.</div><?php endif; ?>

<ul class="nav nav-tabs mb-3" role="tablist">
  <?php foreach ($tabs as $k => $t): ?><li class="nav-item" role="presentation"><button class="nav-link <?= $tab === $k ? 'active' : '' ?>" data-bs-toggle="tab" data-bs-target="#t-<?= $k ?>" type="button" role="tab"><?= $h($t) ?><?php if (!empty($pend[$k])): ?> <span class="badge rounded-pill bg-danger"><?= $pend[$k] ?></span><?php endif; ?></button></li><?php endforeach; ?>
</ul>
<div class="tab-content">

<div class="tab-pane fade <?= $tab === 'solicitudes' ? 'show active' : '' ?>" id="t-solicitudes" role="tabpanel">
  <form method="get" class="d-flex gap-2 align-items-center mb-3"><input type="hidden" name="tab" value="solicitudes">
    <label class="small" for="filtroEstado">Mostrar</label>
    <select class="form-select form-select-sm w-auto" id="filtroEstado" name="estado" onchange="this.form.submit()">
      <option value="">En revisión</option><option value="todas" <?= $filtro === 'todas' ? 'selected' : '' ?>>Todas</option>
      <?php foreach (TRAYECTORIA_ESTADOS as $k => $t): ?><option value="<?= $k ?>" <?= $filtro === $k ? 'selected' : '' ?>><?= $h($t) ?></option><?php endforeach; ?>
    </select>
  </form>
  <?php if (!$enRevision): ?><p class="text-muted small">No hay solicitudes con ese filtro.</p><?php endif; ?>
  <?php foreach ($enRevision as $s):
      $est = trayectoria_estado($conn, (int) $s['usuario_id'], $s['programa_tipo'], (int) $s['programa_id']);
      $evs = [];
      if ($s['evidencias']) {
          $lista = implode(',', array_map('intval', $s['evidencias']));
          $evs = $conn->query("SELECT * FROM evidencias WHERE usuario_id=" . (int) $s['usuario_id'] . " AND estado='activa' AND id IN ($lista)")->fetch_all(MYSQLI_ASSOC);
      }
  ?>
    <div class="card border-0 shadow-sm mb-3" id="solicitud-<?= (int) $s['id'] ?>"><div class="card-body">
      <div class="d-flex justify-content-between flex-wrap gap-2 mb-2">
        <div><?= $persona($s) ?><div class="small text-muted"><?= $h(ROLES_PROGRAMAS[$s['programa_tipo']] ?? '') ?> · <?= $h(roles_programa_titulo($conn, $s['programa_tipo'], (int) $s['programa_id'])) ?> · enviada <?= $f($s['consentimiento_at']) ?></div></div>
        <div><?= $badge($s['estado']) ?></div>
      </div>
      <?php if ($s['mensaje']): ?><p class="small border-start border-3 ps-2"><?= nl2br($h($s['mensaje'])) ?></p><?php endif; ?>
      <div class="row g-2 small mb-2">
        <div class="col-md-4"><div class="border rounded-3 p-2 h-100"><strong>Sesiones</strong><br><?= $est['sesiones_hechas'] ?> de <?= $est['sesiones_total'] ?> marcadas como hechas</div></div>
        <div class="col-md-4"><div class="border rounded-3 p-2 h-100"><strong>Retos con evidencia</strong><br><?= $est['retos_cumplidos'] ?> de <?= $est['retos_total'] ?><?= $est['elegible'] ? ' · <span class="text-success">elegible</span>' : ' · <span class="text-danger">faltan hitos</span>' ?></div></div>
        <div class="col-md-4"><div class="border rounded-3 p-2 h-100"><strong>Reconocimientos</strong><br>Participación: <?= $est['participacion'] ? 'sí' : 'no' ?> · Cumplimiento: <?= $est['cumplimiento'] ? 'sí' : ($est['lineas_meta'] ? $est['lineas_corroboradas'] . '/' . $est['lineas_meta'] : 'n/a') ?></div></div>
      </div>
      <details class="small mb-2"><summary>Detalle de retos y publicaciones públicas</summary>
        <ul class="mt-2 mb-0">
          <?php foreach ($est['retos'] as $r): ?>
            <li><?= $r['cumplido'] ? '✓' : '!' ?> <?= $h($r['titulo']) ?> — <?= $h($r['detalle']) ?>
              <?php if ($r['publicacion']): ?><a href="<?= $h(BASE_URL . '/foro/tema.php?id=' . (int) $r['publicacion']['tema_id'] . ($r['publicacion']['tipo'] === 'foro_respuesta' ? '#respuesta-' . (int) $r['publicacion']['id'] : '')) ?>" target="_blank" rel="noopener">publicación ↗</a><?php endif; ?></li>
          <?php endforeach; ?>
          <?php if (!$est['retos']): ?><li class="text-muted">Sin retos obligatorios configurados.</li><?php endif; ?>
        </ul>
      </details>
      <div class="small fw-semibold">Evidencias privadas que eligió compartir (<?= count($evs) ?>)</div>
      <?php if (!$evs): ?><p class="small text-muted">Ninguna.</p><?php endif; ?>
      <?php foreach ($evs as $e): ?>
        <div class="border rounded-3 p-2 small mb-1">
          <strong><?= $h($e['titulo']) ?></strong> <span class="text-muted">· <?= $h($etiquetaEv($e)) ?> · <?= $h(evidencias_clasificacion($e)) ?></span>
          <?php if ($e['objetivo']): ?><div><span class="text-muted">Objetivo:</span> <?= $h($e['objetivo']) ?></div><?php endif; ?>
          <?php if ($e['criterio']): ?><div><span class="text-muted">Criterio:</span> <?= $h($e['criterio']) ?></div><?php endif; ?>
          <div><span class="text-muted">Resultado:</span> <?= $h(EVIDENCIAS_RESULTADOS[$e['resultado']] ?? $e['resultado']) ?></div>
          <?php if ($e['resumen']): ?><div class="text-muted"><?= nl2br($h(mb_strimwidth((string) $e['resumen'], 0, 400, '…'))) ?></div><?php endif; ?>
        </div>
      <?php endforeach; ?>
      <?php if ($s['estado'] === 'orientacion'): ?><div class="alert alert-warning small mt-2 mb-0">Orientación enviada <?= $f($s['orientada_at']) ?>: <strong><?= $h(TRAYECTORIA_HITOS[$s['orientacion_hito']] ?? '') ?></strong> — <?= $h($s['orientacion_mensaje']) ?></div><?php endif; ?>
      <?php if (in_array($s['estado'], ['enviada', 'orientacion'], true)): ?>
        <div class="d-flex flex-wrap gap-2 mt-2">
          <button type="button" class="btn btn-sm btn-outline-secondary" data-orientar="<?= (int) $s['id'] ?>" data-persona="<?= $h($s['username_cache']) ?>">Orientar para completar un hito</button>
          <?php if ($s['estado'] === 'enviada'): ?>
            <form method="post" onsubmit="return confirm('¿Aceptar a la formación? <?= $cursoFormacion ? 'Se dará acceso al curso de formación.' : 'No hay curso de formación configurado.' ?>');"><?= csrf_field() ?><input type="hidden" name="accion" value="aceptar"><input type="hidden" name="tab" value="solicitudes"><input type="hidden" name="solicitud_id" value="<?= (int) $s['id'] ?>"><button class="btn btn-sm btn-warning">Aceptar a la formación →</button></form>
          <?php endif; ?>
        </div>
      <?php endif; ?>
    </div></div>
  <?php endforeach; ?>
</div>

<div class="tab-pane fade <?= $tab === 'formacion' ? 'show active' : '' ?>" id="t-formacion" role="tabpanel">
  <p class="small text-muted">La formación aparece después de aceptar la solicitud<?= $cursoFormacion ? ' (curso «' . $h($cursoFormacion['titulo']) . '»)' : '' ?>. La acreditación requiere los módulos, la práctica pedida por la persona y todos los criterios en «Logrado». Es una decisión separada de asignar el rol.</p>
  <?php if (!$enFormacion): ?><p class="text-muted small">Aún no hay personas en formación.</p><?php endif; ?>
  <?php foreach ($enFormacion as $s): $fo = trayectoria_formacion($conn, (int) $s['usuario_id']); $rub = json_decode((string) $s['rubrica_json'], true) ?: []; ?>
    <div class="card border-0 shadow-sm mb-3"><div class="card-body">
      <div class="d-flex justify-content-between flex-wrap gap-2 mb-2"><div><?= $persona($s) ?><div class="small text-muted">Aceptada <?= $f($s['aceptada_at']) ?> · Módulos: <?= $fo['hechos'] ?> de <?= count($fo['modulos']) ?></div></div><div><?= $badge($s['estado']) ?></div></div>
      <?php if ($s['practica_nota']): ?><p class="small border-start border-3 ps-2"><strong>Práctica (<?= $f($s['practica_at']) ?>):</strong> <?= nl2br($h($s['practica_nota'])) ?></p><?php endif; ?>
      <form method="post"><?= csrf_field() ?><input type="hidden" name="tab" value="formacion"><input type="hidden" name="solicitud_id" value="<?= (int) $s['id'] ?>">
        <div class="table-responsive"><table class="table table-sm align-middle small mb-2"><thead><tr><th>Rúbrica de práctica observada</th><th style="width:12rem">Valoración</th></tr></thead><tbody>
          <?php foreach (TRAYECTORIA_RUBRICA as $k => [$titulo, $desc]): ?>
            <tr><td><strong><?= $h($titulo) ?></strong><br><span class="text-muted"><?= $h($desc) ?></span></td>
              <td><select class="form-select form-select-sm" name="rubrica[<?= $k ?>]" aria-label="<?= $h($titulo) ?>"><?php foreach (TRAYECTORIA_RUBRICA_VALORES as $v => $t): ?><option value="<?= $v ?>" <?= ($rub[$k] ?? 'por_revisar') === $v ? 'selected' : '' ?>><?= $h($t) ?></option><?php endforeach; ?></select></td></tr>
          <?php endforeach; ?>
        </tbody></table></div>
        <label class="form-label small fw-semibold w-100">Nota de la observación<textarea class="form-control form-control-sm" name="rubrica_nota" rows="2" maxlength="2000"><?= $h($s['rubrica_nota']) ?></textarea></label>
        <div class="d-flex flex-wrap gap-2 mt-2">
          <button class="btn btn-sm btn-outline-secondary" name="accion" value="rubrica">Guardar rúbrica</button>
          <button class="btn btn-sm btn-success" name="accion" value="acreditar" onclick="return confirm('¿Registrar la acreditación? Asignar el rol es un paso aparte.');"<?= $s['estado'] === 'practica' ? '' : ' disabled title="La persona aún no pide la valoración de su práctica"' ?>>Registrar acreditación</button>
        </div>
      </form>
    </div></div>
  <?php endforeach; ?>
</div>

<div class="tab-pane fade <?= $tab === 'asignaciones' ? 'show active' : '' ?>" id="t-asignaciones" role="tabpanel">
  <p class="small text-muted">Una sola función de sistema: <strong>Facilitador(a) Arjuna</strong>. La asignación queda vinculada al curso/evento o grupo que elijas y continúa hasta que la cambies; el fin del evento no la cierra. La distinción principal/de apoyo se acuerda fuera de la plataforma.</p>
  <?php if (!$paraAsignar): ?><p class="text-muted small">Aún no hay personas acreditadas.</p><?php endif; ?>
  <?php foreach ($paraAsignar as $s): $asig = trayectoria_asignacion($conn, $s['asignacion_id'] ? (int) $s['asignacion_id'] : null); $grupos = trayectoria_grupos_de_programa($conn, $s['programa_tipo'], (int) $s['programa_id']); ?>
    <div class="card border-0 shadow-sm mb-3"><div class="card-body">
      <div class="d-flex justify-content-between flex-wrap gap-2 mb-2"><div><?= $persona($s) ?><div class="small text-muted">Acreditada <?= $f($s['acreditada_at']) ?></div></div><div><?= $badge($s['estado']) ?></div></div>
      <?php if ($asig): ?><p class="small mb-2"><strong>Asignación <?= $asig['estado'] === 'vigente' ? 'activa' : 'finalizada' ?>:</strong> <?= $h(ROLES_PROGRAMAS[$asig['tipo']] ?? '') ?> · <?= $h($asig['titulo']) ?> · desde <?= $f($asig['created_at']) ?></p><?php endif; ?>
      <form method="post" class="row g-2 align-items-end"><?= csrf_field() ?><input type="hidden" name="accion" value="asignar"><input type="hidden" name="tab" value="asignaciones"><input type="hidden" name="solicitud_id" value="<?= (int) $s['id'] ?>">
        <div class="col-md-6"><label class="form-label small fw-semibold mb-0" for="alcance-<?= (int) $s['id'] ?>">Curso, evento o grupo</label>
          <select class="form-select form-select-sm" id="alcance-<?= (int) $s['id'] ?>" name="alcance" required>
            <optgroup label="Su programa"><option value="<?= $h($s['programa_tipo'] . ':' . $s['programa_id']) ?>"><?= $h(roles_programa_titulo($conn, $s['programa_tipo'], (int) $s['programa_id'])) ?> (completo)</option>
              <?php foreach ($grupos as $g): ?><option value="grupo:<?= (int) $g['id'] ?>">Grupo · <?= $h($g['nombre']) ?></option><?php endforeach; ?></optgroup>
            <?php foreach (['curso', 'evento', 'grupo'] as $tp): if (empty($todosProgramas[$tp])) continue; ?>
              <optgroup label="Otros · <?= $h(ROLES_PROGRAMAS[$tp]) ?>"><?php foreach ($todosProgramas[$tp] as $p): ?><option value="<?= $h($tp . ':' . $p['id']) ?>"<?= $asig && $asig['tipo'] === $tp && (int) $asig['ref_id'] === (int) $p['id'] ? ' selected' : '' ?>><?= $h($p['nombre']) ?></option><?php endforeach; ?></optgroup>
            <?php endforeach; ?>
          </select></div>
        <div class="col-md-4"><label class="form-label small fw-semibold mb-0" for="motivo-<?= (int) $s['id'] ?>">Motivo</label><input class="form-control form-control-sm" id="motivo-<?= (int) $s['id'] ?>" name="motivo" maxlength="255" placeholder="Asignación desde la trayectoria"></div>
        <div class="col-md-2"><button class="btn btn-sm btn-warning w-100" onclick="return confirm('¿Asignar el rol Facilitador(a) Arjuna con este alcance?');"><?= $asig ? 'Cambiar' : 'Asignar →' ?></button></div>
      </form>
    </div></div>
  <?php endforeach; ?>
</div>

<div class="tab-pane fade <?= $tab === 'config' ? 'show active' : '' ?>" id="t-config" role="tabpanel">
  <div class="card border-0 shadow-sm mb-3"><div class="card-body">
    <h2 class="h6">Curso de formación para facilitadores</h2>
    <p class="small text-muted">Sus lecciones publicadas son los módulos. Al aceptar una solicitud se da acceso a este curso.</p>
    <form method="post" class="d-flex flex-wrap gap-2"><?= csrf_field() ?><input type="hidden" name="accion" value="config"><input type="hidden" name="tab" value="config">
      <select class="form-select form-select-sm w-auto" name="curso_formacion_id" aria-label="Curso de formación"><option value="0">— Sin curso de formación —</option><?php foreach ($cursos as $c): ?><option value="<?= (int) $c['id'] ?>" <?= $cursoFormacion && (int) $cursoFormacion['id'] === (int) $c['id'] ? 'selected' : '' ?>><?= $h($c['titulo']) ?></option><?php endforeach; ?></select>
      <button class="btn btn-sm btn-dark">Guardar</button>
    </form>
  </div></div>
  <div class="card border-0 shadow-sm"><div class="card-body">
    <h2 class="h6">Cursos y eventos que habilitan la trayectoria</h2>
    <p class="small text-muted">Quien tenga acceso verá «Mi trayectoria» en Mi espacio. Los retos obligatorios se marcan en cada lección («Trayectoria de facilitación»). <strong>Reconocimiento automático</strong> (solo eventos): emite el reconocimiento de participación cuando la persona marca hechas todas las sesiones; la asistencia que marca el admin sigue funcionando igual.</p>
    <div class="table-responsive"><table class="table table-sm align-middle small"><thead><tr><th>Curso / evento</th><th>Habilitado</th><th>Reconocimiento automático</th><th>Retos</th><th></th></tr></thead><tbody>
      <?php foreach ($programas as $p): $col = $p['programa_tipo'] === 'evento' ? 'evento_id' : 'curso_id'; $nRetos = (int) $conn->query("SELECT COUNT(*) FROM lecciones WHERE $col=" . (int) $p['programa_id'] . " AND reto_trayectoria<>'no' AND estado_publicacion='publicado'")->fetch_row()[0]; ?>
        <tr><td><?= $h(ROLES_PROGRAMAS[$p['programa_tipo']]) ?> · <?= $h($p['titulo']) ?></td>
          <td colspan="2"><form method="post" class="d-flex flex-wrap gap-3 align-items-center"><?= csrf_field() ?><input type="hidden" name="accion" value="programa"><input type="hidden" name="tab" value="config"><input type="hidden" name="programa" value="<?= $h($p['programa_tipo'] . ':' . $p['programa_id']) ?>">
            <label class="form-check mb-0"><input class="form-check-input" type="checkbox" name="habilitado" value="1" <?= (int) $p['habilitado'] ? 'checked' : '' ?>> <span class="form-check-label">Habilitado</span></label>
            <?php if ($p['programa_tipo'] === 'evento'): ?><label class="form-check mb-0"><input class="form-check-input" type="checkbox" name="reconocimiento_auto" value="1" <?= (int) $p['reconocimiento_auto'] ? 'checked' : '' ?>> <span class="form-check-label">Al marcar todas las sesiones</span></label><?php else: ?><span class="text-muted">Los cursos ya lo emiten al completar todo</span><?php endif; ?>
            <button class="btn btn-sm btn-outline-secondary">Guardar</button></form></td>
          <td><?= $nRetos ?></td>
          <td><a class="btn btn-sm btn-link" href="lecciones.php?<?= $col ?>=<?= (int) $p['programa_id'] ?>">Lecciones</a></td></tr>
      <?php endforeach; ?>
      <?php if (!$programas): ?><tr><td colspan="5" class="text-muted">Ninguno todavía.</td></tr><?php endif; ?>
    </tbody></table></div>
    <form method="post" class="d-flex flex-wrap gap-2 align-items-center"><?= csrf_field() ?><input type="hidden" name="accion" value="programa"><input type="hidden" name="tab" value="config"><input type="hidden" name="habilitado" value="1">
      <select class="form-select form-select-sm w-auto" name="programa" required aria-label="Curso o evento"><option value="">Agregar curso o evento…</option>
        <?php foreach (['evento', 'curso'] as $tp): if (empty($todosProgramas[$tp])) continue; ?><optgroup label="<?= $h(ROLES_PROGRAMAS[$tp]) ?>"><?php foreach ($todosProgramas[$tp] as $p): ?><option value="<?= $h($tp . ':' . $p['id']) ?>"><?= $h($p['nombre']) ?></option><?php endforeach; ?></optgroup><?php endforeach; ?>
      </select>
      <button class="btn btn-sm btn-dark">Habilitar</button>
    </form>
  </div></div>
</div>
</div>

<div class="modal fade" id="orientarModal" tabindex="-1" aria-labelledby="orientarTitulo" aria-hidden="true"><div class="modal-dialog"><form method="post" class="modal-content"><?= csrf_field() ?><input type="hidden" name="accion" value="orientar"><input type="hidden" name="tab" value="solicitudes"><input type="hidden" name="solicitud_id">
  <div class="modal-header"><div><div class="small text-muted">Orientación del admin</div><h2 class="modal-title h5" id="orientarTitulo">Indicar qué falta completar</h2></div><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button></div>
  <div class="modal-body">
    <p class="small text-muted">Señala un hito observable, no una valoración general de la persona. <span data-persona></span></p>
    <label class="form-label small fw-semibold w-100 mb-2">Hito que falta<select class="form-select" name="hito" required><?php foreach (TRAYECTORIA_HITOS as $k => $t): ?><option value="<?= $k ?>"><?= $h($t) ?></option><?php endforeach; ?></select></label>
    <label class="form-label small fw-semibold w-100">Mensaje de orientación<textarea class="form-control" name="mensaje" rows="3" maxlength="2000" required>Revisa el hito indicado y completa la evidencia correspondiente. Si necesitas ayuda, solicita orientación.</textarea></label>
  </div>
  <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button><button class="btn btn-dark">Enviar orientación</button></div>
</form></div></div>
<script>
(function () {
  var m = document.getElementById('orientarModal');
  if (!m) return;
  document.body.appendChild(m);
  document.addEventListener('click', function (e) {
    var b = e.target.closest('[data-orientar]');
    if (!b) return;
    var f = m.querySelector('form');
    f.elements.solicitud_id.value = b.getAttribute('data-orientar');
    m.querySelector('[data-persona]').textContent = 'Para: ' + b.getAttribute('data-persona');
    bootstrap.Modal.getOrCreateInstance(m).show();
  });
})();
</script>
<?php include __DIR__ . '/_footer.php'; ?>
