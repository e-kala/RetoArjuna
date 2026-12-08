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
        } elseif ($accion === 'guardar_volante') {
            $datosVol = kit_promotor_volante_desde_post($_POST, kit_promotor_volante_imagenes($conn, $item));
            $json = json_encode($datosVol, JSON_UNESCAPED_UNICODE);
            $adminId = (int) $_SESSION['usuario_perfil_id'];
            $s = $conn->prepare('INSERT INTO kit_promotor_volantes (tipo, item_id, datos, updated_by) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE datos = VALUES(datos), updated_by = VALUES(updated_by)');
            $s->bind_param('sisi', $kitTipo, $itemId, $json, $adminId);
            $s->execute();
            $s->close();
            $msg = 'Volante guardado: los promotores ya lo descargan con estos cambios (y su propio QR).';
        } elseif ($accion === 'guardar_doc') {
            $docId = (int) ($_POST['doc_id'] ?? 0);
            $titulo = trim(mb_substr((string) ($_POST['doc_titulo'] ?? ''), 0, 160));
            $html = trim((string) ($_POST['doc_html'] ?? ''));
            if ($titulo === '') throw new RuntimeException('El documento necesita un título.');
            if (trim(strip_tags($html, '<img>')) === '') throw new RuntimeException('El documento está vacío.');
            $opc = json_encode(kit_promotor_doc_opciones_post($_POST, kit_promotor_volante_imagenes($conn, $item)), JSON_UNESCAPED_UNICODE);
            $activo = !empty($_POST['doc_activo']) ? 1 : 0;
            $orden = (int) ($_POST['doc_orden'] ?? 0);
            $adminId = (int) $_SESSION['usuario_perfil_id'];
            if ($docId) {
                $s = $conn->prepare('UPDATE kit_promotor_docs SET titulo = ?, html = ?, opciones = ?, activo = ?, orden = ?, updated_by = ? WHERE id = ? AND tipo = ? AND item_id = ?');
                $s->bind_param('sssiiiisi', $titulo, $html, $opc, $activo, $orden, $adminId, $docId, $kitTipo, $itemId);
            } else {
                $s = $conn->prepare('INSERT INTO kit_promotor_docs (tipo, item_id, titulo, html, opciones, activo, orden, updated_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
                $s->bind_param('sisssiii', $kitTipo, $itemId, $titulo, $html, $opc, $activo, $orden, $adminId);
            }
            $s->execute();
            $docId = $docId ?: (int) $conn->insert_id;
            $s->close();
            $msg = 'Documento guardado.' . ($activo ? ' Los promotores ya lo ven en «Documentos».' : ' Está oculto para los promotores.');
            $_SESSION['kit_doc_abierto'] = $docId;
        } elseif ($accion === 'eliminar_doc') {
            $docId = (int) ($_POST['doc_id'] ?? 0);
            $s = $conn->prepare('DELETE FROM kit_promotor_docs WHERE id = ? AND tipo = ? AND item_id = ?');
            $s->bind_param('isi', $docId, $kitTipo, $itemId);
            $s->execute();
            $s->close();
            $msg = 'Documento eliminado.';
        } elseif ($accion === 'restaurar_volante') {
            $s = $conn->prepare('DELETE FROM kit_promotor_volantes WHERE tipo = ? AND item_id = ?');
            $s->bind_param('si', $kitTipo, $itemId);
            $s->execute();
            $s->close();
            $msg = 'Volante restaurado: vuelve a armarse solo con la landing.';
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
$varsPdf = kit_promotor_variables_pdf($conn, $item, $vars, '(nombre del promotor)', 'TUCODIGO');
$insVariables = kit_promotor_variables_catalogo($kitTipo);
$insFuentes = kit_promotor_fuentes($conn, $item, $varsPdf);
$docs = kit_promotor_docs($conn, $kitTipo, $itemId);
$docEditar = null;
$docPedido = isset($_GET['doc']) ? (string) $_GET['doc'] : (string) ($_SESSION['kit_doc_abierto'] ?? '');
unset($_SESSION['kit_doc_abierto']);
if ($docPedido === 'nuevo') $docEditar = ['id' => 0, 'titulo' => '{titulo}', 'activo' => 1, 'orden' => (count($docs) + 1) * 10, 'opciones' => null,
    'html' => '<h2>¿Qué es {titulo}?</h2><p>{descripcion}</p>' . ($kitTipo === 'producto' ? '' : '<h3>' . ($kitTipo === 'curso' ? 'Lo que vas a aprender' : 'Las sesiones') . '</h3><p>{temario}</p>') . '<h3>Datos</h3><p>' . ($kitTipo === 'evento' ? '{fechas} · {hora} · {modalidad}<br>' : '') . 'Inversión: {precio}</p><h3>Inscríbete con mi enlace</h3><p>{qr}</p><p>{enlace_corto}</p><p>Te invita: {promotor}</p>'];
elseif ($docPedido !== '') foreach ($docs as $d) if ((int) $d['id'] === (int) $docPedido) $docEditar = $d;
$volImagenes = kit_promotor_volante_imagenes($conn, $item);
$volGuardado = kit_promotor_volante_guardado($conn, $kitTipo, $itemId);
$volAuto = kit_promotor_volante_auto($conn, $item, $vars);
// Lo que muestra el editor: lo guardado (con sus variables sin reemplazar) o el automático.
$volForm = $volGuardado ?: ['chip' => $volAuto['chip'], 'titular' => $volAuto['titular'], 'subtitulo' => $volAuto['subtitulo'], 'datos' => $volAuto['datos'],
    'puntos' => $volAuto['puntos'], 'secciones' => $volAuto['secciones'], 'imagen' => '', 'llamado' => $volAuto['llamado'], 'invita' => true];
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

<section id="volante" class="card p-3 mb-4">
  <h2 class="h5 mb-1">📄 Volante (PDF)</h2>
  <p class="text-muted small mb-2">
    <?= $volGuardado ? '<span class="badge bg-primary">Editado</span>' : '<span class="badge bg-secondary">Automático desde la landing</span>' ?>
    Cada promotor lo descarga en PDF con <strong>su propio QR</strong> y su nombre. Usa «Insertar del contenido» para traer descripción, temario, landing o variables (incluido <code>{qr}</code>). Un campo vacío usa el texto automático.
  </p>
  <div class="row g-3">
    <div class="col-lg-5">
      <form method="post" id="volForm" class="row g-2" data-kit-ambito="volante">
        <?= csrf_field() ?><input type="hidden" name="accion" value="guardar_volante"><input type="hidden" name="volver" value="volante">
        <div class="col-8"><label class="form-label small fw-semibold mb-0" for="volTitular">Titular</label><input class="form-control form-control-sm" id="volTitular" name="titular" maxlength="140" value="<?= $h($volForm['titular'] ?? '') ?>" placeholder="<?= $h($volAuto['titular']) ?>"></div>
        <div class="col-4"><label class="form-label small fw-semibold mb-0" for="volChip">Etiqueta</label><input class="form-control form-control-sm" id="volChip" name="chip" maxlength="40" value="<?= $h($volForm['chip'] ?? '') ?>" placeholder="<?= $h($volAuto['chip']) ?>"></div>
        <div class="col-12"><label class="form-label small fw-semibold mb-0" for="volSub">Subtítulo</label><textarea class="form-control form-control-sm" id="volSub" name="subtitulo" data-ins-defecto rows="2" maxlength="400" placeholder="<?= $h($volAuto['subtitulo']) ?>"><?= $h($volForm['subtitulo'] ?? '') ?></textarea></div>
        <div class="col-md-6"><label class="form-label small fw-semibold mb-0" for="volDatos">Datos <span class="fw-normal text-muted">(uno por línea, máx. 6)</span></label><textarea class="form-control form-control-sm" id="volDatos" name="datos" rows="4"><?= $h(implode("\n", (array) ($volForm['datos'] ?? []))) ?></textarea></div>
        <div class="col-md-6"><label class="form-label small fw-semibold mb-0" for="volPuntos">Puntos <span class="fw-normal text-muted">(uno por línea, máx. 8)</span></label><textarea class="form-control form-control-sm" id="volPuntos" name="puntos" rows="4"><?= $h(implode("\n", (array) ($volForm['puntos'] ?? []))) ?></textarea></div>
        <div class="col-12"><span class="form-label small fw-semibold d-block mb-0">Secciones <span class="fw-normal text-muted">(hasta 4; deja vacías las que no uses)</span></span></div>
        <?php $volSecs = array_pad(array_values((array) ($volForm['secciones'] ?? [])), 4, ['titulo' => '', 'texto' => '']); foreach (array_slice($volSecs, 0, 4) as $i => $sec): ?>
          <div class="col-md-6"><input class="form-control form-control-sm mb-1" name="sec_titulo[]" maxlength="80" value="<?= $h($sec['titulo'] ?? '') ?>" placeholder="Título <?= $i + 1 ?>" aria-label="Título de la sección <?= $i + 1 ?>"><textarea class="form-control form-control-sm" name="sec_texto[]" rows="2" maxlength="400" placeholder="Texto" aria-label="Texto de la sección <?= $i + 1 ?>"><?= $h($sec['texto'] ?? '') ?></textarea></div>
        <?php endforeach; ?>
        <div class="col-md-6"><label class="form-label small fw-semibold mb-0" for="volImagen">Imagen de portada</label><select class="form-select form-select-sm" id="volImagen" name="imagen"><?php foreach ($volImagenes as $val => $txt): ?><option value="<?= $h($val) ?>" <?= (string) ($volForm['imagen'] ?? '') === (string) $val ? 'selected' : '' ?>><?= $h($txt) ?></option><?php endforeach; ?></select><div class="form-text">Sube más en «Imágenes», abajo.</div></div>
        <div class="col-md-6"><label class="form-label small fw-semibold mb-0" for="volLlamado">Llamado junto al QR</label><input class="form-control form-control-sm" id="volLlamado" name="llamado" maxlength="40" value="<?= $h($volForm['llamado'] ?? '') ?>" placeholder="<?= $h($volAuto['llamado']) ?>"></div>
        <div class="col-md-6"><label class="form-label small fw-semibold mb-0" for="volQrTam">Tamaño del QR del pie</label><select class="form-select form-select-sm" id="volQrTam" name="qr_tam"><?php foreach (['chico' => 'Chico', 'mediano' => 'Mediano', 'grande' => 'Grande'] as $qv => $qt): ?><option value="<?= $qv ?>" <?= ($volForm['qr_tam'] ?? 'mediano') === $qv ? 'selected' : '' ?>><?= $qt ?></option><?php endforeach; ?></select></div>
        <div class="col-12"><?php $insAmbito = 'volante'; include __DIR__ . '/_kit_insertar.php'; ?></div>
        <div class="col-12 form-check ms-2"><input class="form-check-input" type="checkbox" name="invita" id="volInvita" value="1" <?= !empty($volForm['invita']) ? 'checked' : '' ?>><label class="form-check-label small" for="volInvita">Mostrar «Te invita: (nombre del promotor)»</label></div>
        <div class="col-12 d-flex flex-wrap gap-2 mt-2">
          <button class="btn btn-sm btn-primary">Guardar volante</button>
          <?php if ($volGuardado): ?><button type="submit" class="btn btn-sm btn-outline-secondary" name="accion" value="restaurar_volante" formnovalidate onclick="return confirm('¿Descartar la edición? El volante vuelve a armarse solo con la landing.')">Restaurar desde la landing</button><?php endif; ?>
          <span class="small text-muted align-self-center" id="volEstado"></span>
        </div>
      </form>
    </div>
    <div class="col-lg-7">
      <div class="small text-muted mb-1">Vista previa (con tu QR de ejemplo) · se actualiza mientras escribes</div>
      <div id="volMarco" class="border rounded overflow-hidden bg-light" style="position:relative;">
        <iframe name="volPrevia" id="volPrevia" title="Vista previa del volante" style="width:816px;height:1056px;border:0;transform-origin:0 0;display:block;background:#fff;"></iframe>
      </div>
    </div>
  </div>
</section>
<script>
(function () {
  var f = document.getElementById('volForm'), marco = document.getElementById('volMarco'), ifr = document.getElementById('volPrevia');
  if (!f) return;
  var PREVIA = <?= json_encode('../kit_volante.php?tipo=' . $kitTipo . '&id=' . $itemId . '&previa=1', JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
  function escalar() { var k = Math.min(1, marco.clientWidth / 816); ifr.style.transform = 'scale(' + k + ')'; marco.style.height = Math.round(1056 * k) + 'px'; }
  function previa() {
    var a = f.action, t = f.target, acc = f.querySelector('[name=accion]').value;
    f.action = PREVIA; f.target = 'volPrevia'; f.querySelector('[name=accion]').value = 'previa';
    f.submit();
    f.action = a; f.target = t; f.querySelector('[name=accion]').value = acc;
    document.getElementById('volEstado').textContent = 'Vista previa actualizada · sin guardar';
  }
  var tmr; f.addEventListener('input', function () { clearTimeout(tmr); tmr = setTimeout(previa, 700); });
  f.addEventListener('change', function () { clearTimeout(tmr); tmr = setTimeout(previa, 200); });
  window.addEventListener('resize', escalar); escalar(); previa();
  document.getElementById('volEstado').textContent = '';
})();
</script>

<section id="docspdf" class="card p-3 mb-4">
  <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
    <h2 class="h5 mb-0">📘 Documentos PDF</h2>
    <a href="<?= $h($aqui) ?>&amp;doc=nuevo#docspdf" class="btn btn-sm btn-primary ms-auto"><i class="bi bi-plus-lg"></i> Nuevo documento</a>
  </div>
  <p class="text-muted small mb-2">Documentos de varias páginas (presentación, temario, guía…) con texto con formato, imágenes, variables y el <strong>QR personal</strong> de cada promotor. Aparecen en la pestaña «Documentos» de su kit junto al volante.</p>
  <?php if ($docs): ?>
    <ul class="list-group mb-3">
      <?php foreach ($docs as $d): ?>
        <li class="list-group-item d-flex flex-wrap align-items-center gap-2<?= $docEditar && (int) $docEditar['id'] === (int) $d['id'] ? ' list-group-item-warning' : '' ?>">
          <span class="flex-grow-1">📄 <strong><?= $h(kit_promotor_render((string) $d['titulo'], $varsPdf)) ?></strong> <?= (int) $d['activo'] ? '<span class="badge bg-success">Visible</span>' : '<span class="badge bg-secondary">Oculto</span>' ?></span>
          <a href="<?= $h($aqui) ?>&amp;doc=<?= (int) $d['id'] ?>#docspdf" class="btn btn-sm btn-outline-primary">Editar</a>
          <form method="post" class="m-0"><?= csrf_field() ?><input type="hidden" name="accion" value="eliminar_doc"><input type="hidden" name="volver" value="docspdf"><input type="hidden" name="doc_id" value="<?= (int) $d['id'] ?>"><button class="btn btn-sm btn-outline-danger" onclick="return confirm('¿Eliminar este documento? Los promotores dejarán de verlo.')">Eliminar</button></form>
        </li>
      <?php endforeach; ?>
    </ul>
  <?php elseif (!$docEditar): ?>
    <div class="alert alert-light border small py-2">Aún no hay documentos. Pulsa «Nuevo documento»: empieza con una plantilla que ya trae descripción, <?= $kitTipo === 'curso' ? 'temario' : ($kitTipo === 'evento' ? 'sesiones, fechas' : 'precio') ?> y el QR del promotor.</div>
  <?php endif; ?>

  <?php if ($docEditar): $dOpc = kit_promotor_doc_opciones($docEditar['opciones'] ?? null); ?>
    <div class="row g-3">
      <div class="col-xl-6">
        <form method="post" id="docForm" class="row g-2" data-kit-ambito="doc">
          <?= csrf_field() ?><input type="hidden" name="accion" value="guardar_doc"><input type="hidden" name="volver" value="docspdf"><input type="hidden" name="doc_id" value="<?= (int) $docEditar['id'] ?>">
          <div class="col-md-8"><label class="form-label small fw-semibold mb-0" for="docTitulo">Título</label><input class="form-control form-control-sm" id="docTitulo" name="doc_titulo" maxlength="160" required value="<?= $h($docEditar['titulo']) ?>"></div>
          <div class="col-md-4"><label class="form-label small fw-semibold mb-0" for="docOrden">Orden</label><input class="form-control form-control-sm" type="number" id="docOrden" name="doc_orden" value="<?= (int) $docEditar['orden'] ?>"></div>
          <div class="col-12"><label class="form-label small fw-semibold mb-0" for="docSub">Subtítulo <span class="fw-normal text-muted">(portada)</span></label><input class="form-control form-control-sm" id="docSub" name="doc_subtitulo" maxlength="300" value="<?= $h($dOpc['subtitulo']) ?>" placeholder="Ej. {fechas} · {modalidad}"></div>
          <div class="col-12">
            <label class="form-label small fw-semibold mb-0">Contenido</label>
            <div id="docEditor" style="background:#fff;min-height:320px;"></div>
            <textarea name="doc_html" id="docHtml" class="d-none"><?= $h($docEditar['html']) ?></textarea>
          </div>
          <div class="col-12"><?php $insAmbito = 'doc'; include __DIR__ . '/_kit_insertar.php'; ?></div>
          <div class="col-md-6"><label class="form-label small fw-semibold mb-0" for="docImagen">Imagen de portada</label><select class="form-select form-select-sm" id="docImagen" name="doc_imagen"><?php foreach ($volImagenes as $val => $txt): ?><option value="<?= $h($val) ?>" <?= (string) $dOpc['imagen'] === (string) $val ? 'selected' : '' ?>><?= $h($txt) ?></option><?php endforeach; ?></select></div>
          <div class="col-md-6 d-flex flex-column justify-content-end gap-1 small">
            <div class="form-check form-switch mb-0"><input class="form-check-input" type="checkbox" role="switch" name="doc_portada" id="docPortada" value="1" <?= (int) $dOpc['portada'] ? 'checked' : '' ?>><label class="form-check-label" for="docPortada">Portada con imagen y QR</label></div>
            <div class="form-check form-switch mb-0"><input class="form-check-input" type="checkbox" role="switch" name="doc_pie_qr" id="docPie" value="1" <?= (int) $dOpc['pie_qr'] ? 'checked' : '' ?>><label class="form-check-label" for="docPie">Pie con QR en cada página</label></div>
            <div class="form-check form-switch mb-0"><input class="form-check-input" type="checkbox" role="switch" name="doc_invita" id="docInvita" value="1" <?= (int) $dOpc['invita'] ? 'checked' : '' ?>><label class="form-check-label" for="docInvita">Mostrar «Te invita: (promotor)»</label></div>
            <div class="form-check form-switch mb-0"><input class="form-check-input" type="checkbox" role="switch" name="doc_activo" id="docActivo" value="1" <?= (int) $docEditar['activo'] ? 'checked' : '' ?>><label class="form-check-label" for="docActivo">Visible para promotores</label></div>
          </div>
          <div class="col-12 d-flex flex-wrap gap-2 mt-2">
            <button class="btn btn-sm btn-primary">Guardar documento</button>
            <a href="<?= $h($aqui) ?>#docspdf" class="btn btn-sm btn-outline-secondary">Cerrar</a>
            <button type="button" class="btn btn-sm btn-outline-dark" id="docPreviaBtn"><i class="bi bi-arrow-clockwise"></i> Actualizar vista previa</button>
            <span class="small text-muted align-self-center" id="docEstado"></span>
          </div>
        </form>
      </div>
      <div class="col-xl-6">
        <div class="small text-muted mb-1">Vista previa (con tu QR de ejemplo) · desplázate para ver todas las páginas</div>
        <div id="docMarco" class="border rounded overflow-hidden bg-light" style="position:relative;height:900px;">
          <iframe name="docPrevia" id="docPrevia" title="Vista previa del documento" style="width:816px;height:100%;border:0;transform-origin:0 0;display:block;background:#fff;"></iframe>
        </div>
      </div>
    </div>
    <script src="../../assets/pf_editor.js?v=30"></script>
    <script>
    (function () {
      var f = document.getElementById('docForm'), oculto = document.getElementById('docHtml'), marco = document.getElementById('docMarco'), ifr = document.getElementById('docPrevia');
      var editor = PfEditor.crear({ contenedor: '#docEditor', contexto: 'admin', placeholder: 'Escribe el documento… usa «Insertar del contenido» para traer textos y variables.', csrfToken: <?= json_encode(csrf_token()) ?>, contenidoInicialHtml: oculto.value, capacidades: { undoRedo: true } });
      var areaEditable = document.querySelector('#docEditor [contenteditable="true"]');
      if (areaEditable) areaEditable.setAttribute('data-ins-defecto', '');
      var PREVIA = <?= json_encode('../kit_documento.php?tipo=' . $kitTipo . '&id=' . $itemId . '&previa=1', JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
      function escalar() { var k = Math.min(1, marco.clientWidth / 816); ifr.style.transform = 'scale(' + k + ')'; ifr.style.height = Math.round(900 / k) + 'px'; }
      function previa() {
        oculto.value = editor.sincronizar();
        var a = f.getAttribute('action'), acc = f.querySelector('[name=accion]');
        f.setAttribute('action', PREVIA); f.target = 'docPrevia'; acc.value = 'previa';
        f.submit();
        if (a === null) f.removeAttribute('action'); else f.setAttribute('action', a);
        f.target = ''; acc.value = 'guardar_doc';
        document.getElementById('docEstado').textContent = 'Vista previa actualizada · sin guardar';
      }
      var tmr; function programar() { clearTimeout(tmr); tmr = setTimeout(previa, 900); }
      f.addEventListener('input', programar); f.addEventListener('change', programar);
      document.getElementById('docPreviaBtn').addEventListener('click', previa);
      f.addEventListener('submit', function (e) {
        if (editor.bloquearSiHayCargasPendientes()) { e.preventDefault(); return; }
        oculto.value = editor.sincronizar();
      });
      window.addEventListener('resize', escalar); escalar(); previa();
      document.getElementById('docEstado').textContent = '';
    })();
    </script>
  <?php endif; ?>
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
