<?php
require_once __DIR__ . '/../../backend/auth.php';
require_once __DIR__ . '/../../backend/quiz_dinamico.php';
require_once __DIR__ . '/../../backend/wizard_ia.php';
require_once __DIR__ . '/../../backend/wizard_ubicaciones.php';
require_role('admin'); requerir_csrf_form();
quiz_dinamico_asegurar_esquema($conn);
wizard_ubicaciones_asegurar_esquema($conn);
$adminId = (int) ($_SESSION['usuario_perfil_id'] ?? 0) ?: null;
// Clonar: ID nuevo, en borrador y sin destino (3a Actualización).
if ($_SERVER['REQUEST_METHOD']==='POST' && ($_POST['accion'] ?? '')==='clonar') {
    try {
        $nuevoId = wizard_clonar($conn, (int) $_POST['id']);
        $url = 'quiz_dinamico_form.php?id=' . $nuevoId . '&clonado=1';
        if (es_peticion_ajax()) { echo json_encode(['success'=>true,'redirect'=>$url]); exit; }
        header('Location: ' . $url); exit;
    } catch (Throwable $e) {
        if (es_peticion_ajax()) { echo json_encode(['success'=>false,'mensaje'=>$e instanceof RuntimeException ? $e->getMessage() : 'No se pudo clonar el Wizard.']); exit; }
        header('Location: quiz_dinamico.php'); exit;
    }
}
// Vincular a una lección/sesión: si está ocupada, solo con «Sustituir».
if ($_SERVER['REQUEST_METHOD']==='POST' && ($_POST['accion'] ?? '')==='vincular') {
    $r = wizard_vincular($conn, (int) $_POST['id'], (int) ($_POST['leccion_id'] ?? 0), ($_POST['modo'] ?? '') === 'sustituir', $adminId);
    if ($r['ok']) $_SESSION['aviso_quiz_dinamico'] = $r['mensaje'];
    echo json_encode($r['ok'] ? ['success'=>true,'redirect'=>'quiz_dinamico.php'] : ['success'=>false,'mensaje'=>$r['mensaje']]); exit;
}
if ($_SERVER['REQUEST_METHOD']==='POST' && ($_POST['accion'] ?? '')==='desvincular') {
    wizard_desvincular($conn, (int) $_POST['id'], (int) $_POST['leccion_id']);
    echo json_encode(['success'=>true,'redirect'=>'quiz_dinamico.php']); exit;
}
if ($_SERVER['REQUEST_METHOD']==='POST' && ($_POST['accion'] ?? '')==='eliminar') {
    $id = (int) $_POST['id'];
    $stmt = $conn->prepare('DELETE FROM quiz_dinamico WHERE id=? AND NOT EXISTS
        (SELECT 1 FROM quiz_dinamico_sesiones s WHERE s.quiz_id=quiz_dinamico.id AND s.es_preview=0)');
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $eliminado = $stmt->affected_rows > 0;
    $stmt->close();
    if (!$eliminado) {
        if (es_peticion_ajax()) { echo json_encode(['success'=>false,'mensaje'=>'Este Wizard ya no está disponible o tiene sesiones que deben conservarse.']); exit; }
        header('Location: quiz_dinamico.php?historial_protegido=1'); exit;
    }
    if (es_peticion_ajax()) { echo json_encode(['success'=>true,'redirect'=>'quiz_dinamico.php']); exit; }
    header('Location: quiz_dinamico.php'); exit;
}
if ($_SERVER['REQUEST_METHOD']==='POST' && ($_POST['accion'] ?? '')==='guardar_contexto_global') {
    wizard_ia_contexto_global_guardar($conn, trim((string) ($_POST['reglas_globales'] ?? '')));
    if (es_peticion_ajax()) { echo json_encode(['success'=>true,'mensaje'=>'Contexto global guardado.']); exit; }
    header('Location: quiz_dinamico.php?contexto_guardado=1'); exit;
}
$quizzes=$conn->query("SELECT q.*, COUNT(DISTINCT p.id) total_preguntas, COUNT(DISTINCT s.id) total_sesiones FROM quiz_dinamico q LEFT JOIN quiz_dinamico_preguntas p ON p.quiz_id=q.id AND p.sesion_id IS NULL LEFT JOIN quiz_dinamico_sesiones s ON s.quiz_id=q.id AND s.es_preview=0 GROUP BY q.id ORDER BY q.titulo")->fetch_all(MYSQLI_ASSOC);
$reglasGlobales = wizard_ia_contexto_global_obtener($conn);
$destinos = wizard_destinos_disponibles($conn);
$funcionesNombres = array_column(wizard_funciones_catalogo($conn, true), 'nombre_publico', 'id');
$avisoQuiz = $_SESSION['aviso_quiz_dinamico'] ?? null; unset($_SESSION['aviso_quiz_dinamico']);
$pageTitle='Wizards'; include __DIR__.'/_header.php';
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3"><h1 class="h4 mb-0">Wizards</h1><div class="d-flex gap-2"><a href="wizard_funciones.php" class="btn btn-outline-secondary btn-sm"><i class="bi bi-tags me-1"></i>Catálogo de funciones</a><a href="quiz_dinamico_form.php" class="btn btn-success btn-sm">+ Nuevo Wizard</a></div></div>
<?php if ($avisoQuiz): ?><div class="alert alert-success py-2"><?= htmlspecialchars($avisoQuiz) ?></div><?php endif; ?>
<p class="text-muted small">Cada lección o sesión tiene un solo Wizard vigente y cada Wizard pertenece a un solo curso o evento. Para usarlo en otro lugar o cambiar su estructura cuando ya tiene sesiones, <strong>clónalo</strong> (ID nuevo, sin destino) y después vincúlalo. Formularios guiados con ramificación. Opcionalmente, la IA procesa una sola vez las respuestas al finalizar y actualiza el perfil de aprendizaje del usuario.</p>

<?php if (isset($_GET['contexto_guardado'])): ?><div class="alert alert-success py-2">Contexto global guardado.</div><?php endif; ?>
<?php if (isset($_GET['historial_protegido'])): ?><div class="alert alert-warning py-2">Este Wizard ya no está disponible o tiene sesiones que deben conservarse.</div><?php endif; ?>
<div class="accordion mb-4" id="acordeonContextoGlobalWizards">
  <div class="accordion-item">
    <h2 class="accordion-header">
      <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#colapsoContextoGlobalWizards">
        <i class="bi bi-globe2 me-2"></i> Contexto global (aplica a todos los Wizards)
      </button>
    </h2>
    <div id="colapsoContextoGlobalWizards" class="accordion-collapse collapse" data-bs-parent="#acordeonContextoGlobalWizards">
      <div class="accordion-body">
        <p class="text-muted small">
          Reglas que la IA respeta en <strong>todos</strong> los Wizards, además de las reglas propias de cada uno
          (las de "Editar" un Wizard en particular). Si hay conflicto entre ambas, estas reglas globales tienen
          prioridad. Úsalo para límites que nunca deben romperse sin importar el Wizard: tono general de la
          plataforma, temas prohibidos, cómo manejar datos sensibles, etc.
        </p>
        <form method="post" data-ajax-form>
          <?= csrf_field() ?>
          <input type="hidden" name="accion" value="guardar_contexto_global">
          <textarea class="form-control mb-2" name="reglas_globales" rows="6"
            placeholder="Ejemplo:&#10;Nunca diagnostiques ni des consejo médico o psicológico.&#10;Si el usuario menciona una crisis o riesgo, recomienda buscar ayuda profesional de inmediato.&#10;Tono cálido, breve y respetuoso, nunca condescendiente.&#10;No pidas datos personales sensibles (dirección, números de identificación, etc.)."
          ><?= htmlspecialchars($reglasGlobales) ?></textarea>
          <button type="submit" class="btn btn-success btn-sm">Guardar contexto global</button>
        </form>
      </div>
    </div>
  </div>
</div>
<div class="table-responsive"><table class="table align-middle"><thead><tr><th>ID</th><th>Wizard</th><th>Ubicación</th><th>Función</th><th>IA</th><th>Estado</th><th>Preguntas</th><th>Sesiones</th><th>Acciones</th></tr></thead><tbody>
<?php foreach ($quizzes as $q): ?>
  <tr>
    <?php $ubic = wizard_ubicaciones_de($conn, (int) $q['id']); $func = recurso_funciones_de($conn, 'wizard', (int) $q['id']); ?>
    <td class="text-muted">ID&nbsp;<?= (int) $q['id'] ?></td>
    <td><strong><?= htmlspecialchars($q['titulo']) ?></strong><?php if (!empty($q['clonado_de_id'])): ?><div class="small text-muted">Clon de ID <?= (int) $q['clonado_de_id'] ?></div><?php endif; ?></td>
    <td class="small"><?php if (!$ubic): ?><span class="text-muted">Sin destino</span><?php endif; ?>
      <?php foreach ($ubic as $u): ?><div class="d-flex align-items-center gap-1"><span><?= htmlspecialchars($u['curso_id'] !== null ? $u['curso_titulo'] : $u['evento_titulo']) ?> › <?= htmlspecialchars($u['leccion_titulo']) ?></span>
        <form method="post" data-ajax-form data-confirm="¿Quitar este Wizard de esa lección? La lección quedará sin Wizard."><?= csrf_field() ?><input type="hidden" name="accion" value="desvincular"><input type="hidden" name="id" value="<?= (int) $q['id'] ?>"><input type="hidden" name="leccion_id" value="<?= (int) $u['leccion_id'] ?>"><button class="btn btn-link btn-sm p-0 text-danger" title="Desvincular"><i class="bi bi-x-circle"></i></button></form></div>
      <?php endforeach; ?></td>
    <td class="small"><?php if ($func['principal']): ?><strong><?= htmlspecialchars($funcionesNombres[$func['principal']] ?? '') ?></strong><?php foreach ($func['secundarias'] as $fs): ?><div class="text-muted"><?= htmlspecialchars($funcionesNombres[$fs] ?? '') ?></div><?php endforeach; ?><?php else: ?><span class="text-muted">—</span><?php endif; ?></td>
    <td><span class="badge <?= $q['ia_activa'] ? 'bg-primary' : 'bg-secondary' ?>"><?= $q['ia_activa'] ? 'Activa' : 'Desactivada' ?></span></td>
    <td><span class="badge <?= $q['estado'] === 'publicado' ? 'bg-success' : 'bg-secondary' ?>"><?= htmlspecialchars($q['estado']) ?></span></td>
    <td><?= (int) $q['total_preguntas'] ?></td><td><?= (int) $q['total_sesiones'] ?></td>
    <td><div class="d-flex flex-wrap gap-1">
      <a class="btn btn-sm btn-outline-primary" href="quiz_dinamico_form.php?id=<?= (int) $q['id'] ?>">Editar</a>
      <a class="btn btn-sm btn-outline-secondary" target="_blank" rel="noopener" href="../../index.php?action=quiz_dinamico&amp;id=<?= (int) $q['id'] ?>&amp;preview=1"><i class="bi bi-eye"></i> Vista previa</a>
      <button type="button" class="btn btn-sm btn-outline-success" data-wizard-vincular="<?= (int) $q['id'] ?>" data-wizard-titulo="<?= htmlspecialchars($q['titulo']) ?>"><i class="bi bi-link-45deg"></i> Vincular</button>
      <form method="post" data-ajax-form data-confirm="¿Clonar este Wizard? El clon recibe un ID nuevo, queda en borrador y sin curso ni lección."><?= csrf_field() ?><input type="hidden" name="accion" value="clonar"><input type="hidden" name="id" value="<?= (int) $q['id'] ?>"><button class="btn btn-sm btn-outline-dark"><i class="bi bi-copy"></i> Clonar</button></form>
      <?php if ((int) $q['total_sesiones'] > 0): ?>
        <span class="small text-muted align-self-center">Historial protegido</span>
      <?php else: ?>
        <form method="post" data-ajax-form data-confirm="¿Eliminar este Wizard sin sesiones de participantes?">
          <?= csrf_field() ?>
          <input type="hidden" name="accion" value="eliminar">
          <input type="hidden" name="id" value="<?= (int) $q['id'] ?>">
          <button class="btn btn-sm btn-outline-danger">Eliminar</button>
        </form>
      <?php endif; ?>
    </div></td>
  </tr>
<?php endforeach; ?>
<?php if(!$quizzes):?><tr><td colspan="9" class="text-muted text-center">Aún no hay Wizards.</td></tr><?php endif;?></tbody></table></div>
<div class="modal fade" id="modalVincularWizard" tabindex="-1" aria-hidden="true"><div class="modal-dialog modal-dialog-scrollable"><div class="modal-content">
  <form method="post" data-ajax-form>
    <?= csrf_field() ?><input type="hidden" name="accion" value="vincular"><input type="hidden" name="id" id="vincularWizardId">
    <div class="modal-header"><h2 class="modal-title h5">Vincular <span id="vincularWizardTitulo"></span></h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button></div>
    <div class="modal-body">
      <label class="form-label" for="vincularLeccion">Curso o evento › lección o sesión</label>
      <select class="form-select" name="leccion_id" id="vincularLeccion" required>
        <option value="">Selecciona…</option>
        <?php foreach ($destinos as $g): ?><optgroup label="<?= htmlspecialchars($g['titulo']) ?>">
          <?php foreach ($g['lecciones'] as $l): ?><option value="<?= (int) $l['id'] ?>" data-vigente="<?= $l['vigente'] ? (int) $l['vigente']['id'] : '' ?>" data-vigente-titulo="<?= $l['vigente'] ? htmlspecialchars($l['vigente']['titulo']) : '' ?>"><?= htmlspecialchars($l['titulo']) ?><?= $l['vigente'] ? ' — ocupada por ID ' . (int) $l['vigente']['id'] : ' — libre' ?></option><?php endforeach; ?>
        </optgroup><?php endforeach; ?>
      </select>
      <div class="mt-3 d-none" id="vincularOcupada">
        <div class="alert alert-warning small mb-2">Esta ubicación ya tiene el Wizard <strong id="vincularOcupadaTitulo"></strong>.</div>
        <div class="form-check"><input class="form-check-input" type="radio" name="modo" value="sustituir" id="vincularSustituir"><label class="form-check-label" for="vincularSustituir"><strong>Sustituir al Wizard vigente.</strong> Las personas nuevas abren este Wizard; quienes ya iniciaron el anterior lo terminan en su versión y sus respuestas no pasan a este.</label></div>
        <div class="form-text">Si no quieres sustituirlo, elige una lección o sesión libre.</div>
      </div>
      <p class="form-text mt-3 mb-0">Un Wizard pertenece a un solo curso o evento. Para usarlo en otro, clónalo primero.</p>
    </div>
    <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cerrar</button><button class="btn btn-success">Confirmar vínculo</button></div>
  </form>
</div></div></div>
<script>
document.addEventListener('DOMContentLoaded', function () {
  const modalEl = document.getElementById('modalVincularWizard');
  const sel = document.getElementById('vincularLeccion');
  const ocupada = document.getElementById('vincularOcupada');
  const radio = document.getElementById('vincularSustituir');
  function revisar() {
    const op = sel.selectedOptions[0];
    const vig = op ? op.dataset.vigente : '';
    const mismo = vig && vig === document.getElementById('vincularWizardId').value;
    ocupada.classList.toggle('d-none', !vig || mismo);
    radio.required = !!vig && !mismo;
    if (!vig) radio.checked = false;
    document.getElementById('vincularOcupadaTitulo').textContent = vig ? 'ID ' + vig + ' «' + op.dataset.vigenteTitulo + '»' : '';
  }
  sel.addEventListener('change', revisar);
  document.querySelectorAll('[data-wizard-vincular]').forEach(function (b) {
    b.addEventListener('click', function () {
      document.getElementById('vincularWizardId').value = b.dataset.wizardVincular;
      document.getElementById('vincularWizardTitulo').textContent = 'ID ' + b.dataset.wizardVincular + ' · ' + b.dataset.wizardTitulo;
      sel.value = ''; revisar();
      bootstrap.Modal.getOrCreateInstance(modalEl).show();
    });
  });
});
</script>
<?php include __DIR__.'/_footer.php'; ?>
