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
