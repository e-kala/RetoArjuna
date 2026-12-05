<?php
require_once __DIR__ . '/../../backend/auth.php';
require_once __DIR__ . '/_listado_acciones.php';
require_role('admin');
requerir_csrf_form();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    admin_listado_acciones_basicas($conn, 'productos', [
        'eliminar' => 'eliminar_producto',
        'eliminado' => 'Producto eliminado.',
        'mensajes' => ['Producto publicado.', 'Producto oculto.'],
        'botones' => ['Ocultar', 'Publicar'],
        'estados' => ['Publicado', 'Oculto'],
    ]);
    header('Location: productos.php');
    exit;
}

require __DIR__ . '/_productos_query.php';

$pageTitle = 'Productos';
include __DIR__ . '/_header.php';
?>
<div class="d-flex justify-content-between mb-3">
  <h1 class="h4">Productos</h1>
  <a href="producto_form.php" class="btn btn-success btn-sm">+ Nuevo producto</a>
</div>
<form method="get" class="mb-3 d-flex gap-2 flex-wrap" style="max-width:400px;">
  <input type="search" name="q" class="form-control" placeholder="Buscar por nombre" value="<?= htmlspecialchars($busqueda) ?>" autocomplete="off">
</form>
<div data-filtro-region>
<div class="table-responsive">
<table class="table table-bordered bg-white">
  <thead><tr><th>Nombre</th><th>Tipo</th><th>Precio</th><th>Stock</th><th>Creado</th><th>Estado</th><th>Acciones</th></tr></thead>
  <tbody>
    <?php include __DIR__ . '/_productos_filas.php'; ?>
  </tbody>
</table>
</div>
</div>
<?php include __DIR__ . '/_footer.php'; ?>
