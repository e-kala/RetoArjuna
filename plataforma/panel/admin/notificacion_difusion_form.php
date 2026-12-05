<?php
require_once __DIR__ . '/../../backend/auth.php';
require_role('admin');
requerir_csrf_form();

notificaciones_unificacion_asegurar_esquema($conn);

$audienciaLabel = notificaciones_programadas_audiencias();
$condicionesDef = email_condiciones_definicion();
$disenos = email_disenos_plantilla_catalogo();
$eventosDisponibles = $conn->query("SELECT id, titulo FROM eventos WHERE activo = 1 ORDER BY fecha_inicio DESC")->fetch_all(MYSQLI_ASSOC);
$cursosDisponibles = $conn->query('SELECT id, titulo FROM cursos ORDER BY titulo ASC')->fetch_all(MYSQLI_ASSOC);
$adminsDisponibles = notificaciones_admins($conn);

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $esAjax = es_peticion_ajax();
    $titulo = trim($_POST['titulo'] ?? '');
    $mensaje = mb_substr(trim($_POST['mensaje'] ?? ''), 0, NOTIFICACION_MENSAJE_MAX);
    $enlace = trim($_POST['enlace'] ?? '');
    // "A quiénes": mismo helper que el contador de destinatarios
    // (notificacion_audiencia_contar.php), para que se envíe a quien se contó.
    $quienes = notificaciones_audiencia_desde_post($_POST);
    $audiencia = $quienes['audiencia'];
    $eventoId = $quienes['evento_id'];
    $condicionesJson = $quienes['condiciones_json'];
    $error = $quienes['error'];
    $canalBandeja = isset($_POST['canal_bandeja']);
    $canalPush = isset($_POST['canal_push']);
    $canalWhatsapp = isset($_POST['canal_whatsapp']);
    $canalCorreo = isset($_POST['canal_correo']);
    $diseno = (string) ($_POST['diseno'] ?? 'clasico');
    if (!isset($disenos[$diseno])) $diseno = 'clasico';
    $mensajeCorreoHtml = trim((string) ($_POST['mensaje_correo_html'] ?? ''));
    $cuando = (string) ($_POST['cuando'] ?? 'ahora');

    if ($error === '' && $titulo === '') {
        $error = 'El título es obligatorio.';
    } elseif ($error === '' && !$canalBandeja && !$canalPush && !$canalWhatsapp && !$canalCorreo) {
        $error = 'Elige al menos un canal (bandeja, push, WhatsApp o correo).';
    } elseif ($error === '' && $canalCorreo && ($mensajeCorreoHtml === '' || $mensajeCorreoHtml === '<p><br></p>')) {
        $error = 'Escribe el contenido del correo, o desmarca el canal de correo.';
    } else {
        if ($enlace === '') $enlace = 'panel/dashboard.php'; // index.php solo ya no es una página (redirige con aviso de error)
        $miId = (int) $_SESSION['usuario_perfil_id'];
        // El canal correo usa su propio contenido (HTML rico, con diseño) —
        // el "mensaje" corto sigue siendo lo que ven bandeja/push/WhatsApp.
        // Aquí se empaquetan ambos: notificaciones_enviar_segmentada_con_canales()
        // solo necesita el HTML si canal_correo está activo.
        $mensajeParaCanalesCortos = $mensaje !== '' ? $mensaje : null;

        if ($cuando === 'programada') {
            $enviarEn = trim((string) ($_POST['enviar_en'] ?? ''));
            $enviarEnTs = $enviarEn !== '' ? strtotime($enviarEn) : false;
            if (!$enviarEnTs || $enviarEnTs <= time()) {
                $error = 'Elige una fecha y hora futura para programar el envío.';
            } else {
                notificacion_programada_crear(
                    $conn, $titulo, $mensajeParaCanalesCortos, $enlace,
                    $audiencia, $eventoId, $canalBandeja, $canalPush, $canalWhatsapp,
                    $canalCorreo, $diseno, $condicionesJson,
                    date('Y-m-d H:i:s', $enviarEnTs), $miId,
                    $canalCorreo ? $mensajeCorreoHtml : null
                );
                $destino = 'notificaciones_config.php?programada=1';
            }
        } else {
            $total = notificaciones_enviar_segmentada_con_canales(
                $conn, $titulo, $mensajeParaCanalesCortos, $enlace,
                $audiencia, $eventoId, $canalBandeja, $canalPush, $canalWhatsapp, $miId,
                $canalCorreo, $diseno, $condicionesJson,
                $canalCorreo ? $mensajeCorreoHtml : null
            );
            $destino = 'notificaciones_config.php?enviada=1&total=' . $total;
        }

        if ($error === '') {
            if ($esAjax) { echo json_encode(['success' => true, 'redirect' => $destino]); exit; }
            header('Location: ' . $destino);
            exit;
        }
    }

    if ($esAjax && $error !== '') {
        echo json_encode(['success' => false, 'mensaje' => $error]);
        exit;
    }
}

$pageTitle = 'Nueva notificación';
include __DIR__ . '/_header.php';
?>
<h1 class="h4 mb-3">Nueva notificación</h1>
<p class="text-muted small">
  Úsalo para avisos que no encajan en "contenido nuevo" (curso/evento/producto/noticia) — un cambio importante,
  una promoción por tiempo limitado, mantenimiento programado, etc. Un mismo aviso puede llegar por varios canales
  a la vez, incluyendo correo electrónico.
</p>
<?php if ($error): ?><div class="alert alert-danger"><?= htmlspecialchars($error) ?></div><?php endif; ?>
<form method="post" class="row g-3" id="formNotificacion" style="max-width:760px;">
  <?= csrf_field() ?>

  <div class="col-12">
    <h2 class="h6 text-muted text-uppercase">Qué</h2>
  </div>
  <div class="col-12">
    <label class="form-label">Título</label>
    <input class="form-control" name="titulo" maxlength="200" required autofocus>
  </div>
  <div class="col-12">
    <label class="form-label">Mensaje (bandeja/push/WhatsApp)</label>
    <textarea class="form-control" name="mensaje" id="mensajeCorto" rows="4" maxlength="<?= NOTIFICACION_MENSAJE_MAX ?>"></textarea>
    <div class="form-text d-flex justify-content-between gap-3">
      <span>Texto plano — lo que se ve en la campana, la notificación push y WhatsApp. En el celular, el push solo muestra las primeras líneas; para un texto largo con formato usa el canal <strong>Correo electrónico</strong>.</span>
      <span class="text-nowrap" id="mensajeCortoConteo">0 / <?= NOTIFICACION_MENSAJE_MAX ?></span>
    </div>
  </div>
  <div class="col-12">
    <label class="form-label">A dónde lleva al hacer click (opcional)</label>
    <input class="form-control" name="enlace" placeholder="index.php?action=noticias">
    <div class="form-text">Ruta dentro de la plataforma, relativa a <?= htmlspecialchars(BASE_URL) ?>/ — por ejemplo <code>index.php?action=membresia</code>. Vacío = lleva al inicio.</div>
  </div>

  <div class="col-12 mt-4">
    <h2 class="h6 text-muted text-uppercase">A quiénes</h2>
  </div>
  <div class="col-md-6">
    <label class="form-label">Audiencia</label>
    <select class="form-select" name="audiencia" id="selectAudiencia">
      <?php foreach ($audienciaLabel as $valor => $etiqueta): ?>
        <option value="<?= htmlspecialchars($valor) ?>"><?= htmlspecialchars($etiqueta) ?></option>
      <?php endforeach; ?>
    </select>
  </div>
  <div class="col-md-6 d-none" id="bloqueInactivos">
    <label class="form-label" for="diasInactivo">Sin conectarse desde hace más de</label>
    <div class="input-group" style="max-width:260px;">
      <input type="number" class="form-control" name="dias_inactivo" id="diasInactivo" value="30" min="1" max="3650">
      <span class="input-group-text">días</span>
    </div>
    <div class="d-flex gap-1 mt-1">
      <?php foreach ([30, 60, 90, 180] as $d): ?>
        <button type="button" class="btn btn-sm btn-outline-secondary" data-dias="<?= $d ?>"><?= $d ?></button>
      <?php endforeach; ?>
    </div>
  </div>
  <div class="col-md-6 d-none" id="bloqueEventoAudiencia">
    <label class="form-label">Evento</label>
    <select class="form-select" name="evento_id">
      <option value="">— Elige un evento —</option>
      <?php foreach ($eventosDisponibles as $ev): ?>
        <option value="<?= (int) $ev['id'] ?>"><?= htmlspecialchars($ev['titulo']) ?></option>
      <?php endforeach; ?>
    </select>
  </div>
  <div class="col-12 d-none" id="bloqueCondiciones">
    <label class="form-label">Condiciones (se combinan con el conector elegido)</label>
    <div class="mb-2">
      <select class="form-select form-select-sm" name="operador_logico" id="selectOperadorLogico" style="max-width:260px;">
        <option value="AND">Cumple TODAS las condiciones (Y)</option>
        <option value="OR">Cumple ALGUNA condición (O)</option>
      </select>
    </div>
    <div id="listaCondiciones"></div>
    <button type="button" class="btn btn-sm btn-outline-secondary mt-1" id="btnAgregarCondicion"><i class="bi bi-plus-lg"></i> Agregar condición</button>
  </div>
  <div class="col-12" id="bloqueCopiaAdmins">
    <label class="form-label mb-1">También enviar a administradores <span class="text-muted fw-normal small">(además de la audiencia, por los mismos canales)</span></label>
    <div class="d-flex flex-wrap gap-3 align-items-center">
      <?php foreach ($adminsDisponibles as $adm): ?>
        <div class="form-check mb-0">
          <input class="form-check-input" type="checkbox" name="copia_admins[]" value="<?= (int) $adm['id'] ?>" id="copiaAdmin<?= (int) $adm['id'] ?>">
          <label class="form-check-label" for="copiaAdmin<?= (int) $adm['id'] ?>" title="<?= htmlspecialchars((string) $adm['email_cache']) ?>"><?= htmlspecialchars((string) $adm['username_cache']) ?></label>
        </div>
      <?php endforeach; ?>
      <button type="button" class="btn btn-sm btn-link p-0" id="btnCopiaTodosAdmins">Todos</button>
    </div>
  </div>
  <div class="col-12">
    <div class="alert alert-light border py-2 mb-0 small" id="conteoAudiencia" aria-live="polite">Calculando destinatarios…</div>
    <div class="form-text d-none" id="avisoInactivos">
      Quien lleva tiempo sin entrar no ve la bandeja interna: para que el aviso de verdad le llegue, marca
      <strong>Correo electrónico</strong> (y push, si tiene la app).
    </div>
  </div>

  <div class="col-12 mt-4">
    <h2 class="h6 text-muted text-uppercase">Dónde</h2>
  </div>
  <div class="col-12 d-flex gap-4 flex-wrap">
    <div class="form-check"><input class="form-check-input" type="checkbox" name="canal_bandeja" id="canalBandeja" checked><label class="form-check-label" for="canalBandeja">Bandeja interna</label></div>
    <div class="form-check"><input class="form-check-input" type="checkbox" name="canal_push" id="canalPush" checked><label class="form-check-label" for="canalPush">Notificación push (app)</label></div>
    <div class="form-check"><input class="form-check-input" type="checkbox" name="canal_whatsapp" id="canalWhatsapp"><label class="form-check-label" for="canalWhatsapp">WhatsApp</label></div>
    <div class="form-check"><input class="form-check-input" type="checkbox" name="canal_correo" id="canalCorreo"><label class="form-check-label" for="canalCorreo">Correo electrónico</label></div>
  </div>
  <div class="col-12"><p class="form-text mb-0">WhatsApp solo se envía si hay una plantilla activa configurada para avisos de admin (ver abajo en Notificaciones).</p></div>

  <div class="col-12 d-none" id="bloqueCanalCorreo">
    <label class="form-label mt-2">Diseño del correo</label>
    <div class="row g-2 mb-3">
      <?php $primero = true; foreach ($disenos as $clave => $def): ?>
        <div class="col-6 col-md-4">
          <label class="ra-diseno-card w-100">
            <input type="radio" name="diseno" value="<?= htmlspecialchars($clave) ?>" <?= $primero ? 'checked' : '' ?> class="d-none">
            <span class="d-block fw-bold small"><?= htmlspecialchars($def['nombre']) ?></span>
            <span class="d-block text-muted" style="font-size:.74rem;"><?= htmlspecialchars($def['descripcion']) ?></span>
          </label>
        </div>
      <?php $primero = false; endforeach; ?>
    </div>
    <label class="form-label">Contenido del correo</label>
    <button type="button" class="btn btn-sm btn-link p-0 mb-1" id="btnCopiarMensajeCorto">Usar el mismo texto del mensaje corto</button>
    <div id="editorMensajeCorreo" style="min-height:220px;"></div>
    <textarea name="mensaje_correo_html" id="mensajeCorreoHtmlOculto" class="d-none"></textarea>
  </div>

  <div class="col-12 mt-4">
    <h2 class="h6 text-muted text-uppercase">Cuándo</h2>
  </div>
  <div class="col-12">
    <div class="form-check form-check-inline">
      <input class="form-check-input" type="radio" name="cuando" id="cuandoAhora" value="ahora" checked>
      <label class="form-check-label" for="cuandoAhora">Enviar ahora</label>
    </div>
    <div class="form-check form-check-inline">
      <input class="form-check-input" type="radio" name="cuando" id="cuandoProgramada" value="programada">
      <label class="form-check-label" for="cuandoProgramada">Programar fecha y hora</label>
    </div>
  </div>
  <div class="col-md-6 d-none" id="bloqueFechaProgramada">
    <label class="form-label">Enviar el</label>
    <input type="datetime-local" class="form-control" name="enviar_en">
    <div class="form-text">Un proceso revisa periódicamente las notificaciones programadas y las envía en cuanto llega su hora.</div>
  </div>

  <div class="col-12 mt-3">
    <button class="btn btn-success" id="btnGuardarNotificacion">Guardar notificación</button>
    <a href="notificaciones_config.php" class="btn btn-outline-secondary">Cancelar</a>
  </div>
</form>

<template id="tplCondicion">
  <div class="ra-condicion-fila d-flex gap-2 align-items-start mb-2">
    <select class="form-select form-select-sm ra-condicion-campo" style="max-width:280px;">
      <?php foreach ($condicionesDef as $campo => $def): ?>
        <option value="<?= htmlspecialchars($campo) ?>" data-tipo="<?= htmlspecialchars($def['tipo']) ?>"><?= htmlspecialchars($def['etiqueta']) ?></option>
      <?php endforeach; ?>
    </select>
    <span class="ra-condicion-valor-wrap"></span>
    <button type="button" class="btn btn-sm btn-outline-danger ra-condicion-quitar"><i class="bi bi-trash"></i></button>
  </div>
</template>

<style>
  .ra-diseno-card {
    display: block;
    border: 2px solid #e5e0d4;
    border-radius: 10px;
    padding: 10px 12px;
    cursor: pointer;
  }
  .ra-diseno-card:has(input:checked) { border-color: #f7931e; background: #fff8ee; }
</style>

<script>
  var CURSOS = <?= json_encode($cursosDisponibles) ?>;
  (function () {
    var campo = document.getElementById('mensajeCorto'), conteo = document.getElementById('mensajeCortoConteo');
    var max = Number(campo.getAttribute('maxlength'));
    function pintar() {
      conteo.textContent = campo.value.length + ' / ' + max;
      conteo.classList.toggle('text-danger', campo.value.length >= max);
    }
    campo.addEventListener('input', pintar);
    pintar();
  })();
  var EVENTOS = <?= json_encode($eventosDisponibles) ?>;
  var ADMINS = <?= json_encode(array_map(static fn ($a) => ['id' => (int) $a['id'], 'titulo' => $a['username_cache']], $adminsDisponibles)) ?>;
  var CONDICIONES_DEF = <?= json_encode($condicionesDef) ?>;

  document.getElementById('selectAudiencia').addEventListener('change', function () {
    document.getElementById('bloqueEventoAudiencia').classList.toggle('d-none', this.value !== 'inscritos');
    document.getElementById('bloqueInactivos').classList.toggle('d-none', this.value !== 'inactivos');
    document.getElementById('avisoInactivos').classList.toggle('d-none', this.value !== 'inactivos');
    document.getElementById('bloqueCondiciones').classList.toggle('d-none', this.value !== 'personalizado');
    if (this.value === 'personalizado' && listaCondiciones.children.length === 0) agregarFilaCondicion();
  });
  document.getElementById('btnCopiaTodosAdmins').addEventListener('click', function () {
    var casillas = document.querySelectorAll('input[name="copia_admins[]"]');
    var todas = Array.prototype.every.call(casillas, function (c) { return c.checked; });
    casillas.forEach(function (c) { c.checked = !todas; });
    this.textContent = todas ? 'Todos' : 'Ninguno';
    contarAudiencia();
  });
  document.querySelectorAll('#bloqueInactivos [data-dias]').forEach(function (b) {
    b.addEventListener('click', function () {
      document.getElementById('diasInactivo').value = b.dataset.dias;
      contarAudiencia();
    });
  });

  // Las filas de condiciones usan name="condiciones[i][campo|valor]" — se
  // numeran aquí, antes de enviar o de contar destinatarios.
  function nombrarCondiciones() {
    listaCondiciones.querySelectorAll('.ra-condicion-fila').forEach(function (fila, i) {
      fila.querySelector('.ra-condicion-campo').name = 'condiciones[' + i + '][campo]';
      var valorInput = fila.querySelector('.ra-condicion-valor');
      if (valorInput) valorInput.name = 'condiciones[' + i + '][valor]';
    });
  }

  // «Llegará a N personas»: el servidor resuelve la audiencia con la misma
  // función que el envío (notificacion_audiencia_contar.php).
  var conteoEl = document.getElementById('conteoAudiencia');
  var conteoTimer = null, conteoPeticion = 0;
  function contarAudiencia() {
    clearTimeout(conteoTimer);
    conteoTimer = setTimeout(function () {
      var id = ++conteoPeticion;
      nombrarCondiciones();
      var form = document.getElementById('formNotificacion');
      var datos = new FormData();
      ['csrf_token', 'audiencia', 'evento_id', 'dias_inactivo', 'operador_logico'].forEach(function (n) {
        if (form.elements[n]) datos.append(n, form.elements[n].value);
      });
      form.querySelectorAll('input[name="copia_admins[]"]:checked').forEach(function (c) { datos.append('copia_admins[]', c.value); });
      listaCondiciones.querySelectorAll('[name^="condiciones["]').forEach(function (el) { datos.append(el.name, el.value); });
      conteoEl.textContent = 'Calculando destinatarios…';
      fetch('notificacion_audiencia_contar.php', { method: 'POST', body: datos, credentials: 'same-origin' })
        .then(function (r) { if (!r.ok) throw new Error('HTTP ' + r.status); return r.json(); })
        .then(function (d) {
          if (id !== conteoPeticion) return;
          conteoEl.classList.toggle('alert-warning', !!d.error || d.total === 0);
          conteoEl.classList.toggle('alert-light', !d.error && d.total > 0);
          if (d.error) { conteoEl.textContent = d.error; return; }
          conteoEl.innerHTML = d.total === 0
            ? 'Ninguna persona cumple esta audiencia.'
            : 'Llegará a <strong>' + d.total + '</strong> ' + (d.total === 1 ? 'persona' : 'personas') +
              ' · ' + d.app + ' con la app' +
              (d.copia_admins ? ' · incluye copia a ' + d.copia_admins + (d.copia_admins === 1 ? ' admin' : ' admins') : '') +
              (d.solo_prueba ? ' · <strong>solo cuentas de prueba</strong>' : ' · sin cuentas de prueba (los admins sí cuentan) ni desactivadas');
        })
        .catch(function () {
          if (id === conteoPeticion) conteoEl.textContent = 'No se pudo calcular a cuántas personas llegará.';
        });
    }, 250);
  }
  var formAudiencia = document.getElementById('formNotificacion');
  formAudiencia.addEventListener('change', function (e) {
    if (e.target.closest('#selectAudiencia, #bloqueEventoAudiencia, #bloqueInactivos, #bloqueCondiciones, #bloqueCopiaAdmins')) contarAudiencia();
  });
  formAudiencia.addEventListener('input', function (e) {
    if (e.target.closest('#bloqueInactivos, #bloqueCondiciones')) contarAudiencia();
  });
  formAudiencia.addEventListener('click', function (e) {
    if (e.target.closest('.ra-condicion-quitar, #btnAgregarCondicion')) setTimeout(contarAudiencia, 0);
  });
  document.addEventListener('DOMContentLoaded', contarAudiencia);
  document.querySelectorAll('input[name="cuando"]').forEach(function (radio) {
    radio.addEventListener('change', function () {
      document.getElementById('bloqueFechaProgramada').classList.toggle('d-none', document.getElementById('cuandoProgramada').checked === false);
    });
  });
  document.getElementById('canalCorreo').addEventListener('change', function () {
    document.getElementById('bloqueCanalCorreo').classList.toggle('d-none', !this.checked);
  });
  document.getElementById('btnCopiarMensajeCorto').addEventListener('click', function () {
    var textoMensaje = document.querySelector('textarea[name="mensaje"]').value.trim();
    if (!textoMensaje) return;
    if (window.pfEditorCorreo) {
      window.pfEditorCorreo.quill.root.innerHTML = '<p>' + textoMensaje.replace(/\n/g, '</p><p>') + '</p>';
    }
  });

  var listaCondiciones = document.getElementById('listaCondiciones');
  var tplCondicion = document.getElementById('tplCondicion');

  function valorWrapPara(campo, fila) {
    var tipo = CONDICIONES_DEF[campo].tipo;
    var wrap = fila.querySelector('.ra-condicion-valor-wrap');
    wrap.innerHTML = '';
    if (tipo === 'dias') {
      var input = document.createElement('input');
      input.type = 'number';
      input.min = '1';
      input.className = 'form-control form-control-sm ra-condicion-valor';
      input.style.maxWidth = '110px';
      input.placeholder = 'días';
      input.name = 'condiciones[][valor]';
      wrap.appendChild(input);
    } else if (tipo === 'curso' || tipo === 'evento' || tipo === 'admin') {
      var select = document.createElement('select');
      select.className = 'form-select form-select-sm ra-condicion-valor';
      select.style.maxWidth = '280px';
      select.name = 'condiciones[][valor]';
      var lista = tipo === 'curso' ? CURSOS : (tipo === 'admin' ? ADMINS : EVENTOS);
      var opcionVacia = document.createElement('option');
      opcionVacia.value = '';
      opcionVacia.textContent = { curso: '— Elige un curso —', evento: '— Elige un evento —', admin: '— Elige un administrador —' }[tipo];
      select.appendChild(opcionVacia);
      lista.forEach(function (item) {
        var opt = document.createElement('option');
        opt.value = item.id;
        opt.textContent = item.titulo;
        select.appendChild(opt);
      });
      wrap.appendChild(select);
    }
  }

  function agregarFilaCondicion() {
    var fila = tplCondicion.content.firstElementChild.cloneNode(true);
    listaCondiciones.appendChild(fila);
    var selectCampo = fila.querySelector('.ra-condicion-campo');
    valorWrapPara(selectCampo.value, fila);
    selectCampo.addEventListener('change', function () { valorWrapPara(selectCampo.value, fila); });
    fila.querySelector('.ra-condicion-quitar').addEventListener('click', function () { fila.remove(); });
  }
  document.getElementById('btnAgregarCondicion').addEventListener('click', agregarFilaCondicion);

  // Editor de contenido del correo — mismo PfEditor que Campañas de correo,
  // solo se inicializa si existe el contenedor (siempre existe aquí, pero
  // queda consistente con el patrón del resto del admin).
  document.addEventListener('DOMContentLoaded', function () {
    if (!window.PfEditor) return;
    var editor = PfEditor.crear({
      contenedor: '#editorMensajeCorreo',
      contexto: 'admin',
      placeholder: 'Escribe el contenido del correo…',
      csrfToken: <?= json_encode(csrf_token()) ?>,
      capacidades: { video: true, undoRedo: true },
    });
    window.pfEditorCorreo = editor;
  });

  document.getElementById('formNotificacion').addEventListener('submit', function (e) {
    // Mismo motivo que en email_campana_form.php: el textarea oculto NO
    // lleva "required" — la validación de "correo sin contenido" se hace en
    // PHP tras recibir el valor ya sincronizado aquí, nunca antes del submit.
    if (window.pfEditorCorreo) {
      document.getElementById('mensajeCorreoHtmlOculto').value = window.pfEditorCorreo.sincronizar();
    }
    nombrarCondiciones();
  });
</script>
<script src="../../assets/pf_editor.js?v=29"></script>
<?php include __DIR__ . '/_footer.php'; ?>
