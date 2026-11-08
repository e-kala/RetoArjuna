<?php
require_once __DIR__ . '/../../backend/auth.php';
require_role('admin');
requerir_csrf_form();

$eventosDisponibles = $conn->query("SELECT id, titulo FROM eventos WHERE activo = 1 ORDER BY fecha_inicio DESC")->fetch_all(MYSQLI_ASSOC);

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $esAjax = es_peticion_ajax();
    $titulo = trim($_POST['titulo'] ?? '');
    $mensaje = trim($_POST['mensaje'] ?? '');
    $enlace = trim($_POST['enlace'] ?? '');
    $audiencia = (string) ($_POST['audiencia'] ?? 'registrados');
    if (!in_array($audiencia, array_keys(notificaciones_programadas_audiencias()), true)) $audiencia = 'registrados';
    $eventoId = $audiencia === 'inscritos' ? (int) ($_POST['evento_id'] ?? 0) : null;
    $canalBandeja = isset($_POST['canal_bandeja']);
    $canalPush = isset($_POST['canal_push']);
    $canalWhatsapp = isset($_POST['canal_whatsapp']);
    $cuando = (string) ($_POST['cuando'] ?? 'ahora');

    if ($titulo === '') {
        $error = 'El título es obligatorio.';
    } elseif ($audiencia === 'inscritos' && !$eventoId) {
        $error = 'Elige el evento para notificar solo a sus inscritos.';
    } elseif (!$canalBandeja && !$canalPush && !$canalWhatsapp) {
        $error = 'Elige al menos un canal (bandeja, push o WhatsApp).';
    } else {
        if ($enlace === '') $enlace = 'index.php';
        $miId = (int) $_SESSION['usuario_perfil_id'];

        if ($cuando === 'programada') {
            $enviarEn = trim((string) ($_POST['enviar_en'] ?? ''));
            $enviarEnTs = $enviarEn !== '' ? strtotime($enviarEn) : false;
            if (!$enviarEnTs || $enviarEnTs <= time()) {
                $error = 'Elige una fecha y hora futura para programar el envío.';
            } else {
                notificacion_programada_crear(
                    $conn, $titulo, $mensaje !== '' ? $mensaje : null, $enlace,
                    $audiencia, $eventoId, $canalBandeja, $canalPush, $canalWhatsapp,
                    date('Y-m-d H:i:s', $enviarEnTs), $miId
                );
                $destino = 'notificaciones_config.php?programada=1';
            }
        } else {
            $total = notificaciones_enviar_segmentada_con_canales(
                $conn, $titulo, $mensaje !== '' ? $mensaje : null, $enlace,
                $audiencia, $eventoId, $canalBandeja, $canalPush, $canalWhatsapp, $miId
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
  una promoción por tiempo limitado, mantenimiento programado, etc.
</p>
<?php if ($error): ?><div class="alert alert-danger"><?= htmlspecialchars($error) ?></div><?php endif; ?>
<form method="post" class="row g-3" data-ajax-form style="max-width:720px;">
  <?= csrf_field() ?>

  <div class="col-12">
    <h2 class="h6 text-muted text-uppercase">Qué</h2>
  </div>
  <div class="col-12">
    <label class="form-label">Título</label>
    <input class="form-control" name="titulo" maxlength="200" required autofocus>
  </div>
  <div class="col-12">
    <label class="form-label">Mensaje (opcional)</label>
    <textarea class="form-control" name="mensaje" rows="3" maxlength="500"></textarea>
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
      <?php foreach (notificaciones_programadas_audiencias() as $valor => $etiqueta): ?>
        <option value="<?= htmlspecialchars($valor) ?>"><?= htmlspecialchars($etiqueta) ?></option>
      <?php endforeach; ?>
    </select>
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

  <div class="col-12 mt-4">
    <h2 class="h6 text-muted text-uppercase">Dónde</h2>
  </div>
  <div class="col-12 d-flex gap-4">
    <div class="form-check"><input class="form-check-input" type="checkbox" name="canal_bandeja" id="canalBandeja" checked><label class="form-check-label" for="canalBandeja">Bandeja interna</label></div>
    <div class="form-check"><input class="form-check-input" type="checkbox" name="canal_push" id="canalPush" checked><label class="form-check-label" for="canalPush">Notificación push (app)</label></div>
    <div class="form-check"><input class="form-check-input" type="checkbox" name="canal_whatsapp" id="canalWhatsapp"><label class="form-check-label" for="canalWhatsapp">WhatsApp</label></div>
  </div>
  <div class="col-12"><p class="form-text mb-0">WhatsApp solo se envía si hay una plantilla activa configurada para avisos de admin (ver abajo en esta misma pantalla).</p></div>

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
    <button class="btn btn-success">Guardar notificación</button>
    <a href="notificaciones_config.php" class="btn btn-outline-secondary">Cancelar</a>
  </div>
</form>
<script>
  document.getElementById('selectAudiencia').addEventListener('change', function () {
    document.getElementById('bloqueEventoAudiencia').classList.toggle('d-none', this.value !== 'inscritos');
  });
  document.querySelectorAll('input[name="cuando"]').forEach(function (radio) {
    radio.addEventListener('change', function () {
      document.getElementById('bloqueFechaProgramada').classList.toggle('d-none', document.getElementById('cuandoProgramada').checked === false);
    });
  });
</script>
<?php include __DIR__ . '/_footer.php'; ?>
