<?php
require_once __DIR__ . '/../../backend/auth.php';
require_once __DIR__ . '/../../backend/uploads.php';
require_once __DIR__ . '/../../backend/slug.php';
require_once __DIR__ . '/_promocion_embebida_helper.php';
require_role('admin');
requerir_csrf_form();

$id = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);
$producto = ['tipo' => 'fisico', 'nombre' => '', 'slug' => '', 'descripcion' => '',
             'precio' => 0, 'imagen' => '', 'archivo_digital' => '', 'stock' => '', 'activo' => 1,
             'mostrar_codigo_promocion' => 0];

if ($id) {
    $stmt = $conn->prepare('SELECT * FROM productos WHERE id = ?');
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $producto = $stmt->get_result()->fetch_assoc() ?: $producto;
    $stmt->close();
}
$promocionEmbebida = promocion_embebida_cargar($conn, 'producto', $id);

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $error = promocion_embebida_validar($_POST, 'producto');
    $esAjax = es_peticion_ajax();
    $tipo = $_POST['tipo'] ?? 'fisico';
    $nombre = trim($_POST['nombre'] ?? '');
    $slug = ra_slug_de_formulario($conn, 'productos', (string) ($_POST['slug'] ?? ''), $nombre, $id, 'producto');
    $descripcion = trim($_POST['descripcion'] ?? '');
    // El editor Quill vacío manda "<p><br></p>" en vez de una cadena vacía
    // — se normaliza para no guardar ese HTML como si fuera una descripción real.
    if (trim(str_replace(['<p><br></p>', '<p><br/></p>'], '', $descripcion)) === '') {
        $descripcion = '';
    }
    $precio = isset($_POST['promo_activa']) && trim((string) ($_POST['promo_precio_regular'] ?? '')) !== ''
        ? (float) $_POST['promo_precio_regular']
        : (float) ($_POST['precio'] ?? 0);
    $imagen = (string) $producto['imagen'];
    $archivoDigital = (string) $producto['archivo_digital'];
    $stock = ($tipo === 'fisico' && $_POST['stock'] !== '') ? (int) $_POST['stock'] : null;
    $activo = isset($_POST['activo']) ? 1 : 0;
    $mostrarCodigoPromocion = isset($_POST['mostrar_codigo_promocion']) ? 1 : 0;

    $archivoDigitalUrl = trim($_POST['archivo_digital_url'] ?? '');

    try {
        $imagen = procesar_imagen_form('imagen_file', 'productos', $imagen);
        if ($archivoDigitalUrl !== '') {
            // Un enlace externo (Drive, Dropbox, etc.) gana sobre un archivo ya subido.
            $archivoDigital = $archivoDigitalUrl;
        } else {
            $archivoSubido = procesar_subida_archivo_digital('archivo_digital_file', 'productos_digital');
            if ($archivoSubido !== null) {
                $archivoDigital = $archivoSubido;
            }
        }
    } catch (RuntimeException $e) {
        $error = $e->getMessage();
    }

    if ($nombre === '') {
        $error = 'El nombre es obligatorio.';
    } elseif ($error === '') {
        $esNuevo = !$id;
        if ($id) {
            $stmt = $conn->prepare(
                'UPDATE productos SET tipo=?, nombre=?, slug=?, descripcion=?, precio=?, imagen=?, archivo_digital=?, stock=?, activo=?, mostrar_codigo_promocion=? WHERE id=?'
            );
            $stmt->bind_param('ssssdssiiii', $tipo, $nombre, $slug, $descripcion, $precio, $imagen, $archivoDigital, $stock, $activo, $mostrarCodigoPromocion, $id);
        } else {
            $stmt = $conn->prepare(
                'INSERT INTO productos (tipo, nombre, slug, descripcion, precio, imagen, archivo_digital, stock, activo, mostrar_codigo_promocion) VALUES (?,?,?,?,?,?,?,?,?,?)'
            );
            $stmt->bind_param('ssssdssiii', $tipo, $nombre, $slug, $descripcion, $precio, $imagen, $archivoDigital, $stock, $activo, $mostrarCodigoPromocion);
        }
        if ($stmt->execute()) {
            $itemId = $id ?: $stmt->insert_id;
            promocion_embebida_guardar($conn, 'producto', $itemId, $_POST, (int) ($promocionEmbebida['id'] ?? 0));
            if ($esNuevo && $activo) {
                notificacion_difundir('nuevo_producto', 'Nuevo producto: ' . $nombre, $descripcion !== '' ? mb_strimwidth(trim(strip_tags($descripcion)), 0, 140, '…') : null, 'index.php?action=producto&slug=' . urlencode($slug));
            }
            if ($esAjax) {
                echo json_encode(['success' => true, 'redirect' => 'productos.php']);
                exit;
            }
            header('Location: productos.php');
            exit;
        }
        $error = '¿El slug ya existe? Prueba con otro.';
        $stmt->close();
    }
    if ($esAjax && $error !== '') {
        echo json_encode(['success' => false, 'mensaje' => $error]);
        exit;
    }
}

$pageTitle = $id ? 'Editar producto' : 'Nuevo producto';
include __DIR__ . '/_header.php';
?>
<h1 class="h4 mb-3"><?= htmlspecialchars($pageTitle) ?></h1>
<?php if ($error): ?><div class="alert alert-danger"><?= htmlspecialchars($error) ?></div><?php endif; ?>
<form method="post" class="row g-3" enctype="multipart/form-data" data-ajax-form>
  <?= csrf_field() ?>
  <input type="hidden" name="id" value="<?= (int) $id ?>">
  <details class="col-12 pf-editor-collapsible" open>
  <summary><strong>📝 Información principal</strong><span>Tipo, nombre, precio y descripción</span></summary>
  <div class="row g-3 p-3 pt-2">
  <div class="col-md-4">
    <label class="form-label">Tipo</label>
    <select class="form-select" name="tipo" id="tipoProducto" onchange="document.getElementById('stockWrap').style.display = this.value === 'fisico' ? 'block' : 'none'; document.getElementById('archivoDigitalWrap').style.display = this.value === 'digital' ? 'block' : 'none';">
      <option value="fisico" <?= $producto['tipo'] === 'fisico' ? 'selected' : '' ?>>Físico (playera, taza, libro...)</option>
      <option value="digital" <?= $producto['tipo'] === 'digital' ? 'selected' : '' ?>>Digital (infoproducto)</option>
    </select>
  </div>
  <div class="col-md-8"><label class="form-label">Nombre</label><input class="form-control" name="nombre" value="<?= htmlspecialchars($producto['nombre']) ?>" required></div>
  <div class="col-md-6"><label class="form-label">Slug (opcional)</label><input class="form-control" name="slug" value="<?= htmlspecialchars($producto['slug']) ?>"></div>
  <div class="col-md-6"><label class="form-label">Precio (MXN)</label><input type="number" step="0.01" class="form-control" name="precio" value="<?= htmlspecialchars((string) $producto['precio']) ?>"></div>
  <div class="col-12">
    <label class="form-label">Descripción</label>
    <div id="editorDescripcionProducto" style="background:#fff;height:200px;"></div>
    <textarea name="descripcion" id="descripcionProductoOculta" class="d-none"><?= htmlspecialchars((string) $producto['descripcion']) ?></textarea>
  </div>
  </div>
  </details>
  <details class="col-12 pf-editor-collapsible">
  <summary><strong>📦 Entrega y publicación</strong><span>Imagen, inventario, archivo y visibilidad</span></summary>
  <div class="row g-3 p-3 pt-2">
  <?php
  $imgPickerId = 'producto';
  $imgPickerCampo = 'imagen_file';
  $imgPickerSubdir = 'productos';
  $imgPickerActual = (string) $producto['imagen'];
  $imgPickerLabel = 'Imagen';
  include __DIR__ . '/_imagen_picker.php';
  ?>
  <div class="col-md-6" id="stockWrap" style="display:<?= $producto['tipo'] === 'fisico' ? 'block' : 'none' ?>;">
    <label class="form-label">Stock (vacío = ilimitado)</label>
    <input type="number" class="form-control" name="stock" value="<?= htmlspecialchars((string) $producto['stock']) ?>">
  </div>
  <div class="col-md-6" id="archivoDigitalWrap" style="display:<?= $producto['tipo'] === 'digital' ? 'block' : 'none' ?>;">
    <label class="form-label">Archivo a entregar (PDF, ZIP, EPUB, MP3, MP4)</label>
    <input type="file" class="form-control mb-2" name="archivo_digital_file" accept=".pdf,.zip,.epub,.mp3,.mp4">
    <label class="form-label small">— o pega un enlace externo (Drive, Dropbox...) —</label>
    <input type="url" class="form-control" name="archivo_digital_url" placeholder="https://...">
    <?php $esUrlExterna = (bool) preg_match('~^https?://~i', (string) $producto['archivo_digital']); ?>
    <?php if ($producto['archivo_digital']): ?>
      <div class="mt-2 text-muted small">
        Archivo actual: <a href="<?= $esUrlExterna ? htmlspecialchars($producto['archivo_digital']) : '../../backend/producto_descarga.php?producto_id=' . (int) $id ?>" target="_blank">descargar</a> — sube otro o pega otro enlace para reemplazarlo.
      </div>
    <?php endif; ?>
    <div class="form-text">Se le mostrará como enlace de descarga en "Mis compras" a quien lo compre.</div>
  </div>
  <div class="col-md-6 form-check form-switch mt-4">
    <input type="checkbox" class="form-check-input" role="switch" name="activo" id="activo" <?= (int) $producto['activo'] === 1 ? 'checked' : '' ?>>
    <label class="form-check-label" for="activo">Publicado</label>
  </div>
  <div class="col-md-6 form-check form-switch mt-4">
    <input type="checkbox" class="form-check-input" role="switch" name="mostrar_codigo_promocion" id="mostrar_codigo_promocion" <?= (int) $producto['mostrar_codigo_promocion'] === 1 ? 'checked' : '' ?>>
    <label class="form-check-label" for="mostrar_codigo_promocion">Mostrar campo de "código de cupón" en el checkout</label>
  </div>
  </div>
  </details>
  <?php $promocionTipoItem = 'producto'; $promocionPrecioRegular = (float) $producto['precio']; include __DIR__ . '/_promocion_embebida.php'; ?>
  <div class="col-12"><button class="btn btn-success">Guardar</button></div>
</form>
<script src="../../assets/pf_editor.js?v=28"></script>
<script>
  const editorProducto = PfEditor.crear({
    contenedor: '#editorDescripcionProducto',
    contexto: 'admin',
    placeholder: 'Descripción del producto — puedes usar imágenes y video.',
    csrfToken: <?= json_encode(csrf_token()) ?>,
    contenidoInicialHtml: <?= json_encode((string) $producto['descripcion']) ?>,
    capacidades: { video: true },
  });
  document.querySelector('form[data-ajax-form]').addEventListener('submit', function (e) {
    if (editorProducto.bloquearSiHayCargasPendientes()) {
      e.preventDefault();
      e.stopImmediatePropagation();
      return;
    }
    document.getElementById('descripcionProductoOculta').value = editorProducto.sincronizar();
  });
</script>
<?php include __DIR__ . '/_footer.php'; ?>
