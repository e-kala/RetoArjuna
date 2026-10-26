<?php
require_once __DIR__.'/../backend/quiz_dinamico.php';
$pfTipoQuiz=$pfTipoQuiz??'';$pfContenidoQuizId=(int)($pfContenidoQuizId??0);
$pfQuizzesContenido=quiz_dinamico_de_contenido($conn,$pfTipoQuiz,$pfContenidoQuizId);
?>
<?php if($pfQuizzesContenido):?>
<div class="card border-0 shadow-sm p-3 mb-4">
  <strong class="mb-2 d-block">📝 Quizzes disponibles</strong>
  <?php foreach($pfQuizzesContenido as $pfQuiz):?>
    <div class="d-flex justify-content-between align-items-center gap-2 py-1">
      <div><?=htmlspecialchars($pfQuiz['titulo'])?><?php if($pfQuiz['descripcion']):?><div class="small text-muted"><?=htmlspecialchars(mb_strimwidth($pfQuiz['descripcion'],0,120,'…'))?></div><?php endif;?></div>
      <a class="btn btn-sm btn-outline-primary flex-shrink-0" href="?action=quiz_dinamico&id=<?=(int)$pfQuiz['id']?>">Comenzar →</a>
    </div>
  <?php endforeach;?>
</div>
<?php endif;?>
