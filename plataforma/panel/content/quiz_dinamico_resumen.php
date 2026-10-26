<?php
require_once __DIR__ . '/../../backend/quiz_dinamico.php';
$usuarioPerfilId = (int) $_SESSION['usuario_perfil_id'];
$misSesionesQuiz = quiz_dinamico_sesiones_usuario($conn, $usuarioPerfilId, 30);
$sesionDetalleQuiz = (int) ($_GET['sesion'] ?? 0) ? quiz_dinamico_sesion_detalle($conn, (int) $_GET['sesion'], $usuarioPerfilId) : [];
?>
<div class="d-flex align-items-center justify-content-between mb-4">
  <h1 class="h3 fw-bold mb-0">Mis quizzes</h1>
</div>

<?php if ($sesionDetalleQuiz): ?>
  <div class="card border-0 shadow-sm p-4 mb-4">
    <div class="d-flex justify-content-between align-items-start mb-2">
      <h2 class="h5 mb-0"><?= htmlspecialchars($sesionDetalleQuiz['quiz_titulo']) ?></h2>
      <a href="?action=mis_quizzes" class="btn btn-sm btn-outline-secondary">← Volver al listado</a>
    </div>
    <p class="text-muted small">
      <?= htmlspecialchars(date('d/m/Y H:i', strtotime($sesionDetalleQuiz['iniciada_at']))) ?>
      — <span class="badge <?= $sesionDetalleQuiz['estado'] === 'completada' ? 'bg-success' : 'bg-secondary' ?>"><?= htmlspecialchars($sesionDetalleQuiz['estado']) ?></span>
    </p>
    <div class="list-group">
      <?php foreach ($sesionDetalleQuiz['respuestas'] as $r): ?>
        <div class="list-group-item">
          <div class="fw-semibold"><?= htmlspecialchars($r['pregunta_enunciado']) ?></div>
          <div class="text-muted"><?= htmlspecialchars($r['opcion_texto'] ?? $r['texto_respuesta'] ?? '') ?></div>
        </div>
      <?php endforeach; ?>
      <?php if (!$sesionDetalleQuiz['respuestas']): ?>
        <div class="list-group-item text-muted">Esta sesión no tiene respuestas registradas.</div>
      <?php endif; ?>
    </div>
  </div>
<?php else: ?>
  <div class="list-group">
    <?php foreach ($misSesionesQuiz as $s): ?>
      <a href="?action=mis_quizzes&sesion=<?= (int) $s['id'] ?>" class="list-group-item list-group-item-action d-flex justify-content-between align-items-center">
        <div>
          <div class="fw-semibold"><?= htmlspecialchars($s['quiz_titulo']) ?></div>
          <div class="small text-muted"><?= htmlspecialchars(date('d/m/Y H:i', strtotime($s['iniciada_at']))) ?></div>
        </div>
        <span class="badge <?= $s['estado'] === 'completada' ? 'bg-success' : 'bg-secondary' ?>"><?= htmlspecialchars($s['estado']) ?></span>
      </a>
    <?php endforeach; ?>
    <?php if (!$misSesionesQuiz): ?>
      <p class="text-muted">Aún no has hecho ningún quiz.</p>
    <?php endif; ?>
  </div>
<?php endif; ?>
