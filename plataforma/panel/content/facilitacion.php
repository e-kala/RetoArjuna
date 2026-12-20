<?php
// Panel de facilitación: SOLO los cursos/eventos/grupos asignados a esta
// persona, con co-facilitadores, participantes y asistencia por fecha.
require_once __DIR__ . '/../../backend/roles_arjuna.php';
if (!roles_tiene($conn, $usuarioPerfilId, 'facilitador')) { echo '<div class="alert alert-secondary">Esta sección es para facilitadores.</div>'; return; }
$h = static fn($t) => htmlspecialchars((string) $t, ENT_QUOTES);
$asig = roles_mis_facilitaciones($conn, $usuarioPerfilId);
$sel = (string) ($_GET['g'] ?? '');
$fecha = roles_fecha($_GET['fecha'] ?? null) ?? date('Y-m-d');
include __DIR__ . '/_roles_flash.php';
?>
<h2 class="h4 mb-1">Facilitación</h2>
<p class="text-muted">Tus grupos y encuentros asignados. Solo ves a las personas de lo que facilitas.</p>
<?php if (!$asig): ?><div class="alert alert-secondary">Aún no tienes grupos asignados.</div><?php return; endif; ?>
<div class="list-group mb-4">
  <?php foreach ($asig as $a): $clave = $a['tipo'] . ':' . $a['ref_id']; ?>
    <a class="list-group-item list-group-item-action <?= $sel === $clave ? 'active' : '' ?>" href="?action=facilitacion&amp;g=<?= $h($clave) ?>">
      <div class="d-flex justify-content-between"><strong><?= $h($a['titulo']) ?></strong><span class="badge bg-light text-dark border"><?= $h(ROLES_PROGRAMAS[$a['tipo']]) ?></span></div>
      <div class="small <?= $sel === $clave ? '' : 'text-muted' ?>"><?= $a['alcance'] ? $h($a['alcance']) . ' · ' : '' ?><?= $a['desde'] ? 'desde ' . $h(date('d/m/Y', strtotime($a['desde']))) : '' ?><?= $a['hasta'] ? ' hasta ' . $h(date('d/m/Y', strtotime($a['hasta']))) : '' ?><?= $a['cofacilitadores'] ? ' · con ' . $h(implode(', ', $a['cofacilitadores'])) : '' ?></div>
    </a>
  <?php endforeach; ?>
</div>
<?php if ($sel !== ''):
  [$tipo, $ref] = array_pad(explode(':', $sel), 2, 0); $ref = (int) $ref;
  if (!roles_facilita($conn, $usuarioPerfilId, $tipo, $ref)) { echo '<div class="alert alert-warning">Ese grupo no está asignado a ti.</div>'; return; }
  $part = roles_participantes($conn, $tipo, $ref); $asis = roles_asistencia_de($conn, $tipo, $ref, $fecha); ?>
  <div class="card border-0 shadow-sm" id="facAsistencia"><div class="card-body">
    <div class="d-flex flex-wrap justify-content-between align-items-end gap-2 mb-3">
      <div><h3 class="h5 mb-0"><?= $h(roles_programa_titulo($conn, $tipo, $ref)) ?></h3><div class="small text-muted"><?= count($part) ?> participante<?= count($part) === 1 ? '' : 's' ?></div></div>
      <form method="get" class="d-flex gap-1"><input type="hidden" name="action" value="facilitacion"><input type="hidden" name="g" value="<?= $h($sel) ?>"><input type="date" class="form-control form-control-sm" name="fecha" value="<?= $h($fecha) ?>" aria-label="Fecha del encuentro"><button class="btn btn-sm btn-outline-secondary">Ver fecha</button></form>
    </div>
    <?php if (!$part): ?><p class="small text-muted mb-0">Aún no hay participantes.</p><?php else: ?>
    <form method="post" data-ajax-form><?= csrf_field() ?><input type="hidden" name="accion" value="rol_asistencia"><input type="hidden" name="tipo" value="<?= $h($tipo) ?>"><input type="hidden" name="ref_id" value="<?= $ref ?>"><input type="hidden" name="fecha" value="<?= $h($fecha) ?>">
      <div class="table-responsive"><table class="table table-sm align-middle"><thead><tr><th>Asistió el <?= $h(date('d/m/Y', strtotime($fecha))) ?></th><th>Persona</th></tr></thead><tbody>
        <?php foreach ($part as $p): ?><tr><td style="width:120px"><input class="form-check-input" type="checkbox" name="presente[]" value="<?= (int) $p['id'] ?>" id="asis<?= (int) $p['id'] ?>" <?= !empty($asis[(int) $p['id']]) ? 'checked' : '' ?>></td><td><label for="asis<?= (int) $p['id'] ?>"><?= $h($p['username_cache']) ?></label></td></tr><?php endforeach; ?>
      </tbody></table></div>
      <button class="btn btn-dark">Guardar asistencia</button>
    </form>
    <?php endif; ?>
  </div></div>
<?php endif; ?>

<?php
// Trayectoria de facilitación: Líneas de meta públicas en retos de mis programas que nadie ha corroborado.
require_once __DIR__ . '/../../backend/trayectoria_facilitacion.php';
$porCorroborar = [];
try { $porCorroborar = trayectoria_por_corroborar($conn, $usuarioPerfilId); } catch (Throwable $e) { error_log('facilitacion por corroborar: ' . $e->getMessage()); }
if ($porCorroborar): ?>
  <div class="card border-0 shadow-sm mt-4" id="lineasPorCorroborar"><div class="card-body">
    <h3 class="h5 mb-1">Líneas de meta por corroborar</h3>
    <p class="small text-muted">Publicaciones públicas en lecciones marcadas como reto. Ábrela y, si es pertinente y muestra el hito, usa «Proponer como evidencia» con resultado Logrado: así cuenta para el reconocimiento de cumplimiento y la trayectoria de facilitación.</p>
    <ul class="list-unstyled small mb-0">
      <?php foreach ($porCorroborar as $pc): ?>
        <li class="border-bottom py-1"><strong><?= htmlspecialchars($pc['autora']) ?></strong> · <?= htmlspecialchars($pc['leccion_titulo']) ?> <span class="text-muted">· <?= htmlspecialchars($pc['programa']) ?></span> · <a href="<?= htmlspecialchars($pc['url']) ?>">Abrir publicación ↗</a></li>
      <?php endforeach; ?>
    </ul>
  </div></div>
<?php endif; ?>

<?php include __DIR__ . '/_evidencias_compartidas.php'; ?>
