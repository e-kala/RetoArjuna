<?php
// Prototipo de conversación de voz para UNA pregunta de un Wizard. Solo para
// administradores: no está enlazado desde ninguna pantalla de estudiantes.
require_once __DIR__ . '/../../backend/auth.php';
require_once __DIR__ . '/../../backend/quiz_dinamico.php';
require_once __DIR__ . '/../../backend/wizard_voz_realtime.php';
require_role('admin');
requerir_csrf_form();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['accion'] ?? '') === 'token') {
    header('Content-Type: application/json');
    $quizId = (int) ($_POST['quiz'] ?? 0);
    $stmt = $conn->prepare('SELECT titulo FROM quiz_dinamico WHERE id = ?');
    $stmt->bind_param('i', $quizId);
    $stmt->execute();
    $quiz = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    $stmt = $conn->prepare('SELECT enunciado FROM quiz_dinamico_preguntas WHERE quiz_id = ? AND sesion_id IS NULL ORDER BY orden, id LIMIT 1');
    $stmt->bind_param('i', $quizId);
    $stmt->execute();
    $pregunta = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$quiz || !$pregunta) {
        echo json_encode(['success' => false, 'mensaje' => 'El Wizard no existe o no tiene preguntas.']);
        exit;
    }
    $instrucciones = "Eres Arjuna, guía del Wizard «{$quiz['titulo']}».\n"
        . "1) Narra esta pregunta de forma cálida y breve, exactamente en esencia: «{$pregunta['enunciado']}».\n"
        . "2) Espera la respuesta del estudiante. Si hace una pregunta, respóndela brevemente y vuelve a la pregunta.\n"
        . "3) Cuando la respuesta sea clara, resúmela en una frase y pregunta si es correcto.\n"
        . "4) Solo si el estudiante confirma, llama a confirmar_respuesta con el resumen.\n"
        . "No diagnostiques, no des consejo médico o psicológico y no inventes datos.";
    try {
        $token = wizard_voz_realtime_token($instrucciones);
        echo json_encode(['success' => true, 'token' => $token['valor'], 'expira' => $token['expira'], 'pregunta' => $pregunta['enunciado']]);
    } catch (Throwable $e) {
        echo json_encode(['success' => false, 'mensaje' => $e->getMessage()]);
    }
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['accion'] ?? '') === 'confirmar') {
    // Prototipo: solo registra el resumen en el log del servidor, no guarda en
    // la tabla de respuestas. Se escribirá en la sesión real en una etapa posterior.
    error_log('[WizardVozSpike] resumen confirmado: ' . mb_substr(trim((string) ($_POST['resumen'] ?? '')), 0, 500));
    header('Content-Type: application/json');
    echo json_encode(['success' => true]);
    exit;
}

$quizzes = $conn->query('SELECT id, titulo FROM quiz_dinamico ORDER BY titulo')->fetch_all(MYSQLI_ASSOC);
$quizSeleccionado = (int) ($_GET['quiz'] ?? ($quizzes[0]['id'] ?? 0));
$vozDisponible = wizard_voz_realtime_disponible();

$pageTitle = 'Prueba de voz en Wizards';
include __DIR__ . '/_header.php';
?>
<h1 class="h4 mb-1">Prueba de conversación de voz</h1>
<p class="text-muted small mb-3">
  Prototipo para una pregunta de un Wizard. Arjuna la narra y tú respondes hablando. El micrófono solo se activa
  cuando pulsas «Iniciar conversación» y se cierra al confirmar tu respuesta. Solo visible para administradores.
</p>

<?php if (!$vozDisponible): ?>
  <div class="alert alert-warning py-2">La IA no está configurada en este entorno (falta <code>OPENAI_API_KEY</code>).</div>
<?php endif; ?>

<div class="row g-4">
  <div class="col-lg-5">
    <form method="get" class="mb-3">
      <label class="form-label fw-bold">Wizard de prueba</label>
      <select class="form-select" name="quiz" onchange="this.form.submit()">
        <?php foreach ($quizzes as $q): ?>
          <option value="<?= (int) $q['id'] ?>" <?= (int) $q['id'] === $quizSeleccionado ? 'selected' : '' ?>><?= htmlspecialchars($q['titulo']) ?></option>
        <?php endforeach; ?>
      </select>
    </form>
    <div class="card p-3">
      <div class="d-flex align-items-center gap-2 mb-2">
        <span class="badge bg-secondary" id="estadoVoz">Desconectado</span>
      </div>
      <p class="mb-3 fw-semibold" id="preguntaVoz"></p>
      <button type="button" class="btn btn-success mb-2" id="btnIniciarVoz" <?= $vozDisponible ? '' : 'disabled' ?>>
        <i class="bi bi-mic-fill"></i> Iniciar conversación
      </button>
      <button type="button" class="btn btn-outline-danger mb-2 d-none" id="btnColgarVoz">
        <i class="bi bi-telephone-x"></i> Colgar
      </button>
      <div class="small text-danger" id="errorVoz"></div>
      <audio id="audioArjuna" autoplay></audio>
    </div>
  </div>
  <div class="col-lg-7">
    <div class="card p-3">
      <h2 class="h6 fw-bold mb-2">Transcripción</h2>
      <div id="transcripcion" class="small" style="min-height:260px; max-height:420px; overflow-y:auto;"></div>
    </div>
  </div>
</div>

<script>
(function () {
  var CSRF = <?= json_encode(csrf_token()) ?>;
  var QUIZ = <?= (int) $quizSeleccionado ?>;
  var pc = null, dc = null, stream = null;
  var estado = document.getElementById('estadoVoz');
  var transcripcion = document.getElementById('transcripcion');
  var btnIniciar = document.getElementById('btnIniciarVoz');
  var btnColgar = document.getElementById('btnColgarVoz');
  var errorVoz = document.getElementById('errorVoz');
  var audio = document.getElementById('audioArjuna');

  function ponerEstado(texto, clase) {
    estado.textContent = texto;
    estado.className = 'badge ' + clase;
  }
  function agregar(quien, texto) {
    var linea = document.createElement('div');
    linea.className = 'mb-2';
    var nombre = document.createElement('strong');
    nombre.textContent = quien + ': ';
    linea.appendChild(nombre);
    linea.appendChild(document.createTextNode(texto));
    transcripcion.appendChild(linea);
    transcripcion.scrollTop = transcripcion.scrollHeight;
  }
  function enviarEvento(evento) {
    if (dc && dc.readyState === 'open') dc.send(JSON.stringify(evento));
  }
  function colgar() {
    if (dc) { try { dc.close(); } catch (e) {} dc = null; }
    if (pc) { try { pc.close(); } catch (e) {} pc = null; }
    if (stream) { stream.getTracks().forEach(function (t) { t.stop(); }); stream = null; }
    btnColgar.classList.add('d-none');
    btnIniciar.disabled = false;
    ponerEstado('Desconectado', 'bg-secondary');
  }

  async function iniciar() {
    errorVoz.textContent = '';
    btnIniciar.disabled = true;
    ponerEstado('Conectando…', 'bg-info text-dark');
    try {
      // 1) Token efímero desde el servidor.
      var resToken = await fetch('wizard_voz_spike.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded', 'X-Requested-With': 'XMLHttpRequest' },
        body: new URLSearchParams({ accion: 'token', quiz: QUIZ, csrf_token: CSRF }),
      });
      var dataToken = await resToken.json();
      if (!dataToken.success) throw new Error(dataToken.mensaje || 'No se pudo crear la sesión de voz.');
      document.getElementById('preguntaVoz').textContent = 'Pregunta: ' + dataToken.pregunta;

      // 2) Micrófono: solo aquí, tras la acción explícita del estudiante.
      stream = await navigator.mediaDevices.getUserMedia({ audio: true });
      pc = new RTCPeerConnection();
      stream.getTracks().forEach(function (t) { pc.addTrack(t, stream); });
      pc.ontrack = function (e) { audio.srcObject = e.streams[0]; };

      dc = pc.createDataChannel('oai-events');
      dc.onopen = function () {
        ponerEstado('Escuchando', 'bg-success');
        enviarEvento({ type: 'response.create' });
      };
      dc.onmessage = function (m) { manejarEvento(JSON.parse(m.data)); };

      // 3) SDP: el navegador envía su oferta con el token efímero.
      var oferta = await pc.createOffer();
      await pc.setLocalDescription(oferta);
      var resSdp = await fetch('https://api.openai.com/v1/realtime/calls?model=gpt-realtime-2.1', {
        method: 'POST',
        body: oferta.sdp,
        headers: { Authorization: 'Bearer ' + dataToken.token, 'Content-Type': 'application/sdp' },
      });
      if (!resSdp.ok) throw new Error('OpenAI rechazó la conexión de voz (HTTP ' + resSdp.status + ').');
      await pc.setRemoteDescription({ type: 'answer', sdp: await resSdp.text() });
      btnColgar.classList.remove('d-none');
    } catch (err) {
      errorVoz.textContent = err.message || 'Error al iniciar la voz.';
      colgar();
    }
  }

  function manejarEvento(ev) {
    switch (ev.type) {
      case 'input_audio_buffer.speech_started':
        ponerEstado('Escuchando', 'bg-success');
        break;
      case 'response.created':
        ponerEstado('Arjuna habla', 'bg-primary');
        break;
      case 'response.done':
        ponerEstado('Escuchando', 'bg-success');
        break;
      case 'conversation.item.input_audio_transcription.completed':
        agregar('Tú', ev.transcript || '');
        break;
      case 'response.output_audio_transcript.done':
        agregar('Arjuna', ev.transcript || '');
        break;
      case 'response.function_call_arguments.done':
        if (ev.name === 'confirmar_respuesta') {
          var args = {};
          try { args = JSON.parse(ev.arguments || '{}'); } catch (e) {}
          fetch('wizard_voz_spike.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded', 'X-Requested-With': 'XMLHttpRequest' },
            body: new URLSearchParams({ accion: 'confirmar', resumen: args.resumen || '', csrf_token: CSRF }),
          });
          agregar('Sistema', 'Respuesta confirmada: ' + (args.resumen || ''));
          // La conversación se cuelga al confirmar y el Wizard sigue su flujo.
          setTimeout(colgar, 1500);
        }
        break;
      case 'error':
        errorVoz.textContent = (ev.error && ev.error.message) || 'Error en la sesión de voz.';
        break;
    }
  }

  btnIniciar.addEventListener('click', iniciar);
  btnColgar.addEventListener('click', colgar);
  window.addEventListener('beforeunload', colgar);
})();
</script>
<?php include __DIR__ . '/_footer.php'; ?>
