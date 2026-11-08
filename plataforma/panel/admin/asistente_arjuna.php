<?php
require_once __DIR__ . '/../../backend/auth.php';
require_once __DIR__ . '/../../backend/asistente_arjuna.php';
require_role('admin');
requerir_csrf_form();

$campos = asistente_arjuna_campos();
$mensaje = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['accion'] ?? '') === 'guardar_contexto') {
    $esAjax = es_peticion_ajax();
    foreach (array_keys($campos) as $clave) {
        asistente_arjuna_guardar_campo($conn, $clave, trim((string) ($_POST[$clave] ?? '')));
    }
    if ($esAjax) {
        echo json_encode(['success' => true, 'mensaje' => 'Contexto guardado.']);
        exit;
    }
    header('Location: asistente_arjuna.php?guardado=1');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['accion'] ?? '') === 'probar_chat') {
    header('Content-Type: application/json');
    $mensajeUsuario = trim((string) ($_POST['mensaje'] ?? ''));
    if ($mensajeUsuario === '') {
        echo json_encode(['success' => false, 'mensaje' => 'Escribe un mensaje de prueba.']);
        exit;
    }
    try {
        $respuesta = asistente_arjuna_chat_probar($conn, $mensajeUsuario);
        echo json_encode(['success' => true, 'respuesta' => $respuesta]);
    } catch (Throwable $e) {
        echo json_encode(['success' => false, 'mensaje' => $e->getMessage()]);
    }
    exit;
}

$valores = asistente_arjuna_obtener_contexto($conn);
$iaLista = wizard_ia_esta_lista();

$pageTitle = 'Asistente Arjuna';
include __DIR__ . '/_header.php';
?>
<h1 class="h4 mb-1">Asistente Arjuna</h1>
<p class="text-muted small mb-3">
  Guía conversacional de IA para acompañar a los usuarios en su proceso de aprendizaje. Por ahora este apartado
  solo guarda su configuración y permite probarlo — todavía no está conectado a ninguna pantalla visible para
  estudiantes.
</p>

<?php if (isset($_GET['guardado'])): ?><div class="alert alert-success py-2">Contexto guardado.</div><?php endif; ?>
<?php if (!$iaLista): ?>
  <div class="alert alert-warning py-2">
    La IA todavía no está configurada en este entorno (falta <code>OPENAI_API_KEY</code>) — puedes guardar el
    contexto igual, pero el chat de prueba no funcionará hasta que se configure.
  </div>
<?php endif; ?>

<div class="row g-4">
  <div class="col-lg-7">
    <form method="post" data-ajax-form id="formContextoAsistente">
      <?= csrf_field() ?>
      <input type="hidden" name="accion" value="guardar_contexto">
      <?php foreach ($campos as $clave => $def): ?>
        <div class="mb-4">
          <label class="form-label fw-bold"><?= htmlspecialchars($def['etiqueta']) ?></label>
          <p class="text-muted small mb-2"><?= htmlspecialchars($def['ayuda']) ?></p>
          <textarea class="form-control" name="<?= htmlspecialchars($clave) ?>" rows="8"
            placeholder="<?= htmlspecialchars($def['placeholder']) ?>"><?= htmlspecialchars($valores[$clave]) ?></textarea>
        </div>
      <?php endforeach; ?>
      <button type="submit" class="btn btn-success">Guardar contexto</button>
    </form>

    <div class="card p-3 mt-4 bg-light border-0">
      <h2 class="h6 fw-bold">Otras cosas que suele valer la pena agregar aquí más adelante</h2>
      <ul class="small text-muted mb-0">
        <li>Preguntas frecuentes y sus respuestas ya aprobadas, para que el asistente no improvise sobre temas sensibles (precios, políticas de reembolso, soporte técnico).</li>
        <li>Un glosario de términos propios de la metodología (ej. qué significa "proceso de cambio", "Wizard", nombres de cursos) para que use el vocabulario correcto.</li>
        <li>Casos en los que debe derivar a un humano en vez de responder (quejas, pagos, temas delicados de salud mental).</li>
        <li>Ejemplos de conversaciones ideales (unos pocos turnos modelo) para fijar el tono con más precisión que una descripción abstracta.</li>
        <li>Qué acciones puede sugerir dentro de la plataforma (ej. "recomienda el curso X", "invita a probar un Wizard") y cuáles no (nunca prometer resultados, nunca generar certificados).</li>
      </ul>
    </div>
  </div>

  <div class="col-lg-5">
    <div class="card p-3" style="position:sticky; top:90px;">
      <h2 class="h6 fw-bold mb-1">Chat de prueba</h2>
      <p class="text-muted small">Solo para ti — prueba cómo respondería el asistente con el contexto guardado arriba. No se guarda historial.</p>
      <div id="chatMensajes" class="mb-3" style="max-height:360px; overflow-y:auto;"></div>
      <form id="formChatPrueba" class="d-flex gap-2">
        <input type="text" id="inputMensajeChat" class="form-control" placeholder="Escribe un mensaje de prueba…" <?= $iaLista ? '' : 'disabled' ?>>
        <button type="submit" class="btn btn-primary" id="btnEnviarChat" <?= $iaLista ? '' : 'disabled' ?>>Enviar</button>
      </form>
    </div>
  </div>
</div>

<style>
  .ra-chat-burbuja { padding: 8px 12px; border-radius: 12px; margin-bottom: 8px; font-size: .88rem; white-space: pre-wrap; }
  .ra-chat-burbuja-usuario { background: #fff3d6; margin-left: 20%; }
  .ra-chat-burbuja-asistente { background: #f0f0f0; margin-right: 20%; }
  .ra-chat-burbuja-error { background: #f8d7da; color: #842029; }
</style>
<script>
  document.getElementById('formChatPrueba').addEventListener('submit', async function (e) {
    e.preventDefault();
    var input = document.getElementById('inputMensajeChat');
    var boton = document.getElementById('btnEnviarChat');
    var mensajes = document.getElementById('chatMensajes');
    var texto = input.value.trim();
    if (texto === '') return;

    mensajes.insertAdjacentHTML('beforeend', '<div class="ra-chat-burbuja ra-chat-burbuja-usuario">' + texto.replace(/[<>&]/g, function (c) { return { '<': '&lt;', '>': '&gt;', '&': '&amp;' }[c]; }) + '</div>');
    input.value = '';
    input.disabled = true;
    boton.disabled = true;
    mensajes.scrollTop = mensajes.scrollHeight;

    var pensando = document.createElement('div');
    pensando.className = 'ra-chat-burbuja ra-chat-burbuja-asistente';
    pensando.innerHTML = '<span class="spinner-border spinner-border-sm" aria-hidden="true"></span> Pensando…';
    mensajes.appendChild(pensando);
    mensajes.scrollTop = mensajes.scrollHeight;

    try {
      var res = await fetch('asistente_arjuna.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded', 'X-Requested-With': 'XMLHttpRequest' },
        body: new URLSearchParams({ accion: 'probar_chat', mensaje: texto, csrf_token: <?= json_encode(csrf_token()) ?> }),
      });
      var data = await res.json();
      pensando.remove();
      if (data.success) {
        mensajes.insertAdjacentHTML('beforeend', '<div class="ra-chat-burbuja ra-chat-burbuja-asistente">' + data.respuesta.replace(/[<>&]/g, function (c) { return { '<': '&lt;', '>': '&gt;', '&': '&amp;' }[c]; }) + '</div>');
      } else {
        mensajes.insertAdjacentHTML('beforeend', '<div class="ra-chat-burbuja ra-chat-burbuja-error">' + (data.mensaje || 'No se pudo obtener respuesta.') + '</div>');
      }
    } catch (err) {
      pensando.remove();
      mensajes.insertAdjacentHTML('beforeend', '<div class="ra-chat-burbuja ra-chat-burbuja-error">Error de conexión.</div>');
    }
    mensajes.scrollTop = mensajes.scrollHeight;
    input.disabled = false;
    boton.disabled = false;
    input.focus();
  });
</script>
<?php include __DIR__ . '/_footer.php'; ?>
