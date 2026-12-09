<?php
require_once __DIR__ . '/../../backend/auth.php';
require_once __DIR__ . '/../../backend/mailer.php';
require_once __DIR__ . '/../../backend/email_campanas_segmentos.php';
require_role('admin');
requerir_csrf_form();

email_campanas_asegurar_esquema($conn);

$segmentoLabel = $GLOBALS['email_campana_segmento_label'];
$condicionesDef = email_condiciones_definicion();
$disenos = email_disenos_plantilla_catalogo();

$cursosDisponibles = $conn->query('SELECT id, titulo FROM cursos ORDER BY titulo ASC')->fetch_all(MYSQLI_ASSOC);
$eventosDisponibles = $conn->query('SELECT id, titulo FROM eventos ORDER BY titulo ASC')->fetch_all(MYSQLI_ASSOC);

// El envío real NO ocurre aquí — este POST solo crea la fila de la campaña
// (asunto/mensaje/segmento ya fijos, no se pueden editar después de esto) y
// el navegador la manda en lotes pequeños a email_campana_enviar_lote.php,
// sin límite de tiempo por lote y con progreso visible — con listas grandes,
// un solo envío síncrono podía exceder el timeout del servidor y cortarse a
// la mitad sin terminar de avisarle a todos.
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $esAjax = es_peticion_ajax();
    $asunto = trim($_POST['asunto'] ?? '');
    $mensajeHtml = trim($_POST['mensaje_html'] ?? '');
    $segmento = $_POST['segmento'] ?? 'todos';
    if (!isset($segmentoLabel[$segmento])) {
        $segmento = 'todos';
    }
    $diseno = (string) ($_POST['diseno'] ?? 'clasico');
    if (!isset($disenos[$diseno])) {
        $diseno = 'clasico';
    }

    $condicionesJson = null;
    if ($segmento === 'personalizado') {
        [$condicionesValidas, $operadorLogico] = email_condiciones_sanitizar($_POST);
        if (!$condicionesValidas) {
            $error = 'Agrega al menos una condición válida para el segmento personalizado.';
        } else {
            $condicionesJson = json_encode(['operador_logico' => $operadorLogico, 'condiciones' => $condicionesValidas]);
        }
    }

    if ($error === '' && ($asunto === '' || $mensajeHtml === '')) {
        $error = 'El asunto y el mensaje son obligatorios.';
    }

    if ($error === '') {
        $miId = (int) $_SESSION['usuario_perfil_id'];
        $sqlSegmento = email_campana_resolver_sql($conn, $segmento, $condicionesJson);
        $totalDestinatarios = (int) $conn->query("SELECT COUNT(*) AS n FROM ({$sqlSegmento}) t")->fetch_assoc()['n'];

        $stmtCampana = $conn->prepare(
            'INSERT INTO email_campanas (asunto, cuerpo_html, diseno, segmento, condiciones_json, creado_por, total_destinatarios)
             VALUES (?, ?, ?, ?, ?, ?, ?)'
        );
        $stmtCampana->bind_param('sssssii', $asunto, $mensajeHtml, $diseno, $segmento, $condicionesJson, $miId, $totalDestinatarios);
        $stmtCampana->execute();
        $campanaId = $stmtCampana->insert_id;
        $stmtCampana->close();

        if ($esAjax) {
            echo json_encode(['success' => true, 'campana_id' => $campanaId, 'total' => $totalDestinatarios]);
            exit;
        }
    }

    if ($esAjax && $error !== '') {
        echo json_encode(['success' => false, 'mensaje' => $error]);
        exit;
    }
}

$conteosPorSegmento = [];
foreach (array_keys($segmentoLabel) as $seg) {
    if ($seg === 'personalizado') continue;
    $conteosPorSegmento[$seg] = email_campana_contar($conn, $seg);
}

$pageTitle = 'Nueva campaña de correo';
include __DIR__ . '/_header.php';
?>
<h1 class="h4 mb-3">Nueva campaña de correo</h1>
<p class="text-muted small">
  Se enviará por correo real de inmediato al segmento elegido, en lotes pequeños con progreso visible. Revisa bien
  antes de mandar — no hay forma de cancelar un envío ya en curso.
</p>
<?php if ($error): ?><div class="alert alert-danger"><?= htmlspecialchars($error) ?></div><?php endif; ?>

<form method="post" id="formCampana" class="row g-3" style="max-width:720px;">
  <?= csrf_field() ?>

  <div class="col-12">
    <label class="form-label">Enviar a</label>
    <select class="form-select" name="segmento" id="selectSegmento" required>
      <?php foreach ($segmentoLabel as $seg => $etiqueta): ?>
        <option value="<?= htmlspecialchars($seg) ?>" data-conteo="<?= (int) ($conteosPorSegmento[$seg] ?? 0) ?>">
          <?= htmlspecialchars($etiqueta) ?><?= $seg !== 'personalizado' ? ' (' . (int) $conteosPorSegmento[$seg] . ')' : '' ?>
        </option>
      <?php endforeach; ?>
    </select>
    <div class="form-text" id="bloqueConteoFijo">Destinatarios: <strong id="conteoSegmento"><?= (int) $conteosPorSegmento['todos'] ?></strong></div>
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
    <div class="form-text mt-2">
      Destinatarios estimados: <strong id="conteoPersonalizado">—</strong>
      <button type="button" class="btn btn-sm btn-link p-0 ms-1" id="btnRecontarPersonalizado">(recalcular)</button>
    </div>
  </div>

  <div class="col-12">
    <label class="form-label">Diseño del correo</label>
    <div class="row g-2">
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
  </div>

  <div class="col-12">
    <label class="form-label">Asunto</label>
    <input class="form-control" name="asunto" maxlength="200" required autofocus>
  </div>
  <div class="col-12">
    <label class="form-label">Mensaje</label>
    <div id="editorMensajeCampana" style="min-height:220px;"></div>
    <textarea name="mensaje_html" id="mensajeHtmlOculto" class="d-none"></textarea>
  </div>
  <div class="col-12">
    <button type="submit" id="btnEnviarCampana" class="btn btn-success">Enviar campaña</button>
    <a href="email_campanas.php" class="btn btn-outline-secondary">Cancelar</a>
  </div>
  <div class="col-12 d-none" id="bloqueProgreso">
    <div class="progress" style="height:20px;">
      <div class="progress-bar" id="barraProgreso" role="progressbar" style="width:0%">0%</div>
    </div>
    <p class="small text-muted mt-1" id="textoProgreso"></p>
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
  var EVENTOS = <?= json_encode($eventosDisponibles) ?>;
  var CONDICIONES_DEF = <?= json_encode($condicionesDef) ?>;

  var selectSegmento = document.getElementById('selectSegmento');
  var conteo = document.getElementById('conteoSegmento');
  var bloqueConteoFijo = document.getElementById('bloqueConteoFijo');
  var bloqueCondiciones = document.getElementById('bloqueCondiciones');
  var listaCondiciones = document.getElementById('listaCondiciones');
  var tplCondicion = document.getElementById('tplCondicion');
  var conteoPersonalizado = document.getElementById('conteoPersonalizado');

  function actualizarVisibilidadSegmento() {
    var esPersonalizado = selectSegmento.value === 'personalizado';
    bloqueCondiciones.classList.toggle('d-none', !esPersonalizado);
    bloqueConteoFijo.classList.toggle('d-none', esPersonalizado);
    if (esPersonalizado && listaCondiciones.children.length === 0) {
      agregarFilaCondicion();
    }
  }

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
      input.required = true;
      wrap.appendChild(input);
    } else if (tipo === 'curso' || tipo === 'evento') {
      var select = document.createElement('select');
      select.className = 'form-select form-select-sm ra-condicion-valor';
      select.style.maxWidth = '280px';
      select.required = true;
      var lista = tipo === 'curso' ? CURSOS : EVENTOS;
      var opcionVacia = document.createElement('option');
      opcionVacia.value = '';
      opcionVacia.textContent = tipo === 'curso' ? '— Elige un curso —' : '— Elige un evento —';
      select.appendChild(opcionVacia);
      lista.forEach(function (item) {
        var opt = document.createElement('option');
        opt.value = item.id;
        opt.textContent = item.titulo;
        select.appendChild(opt);
      });
      wrap.appendChild(select);
    }
    // tipo 'ninguno': sin input, la condición no necesita valor.
  }

  // Cualquier cambio a las condiciones (agregar/quitar fila, cambiar campo,
  // cambiar valor, cambiar Y/O) invalida el conteo ya calculado — evita
  // enviar con un número que ya no corresponde a las condiciones actuales.
  function invalidarConteoPersonalizado() {
    conteoPersonalizado.textContent = '—';
  }

  function agregarFilaCondicion() {
    var fila = tplCondicion.content.firstElementChild.cloneNode(true);
    listaCondiciones.appendChild(fila);
    var selectCampo = fila.querySelector('.ra-condicion-campo');
    valorWrapPara(selectCampo.value, fila);
    selectCampo.addEventListener('change', function () { valorWrapPara(selectCampo.value, fila); invalidarConteoPersonalizado(); });
    fila.addEventListener('input', invalidarConteoPersonalizado);
    fila.addEventListener('change', invalidarConteoPersonalizado);
    fila.querySelector('.ra-condicion-quitar').addEventListener('click', function () { fila.remove(); invalidarConteoPersonalizado(); });
    invalidarConteoPersonalizado();
  }

  document.getElementById('btnAgregarCondicion').addEventListener('click', agregarFilaCondicion);
  document.getElementById('selectOperadorLogico').addEventListener('change', invalidarConteoPersonalizado);
  selectSegmento.addEventListener('change', function () {
    conteo.textContent = selectSegmento.options[selectSegmento.selectedIndex].dataset.conteo;
    actualizarVisibilidadSegmento();
  });
  actualizarVisibilidadSegmento();

  function condicionesActuales() {
    var operadorLogico = document.getElementById('selectOperadorLogico').value;
    var condiciones = [];
    listaCondiciones.querySelectorAll('.ra-condicion-fila').forEach(function (fila) {
      var campo = fila.querySelector('.ra-condicion-campo').value;
      var valorInput = fila.querySelector('.ra-condicion-valor');
      condiciones.push({ campo: campo, valor: valorInput ? valorInput.value : null });
    });
    return { operador_logico: operadorLogico, condiciones: condiciones };
  }

  document.getElementById('btnRecontarPersonalizado').addEventListener('click', async function () {
    conteoPersonalizado.textContent = '…';
    var datos = condicionesActuales();
    var params = new URLSearchParams();
    params.append('operador_logico', datos.operador_logico);
    datos.condiciones.forEach(function (c, i) {
      params.append('condiciones[' + i + '][campo]', c.campo);
      if (c.valor !== null) params.append('condiciones[' + i + '][valor]', c.valor);
    });
    params.append('csrf_token', <?= json_encode(csrf_token()) ?>);
    try {
      var res = await fetch('email_campana_contar_personalizado.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded', 'X-Requested-With': 'XMLHttpRequest' },
        body: params,
      });
      var data = await res.json();
      conteoPersonalizado.textContent = data.success ? data.total : '—';
    } catch (e) {
      conteoPersonalizado.textContent = '—';
    }
  });

  // Editor de contenido — mismo PfEditor que el resto del admin, sin
  // audio/adjuntos (no aplican a un correo), solo imagen/video/formato.
  document.addEventListener('DOMContentLoaded', function () {
    if (!window.PfEditor) return;
    var editor = PfEditor.crear({
      contenedor: '#editorMensajeCampana',
      contexto: 'admin',
      placeholder: 'Escribe el contenido del correo…',
      csrfToken: <?= json_encode(csrf_token()) ?>,
      capacidades: { video: true, undoRedo: true },
    });
    window.pfEditorCampana = editor;
  });

  var TAMANO_LOTE = 15;

  document.getElementById('formCampana').addEventListener('submit', async function (e) {
    e.preventDefault();
    // mensaje_html vive en un <textarea> oculto SIN "required": si lo
    // tuviera, la validación nativa HTML5 del navegador se dispara ANTES de
    // este handler (en el momento del click, previo al evento "submit"), y
    // como el textarea todavía está vacío en ese instante, Chrome bloquea
    // el envío entero sin que este código llegue a ejecutarse siquiera. La
    // sincronización real pasa aquí, y la validación de "no vacío" se hace
    // a mano después, ya con el contenido real copiado.
    if (window.pfEditorCampana) {
      document.getElementById('mensajeHtmlOculto').value = window.pfEditorCampana.sincronizar();
    }
    var mensajeHtml = document.getElementById('mensajeHtmlOculto').value.trim();
    if (mensajeHtml === '' || mensajeHtml === '<p><br></p>') {
      alert('Escribe el contenido del correo antes de enviarlo.');
      return;
    }

    var esPersonalizado = selectSegmento.value === 'personalizado';
    // "—" es el placeholder inicial (nunca se recalculó) — 0 es un
    // resultado legítimo (el segmento puede dar 0 destinatarios de verdad)
    // y no debe tratarse como "todavía sin calcular".
    if (esPersonalizado && conteoPersonalizado.textContent.trim() === '—') {
      alert('Da click en "(recalcular)" para confirmar cuántos destinatarios tiene este segmento personalizado antes de enviar.');
      return;
    }
    var total = esPersonalizado ? (parseInt(conteoPersonalizado.textContent, 10) || 0) : parseInt(conteo.textContent, 10);
    if (!confirm('¿Enviar este correo a ' + total + ' destinatario(s)? Esta acción no se puede deshacer.')) return;

    var $form = this;
    var boton = document.getElementById('btnEnviarCampana');
    var bloqueProgreso = document.getElementById('bloqueProgreso');
    var barra = document.getElementById('barraProgreso');
    var textoProgreso = document.getElementById('textoProgreso');
    boton.disabled = true;
    bloqueProgreso.classList.remove('d-none');

    var formData = new FormData($form);
    if (esPersonalizado) {
      var datos = condicionesActuales();
      datos.condiciones.forEach(function (c, i) {
        formData.append('condiciones[' + i + '][campo]', c.campo);
        if (c.valor !== null) formData.append('condiciones[' + i + '][valor]', c.valor);
      });
    }

    // Paso 1: crear la campaña (sin enviar nada todavía).
    var resCrear = await fetch($form.action || window.location.href, {
      method: 'POST',
      body: formData,
      headers: { 'X-Requested-With': 'XMLHttpRequest' },
    }).catch(function () { return null; });
    if (!resCrear) {
      textoProgreso.textContent = 'No se pudo crear la campaña — revisa tu conexión.';
      boton.disabled = false;
      return;
    }
    var dataCrear = await resCrear.json();
    if (!dataCrear.success) {
      textoProgreso.textContent = dataCrear.mensaje || 'No se pudo crear la campaña.';
      boton.disabled = false;
      return;
    }

    // Paso 2: pedir el envío en lotes hasta terminar.
    var campanaId = dataCrear.campana_id;
    var totalReal = dataCrear.total;
    var enviados = 0;
    var offset = 0;
    while (offset < totalReal) {
      var resLote = await fetch('email_campana_enviar_lote.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded', 'X-Requested-With': 'XMLHttpRequest' },
        body: new URLSearchParams({
          campana_id: campanaId,
          offset: offset,
          limite: TAMANO_LOTE,
          csrf_token: <?= json_encode(csrf_token()) ?>,
        }),
      }).catch(function () { return null; });
      if (!resLote) {
        textoProgreso.textContent = 'Se envió parcialmente (' + enviados + ' de ' + totalReal + ') — se perdió la conexión. Puedes volver a intentar más tarde (los ya enviados no se repiten aquí, pero tampoco se descartan del conteo).';
        break;
      }
      var dataLote = await resLote.json();
      if (!dataLote.success) {
        textoProgreso.textContent = dataLote.mensaje || 'Error enviando el lote.';
        break;
      }
      enviados += dataLote.enviados_en_lote;
      offset += TAMANO_LOTE;
      var pct = Math.min(100, Math.round((Math.min(offset, totalReal) / totalReal) * 100));
      barra.style.width = pct + '%';
      barra.textContent = pct + '%';
      textoProgreso.textContent = 'Enviados ' + Math.min(offset, totalReal) + ' de ' + totalReal + '…';
    }

    if (offset >= totalReal) {
      textoProgreso.textContent = '¡Listo! ' + enviados + ' de ' + totalReal + ' correos entregados.';
      setTimeout(function () {
        (window.pfNav ? pfNav.ir('email_campanas.php?enviada=1&total=' + enviados + '&de=' + totalReal) : (location.href = 'email_campanas.php?enviada=1&total=' + enviados + '&de=' + totalReal));
      }, 1200);
    } else {
      boton.disabled = false;
    }
  });
</script>
<script src="../../assets/pf_editor.js?v=30"></script>
<?php include __DIR__ . '/_footer.php'; ?>
