<?php
// Panel de mentoría Arjuna: SOLO participantes asignados (como principal o
// suplente). El avance y el seguimiento requieren el consentimiento del
// participante. Las notas son privadas (mentor(a) y administración).
require_once __DIR__ . '/../../backend/roles_arjuna.php';
if (!roles_tiene($conn, $usuarioPerfilId, 'mentor')) { echo '<div class="alert alert-secondary">Esta sección es para mentores.</div>'; return; }
$h = static fn($t) => htmlspecialchars((string) $t, ENT_QUOTES);
$lista = roles_mis_mentoreados($conn, $usuarioPerfilId);
include __DIR__ . '/_roles_flash.php';
?>
<h2 class="h4 mb-1">Mentoría</h2>
<p class="text-muted">Participantes que acompañas. Ves su avance solo si aceptaron el acompañamiento; nunca sus notas de práctica privadas.</p>
<?php if (!$lista): ?><div class="alert alert-secondary">Aún no tienes participantes asignados.</div><?php endif; ?>
<div class="row g-3">
<?php foreach ($lista as $a): ?>
  <div class="col-lg-6"><div class="card border-0 shadow-sm h-100"><div class="card-body">
    <div class="d-flex justify-content-between gap-2"><div><div class="fw-semibold"><?= $h($a['participante']) ?></div><div class="small text-muted"><?= $h(ROLES_PROGRAMAS[$a['programa_tipo']]) ?> · <?= $h($a['programa']) ?></div></div>
      <span class="badge <?= $a['papel'] === 'principal' ? 'bg-dark' : 'bg-light text-dark border' ?> align-self-start"><?= $a['papel'] === 'principal' ? 'Principal' : 'Suplente' ?></span></div>
    <?php if ($a['consentimiento'] === 'aceptado'): ?>
      <div class="small mt-2"><i class="bi bi-graph-up"></i> <?= $h($a['avance']) ?></div>
      <?php foreach ($a['notas'] as $n): ?><div class="border-start border-3 ps-2 mt-2 small"><div class="text-muted"><?= $h(date('d/m/Y', strtotime((string) $n['created_at']))) ?> · <?= $h($n['autor']) ?><?= $n['proximo_contacto'] ? ' · próximo contacto ' . $h(date('d/m/Y', strtotime($n['proximo_contacto']))) : '' ?></div><?= nl2br($h($n['nota'])) ?></div><?php endforeach; ?>
      <form method="post" data-ajax-form class="mt-3"><?= csrf_field() ?><input type="hidden" name="accion" value="rol_nota"><input type="hidden" name="asignacion_id" value="<?= (int) $a['id'] ?>">
        <textarea class="form-control form-control-sm mb-2" name="nota" rows="2" placeholder="Seguimiento (privado)" required aria-label="Nota de seguimiento"></textarea>
        <div class="d-flex gap-2"><input type="date" class="form-control form-control-sm" name="proximo_contacto" aria-label="Próximo contacto"><button class="btn btn-sm btn-dark text-nowrap">Guardar</button></div>
      </form>
    <?php elseif ($a['consentimiento'] === 'pendiente'): ?>
      <div class="small text-muted mt-2">Esperando que acepte el acompañamiento.</div>
    <?php else: ?>
      <div class="small text-muted mt-2">Prefirió no compartir su avance. Coordina con administración si hace falta un cambio.</div>
    <?php endif; ?>
  </div></div></div>
<?php endforeach; ?>
</div>

<?php include __DIR__ . '/_evidencias_compartidas.php'; ?>
