<?php
require_once __DIR__ . '/../../backend/auth.php';
require_once __DIR__ . '/../../backend/quiz_dinamico.php';
require_role('admin'); requerir_csrf_form();
quiz_dinamico_asegurar_esquema($conn);
if ($_SERVER['REQUEST_METHOD']==='POST' && ($_POST['accion'] ?? '')==='eliminar') {
    $id=(int)$_POST['id']; $stmt=$conn->prepare('DELETE FROM quiz_dinamico WHERE id=?'); $stmt->bind_param('i',$id); $stmt->execute(); $stmt->close();
    if (es_peticion_ajax()) { echo json_encode(['success'=>true,'redirect'=>'quiz_dinamico.php']); exit; }
    header('Location: quiz_dinamico.php'); exit;
}
$quizzes=$conn->query("SELECT q.*, COUNT(DISTINCT p.id) total_preguntas, COUNT(DISTINCT s.id) total_sesiones FROM quiz_dinamico q LEFT JOIN quiz_dinamico_preguntas p ON p.quiz_id=q.id AND p.sesion_id IS NULL LEFT JOIN quiz_dinamico_sesiones s ON s.quiz_id=q.id AND s.es_preview=0 GROUP BY q.id ORDER BY q.titulo")->fetch_all(MYSQLI_ASSOC);
$pageTitle='Wizards'; include __DIR__.'/_header.php';
?>
<div class="d-flex justify-content-between align-items-center mb-3"><h1 class="h4 mb-0">Wizards</h1><a href="quiz_dinamico_form.php" class="btn btn-success btn-sm">+ Nuevo Wizard</a></div>
<p class="text-muted small">Formularios guiados con ramificación. Opcionalmente, la IA procesa una sola vez las respuestas al finalizar y actualiza el perfil de aprendizaje del usuario.</p>
<div class="table-responsive"><table class="table align-middle"><thead><tr><th>Wizard</th><th>IA</th><th>Estado</th><th>Preguntas</th><th>Sesiones</th><th>Acciones</th></tr></thead><tbody>
<?php foreach($quizzes as $q): ?><tr><td><strong><?=htmlspecialchars($q['titulo'])?></strong></td><td><span class="badge <?=(int)($q['ia_activa']??0)===1?'bg-primary':'bg-secondary'?>"><?=(int)($q['ia_activa']??0)===1?'Activa':'Desactivada'?></span></td><td><span class="badge <?=$q['estado']==='publicado'?'bg-success':'bg-secondary'?>"><?=htmlspecialchars($q['estado'])?></span></td><td><?=(int)$q['total_preguntas']?></td><td><?=(int)$q['total_sesiones']?></td><td><div class="d-flex flex-wrap gap-1"><a class="btn btn-sm btn-outline-primary" href="quiz_dinamico_form.php?id=<?=(int)$q['id']?>">Editar</a><a class="btn btn-sm btn-outline-secondary" target="_blank" rel="noopener" href="../../index.php?action=quiz_dinamico&id=<?=(int)$q['id']?>&preview=1"><i class="bi bi-eye"></i> Vista previa</a><form method="post" data-ajax-form data-confirm="¿Eliminar este Wizard? Se perderán sus preguntas y el historial de sesiones de los usuarios."><?=csrf_field()?><input type="hidden" name="accion" value="eliminar"><input type="hidden" name="id" value="<?=(int)$q['id']?>"><button class="btn btn-sm btn-outline-danger">Eliminar</button></form></div></td></tr><?php endforeach; ?>
<?php if(!$quizzes):?><tr><td colspan="6" class="text-muted text-center">Aún no hay Wizards.</td></tr><?php endif;?></tbody></table></div>
<?php include __DIR__.'/_footer.php'; ?>
