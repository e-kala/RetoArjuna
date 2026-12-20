<?php
/**
 * «Evidencias compartidas contigo» (paneles de facilitación y mentoría).
 * Solo aparecen evidencias con permiso activo de la estudiante para esta
 * persona y con su asignación aún vigente; revocar las retira de aquí.
 */
require_once __DIR__ . '/../../backend/evidencias.php';
$ecUsuario = (int) $_SESSION['usuario_perfil_id'];
$ecLista = evidencias_compartidas_con($conn, $ecUsuario);
$ecH = static fn($t) => htmlspecialchars((string) $t, ENT_QUOTES, 'UTF-8');
?>
<div class="card border-0 shadow-sm mt-4" id="evidenciasCompartidas">
  <div class="card-body">
    <h2 class="h5">Evidencias compartidas contigo</h2>
    <p class="small text-muted">Cada estudiante decide qué evidencia compartir y puede retirar el permiso cuando quiera. Proponer publicaciones del foro como evidencia se hace desde el propio tema («Proponer como evidencia»).</p>
    <?php if (!$ecLista): ?><p class="text-muted small mb-0">Nadie ha compartido evidencias contigo todavía.</p><?php endif; ?>
    <div class="d-grid gap-2">
      <?php foreach ($ecLista as $e): ?>
        <details class="border rounded-3 p-2">
          <summary class="d-flex flex-wrap justify-content-between gap-2"><span><strong><?= $ecH($e['autora']) ?></strong> · <?= $ecH($e['titulo']) ?> <span class="text-muted small">· <?= $ecH(EVIDENCIAS_CATEGORIAS[$e['categoria']]) ?><?= $e['programa_titulo'] ? ' · ' . $ecH($e['programa_titulo']) : '' ?></span></span><span class="badge <?= $e['es_aprendizaje'] ? 'text-bg-success' : 'text-bg-light border' ?>"><?= $ecH($e['clasificacion']) ?></span></summary>
          <div class="small mt-2">
            <?php if ($e['objetivo']): ?><div><strong>Objetivo:</strong> <?= $ecH($e['objetivo']) ?></div><?php endif; ?>
            <?php if ($e['criterio']): ?><div><strong>Criterio:</strong> <?= $ecH($e['criterio']) ?></div><?php endif; ?>
            <div><strong>Resultado:</strong> <?= $ecH(EVIDENCIAS_RESULTADOS[$e['resultado']]) ?><?= $e['metodo'] ? ' · ' . $ecH(EVIDENCIAS_METODOS[$e['metodo']] ?? '') : '' ?></div>
            <?php if ($e['resumen']): ?><div class="mt-1"><?= nl2br($ecH($e['resumen'])) ?></div><?php endif; ?>
            <?php
              $ecResp = json_decode((string) $e['contenido_json'], true) ?: [];
              if ($e['origen_tipo'] === 'wizard_sesion') {
                  $s = $conn->prepare("SELECT p.enunciado pregunta, COALESCE(NULLIF(r.texto_respuesta,''), o.texto) respuesta FROM quiz_dinamico_respuestas r JOIN quiz_dinamico_preguntas p ON p.id=r.pregunta_id LEFT JOIN quiz_dinamico_opciones o ON o.id=r.opcion_id WHERE r.sesion_id=? ORDER BY r.id");
                  $s->bind_param('i', $e['origen_id']);
                  $s->execute();
                  $ecResp = $s->get_result()->fetch_all(MYSQLI_ASSOC);
                  $s->close();
              }
            ?>
            <?php if ($ecResp): ?><ul class="mt-2 mb-1"><?php foreach ($ecResp as $r): ?><li><strong><?= $ecH($r['pregunta']) ?>:</strong> <?= $ecH($r['respuesta']) ?></li><?php endforeach; ?></ul><?php endif; ?>
            <?php if (in_array($e['origen_tipo'], ['foro_tema', 'foro_respuesta'], true) && $e['origen_url']): ?><a href="<?= $ecH($e['origen_url']) ?>">Ver publicación ↗</a><?php endif; ?>
            <?php if ($e['metodo'] === 'revision' && $e['estado'] === 'activa'): ?>
              <form class="d-flex flex-wrap gap-2 align-items-end mt-2" data-revisar="<?= (int) $e['id'] ?>">
                <div><label class="form-label small mb-0">Resultado de tu revisión</label><select class="form-select form-select-sm" name="resultado"><option value="logrado">Logrado</option><option value="parcial">Parcial</option><option value="no_demostrado">No demostrado</option></select></div>
                <div class="flex-grow-1"><label class="form-label small mb-0">Nota</label><input class="form-control form-control-sm" name="nota" maxlength="1000"></div>
                <button class="btn btn-sm btn-outline-primary" type="submit">Registrar revisión</button>
              </form>
            <?php endif; ?>
          </div>
        </details>
      <?php endforeach; ?>
    </div>
  </div>
</div>
<script>
document.querySelectorAll('[data-revisar]').forEach(function (f) {
  f.addEventListener('submit', function (e) {
    e.preventDefault();
    var d = new URLSearchParams(new FormData(f));
    d.set('accion', 'revisar'); d.set('evidencia_id', f.dataset.revisar); d.set('csrf_token', <?= json_encode(csrf_token()) ?>);
    fetch(<?= json_encode(BASE_URL . '/backend/evidencias_api.php') ?>, { method: 'POST', credentials: 'same-origin', body: d })
      .then(function (r) { return r.json(); })
      .then(function (r) { alert(r.message || ''); if (r.success) location.reload(); })
      .catch(function () { alert('Error de red. Intenta de nuevo.'); });
  });
});
</script>
