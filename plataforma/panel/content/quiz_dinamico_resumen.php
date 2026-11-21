<?php
require_once __DIR__ . '/../../backend/quiz_dinamico.php';
require_once __DIR__ . '/../../backend/wizard_procesos.php';
$usuarioPerfilId = (int) $_SESSION['usuario_perfil_id'];
$misSesionesQuiz = quiz_dinamico_sesiones_usuario($conn, $usuarioPerfilId, 30);
$sesionDetalleQuiz = (int) ($_GET['sesion'] ?? 0) ? quiz_dinamico_sesion_detalle($conn, (int) $_GET['sesion'], $usuarioPerfilId) : [];
$perfilWizard = quiz_dinamico_perfil_usuario($conn, $usuarioPerfilId);
$procesosWizard = wizard_procesos_usuario($conn, $usuarioPerfilId);
?>
<div class="d-flex align-items-center justify-content-between mb-4">
  <h1 class="h3 fw-bold mb-0">Mis Wizards</h1>
</div>

<section class="card border-0 shadow-sm p-3 p-md-4 mb-4" id="misProcesosCambio">
  <div class="d-flex flex-wrap align-items-start justify-content-between gap-3 mb-3">
    <div>
      <div class="small text-uppercase fw-semibold text-primary mb-1">Mi proceso personal</div>
      <h2 class="h4 mb-1">Cambios en los que estoy trabajando</h2>
      <p class="text-muted mb-0">Reúne áreas, cambios y acciones de tus distintos Wizards en un solo lugar.</p>
    </div>
    <button class="btn btn-sm btn-outline-primary" type="button" data-bs-toggle="collapse" data-bs-target="#nuevoProcesoWizard">+ Añadir cambio</button>
  </div>

  <div class="collapse mb-4" id="nuevoProcesoWizard">
    <form class="pf-wizard-registro-form border rounded-3 p-3 bg-light" data-operacion="crear_proceso">
      <div class="row g-3">
        <div class="col-md-4"><label class="form-label">Área de mi vida</label><input class="form-control" name="area" required placeholder="Ej. Trabajo, familia, salud"></div>
        <div class="col-md-8"><label class="form-label">Cambio específico</label><input class="form-control" name="cambio" required placeholder="¿Qué quieres poner en marcha o transformar?"></div>
        <div class="col-12"><label class="form-label">Motivación <span class="text-muted">(opcional)</span></label><textarea class="form-control" name="motivacion" rows="2" placeholder="¿Por qué es importante para ti?"></textarea></div>
      </div>
      <button class="btn btn-primary btn-sm mt-3" type="submit">Guardar cambio</button>
    </form>
  </div>

  <?php if (!$procesosWizard): ?>
    <div class="alert alert-light border mb-0">Cuando un Wizard identifique con claridad un área, un cambio y acciones, aparecerán aquí para que las confirmes. También puedes registrar un cambio manualmente.</div>
  <?php endif; ?>

  <div class="d-grid gap-3">
    <?php foreach ($procesosWizard as $proceso):
      $estadoProceso = ['activo'=>'Activo','pausado'=>'En pausa','completado'=>'Completado','archivado'=>'Archivado'][$proceso['estado']] ?? $proceso['estado'];
    ?>
      <article class="border rounded-4 p-3 p-md-4" id="proceso-<?= (int) $proceso['id'] ?>" style="scroll-margin-top:7rem">
        <div class="d-flex flex-wrap justify-content-between align-items-start gap-2">
          <div>
            <span class="badge text-bg-light border mb-2"><?=htmlspecialchars($proceso['area'])?></span>
            <?php if (empty($proceso['confirmado_at'])): ?><span class="badge text-bg-warning mb-2">Por confirmar</span><?php endif; ?>
            <h3 class="h5 mb-1"><?=htmlspecialchars($proceso['cambio'])?></h3>
            <?php if(trim((string)$proceso['motivacion'])!==''):?><p class="text-muted mb-2"><?=nl2br(htmlspecialchars($proceso['motivacion']))?></p><?php endif;?>
            <?php if(!empty($proceso['fuentes'])):?><div class="small text-muted">Origen: <?php foreach($proceso['fuentes'] as $indice=>$fuente):?><?=$indice?', ':''?><a href="?action=mis_quizzes&amp;sesion=<?=(int)$fuente['sesion_id']?>"><?=htmlspecialchars($fuente['wizard_titulo'])?></a><?php endforeach;?></div><?php endif;?>
          </div>
          <span class="badge <?= $proceso['estado']==='completado'?'text-bg-success':($proceso['estado']==='pausado'?'text-bg-secondary':'text-bg-primary') ?>"><?=htmlspecialchars($estadoProceso)?></span>
        </div>

        <div class="mt-3">
          <div class="fw-semibold mb-2">Acciones específicas</div>
          <?php if (!$proceso['acciones']): ?><p class="small text-muted">Todavía no hay acciones registradas.</p><?php endif; ?>
          <div class="d-grid gap-2">
            <?php foreach ($proceso['acciones'] as $accion):
              $estadoAccion = ['pendiente'=>'Pendiente','en_progreso'=>'En curso','realizada'=>'Realizada','descartada'=>'Descartada'][$accion['estado']] ?? $accion['estado'];
              $efectividadAccion = ['sin_evaluar'=>'Aún no evaluada','efectiva'=>'Sí, efectiva','parcial'=>'Parcialmente','no_efectiva'=>'No fue efectiva'][$accion['efectividad']] ?? $accion['efectividad'];
              $badgeEstadoAccion = ['realizada'=>'text-bg-success','descartada'=>'text-bg-secondary','en_progreso'=>'text-bg-primary'][$accion['estado']] ?? 'text-bg-light border';
            ?>
              <div class="pf-wizard-accion border rounded-3 p-3">
                <div class="pf-wizard-accion-vista d-flex flex-wrap justify-content-between align-items-start gap-2">
                  <div>
                    <div><?=htmlspecialchars($accion['descripcion'])?></div>
                    <div class="small text-muted mt-1">
                      <span class="badge <?=$badgeEstadoAccion?>"><?=htmlspecialchars($estadoAccion)?></span>
                      <?php if($accion['efectividad']!=='sin_evaluar'):?><span class="ms-1"><?=htmlspecialchars($efectividadAccion)?></span><?php endif;?>
                    </div>
                  </div>
                  <button type="button" class="btn btn-sm btn-outline-secondary flex-shrink-0 pf-wizard-accion-editar-btn">Editar</button>
                </div>
                <form class="pf-wizard-registro-form pf-wizard-accion-form d-none mt-2" data-operacion="actualizar_accion">
                  <input type="hidden" name="accion_id" value="<?=(int)$accion['id']?>">
                  <div class="row g-2 align-items-end">
                    <div class="col-12 col-lg-5"><label class="form-label small">Acción</label><input class="form-control form-control-sm" name="descripcion" value="<?=htmlspecialchars($accion['descripcion'])?>" required></div>
                    <div class="col-6 col-lg-3"><label class="form-label small">Estado</label><select class="form-select form-select-sm" name="estado"><?php foreach(['pendiente'=>'Pendiente','en_progreso'=>'En curso','realizada'=>'Realizada','descartada'=>'Descartada'] as $valor=>$texto):?><option value="<?=$valor?>" <?=$accion['estado']===$valor?'selected':''?>><?=$texto?></option><?php endforeach;?></select></div>
                    <div class="col-6 col-lg-4"><label class="form-label small">¿Fue efectiva?</label><select class="form-select form-select-sm" name="efectividad"><?php foreach(['sin_evaluar'=>'Aún no evaluada','efectiva'=>'Sí, efectiva','parcial'=>'Parcialmente','no_efectiva'=>'No fue efectiva'] as $valor=>$texto):?><option value="<?=$valor?>" <?=$accion['efectividad']===$valor?'selected':''?>><?=$texto?></option><?php endforeach;?></select></div>
                    <div class="col-12 d-flex gap-2 justify-content-end">
                      <button class="btn btn-outline-secondary btn-sm pf-wizard-accion-cancelar-btn" type="button">Cancelar</button>
                      <button class="btn btn-primary btn-sm" type="submit">Guardar</button>
                    </div>
                  </div>
                </form>
              </div>
            <?php endforeach; ?>
          </div>
          <form class="pf-wizard-registro-form d-flex gap-2 mt-2" data-operacion="crear_accion">
            <input type="hidden" name="proceso_id" value="<?=(int)$proceso['id']?>">
            <input class="form-control form-control-sm" name="descripcion" required placeholder="Añadir una siguiente acción concreta">
            <button class="btn btn-outline-primary btn-sm flex-shrink-0" type="submit">Añadir</button>
          </form>
        </div>

        <details class="mt-3">
          <summary class="small text-primary" style="cursor:pointer">Editar área, cambio o estado</summary>
          <form class="pf-wizard-registro-form mt-3" data-operacion="actualizar_proceso">
            <input type="hidden" name="proceso_id" value="<?=(int)$proceso['id']?>">
            <div class="row g-2">
              <div class="col-md-3"><input class="form-control form-control-sm" name="area" value="<?=htmlspecialchars($proceso['area'])?>" required aria-label="Área"></div>
              <div class="col-md-5"><input class="form-control form-control-sm" name="cambio" value="<?=htmlspecialchars($proceso['cambio'])?>" required aria-label="Cambio"></div>
              <div class="col-md-2"><select class="form-select form-select-sm" name="estado"><?php foreach(['activo'=>'Activo','pausado'=>'En pausa','completado'=>'Completado','archivado'=>'Archivar'] as $valor=>$texto):?><option value="<?=$valor?>" <?=$proceso['estado']===$valor?'selected':''?>><?=$texto?></option><?php endforeach;?></select></div>
              <div class="col-md-2"><button class="btn btn-outline-primary btn-sm w-100" type="submit">Guardar</button></div>
              <div class="col-12"><textarea class="form-control form-control-sm" name="motivacion" rows="2" placeholder="Motivación"><?=htmlspecialchars((string)$proceso['motivacion'])?></textarea></div>
            </div>
          </form>
        </details>
      </article>
    <?php endforeach; ?>
  </div>
  <p class="form-text mt-3 mb-0">Las propuestas de un Wizard conservan la sesión y las respuestas que les dieron origen. Tú puedes corregirlas; tus cambios no alteran las respuestas originales.</p>
</section>

<?php if (!$sesionDetalleQuiz && $perfilWizard): ?>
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

<script>
(function () {
  document.querySelectorAll('.pf-wizard-accion-editar-btn').forEach(function (boton) {
    boton.addEventListener('click', function () {
      var accion = boton.closest('.pf-wizard-accion');
      accion.querySelector('.pf-wizard-accion-vista').classList.add('d-none');
      accion.querySelector('.pf-wizard-accion-form').classList.remove('d-none');
    });
  });
  document.querySelectorAll('.pf-wizard-accion-cancelar-btn').forEach(function (boton) {
    boton.addEventListener('click', function () {
      var accion = boton.closest('.pf-wizard-accion');
      accion.querySelector('.pf-wizard-accion-form').classList.add('d-none');
      accion.querySelector('.pf-wizard-accion-vista').classList.remove('d-none');
    });
  });
})();
(function () {
  document.querySelectorAll('.pf-wizard-registro-form').forEach(function (form) {
    if (form.dataset.registroListo === '1') return;
    form.dataset.registroListo = '1';
    form.addEventListener('submit', async function (evento) {
      evento.preventDefault();
      var boton = form.querySelector('button[type="submit"]');
      if (boton) boton.disabled = true;
      var datos = new FormData(form);
      datos.set('operacion', form.dataset.operacion || '');
      datos.set('csrf_token', <?=json_encode(csrf_token())?>);
      try {
        var respuesta = await fetch('../backend/wizard_proceso_guardar.php', {method:'POST', body:datos, credentials:'same-origin'});
        var resultado = await respuesta.json();
        if (!respuesta.ok || !resultado.success) throw new Error(resultado.message || 'No se pudo guardar.');
        window.location.reload();
      } catch (error) {
        alert(error.message || 'No se pudo guardar.');
        if (boton) boton.disabled = false;
      }
    });
  });
})();
</script>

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
<?php endif; ?>
