<?php
// Kit de promotor de un curso, evento o producto (ver backend/kit_promotor.php):
// mensajes de WhatsApp, imágenes y documentos que verán los promotores en
// Mi espacio → Promueve y gana → Kit de promotor.
// URL: ?tipo=curso|evento|producto&id=N (compatible con el viejo ?evento_id=N).
require_once __DIR__ . '/../../backend/auth.php';
require_once __DIR__ . '/../../backend/kit_promotor.php';
require_once __DIR__ . '/../../backend/uploads.php';
require_role('admin');
requerir_csrf_form();
kit_promotor_asegurar_esquema($conn);

if (isset($_GET['evento_id'])) { $kitTipo = 'evento'; $itemId = (int) $_GET['evento_id']; }
else { $kitTipo = array_key_exists($_GET['tipo'] ?? '', KIT_PROMOTOR_TIPOS) ? $_GET['tipo'] : 'evento'; $itemId = (int) ($_GET['id'] ?? 0); }
$item = kit_promotor_fila($conn, $kitTipo, $itemId);
$listas = ['curso' => 'cursos.php', 'evento' => 'eventos.php', 'producto' => 'productos.php'];
if (!$item) {
    header('Location: ' . $listas[$kitTipo]);
    exit;
}
$aqui = 'kit_promotor.php?tipo=' . $kitTipo . '&id=' . $itemId;
$eventoIdFk = $kitTipo === 'evento' ? $itemId : null; // conserva el borrado en cascada de eventos

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $accion = $_POST['accion'] ?? '';
    $msg = '';
    $error = false;
    try {
        if ($accion === 'guardar_mensaje') {
            $id = (int) ($_POST['id'] ?? 0);
            $nombre = trim(mb_substr((string) ($_POST['nombre'] ?? ''), 0, 120));
            $cuerpo = trim((string) ($_POST['cuerpo'] ?? ''));
            $orden = (int) ($_POST['orden'] ?? 0);
            if ($nombre === '' || $cuerpo === '') throw new RuntimeException('El mensaje necesita nombre y texto.');
            if ($id) {
                $s = $conn->prepare('UPDATE kit_promotor_mensajes SET nombre = ?, cuerpo = ?, orden = ? WHERE id = ? AND tipo = ? AND item_id = ?');
                $s->bind_param('ssiisi', $nombre, $cuerpo, $orden, $id, $kitTipo, $itemId);
            } else {
                $s = $conn->prepare('INSERT INTO kit_promotor_mensajes (tipo, item_id, evento_id, nombre, cuerpo, orden) VALUES (?, ?, ?, ?, ?, ?)');
                $s->bind_param('siissi', $kitTipo, $itemId, $eventoIdFk, $nombre, $cuerpo, $orden);
            }
            $s->execute();
            $s->close();
            $msg = 'Mensaje guardado.';
        } elseif ($accion === 'eliminar_mensaje') {
            $id = (int) ($_POST['id'] ?? 0);
            $s = $conn->prepare('DELETE FROM kit_promotor_mensajes WHERE id = ? AND tipo = ? AND item_id = ?');
            $s->bind_param('isi', $id, $kitTipo, $itemId);
            $s->execute();
            $s->close();
            $msg = 'Mensaje eliminado.';
        } elseif ($accion === 'importar_automaticos') {
            $s = $conn->prepare('INSERT INTO kit_promotor_mensajes (tipo, item_id, evento_id, nombre, cuerpo, orden) VALUES (?, ?, ?, ?, ?, ?)');
            foreach (kit_promotor_mensajes_automaticos($kitTipo) as $i => $m) {
                $orden = ($i + 1) * 10;
                $s->bind_param('siissi', $kitTipo, $itemId, $eventoIdFk, $m['nombre'], $m['cuerpo'], $orden);
                $s->execute();
            }
            $s->close();
            $msg = 'Se copiaron los mensajes automáticos; ya puedes editarlos.';
        } elseif ($accion === 'subir_archivo') {
            $clase = ($_POST['clase'] ?? '') === 'documento' ? 'documento' : 'imagen';
            $titulo = trim(mb_substr((string) ($_POST['titulo'] ?? ''), 0, 160));
            $ruta = $clase === 'imagen'
                ? procesar_subida_imagen('archivo', KIT_PROMOTOR_SUBDIR)
                : procesar_subida_archivo_digital('archivo', KIT_PROMOTOR_SUBDIR);
            if (!$ruta) throw new RuntimeException('Elige un archivo.');
            $s = $conn->prepare('INSERT INTO kit_promotor_archivos (tipo, item_id, evento_id, clase, titulo, ruta) VALUES (?, ?, ?, ?, ?, ?)');
            $s->bind_param('siisss', $kitTipo, $itemId, $eventoIdFk, $clase, $titulo, $ruta);
            $s->execute();
            $s->close();
            $msg = $clase === 'imagen' ? 'Imagen agregada.' : 'Documento agregado.';
        } elseif ($accion === 'eliminar_archivo') {
            $id = (int) ($_POST['id'] ?? 0);
            $s = $conn->prepare('SELECT ruta FROM kit_promotor_archivos WHERE id = ? AND tipo = ? AND item_id = ?');
            $s->bind_param('isi', $id, $kitTipo, $itemId);
            $s->execute();
            $fila = $s->get_result()->fetch_assoc();
            $s->close();
            if ($fila) {
                $conn->query('DELETE FROM kit_promotor_archivos WHERE id = ' . $id);
                $archivo = realpath(__DIR__ . '/../../' . $fila['ruta']);
                $base = realpath(__DIR__ . '/../../uploads/' . KIT_PROMOTOR_SUBDIR);
                if ($archivo && $base && str_starts_with($archivo, $base . DIRECTORY_SEPARATOR)) @unlink($archivo);
            }
            $msg = 'Archivo eliminado.';
        }
    } catch (Throwable $e) {
        $msg = $e->getMessage();
        $error = true;
    }
    $_SESSION['kit_flash'] = [$msg, $error];
    header('Location: ' . $aqui . (isset($_POST['volver']) ? '#' . preg_replace('/[^a-z]/', '', (string) $_POST['volver']) : ''));
    exit;
}

[$flash, $flashError] = $_SESSION['kit_flash'] ?? ['', false];
unset($_SESSION['kit_flash']);

$mensajes = kit_promotor_mensajes_admin($conn, $kitTipo, $itemId);
$imagenes = kit_promotor_archivos($conn, $kitTipo, $itemId, 'imagen');
$documentos = kit_promotor_archivos($conn, $kitTipo, $itemId, 'documento');
$estado = 'elegible';
$pct = null;
foreach (kit_promotor_todos($conn) as $f) if ($f['_tipo'] === $kitTipo && (int) $f['id'] === $itemId) { $estado = $f['estado']; $pct = $f['comision_pct']; }
$vars = kit_promotor_variables($conn, $item, rtrim(SITE_URL, '/') . '/' . kit_promotor_ruta($item) . '&ref=TUCODIGO');
$h = static fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$tipoTxt = mb_strtolower(KIT_PROMOTOR_TIPOS[$kitTipo]);
$motivos = [
    'excluido' => 'está excluido para promotores («Sin comisión»)',
    'gratis' => 'es gratuito (lo gratuito nunca genera comisión)',
    'oculto' => 'no está publicado',
    'terminado' => 'ya terminó',
    'sin_comision' => 'no genera comisión ahora (programa o comisión general apagados, sin comisión específica vigente)',
];
$variablesTipo = ['evento' => '{fechas} {dias} {sesiones} {hora} {modalidad}', 'curso' => '{lecciones} {nivel} {duracion}', 'producto' => '{formato}'][$kitTipo];

$pageTitle = 'Kit de promotor · ' . $item['titulo'];
include __DIR__ . '/_header.php';
?>
<a href="<?= $listas[$kitTipo] ?>" class="d-inline-block mb-2">&larr; Volver a <?= $tipoTxt ?>s</a>
<h1 class="h4 mb-1">📣 Kit de promotor: «<?= $h($item['titulo']) ?>» <span class="badge bg-secondary align-middle"><?= KIT_PROMOTOR_TIPOS[$kitTipo] ?></span></h1>
<p class="text-muted small mb-2">Lo que verán quienes promueven este <?= $tipoTxt ?> en <strong>Mi espacio → Promueve y gana → Kit de promotor</strong>: su enlace con comisión, mensajes listos para WhatsApp, imágenes, documentos y piezas con su QR.</p>
<?php if ($estado !== 'elegible'): ?>
  <div class="alert alert-warning small py-2">Los promotores <strong>no ven</strong> este <?= $tipoTxt ?> porque <?= $motivos[$estado] ?? 'no es elegible' ?>. Revísalo en <a href="comisiones.php#elegibles">Comisiones → Contenidos para promotores</a>.</div>
<?php else: ?>
  <p class="small mb-2">Visible para promotores · comisión: <strong><?= rtrim(rtrim(number_format((float) $pct, 2), '0'), '.') ?>%</strong> <span class="text-muted">(se cambia en <a href="comisiones.php#elegibles">Comisiones</a>)</span></p>
<?php endif; ?>
<a href="../dashboard.php?action=comisiones&amp;kit_tipo=<?= $kitTipo ?>&amp;kit=<?= $itemId ?>" target="_blank" class="btn btn-sm btn-outline-dark mb-3"><i class="bi bi-eye"></i> Ver como promotor</a>
<?php if ($flash): ?><div class="alert <?= $flashError ? 'alert-danger' : 'alert-success' ?> py-2 small"><?= $h($flash) ?></div><?php endif; ?>

<section id="mensajes" class="card p-3 mb-4">
  <h2 class="h5 mb-1"><i class="bi bi-whatsapp" style="color:#25d366;"></i> Mensajes de WhatsApp</h2>
  <p class="text-muted small mb-2">Variables (se llenan solas): <code>{titulo}</code> <code>{precio}</code> <code>{enlace}</code> <?php foreach (explode(' ', $variablesTipo) as $v): ?><code><?= $v ?></code> <?php endforeach; ?>. El promotor puede añadir un saludo propio al inicio. Pon <code>{enlace}</code> donde quieras su enlace con comisión.</p>
  <?php if (!$mensajes): ?>
    <div class="alert alert-info small py-2 mb-3">
      Este <?= $tipoTxt ?> usa los <strong>mensajes automáticos</strong> (abajo, con vista previa). Para editarlos, cópialos como base; desde ese momento el kit mostrará solo los tuyos.
      <form method="post" class="mt-2 mb-0"><?= csrf_field() ?><input type="hidden" name="accion" value="importar_automaticos"><input type="hidden" name="volver" value="mensajes"><button class="btn btn-sm btn-dark">Copiar automáticos para editarlos</button></form>
    </div>
    <?php foreach (kit_promotor_mensajes_automaticos($kitTipo) as $i => $m): ?>
      <div class="border rounded p-2 mb-2 bg-light">
        <div class="small fw-semibold mb-1"><?= $i + 1 ?>. <?= $h($m['nombre']) ?> <span class="badge bg-secondary">automático</span></div>
        <div class="small" style="white-space:pre-wrap;"><?= $h(kit_promotor_render($m['cuerpo'], $vars)) ?></div>
      </div>
    <?php endforeach; ?>
  <?php else: ?>
    <?php foreach ($mensajes as $m): ?>
      <form method="post" class="border rounded p-2 mb-2">
        <?= csrf_field() ?>
        <input type="hidden" name="accion" value="guardar_mensaje"><input type="hidden" name="volver" value="mensajes">
        <input type="hidden" name="id" value="<?= (int) $m['id'] ?>">
        <div class="row g-2">
          <div class="col-md-7"><input class="form-control form-control-sm" name="nombre" maxlength="120" required value="<?= $h($m['nombre']) ?>" aria-label="Nombre del mensaje"></div>
          <div class="col-4 col-md-2"><input class="form-control form-control-sm" type="number" name="orden" value="<?= (int) $m['orden'] ?>" title="Orden" aria-label="Orden"></div>
          <div class="col-8 col-md-3 d-flex gap-1 justify-content-end">
            <button class="btn btn-sm btn-primary">Guardar</button>
            <button class="btn btn-sm btn-outline-danger" name="accion" value="eliminar_mensaje" onclick="return confirm('¿Eliminar este mensaje?')">Eliminar</button>
          </div>
          <div class="col-md-6"><textarea class="form-control form-control-sm" name="cuerpo" rows="6" required><?= $h($m['cuerpo']) ?></textarea></div>
          <div class="col-md-6"><div class="small text-muted mb-1">Vista previa</div><div class="small border rounded p-2 bg-light" style="white-space:pre-wrap;"><?= $h(kit_promotor_render($m['cuerpo'], $vars)) ?></div></div>
        </div>
      </form>
    <?php endforeach; ?>
    <p class="small text-muted mb-2">Si borras todos, el kit vuelve a usar los automáticos.</p>
  <?php endif; ?>
  <details class="mt-1">
    <summary class="small fw-semibold">+ Agregar mensaje</summary>
    <form method="post" class="border rounded p-2 mt-2">
      <?= csrf_field() ?>
      <input type="hidden" name="accion" value="guardar_mensaje"><input type="hidden" name="volver" value="mensajes">
      <div class="row g-2">
        <div class="col-md-8"><input class="form-control form-control-sm" name="nombre" maxlength="120" required placeholder="Nombre (p. ej. Estado de WhatsApp)"></div>
        <div class="col-md-2"><input class="form-control form-control-sm" type="number" name="orden" value="<?= (count($mensajes) + 1) * 10 ?>" aria-label="Orden"></div>
        <div class="col-md-2"><button class="btn btn-sm btn-primary w-100">Agregar</button></div>
        <div class="col-12"><textarea class="form-control form-control-sm" name="cuerpo" rows="5" required placeholder="Texto del mensaje… usa {enlace} para el enlace del promotor"></textarea></div>
      </div>
      <?php if (!$mensajes): ?><p class="small text-muted mb-0 mt-1">Ojo: al agregar el primero, los automáticos dejan de mostrarse.</p><?php endif; ?>
    </form>
  </details>
</section>

<?php foreach (['imagen' => ['imagenes', '🖼️ Imágenes', $imagenes, 'image/jpeg,image/png,image/webp,image/gif', 'JPG, PNG, WEBP o GIF, hasta 5 MB. La portada y las piezas con QR (historia, post, volante) se generan solas.'], 'documento' => ['documentos', '📄 Documentos', $documentos, '.pdf,.zip,.epub,.mp3,.mp4', 'PDF, ZIP, EPUB, MP3 o MP4, hasta 100 MB (p. ej. temario, presentación).']] as $clase => [$ancla, $tituloSec, $lista, $accept, $ayuda]): ?>
<section id="<?= $ancla ?>" class="card p-3 mb-4">
  <h2 class="h5 mb-1"><?= $tituloSec ?></h2>
  <p class="text-muted small mb-2"><?= $ayuda ?></p>
  <form method="post" enctype="multipart/form-data" class="row g-2 align-items-end mb-3">
    <?= csrf_field() ?>
    <input type="hidden" name="accion" value="subir_archivo"><input type="hidden" name="clase" value="<?= $clase ?>"><input type="hidden" name="volver" value="<?= $ancla ?>">
    <div class="col-md-5"><input class="form-control form-control-sm" name="titulo" maxlength="160" placeholder="Título (opcional)"></div>
    <div class="col-md-5"><input class="form-control form-control-sm" type="file" name="archivo" accept="<?= $accept ?>" required></div>
    <div class="col-md-2"><button class="btn btn-sm btn-primary w-100">Subir</button></div>
  </form>
  <?php if (!$lista): ?><p class="small text-muted mb-0">Nada subido todavía.</p><?php endif; ?>
  <div class="d-flex flex-wrap gap-3">
    <?php foreach ($lista as $a): ?>
      <div class="border rounded p-2 text-center" style="width:180px;">
        <?php if ($clase === 'imagen'): ?>
          <img src="../../<?= $h($a['ruta']) ?>" alt="" class="img-fluid rounded mb-1" style="max-height:120px;object-fit:cover;">
        <?php else: ?>
          <div style="font-size:2rem;">📄</div>
        <?php endif; ?>
        <div class="small text-truncate" title="<?= $h($a['titulo']) ?>"><a href="../../<?= $h($a['ruta']) ?>" target="_blank"><?= $h($a['titulo'] ?: basename($a['ruta'])) ?></a></div>
        <form method="post" class="mt-1"><?= csrf_field() ?><input type="hidden" name="accion" value="eliminar_archivo"><input type="hidden" name="volver" value="<?= $ancla ?>"><input type="hidden" name="id" value="<?= (int) $a['id'] ?>"><button class="btn btn-sm btn-outline-danger" onclick="return confirm('¿Eliminar este archivo?')">Eliminar</button></form>
      </div>
    <?php endforeach; ?>
  </div>
</section>
<?php endforeach; ?>
<?php include __DIR__ . '/_footer.php'; ?>
