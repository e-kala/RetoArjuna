<?php
// Panel de mentoría comercial: promotores asignados y su productividad
// comercial (rango, ventas del mes, equipo, cartera). Sin datos pedagógicos.
// Ser su mentor(a) no cambia la red ni las comisiones.
require_once __DIR__ . '/../../backend/roles_arjuna.php';
if (!roles_tiene($conn, $usuarioPerfilId, 'mentor_promotores')) { echo '<div class="alert alert-secondary">Esta sección es para mentores de promotores.</div>'; return; }
$h = static fn($t) => htmlspecialchars((string) $t, ENT_QUOTES);
$lista = roles_mis_promotores($conn, $usuarioPerfilId);
$estadoTxt = ['activo' => 'Activo', 'invitado' => 'Sin aceptar términos', 'suspendido' => 'Suspendido', 'retirado' => 'Retirado', 'bloqueado' => 'Suspendido'];
?>
<h2 class="h4 mb-1">Mentoría de promotores</h2>
<p class="text-muted">Promotores que acompañas en lo comercial. Aquí no se muestran datos de su experiencia educativa.</p>
<?php if (function_exists('red3_on') && red3_on($conn)): $seguidores = red3_seguidores($conn, $usuarioPerfilId); ?>
<div class="card border-0 shadow-sm mb-4" id="mcOrientacion"><div class="card-body">
  <h3 class="h6 mb-1">Registrar orientación básica</h3>
  <p class="small text-muted">Como promotor(a) certificado(a), registra los temas que ya impartiste a otro(a) promotor(a) activo(a). La persona recibe un aviso. Tu propia orientación la registra otro promotor certificado.</p>
  <form method="post" action="dashboard.php?action=mentoria_comercial" data-ajax-form class="row g-2 align-items-end"><?= csrf_field() ?><input type="hidden" name="accion" value="red3_orientacion_registrar">
    <div class="col-md-5"><label class="form-label small fw-semibold" for="mcDestino">Correo, usuario o código del promotor(a)</label><input class="form-control" id="mcDestino" name="destino" list="mcSeguidoresLista" required maxlength="190">
      <datalist id="mcSeguidoresLista"><?php foreach ($seguidores as $x): ?><option value="<?= $h($x['nombre']) ?>"><?php endforeach; ?></datalist></div>
    <div class="col-md-7"><span class="form-label small fw-semibold d-block">Temas impartidos</span>
      <?php foreach (RED3_ORIENTACION as $i => [$titulo]): ?>
      <div class="form-check"><input class="form-check-input" type="checkbox" name="temas[]" value="<?= $i ?>" id="mcTema<?= $i ?>"><label class="form-check-label small" for="mcTema<?= $i ?>"><?= $i + 1 ?>. <?= $h($titulo) ?></label></div>
      <?php endforeach; ?>
    </div>
    <div class="col-12"><button class="btn btn-dark btn-sm">Registrar</button></div>
  </form>
</div></div>
<div class="card border-0 shadow-sm mb-4" id="mcSeguidores"><div class="card-body">
  <h3 class="h6 mb-1">Promotores que te siguen</h3>
  <p class="small text-muted">Relación de aprendizaje voluntaria y no exclusiva: una persona puede seguir a varios promotores y esto no crea patrocinio.</p>
  <?php if (!$seguidores): ?><p class="small text-muted mb-0">Aún nadie te sigue.</p><?php else: ?>
  <div class="table-responsive"><table class="table table-sm align-middle mb-0"><thead><tr><th>Persona</th><th>Orientación básica</th><th>Patrocinio</th></tr></thead><tbody>
  <?php foreach ($seguidores as $x): ?><tr><td><?= $h($x['nombre']) ?></td><td><?= (int) $x['orientacion'] ?>/<?= count(RED3_ORIENTACION) ?></td><td class="small"><?= (int) $x['patrocinador_id'] === $usuarioPerfilId ? 'Tu equipo' : 'Independiente de la mentoría' ?></td></tr><?php endforeach; ?>
  </tbody></table></div>
  <?php endif; ?>
</div></div>
<h3 class="h6">Asignaciones</h3>
<?php endif; ?>
<?php if (!$lista): ?><div class="alert alert-secondary">Aún no tienes promotores asignados.</div><?php else: ?>
<div class="table-responsive"><table class="table align-middle"><thead><tr><th>Promotor(a)</th><th>Estado</th><th>Rango</th><th>Ventas del mes</th><th>Ventas del grupo</th><th>Directos activos</th><th>Clientes</th></tr></thead><tbody>
<?php foreach ($lista as $a): $m = $a['rango']['mes'] ?? null; ?>
  <tr><td class="fw-semibold"><?= $h($a['nombre']) ?><div class="small text-muted">desde <?= $h(date('d/m/Y', strtotime((string) ($a['desde'] ?: $a['created_at'])))) ?></div></td>
    <td class="small"><?= $h($estadoTxt[$a['estado_promotor']] ?? $a['estado_promotor']) ?></td>
    <td><?php if ($a['rango']): ?><span class="badge bg-dark"><?= $h($a['rango']['rango']['nombre']) ?></span><?php endif; ?></td>
    <td>$<?= number_format((float) ($m['personales'] ?? 0), 2) ?></td><td>$<?= number_format((float) ($m['grupo'] ?? 0), 2) ?></td>
    <td><?= (int) ($m['directos_activos'] ?? 0) ?> / <?= (int) ($m['directos'] ?? 0) ?></td><td><?= (int) $a['clientes'] ?></td></tr>
<?php endforeach; ?>
</tbody></table></div>
<?php endif; ?>
