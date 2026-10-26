<?php
require_once __DIR__ . '/../backend/quiz_dinamico.php';

$quizId = (int) ($_GET['id'] ?? 0);
$stmt = $conn->prepare("SELECT * FROM quiz_dinamico WHERE id = ? AND estado = 'publicado'");
$stmt->bind_param('i', $quizId);
$stmt->execute();
$quiz = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$quiz) {
    echo '<div class="container" style="margin-top:143px;margin-bottom:60px"><p>Quiz no encontrado.</p></div>';
    return;
}

$usuario = current_user();
$volverActual = urlencode((string) ($_SERVER['REQUEST_URI'] ?? ''));

if (!$usuario) {
    ?>
    <div class="container" style="margin-top: 143px; margin-bottom: 60px;">
      <div class="card p-4 text-center" style="max-width:480px;margin:0 auto;">
        <h1 class="h4 mt-2"><?= htmlspecialchars($quiz['titulo']) ?></h1>
        <p class="text-muted">Crea tu Cuenta Arjuna (o inicia sesión) para hacer este quiz y guardar tus respuestas.</p>
        <a href="?action=registro&volver=<?= $volverActual ?>" class="btn btn-primary mb-2" style="background:#f7931e;border-color:#f7931e;">Crear mi cuenta</a>
        <a href="?action=ingreso&volver=<?= $volverActual ?>" class="btn btn-outline-secondary">Ya tengo cuenta</a>
      </div>
    </div>
    <?php
    return;
}

$usuarioId = (int) $usuario['id'];

// Sesión en progreso más reciente de este usuario para este quiz (si hay
// varias pestañas abiertas, se reusa la más reciente en vez de crear otra).
$stmt = $conn->prepare("SELECT id, pregunta_actual_id FROM quiz_dinamico_sesiones WHERE usuario_id = ? AND quiz_id = ? AND estado = 'en_progreso' ORDER BY id DESC LIMIT 1");
$stmt->bind_param('ii', $usuarioId, $quizId);
$stmt->execute();
$sesionActiva = $stmt->get_result()->fetch_assoc();
$stmt->close();

$sesionIdParam = (int) ($_GET['sesion'] ?? 0);
$sesionCompletadaId = 0;
if ($sesionIdParam) {
    $detalle = quiz_dinamico_sesion_detalle($conn, $sesionIdParam, $usuarioId);
    if ($detalle && $detalle['estado'] === 'completada') {
        $sesionCompletadaId = $sesionIdParam;
    }
}
?>
<div class="container" style="margin-top: 143px; margin-bottom: 60px; max-width:720px;">
  <?php if ($sesionCompletadaId): ?>
    <?php $detalle = quiz_dinamico_sesion_detalle($conn, $sesionCompletadaId, $usuarioId); ?>
    <h1 class="h4 mb-3">¡Terminaste "<?= htmlspecialchars($quiz['titulo']) ?>"!</h1>
    <p class="text-muted">Esto es lo que respondiste en esta sesión:</p>
    <div class="list-group mb-4">
      <?php foreach ($detalle['respuestas'] as $r): ?>
        <div class="list-group-item">
          <div class="fw-semibold"><?= htmlspecialchars($r['pregunta_enunciado']) ?></div>
          <div class="text-muted"><?= htmlspecialchars($r['opcion_texto'] ?? $r['texto_respuesta'] ?? '') ?></div>
        </div>
      <?php endforeach; ?>
      <?php if (!$detalle['respuestas']): ?>
        <div class="list-group-item text-muted">Esta sesión no tiene respuestas registradas.</div>
      <?php endif; ?>
    </div>
    <a href="?action=quiz_dinamico&id=<?= $quizId ?>" class="btn btn-outline-primary">Hacerlo de nuevo</a>
    <a href="<?= htmlspecialchars(BASE_URL) ?>/panel/dashboard.php?action=mis_quizzes" class="btn btn-outline-secondary ms-2">Ver mi historial</a>

  <?php elseif (!$sesionActiva): ?>
    <h1 class="h4 mb-2"><?= htmlspecialchars($quiz['titulo']) ?></h1>
    <?php if ($quiz['descripcion']): ?><p class="text-muted"><?= nl2br(htmlspecialchars($quiz['descripcion'])) ?></p><?php endif; ?>
    <button class="btn btn-primary" id="btnComenzarQuiz" style="background:#f7931e;border-color:#f7931e;">Comenzar</button>

  <?php else: ?>
    <div id="pfQuizEnCurso" data-sesion-id="<?= (int) $sesionActiva['id'] ?>" data-pregunta-id="<?= (int) $sesionActiva['pregunta_actual_id'] ?>"></div>
  <?php endif; ?>
</div>

<script>
(function(){
  const CSRF_TOKEN = <?= json_encode(csrf_token()) ?>;
  const QUIZ_ID = <?= (int) $quizId ?>;
  const btnComenzar = document.getElementById('btnComenzarQuiz');
  const contenedorEnCurso = document.getElementById('pfQuizEnCurso');

  async function iniciar(){
    try {
      const res = await fetch('backend/quiz_dinamico_iniciar.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: new URLSearchParams({ quiz_id: QUIZ_ID, csrf_token: CSRF_TOKEN }),
      });
      const datos = await res.json();
      if (!datos.success) { alert(datos.message || 'No se pudo iniciar el quiz.'); return; }
      location.reload();
    } catch (e) { alert('Error de red al iniciar el quiz.'); }
  }
  if (btnComenzar) btnComenzar.onclick = iniciar;

  async function cargarPregunta(sesionId, preguntaId){
    try {
      const res = await fetch('backend/quiz_dinamico_pregunta.php?sesion_id=' + sesionId + '&pregunta_id=' + preguntaId);
      const datos = await res.json();
      if (!datos.success) { contenedorEnCurso.innerHTML = '<p class="text-danger">' + (datos.message || 'No se pudo cargar la pregunta.') + '</p>'; return; }
      pintarPregunta(sesionId, datos.pregunta);
    } catch (e) { contenedorEnCurso.innerHTML = '<p class="text-danger">Error de red.</p>'; }
  }

  function pintarPregunta(sesionId, pregunta){
    let html = '<h2 class="h5 mb-3">' + escapeHtml(pregunta.enunciado) + '</h2>';
    if (pregunta.ayuda) html += '<p class="text-muted">' + escapeHtml(pregunta.ayuda) + '</p>';
    if (pregunta.tipo === 'texto_libre') {
      html += '<textarea class="form-control mb-3" id="respuestaTexto" rows="4"></textarea>';
      html += '<button class="btn btn-primary" id="btnResponder" style="background:#f7931e;border-color:#f7931e;">Continuar</button>';
    } else {
      html += '<div class="list-group mb-3">';
      pregunta.opciones.forEach(op => {
        html += '<button type="button" class="list-group-item list-group-item-action btn-opcion-quiz" data-opcion-id="' + op.id + '">' + escapeHtml(op.texto) + '</button>';
      });
      html += '</div>';
    }
    contenedorEnCurso.innerHTML = html;

    const btnResponder = document.getElementById('btnResponder');
    if (btnResponder) {
      btnResponder.onclick = () => enviarRespuesta(sesionId, pregunta.id, null, document.getElementById('respuestaTexto').value);
    }
    contenedorEnCurso.querySelectorAll('.btn-opcion-quiz').forEach(btn => {
      btn.onclick = () => enviarRespuesta(sesionId, pregunta.id, btn.dataset.opcionId, null);
    });
  }

  async function enviarRespuesta(sesionId, preguntaId, opcionId, texto){
    try {
      const res = await fetch('backend/quiz_dinamico_responder.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: new URLSearchParams({ sesion_id: sesionId, pregunta_id: preguntaId, opcion_id: opcionId || '', texto_respuesta: texto || '', csrf_token: CSRF_TOKEN }),
      });
      const datos = await res.json();
      if (!datos.success) { alert(datos.message || 'No se pudo registrar tu respuesta.'); return; }
      if (datos.completado) {
        location.href = '?action=quiz_dinamico&id=' + QUIZ_ID + '&sesion=' + sesionId;
      } else {
        cargarPregunta(sesionId, datos.siguiente_pregunta_id);
      }
    } catch (e) { alert('Error de red al enviar tu respuesta.'); }
  }

  function escapeHtml(s){
    const d = document.createElement('div');
    d.textContent = s || '';
    return d.innerHTML;
  }

  if (contenedorEnCurso) {
    cargarPregunta(contenedorEnCurso.dataset.sesionId, contenedorEnCurso.dataset.preguntaId);
  }
})();
</script>
