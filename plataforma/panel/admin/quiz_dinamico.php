<?php
require_once __DIR__ . '/../../backend/auth.php';
require_once __DIR__ . '/../../backend/quiz_dinamico.php';
require_once __DIR__ . '/../../backend/wizard_ia.php';
require_role('admin'); requerir_csrf_form();
quiz_dinamico_asegurar_esquema($conn);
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
$pageTitle='Wizards'; include __DIR__.'/_header.php';
?>
<div class="d-flex justify-content-between align-items-center mb-3"><h1 class="h4 mb-0">Wizards</h1><a href="quiz_dinamico_form.php" class="btn btn-success btn-sm">+ Nuevo Wizard</a></div>
<p class="text-muted small">Formularios guiados con ramificación. Opcionalmente, la IA procesa una sola vez las respuestas al finalizar y actualiza el perfil de aprendizaje del usuario.</p>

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
<div class="table-responsive"><table class="table align-middle"><thead><tr><th>Wizard</th><th>IA</th><th>Estado</th><th>Preguntas</th><th>Sesiones</th><th>Acciones</th></tr></thead><tbody>
<?php foreach ($quizzes as $q): ?>
  <tr>
    <td><strong><?= htmlspecialchars($q['titulo']) ?></strong></td>
    <td><span class="badge <?= $q['ia_activa'] ? 'bg-primary' : 'bg-secondary' ?>"><?= $q['ia_activa'] ? 'Activa' : 'Desactivada' ?></span></td>
    <td><span class="badge <?= $q['estado'] === 'publicado' ? 'bg-success' : 'bg-secondary' ?>"><?= htmlspecialchars($q['estado']) ?></span></td>
    <td><?= (int) $q['total_preguntas'] ?></td><td><?= (int) $q['total_sesiones'] ?></td>
    <td><div class="d-flex flex-wrap gap-1">
      <a class="btn btn-sm btn-outline-primary" href="quiz_dinamico_form.php?id=<?= (int) $q['id'] ?>">Editar</a>
      <a class="btn btn-sm btn-outline-secondary" target="_blank" rel="noopener" href="../../index.php?action=quiz_dinamico&amp;id=<?= (int) $q['id'] ?>&amp;preview=1"><i class="bi bi-eye"></i> Vista previa</a>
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
<?php if(!$quizzes):?><tr><td colspan="6" class="text-muted text-center">Aún no hay Wizards.</td></tr><?php endif;?></tbody></table></div>
<?php include __DIR__.'/_footer.php'; ?>
