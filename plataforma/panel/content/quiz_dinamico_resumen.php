<?php
require_once __DIR__ . '/../../backend/quiz_dinamico.php';
require_once __DIR__ . '/../../backend/wizard_procesos.php';
// Mi proceso consulta columnas nuevas (pregunta_para_que_id, proceso_id): se
// aseguran aquí por si nadie ha abierto todavía un Wizard tras el despliegue.
quiz_dinamico_asegurar_esquema($conn);
$usuarioPerfilId = (int) $_SESSION['usuario_perfil_id'];
$misSesionesQuiz = quiz_dinamico_sesiones_usuario($conn, $usuarioPerfilId, 30);
$sesionDetalleQuiz = (int) ($_GET['sesion'] ?? 0) ? quiz_dinamico_sesion_detalle($conn, (int) $_GET['sesion'], $usuarioPerfilId) : [];
$perfilWizard = quiz_dinamico_perfil_usuario($conn, $usuarioPerfilId);
$vistaMiProcesoPrincipal = !$sesionDetalleQuiz && empty($_GET['cambio']) && trim((string) ($_GET['area'] ?? '')) === '';
?>
<?php if (($_GET['wizard'] ?? '') === 'guardado'): ?>
  <div class="alert alert-success alert-dismissible fade show" role="alert"><i class="bi bi-check-circle" aria-hidden="true"></i> Tu avance en el Wizard quedó guardado. Cuando vuelvas a abrirlo, sigues en la pregunta donde te quedaste.<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Cerrar"></button></div>
<?php endif; ?>
<?php if ($sesionDetalleQuiz): ?>
  <div class="card border-0 shadow-sm p-4 mb-4">
    <div class="d-flex justify-content-between align-items-start mb-2">
      <h2 class="h5 mb-0"><?= htmlspecialchars($sesionDetalleQuiz['quiz_titulo']) ?></h2>
      <a href="?action=mis_quizzes#mpMisWizards" class="btn btn-sm btn-outline-secondary">← Mis Wizards</a>
    </div>
    <p class="text-muted small">
      <?= htmlspecialchars(date('d/m/Y H:i', strtotime($sesionDetalleQuiz['iniciada_at']))) ?>
      — <span class="badge <?= $sesionDetalleQuiz['estado'] === 'completada' ? 'bg-success' : 'bg-secondary' ?>"><?= htmlspecialchars($sesionDetalleQuiz['estado']) ?></span>
    </p>
    <?php if (!empty($sesionDetalleQuiz['para_que_guardado']) && ($cambioSesion = quiz_dinamico_cambio_propio($conn, $usuarioPerfilId, (int) $sesionDetalleQuiz['proceso_id']))): ?>
      <p class="small">Para qué vinculado a <a href="?action=mis_quizzes&amp;cambio=<?= (int) $cambioSesion['id'] ?>#mpParaQue"><?= htmlspecialchars($cambioSesion['cambio']) ?></a>.</p>
    <?php endif; ?>
    <?php if(!empty($sesionDetalleQuiz['ia_resumen'])):?><div class="alert alert-primary"><strong>Resumen:</strong><br><?=nl2br(htmlspecialchars((string)$sesionDetalleQuiz['ia_resumen']))?></div><?php endif;?>
    <div class="list-group">
      <?php foreach ($sesionDetalleQuiz['respuestas'] as $r): ?>
        <div class="list-group-item">
          <div class="fw-semibold"><?= htmlspecialchars($r['pregunta_enunciado']) ?></div>
          <div class="text-muted"><?= htmlspecialchars($r['opcion_texto'] ?? $r['texto_respuesta'] ?? '') ?></div>
          <?php if(!empty($r['texto_reformulado']) && $r['texto_reformulado']!==($r['opcion_texto']??$r['texto_respuesta']??'')):?><div class="small mt-2"><span class="badge text-bg-light border me-1">Clarificada por IA</span><?=htmlspecialchars($r['texto_reformulado'])?></div><?php endif;?>
        </div>
      <?php endforeach; ?>
      <?php if (!$sesionDetalleQuiz['respuestas']): ?>
        <div class="list-group-item text-muted">Esta sesión no tiene respuestas registradas.</div>
      <?php endif; ?>
    </div>
  </div>
<?php else: ?>
<?php include __DIR__ . '/_mi_proceso.php'; ?>
<?php if ($vistaMiProcesoPrincipal): ?>
<section class="mt-5 pt-4 border-top" id="mpMisWizards" style="scroll-margin-top:7rem">
  <h2 class="h5 fw-bold mb-3">Mis Wizards</h2>
<?php if ($perfilWizard): ?>
  <div class="card border-0 shadow-sm p-4 mb-4">
    <div class="small text-uppercase fw-semibold text-primary mb-1">Mi perfil de aprendizaje</div>
    <p><?=nl2br(htmlspecialchars((string)($perfilWizard['resumen']??'')))?></p>
    <div class="row g-3">
      <?php foreach ([['logros','Logros y avances'],['motivaciones','Lo que me ha funcionado'],['enfoques','Siguientes enfoques']] as [$clave,$titulo]): if(empty($perfilWizard[$clave])) continue; ?>
        <div class="col-md-4"><h2 class="h6"><?=htmlspecialchars($titulo)?></h2><ul class="small mb-0"><?php foreach($perfilWizard[$clave] as $item):?><li><?=htmlspecialchars((string)$item)?></li><?php endforeach;?></ul></div>
      <?php endforeach;?>
    </div>
    <?php if(!empty($perfilWizard['preguntas'])):?><div class="mt-3"><h2 class="h6">Preguntas sugeridas para ti</h2><ul class="small mb-0"><?php foreach($perfilWizard['preguntas'] as $item):?><li><?=htmlspecialchars((string)$item)?></li><?php endforeach;?></ul></div><?php endif;?>
    <div class="form-text mt-3">Este resumen se actualiza al finalizar Wizards con IA y se reutilizará para personalizar próximos ejercicios y cursos.</div>
  </div>
<?php endif; ?>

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
      <p class="text-muted">Aún no has realizado ningún Wizard.</p>
    <?php endif; ?>
  </div>
</section>
<?php endif; ?>
<?php endif; ?>
