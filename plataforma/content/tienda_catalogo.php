<?php
require_once __DIR__ . '/_compartir.php';
$productos = $conn->query(
    'SELECT id, tipo, nombre, slug, descripcion, precio, imagen, stock
     FROM productos WHERE activo = 1 ORDER BY created_at DESC'
)->fetch_all(MYSQLI_ASSOC);
$usuarioTienda = current_user();
?>
<section class="py-5">
  <div class="container py-4">
    <div class="text-center mb-5">
      <h2 class="fw-bold">Tienda</h2>
      <p class="text-muted">Merchandise e infoproductos del Reto Arjuna.</p>
    </div>
    <?php $buscadorId='buscarTienda'; $buscadorPlaceholder='Buscar productos por nombre o descripción…'; include __DIR__.'/_catalogo_buscador.php'; ?>
    <div class="row row-cols-1 row-cols-md-3 justify-content-center g-4">
      <?php foreach ($productos as $producto): ?>
        <?php
        $agotado = $producto['tipo'] === 'fisico' && $producto['stock'] !== null && (int) $producto['stock'] <= 0;
        $adquirido = $usuarioTienda && usuario_compro_producto($usuarioTienda['id'], (int) $producto['id']);
        $hrefProducto = htmlspecialchars(url_publica('producto', (string) $producto['slug']));
        ?>
        <div class="col pf-item-buscable" data-busqueda="<?=htmlspecialchars($producto['nombre'].' '.strip_tags((string)$producto['descripcion']),ENT_QUOTES)?>" style="max-width:360px;">
          <div class="card h-100 border-0 shadow-sm pf-card-clicable" style="cursor:pointer;" data-href="<?= $hrefProducto ?>">
            <div class="position-relative">
              <img src="<?= htmlspecialchars($producto['imagen'] ?: BASE_URL . '/../banner.png') ?>" class="card-img-top" style="height:160px;object-fit:cover;" alt="">
              <?php pf_compartir_boton(pf_compartir_ruta($conn, 'producto', (string) $producto['slug']), (string) $producto['nombre'], (string) $producto['slug'], 'icono', 'position-absolute top-0 end-0 m-2 pf-compartir-tarjeta'); ?>
            </div>
            <div class="card-body d-flex flex-column">
              <div class="d-flex flex-wrap align-items-center gap-1 mb-2">
                <?php if ($producto['tipo'] === 'digital'): ?><span class="badge pf-badge-digital">Digital</span><?php endif; ?>
                <?php if ($adquirido): ?>
                  <span class="badge rounded-pill pf-badge-adquirido">Adquirido</span>
                <?php else: ?>
                  <span class="badge rounded-pill pf-badge-precio">$<?= number_format((float) $producto['precio'], 2) ?> MXN</span>
                <?php endif; ?>
                <?php if ($agotado && !$adquirido): ?><span class="badge pf-badge-agotado">Agotado</span><?php endif; ?>
              </div>
              <h3 class="h5 fw-bold"><?= htmlspecialchars($producto['nombre']) ?></h3>
              <p class="small text-muted flex-grow-1"><?= htmlspecialchars(mb_strimwidth(trim(strip_tags((string) $producto['descripcion'])), 0, 100, '…')) ?></p>
              <?php if (!$agotado || $adquirido): ?>
                <a href="<?= $hrefProducto ?>" class="small fw-semibold text-decoration-none d-block w-100 text-end mt-2" style="color:#171717;">Ver producto →</a>
              <?php endif; ?>
            </div>
          </div>
        </div>
      <?php endforeach; ?>
      <?php if (!$productos): ?>
        <p class="text-muted text-center">Aún no hay productos publicados.</p>
      <?php endif; ?>
    </div>
  </div>
</section>
