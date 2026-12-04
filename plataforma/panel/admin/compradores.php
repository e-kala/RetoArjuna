<?php
// Quién tiene un curso o compró un producto, y cómo lo obtuvo (membresía,
// cupón, regalo, pago…) — equivalente a evento_inscritos.php para cursos y
// productos. Los badges de origen salieron de las páginas públicas
// (pedido 2026-12-02) y se consultan aquí; ver backend/acceso_origen.php.
require_once __DIR__ . '/../../backend/auth.php';
require_once __DIR__ . '/../../backend/acceso_origen.php';
require_once __DIR__ . '/../../backend/grupos.php';
require_once __DIR__ . '/_filtro_tipo_usuario.php';
require_role('admin');
grupos_asegurar_esquema($conn);

$clase = ($_GET['clase'] ?? '') === 'producto' ? 'producto' : 'curso';
$id = (int) ($_GET['id'] ?? 0);
$stmt = $conn->prepare($clase === 'curso' ? 'SELECT *, titulo AS nombre_item FROM cursos WHERE id = ?' : 'SELECT *, nombre AS nombre_item FROM productos WHERE id = ?');
$stmt->bind_param('i', $id);
$stmt->execute();
$item = $stmt->get_result()->fetch_assoc();
$stmt->close();
if (!$item) {
    header('Location: ' . ($clase === 'curso' ? 'cursos.php' : 'productos.php'));
    exit;
}

$tipoUsuario = pf_tipo_usuario_actual();
$filtroSql = pf_filtro_tipo_usuario_sql($tipoUsuario, 'u');
$andFiltro = $filtroSql ? " AND {$filtroSql}" : '';

if ($clase === 'curso') {
    // Inscripción, pago confirmado sin inscripción, o grupo — una fila por persona.
    $filas = $conn->query(
        "SELECT x.usuario_id, MIN(x.desde) AS desde, MAX(x.regalo_id) AS regalo_id, MAX(x.metodo) AS metodo, MIN(x.por_grupo) AS por_grupo,
                u.username_cache, u.email_cache
         FROM (
            SELECT usuario_id, created_at AS desde, regalo_id, metodo, 0 AS por_grupo FROM curso_inscripciones WHERE curso_id = {$id}
            UNION ALL
            SELECT usuario_id, created_at, NULL, NULL, 0 FROM pagos WHERE curso_id = {$id} AND estado = 'confirmado'
            UNION ALL
            SELECT gu.usuario_id, gu.agregado_at, NULL, NULL, 1
              FROM grupo_acceso_contenido gac
              JOIN grupos g ON g.id = gac.grupo_id AND g.activo = 1
              JOIN grupo_usuarios gu ON gu.grupo_id = g.id
             WHERE gac.tipo_contenido = 'curso' AND gac.contenido_id = {$id}
         ) x
         JOIN usuarios_perfil u ON u.id = x.usuario_id
         WHERE 1 {$andFiltro}
         GROUP BY x.usuario_id
         ORDER BY desde"
    )->fetch_all(MYSQLI_ASSOC);
} else {
    // Cada compra es una fila (alguien puede comprar varias veces).
    $filas = $conn->query(
        "SELECT p.*, p.created_at AS desde, u.username_cache, u.email_cache
         FROM pagos p JOIN usuarios_perfil u ON u.id = p.usuario_id
         WHERE p.producto_id = {$id} AND p.estado IN ('confirmado','pendiente') {$andFiltro}
         ORDER BY p.created_at DESC"
    )->fetch_all(MYSQLI_ASSOC);
}

$titulo = $clase === 'curso' ? 'Inscritos' : 'Compradores';
$pageTitle = $titulo . ' · ' . $item['nombre_item'];
include __DIR__ . '/_header.php';
?>
<a href="<?= $clase === 'curso' ? 'cursos.php' : 'productos.php' ?>" class="d-inline-block mb-2">&larr; Volver a <?= $clase === 'curso' ? 'cursos' : 'productos' ?></a>
<h1 class="h4 mb-1"><?= $titulo ?> de "<?= htmlspecialchars($item['nombre_item']) ?>" <span class="text-muted small">(<?= count($filas) ?>)</span></h1>
<?php if ($clase === 'curso' && (int) ($item['incluido_membresia'] ?? 0) === 1): ?>
  <p class="text-muted small mb-2">Este curso está incluido en la membresía: cualquier miembro activo puede estudiarlo aunque no aparezca aquí (aparece en cuanto se inscribe, compra o avanza).</p>
<?php endif; ?>
<div data-filtro-region>
<?= pf_filtro_tipo_usuario_botones($tipoUsuario, 'compradores.php', 'clase=' . $clase . '&id=' . $id) ?>
<div class="table-responsive">
<table class="table table-bordered bg-white">
  <thead><tr><th>Usuario</th><th>Correo</th><th><?= $clase === 'curso' ? 'Desde' : 'Fecha' ?></th><th>Acceso</th><?= $clase === 'producto' ? '<th>Cantidad</th><th>Estado</th>' : '' ?></tr></thead>
  <tbody>
    <?php foreach ($filas as $f): ?>
      <tr>
        <td><a href="../../index.php?action=perfil_publico&usuario=<?= (int) $f['usuario_id'] ?>" target="_blank"><?= htmlspecialchars((string) $f['username_cache']) ?></a></td>
        <td><?= htmlspecialchars((string) $f['email_cache']) ?></td>
        <td><?= htmlspecialchars(date('d/m/Y', strtotime($f['desde']))) ?></td>
        <?php if ($clase === 'curso'): ?>
          <td><?= acceso_origen_html(acceso_origen($conn, 'curso', $item, (int) $f['por_grupo'] === 1 && !$f['metodo'] ? null : $f, (int) $f['usuario_id'])) ?></td>
        <?php else: ?>
          <td><?= acceso_origen_html(acceso_origen_de_pago($conn, $f)) ?></td>
          <td><?= (int) $f['cantidad'] ?: 1 ?></td>
          <td><?= htmlspecialchars($f['estado']) ?><?= ($f['modo'] ?? 'live') === 'prueba' ? ' <span class="badge bg-dark">🧪 prueba</span>' : '' ?></td>
        <?php endif; ?>
      </tr>
    <?php endforeach; ?>
    <?php if (!$filas): ?>
      <tr><td colspan="<?= $clase === 'curso' ? 4 : 6 ?>" class="text-muted">Todavía nadie<?= $clase === 'curso' ? ' tiene este curso' : ' ha comprado este producto' ?>.</td></tr>
    <?php endif; ?>
  </tbody>
</table>
</div>
</div>
<?php include __DIR__ . '/_footer.php'; ?>
