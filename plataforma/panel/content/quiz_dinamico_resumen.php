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
$vistaMiProcesoPrincipal = !$sesionDetalleQuiz && empty($_GET['cambio']) && trim((string) ($_GET['area'] ?? '')) === '' && ($_GET['vista'] ?? '') !== 'calendario';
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
    <?php elseif (!empty($sesionDetalleQuiz['usa_cambio']) && empty($sesionDetalleQuiz['proceso_id']) && $sesionDetalleQuiz['estado'] === 'completada'): ?>
      <p class="alert alert-secondary">Este recorrido se completó sin vincularlo a un cambio. Tus respuestas siguen aquí. <a href="?action=mis_quizzes">Abre un cambio en Mi proceso</a> para trabajar su para qué.</p>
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
<?php if ($vistaMiProcesoPrincipal):
  $wzH = static fn($t) => htmlspecialchars((string) $t, ENT_QUOTES, 'UTF-8');
  $wzCompletadas = array_values(array_filter($misSesionesQuiz, static fn($s) => $s['estado'] === 'completada'));
  /** Tarjeta de evidencia de un recorrido (pestañas Mis Wizards y Experiencias). */
  $wzTarjeta = static function (array $s) use ($wzH, $mpPorId): string {
      $completada = $s['estado'] === 'completada';
      $fecha = $completada && !empty($s['completada_at']) ? $s['completada_at'] : $s['iniciada_at'];
      $urlWizard = BASE_URL . '/index.php?action=quiz_dinamico&id=' . (int) $s['quiz_id'] . ($s['proceso_id'] ? '&cambio=' . (int) $s['proceso_id'] : '');
      $cambio = $s['proceso_id'] && isset($mpPorId[(int) $s['proceso_id']]) ? $mpPorId[(int) $s['proceso_id']] : null;
      $html = '<article class="pf-mp-evid" data-wizard-estado="' . $wzH($s['estado']) . '">'
          . '<div class="d-flex justify-content-between align-items-center gap-2 flex-wrap">'
          . '<span class="pf-mp-evid-tipo' . ($completada ? '' : ' en-curso') . '">' . ($completada ? 'Evidencia de Wizard' : 'Recorrido en progreso') . '</span>'
          . '<time class="small text-muted" datetime="' . $wzH($fecha) . '">' . $wzH(wizard_procesos_fecha_hora($fecha)) . '</time></div>'
          . '<h3>' . $wzH($s['quiz_titulo']) . '</h3>'
          . '<div class="pf-mp-evid-meta">'
          . '<span>Relacionada con: ' . ($cambio ? '<a class="text-reset" href="?action=mis_quizzes&amp;cambio=' . (int) $cambio['id'] . '">' . $wzH($cambio['cambio']) . '</a>' : 'sin cambio asociado') . '</span>'
          . '<span>Origen: ' . ($completada ? 'Wizard completado' : 'Wizard sin terminar') . '</span></div>'
          . '<div class="d-flex flex-wrap gap-3">'
          . '<a class="pf-mp-liga" href="?action=mis_quizzes&amp;sesion=' . (int) $s['id'] . '">Ver recorrido ↗</a>';
      if ($s['quiz_estado'] === 'publicado') {
          $html .= '<a class="pf-mp-liga" href="' . $wzH($urlWizard . ($completada ? '' : '&sesion=' . (int) $s['id'])) . '">' . ($completada ? 'Hacer otro recorrido ↗' : 'Continuar ↗') . '</a>';
      }
      return $html . '</div></article>';
  };
?>
<section class="pf-mp" id="mpMisWizards" role="tabpanel" aria-labelledby="mpTabBtnWizards" hidden style="scroll-margin-top:7rem">
  <div class="mb-3">
    <div class="pf-mp-kicker">Recorridos y registros</div>
    <h2 class="pf-mp-h2">Mis Wizards</h2>
    <p class="pf-mp-desc">Consulta tus recorridos, sus resultados y desde dónde los continúas.</p>
  </div>
  <?php if ($perfilWizard && trim((string) ($perfilWizard['resumen'] ?? '')) !== ''): ?>
    <div class="pf-mp-evid d-flex flex-wrap justify-content-between align-items-center gap-3 mb-3">
      <div style="min-width:0;flex:1 1 20rem">
        <div class="pf-mp-kicker">Perfil de aprendizaje</div>
        <p class="text-muted mt-1 mb-1"><?= $wzH(mb_strimwidth(trim((string) $perfilWizard['resumen']), 0, 260, '…')) ?></p>
        <small class="text-muted">Resumen generado a partir de tus recorridos con Wizard.</small>
      </div>
      <a class="pf-mp-liga" href="#mpAprendizajes">Ver resumen completo ↗</a>
    </div>
  <?php endif; ?>
  <?php if ($misSesionesQuiz): ?>
    <div class="d-flex flex-wrap gap-2 mb-3" role="group" aria-label="Filtrar recorridos por estado" id="mpWizardChips">
      <button type="button" class="pf-mp-chip" data-wz-filtro="" aria-pressed="true">Todos</button>
      <button type="button" class="pf-mp-chip" data-wz-filtro="en_progreso" aria-pressed="false">En progreso</button>
      <button type="button" class="pf-mp-chip" data-wz-filtro="completada" aria-pressed="false">Completados</button>
    </div>
    <p class="small text-muted" id="mpWizardSinResultados" hidden aria-live="polite">No hay recorridos con ese estado.</p>
  <?php endif; ?>
  <div class="d-grid gap-2" id="mpWizardLista">
    <?php foreach ($misSesionesQuiz as $s) echo $wzTarjeta($s); ?>
    <?php if (!$misSesionesQuiz): ?><div class="pf-mp-nota text-muted">Aún no has realizado ningún Wizard. Cuando hagas uno, aquí verás su recorrido y podrás continuarlo.</div><?php endif; ?>
  </div>
</section>

<section class="pf-mp" id="mpAprendizajes" role="tabpanel" aria-labelledby="mpTabBtnAprendizajes" hidden style="scroll-margin-top:7rem">
  <div class="mb-3">
    <div class="pf-mp-kicker">Evidencias personales</div>
    <h2 class="pf-mp-h2">Experiencias y aprendizajes</h2>
    <p class="pf-mp-desc">Reúne lo que has aprendido en tus recorridos. Cada evidencia conserva su origen y puede relacionarse o no con un cambio.</p>
  </div>
  <?php if ($perfilWizard && $wzCompletadas): ?>
    <div class="d-flex flex-wrap gap-2 mb-3" role="group" aria-label="Filtrar evidencias" id="mpEvidChips">
      <button type="button" class="pf-mp-chip" data-ev-filtro="" aria-pressed="true">Todas</button>
      <button type="button" class="pf-mp-chip" data-ev-filtro="resumen" aria-pressed="false">Resumen de aprendizaje</button>
      <button type="button" class="pf-mp-chip" data-ev-filtro="wizard" aria-pressed="false">Evidencias de Wizards</button>
    </div>
  <?php endif; ?>
  <div class="d-grid gap-2" id="mpEvidLista">
  <?php if ($perfilWizard): ?>
    <article class="pf-mp-evid" data-ev-tipo="resumen">
      <span class="pf-mp-evid-tipo">Resumen de aprendizaje</span>
      <p class="mt-2 mb-2"><?= nl2br($wzH((string) ($perfilWizard['resumen'] ?? ''))) ?></p>
      <div class="row g-3">
        <?php foreach ([['logros','Logros y avances'],['motivaciones','Lo que me ha funcionado'],['enfoques','Siguientes enfoques']] as [$clave,$titulo]): if (empty($perfilWizard[$clave])) continue; ?>
          <div class="col-md-4"><h3 class="h6 mt-0"><?= $wzH($titulo) ?></h3><ul class="small mb-0"><?php foreach ($perfilWizard[$clave] as $item): ?><li><?= $wzH((string) $item) ?></li><?php endforeach; ?></ul></div>
        <?php endforeach; ?>
      </div>
      <?php if (!empty($perfilWizard['preguntas'])): ?><div class="mt-3"><h3 class="h6 mt-0">Preguntas sugeridas para ti</h3><ul class="small mb-0"><?php foreach ($perfilWizard['preguntas'] as $item): ?><li><?= $wzH((string) $item) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
      <div class="pf-mp-evid-meta mb-0"><span>Origen: perfil acumulado de tus Wizards con IA</span></div>
    </article>
  <?php endif; ?>
  <?php foreach ($wzCompletadas as $s): ?><div data-ev-tipo="wizard"><?= $wzTarjeta($s) ?></div><?php endforeach; ?>
  <?php if (!$perfilWizard && !$wzCompletadas): ?><div class="pf-mp-nota text-muted">Todavía no hay evidencias. Aparecerán cuando completes un Wizard.</div><?php endif; ?>
  </div>
</section>
<script>
(function () {
  // Chips de filtro: Mis Wizards (por estado) y Experiencias (por tipo).
  function chips(grupoId, atributo, selector, vacioId) {
    var grupo = document.getElementById(grupoId);
    if (!grupo) return;
    grupo.addEventListener('click', function (e) {
      var b = e.target.closest('button'); if (!b) return;
      var valor = b.getAttribute(atributo);
      grupo.querySelectorAll('button').forEach(function (x) { x.setAttribute('aria-pressed', x === b ? 'true' : 'false'); });
      var visibles = 0;
      document.querySelectorAll(selector).forEach(function (el) {
        var tipo = el.dataset.wizardEstado || el.dataset.evTipo;
        el.hidden = Boolean(valor && tipo !== valor);
        if (!el.hidden) visibles++;
      });
      var vacio = vacioId && document.getElementById(vacioId);
      if (vacio) vacio.hidden = visibles > 0;
    });
  }
  chips('mpWizardChips', 'data-wz-filtro', '#mpWizardLista > [data-wizard-estado]', 'mpWizardSinResultados');
  chips('mpEvidChips', 'data-ev-filtro', '#mpEvidLista > [data-ev-tipo]', null);
})();
</script>
<?php endif; ?>
<?php endif; ?>
