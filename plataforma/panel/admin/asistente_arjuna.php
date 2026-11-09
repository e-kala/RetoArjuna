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

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['accion'] ?? '') === 'guardar_voz') {
    $esAjax = es_peticion_ajax();
    try {
        asistente_arjuna_voz_guardar_config(
            $conn,
            (string) ($_POST['voz'] ?? 'alloy'),
            (float) ($_POST['velocidad'] ?? 1.0),
            (string) ($_POST['estilo'] ?? 'didactico'),
            trim((string) ($_POST['instrucciones_extra'] ?? ''))
        );
        if ($esAjax) { echo json_encode(['success' => true, 'mensaje' => 'Configuración de voz guardada.']); exit; }
        header('Location: asistente_arjuna.php?voz_guardada=1');
        exit;
    } catch (Throwable $e) {
        if ($esAjax) { echo json_encode(['success' => false, 'mensaje' => $e->getMessage()]); exit; }
        header('Location: asistente_arjuna.php?voz_error=1');
        exit;
    }
}

// Genera (o reutiliza del caché) el audio de un texto con una configuración
// de voz dada — usado tanto por "Probar voz" (el admin arma la config a
// mano en el formulario, sin guardarla todavía) como por el botón opcional
// de escuchar una respuesta ya generada en el chat de prueba.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['accion'] ?? '') === 'generar_audio') {
    header('Content-Type: application/json');
    $texto = trim((string) ($_POST['texto'] ?? ''));
    if ($texto === '') {
        echo json_encode(['success' => false, 'mensaje' => 'No hay texto para convertir a voz.']);
        exit;
    }
    $config = [
        'voz' => (string) ($_POST['voz'] ?? 'alloy'),
        'velocidad' => (float) ($_POST['velocidad'] ?? 1.0),
        'estilo' => (string) ($_POST['estilo'] ?? 'didactico'),
        'instrucciones_extra' => trim((string) ($_POST['instrucciones_extra'] ?? '')),
    ];
    if (!isset(asistente_arjuna_voces_catalogo()[$config['voz']])) {
        echo json_encode(['success' => false, 'mensaje' => 'Voz desconocida.']);
        exit;
    }
    if (!isset(asistente_arjuna_estilos_narracion()[$config['estilo']])) {
        echo json_encode(['success' => false, 'mensaje' => 'Estilo desconocido.']);
        exit;
    }
    try {
        $rutaRelativa = asistente_arjuna_audio_cacheado($texto, $config);
        echo json_encode(['success' => true, 'url' => '../../' . $rutaRelativa]);
    } catch (Throwable $e) {
        echo json_encode(['success' => false, 'mensaje' => $e->getMessage()]);
    }
    exit;
}

$valores = asistente_arjuna_obtener_contexto($conn);
$iaLista = wizard_ia_esta_lista();
$vozConfig = asistente_arjuna_voz_obtener_config($conn);
$vocesCatalogo = asistente_arjuna_voces_catalogo();
$estilosNarracion = asistente_arjuna_estilos_narracion();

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

<hr class="my-5">

<h2 class="h5 fw-bold mb-1">Voz</h2>
<p class="text-muted small mb-3">
  Prototipo de texto-a-voz vía la API de OpenAI (<code>gpt-4o-mini-tts</code>). Configura cómo debería sonar el
  Asistente Arjuna y pruébalo aquí mismo — por ahora solo para ti, no se usa todavía en ninguna pantalla de
  estudiantes.
</p>
<?php if (isset($_GET['voz_guardada'])): ?><div class="alert alert-success py-2">Configuración de voz guardada.</div><?php endif; ?>
<?php if (isset($_GET['voz_error'])): ?><div class="alert alert-danger py-2">No se pudo guardar la configuración de voz.</div><?php endif; ?>

<div class="row g-4">
  <div class="col-lg-7">
    <form method="post" data-ajax-form id="formVoz">
      <?= csrf_field() ?>
      <input type="hidden" name="accion" value="guardar_voz">

      <div class="mb-3">
        <label class="form-label fw-bold">Voz</label>
        <p class="text-muted small mb-2">
          La API de OpenAI no permite elegir género directamente — es una clasificación editorial nuestra, basada
          en cómo suena cada voz, no un parámetro real de la API.
        </p>
        <div class="row g-2 mb-2">
          <div class="col-auto">
            <select class="form-select form-select-sm" id="filtroGeneroVoz">
              <option value="">Todas las voces</option>
              <option value="femenino">Suenan femeninas</option>
              <option value="masculino">Suenan masculinas</option>
              <option value="neutral">Neutras</option>
            </select>
          </div>
        </div>
        <div class="row g-2" id="listaVoces">
          <?php foreach ($vocesCatalogo as $clave => $def): ?>
            <div class="col-6 col-md-4" data-genero-voz="<?= htmlspecialchars($def['genero']) ?>">
              <label class="ra-diseno-card w-100">
                <input type="radio" name="voz" value="<?= htmlspecialchars($clave) ?>" <?= $vozConfig['voz'] === $clave ? 'checked' : '' ?> class="d-none">
                <span class="d-flex justify-content-between align-items-center">
                  <span class="fw-bold small"><?= htmlspecialchars($def['etiqueta']) ?></span>
                  <button type="button" class="btn btn-sm btn-outline-secondary py-0 px-1 ra-btn-escuchar-voz" data-voz="<?= htmlspecialchars($clave) ?>" title="Escuchar muestra de esta voz"><i class="bi bi-play-fill"></i></button>
                </span>
                <span class="d-block text-muted" style="font-size:.72rem;"><?= htmlspecialchars($def['descripcion']) ?></span>
              </label>
            </div>
          <?php endforeach; ?>
        </div>
      </div>

      <div class="row g-3 mb-3">
        <div class="col-md-6">
          <label class="form-label fw-bold">Velocidad</label>
          <input type="range" class="form-range" name="velocidad" id="inputVelocidad" min="0.25" max="2" step="0.05" value="<?= htmlspecialchars((string) $vozConfig['velocidad']) ?>">
          <div class="text-muted small">Actual: <strong id="valorVelocidad"><?= htmlspecialchars((string) $vozConfig['velocidad']) ?>x</strong> (0.25x a 2x — la API admite hasta 4x, pero rara vez suena bien más allá de 2x)</div>
        </div>
        <div class="col-md-6">
          <label class="form-label fw-bold">Estilo de narración</label>
          <select class="form-select" name="estilo" id="selectEstilo">
            <?php foreach ($estilosNarracion as $clave => $def): ?>
              <option value="<?= htmlspecialchars($clave) ?>" <?= $vozConfig['estilo'] === $clave ? 'selected' : '' ?>><?= htmlspecialchars($def['etiqueta']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>

      <div class="mb-3">
        <label class="form-label fw-bold">Instrucciones personalizadas (opcional)</label>
        <p class="text-muted small mb-2">Se combinan con el estilo elegido — lenguaje natural, ej. "con acento neutro", "haz pausas breves entre ideas", "evita sonar robótico".</p>
        <textarea class="form-control" name="instrucciones_extra" id="inputInstruccionesVoz" rows="2"><?= htmlspecialchars((string) $vozConfig['instrucciones_extra']) ?></textarea>
      </div>

      <button type="submit" class="btn btn-success">Guardar configuración de voz</button>
    </form>
  </div>

  <div class="col-lg-5">
    <div class="card p-3" style="position:sticky; top:90px;">
      <h2 class="h6 fw-bold mb-1">Probar voz</h2>
      <p class="text-muted small">Genera audio real con la configuración de arriba (aunque no la hayas guardado todavía) y lo reproduce aquí.</p>
      <textarea class="form-control mb-2" id="inputTextoPrueba" rows="4" maxlength="4096" placeholder="Escribe el texto que quieres escuchar…">Bienvenido a Reto Arjuna. Soy tu guía en este proceso de aprendizaje.</textarea>
      <button type="button" class="btn btn-primary mb-2" id="btnProbarVoz" <?= $iaLista ? '' : 'disabled' ?>>
        <i class="bi bi-soundwave"></i> Probar voz
      </button>
      <div id="estadoProbarVoz" class="text-muted small mb-2"></div>
      <audio id="reproductorPrueba" controls class="w-100 d-none"></audio>
    </div>
  </div>
</div>

<audio id="reproductorMuestraVoz" class="d-none"></audio>

<style>
  .ra-chat-burbuja { padding: 8px 12px; border-radius: 12px; margin-bottom: 8px; font-size: .88rem; white-space: pre-wrap; }
  .ra-chat-burbuja-usuario { background: #fff3d6; margin-left: 20%; }
  .ra-chat-burbuja-asistente { background: #f0f0f0; margin-right: 20%; }
  .ra-chat-burbuja-error { background: #f8d7da; color: #842029; }
  .ra-chat-burbuja-asistente .ra-btn-escuchar-respuesta { margin-top: 6px; }
  .ra-diseno-card {
    display: block;
    border: 2px solid #e5e0d4;
    border-radius: 10px;
    padding: 8px 10px;
    cursor: pointer;
  }
  .ra-diseno-card:has(input:checked) { border-color: #f7931e; background: #fff8ee; }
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
        var burbuja = document.createElement('div');
        burbuja.className = 'ra-chat-burbuja ra-chat-burbuja-asistente';
        var textoResp = document.createElement('div');
        textoResp.textContent = data.respuesta;
        burbuja.appendChild(textoResp);

        var btnEscuchar = document.createElement('button');
        btnEscuchar.type = 'button';
        btnEscuchar.className = 'btn btn-sm btn-outline-secondary ra-btn-escuchar-respuesta';
        btnEscuchar.innerHTML = '<i class="bi bi-volume-up"></i> Escuchar';
        btnEscuchar.addEventListener('click', function () { escucharTexto(data.respuesta, btnEscuchar); });
        burbuja.appendChild(btnEscuchar);

        mensajes.appendChild(burbuja);
      } else {
        mensajes.insertAdjacentHTML('beforeend', '<div class="ra-chat-burbuja ra-chat-burbuja-error">' + (data.mensaje || 'No se pudo obtener respuesta.').replace(/[<>&]/g, function (c) { return { '<': '&lt;', '>': '&gt;', '&': '&amp;' }[c]; }) + '</div>');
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

  // --- Voz ---
  var CSRF_TOKEN = <?= json_encode(csrf_token()) ?>;

  document.getElementById('filtroGeneroVoz').addEventListener('change', function () {
    var genero = this.value;
    document.querySelectorAll('#listaVoces [data-genero-voz]').forEach(function (col) {
      col.classList.toggle('d-none', genero !== '' && col.dataset.generoVoz !== genero);
    });
  });

  document.getElementById('inputVelocidad').addEventListener('input', function () {
    document.getElementById('valorVelocidad').textContent = parseFloat(this.value).toFixed(2) + 'x';
  });

  function configVozActual() {
    var vozSeleccionada = document.querySelector('input[name="voz"]:checked');
    return {
      voz: vozSeleccionada ? vozSeleccionada.value : 'alloy',
      velocidad: document.getElementById('inputVelocidad').value,
      estilo: document.getElementById('selectEstilo').value,
      instrucciones_extra: document.getElementById('inputInstruccionesVoz').value,
    };
  }

  // Genera audio para $texto con la config de voz actual del formulario
  // (salvo overrideVoz, usado por "escuchar muestra" de una voz específica
  // que no es necesariamente la seleccionada en el formulario) y lo
  // reproduce en $reproductor. $boton se deshabilita mientras genera.
  async function generarYReproducir(texto, reproductor, boton, overrideVoz, elementoEstado) {
    if (boton) boton.disabled = true;
    if (elementoEstado) elementoEstado.textContent = 'Generando audio…';
    var config = configVozActual();
    if (overrideVoz) config.voz = overrideVoz;
    try {
      var res = await fetch('asistente_arjuna.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded', 'X-Requested-With': 'XMLHttpRequest' },
        body: new URLSearchParams(Object.assign({ accion: 'generar_audio', texto: texto, csrf_token: CSRF_TOKEN }, config)),
      });
      var data = await res.json();
      if (!data.success) {
        if (elementoEstado) elementoEstado.textContent = data.mensaje || 'No se pudo generar el audio.';
        return;
      }
      reproductor.src = data.url + '?t=' + Date.now();
      reproductor.classList.remove('d-none');
      await reproductor.play();
      if (elementoEstado) elementoEstado.textContent = '';
    } catch (err) {
      if (elementoEstado) elementoEstado.textContent = 'Error de conexión al generar el audio.';
    } finally {
      if (boton) boton.disabled = false;
    }
  }

  function escucharTexto(texto, boton) {
    var reproductor = document.getElementById('reproductorMuestraVoz');
    generarYReproducir(texto, reproductor, boton, null, null);
  }

  document.getElementById('btnProbarVoz').addEventListener('click', function () {
    var texto = document.getElementById('inputTextoPrueba').value.trim();
    if (!texto) return;
    generarYReproducir(texto, document.getElementById('reproductorPrueba'), this, null, document.getElementById('estadoProbarVoz'));
  });

  document.querySelectorAll('.ra-btn-escuchar-voz').forEach(function (boton) {
    boton.addEventListener('click', function (e) {
      e.preventDefault(); // evita que el click marque el radio de la tarjeta sin querer
      e.stopPropagation();
      var vozId = boton.dataset.voz;
      generarYReproducir('Hola, soy ' + vozId + '. Así sueno al narrar un texto.', document.getElementById('reproductorMuestraVoz'), boton, vozId, null);
    });
  });
</script>
<?php include __DIR__ . '/_footer.php'; ?>
