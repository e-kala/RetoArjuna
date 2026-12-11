<?php
// Todo lo que un usuario ha adquirido (pagos de curso/evento/producto +
// suscripciones de membresía) en un solo lugar — enlazado desde la pestaña
// "Usuarios" de pagos.php, para no tener que buscar entre todas las filas
// de la tabla general cuando alguien ya compró varias cosas.
require_once __DIR__ . '/../../backend/auth.php';
require_once __DIR__ . '/../../backend/certificados.php';
require_once __DIR__ . '/../../backend/mailer.php';
require_once __DIR__ . '/../../backend/pagos/combo_helper.php';
require_role('admin');
requerir_csrf_form();
pagos_combo_asegurar_esquema($conn);

$estadoBadge = [
    'pendiente' => 'bg-warning', 'confirmado' => 'bg-success', 'rechazado' => 'bg-danger',
    'activa' => 'bg-success', 'cancelada' => 'bg-secondary', 'vencida' => 'bg-danger',
];

require __DIR__ . '/_pagos_acciones.php';
require __DIR__ . '/_pagos_fila.php';

$usuarioId = (int) ($_GET['usuario_id'] ?? 0);
$stmt = $conn->prepare('SELECT id, username_cache, email_cache FROM usuarios_perfil WHERE id = ?');
$stmt->bind_param('i', $usuarioId);
$stmt->execute();
$usuario = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$usuario) {
    header('Location: pagos.php?tab=usuarios');
    exit;
}

$modoFiltro = $_GET['modo'] ?? 'reales';
if (!in_array($modoFiltro, ['reales', 'prueba', 'todos'], true)) {
    $modoFiltro = 'reales';
}
$modoFiltroSqlValor = $modoFiltro === 'reales' ? 'live' : $modoFiltro;
$filtroModoSql = $modoFiltro === 'todos' ? '' : 'AND p.modo = ?';

$sqlPagos = "SELECT p.*, u.username_cache, u.email_cache,
            COALESCE(c.titulo, e.titulo, pr.nombre) AS articulo,
            cm.nombre AS combo_membresia_nombre,
            cs.estado AS combo_estado, cs.fecha_inicio AS combo_fecha_inicio,
            c.slug AS curso_slug, e.slug AS evento_slug, pr.slug AS producto_slug,
            CASE WHEN p.curso_id IS NOT NULL THEN 'Curso' WHEN p.evento_id IS NOT NULL THEN 'Evento' ELSE 'Producto' END AS tipo
     FROM pagos p
     JOIN usuarios_perfil u ON u.id = p.usuario_id
     LEFT JOIN cursos c ON c.id = p.curso_id
     LEFT JOIN eventos e ON e.id = p.evento_id
     LEFT JOIN productos pr ON pr.id = p.producto_id
     LEFT JOIN membresia_suscripciones cs ON cs.stripe_subscription_id = p.combo_suscripcion_id
     LEFT JOIN membresias cm ON cm.id = cs.membresia_id
     WHERE p.usuario_id = ? {$filtroModoSql}
     ORDER BY (p.estado = 'pendiente') DESC, p.created_at DESC";
$stmt = $conn->prepare($sqlPagos);
if ($filtroModoSql) {
    $stmt->bind_param('is', $usuarioId, $modoFiltroSqlValor);
} else {
    $stmt->bind_param('i', $usuarioId);
}
$stmt->execute();
$pagos = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

$filtroModoSqlMembresias = $modoFiltro === 'todos' ? '' : 'AND s.modo = ?';
$sqlMembresias = "SELECT s.id, s.usuario_id, s.metodo, s.modo, s.estado, s.stripe_subscription_id, s.comprobante_url, s.created_at,
            u.username_cache, u.email_cache, m.nombre AS articulo, m.precio AS monto
     FROM membresia_suscripciones s
     JOIN usuarios_perfil u ON u.id = s.usuario_id
     JOIN membresias m ON m.id = s.membresia_id
     WHERE s.usuario_id = ? {$filtroModoSqlMembresias}
     ORDER BY (s.estado = 'pendiente') DESC, s.created_at DESC";
$stmt = $conn->prepare($sqlMembresias);
if ($filtroModoSqlMembresias) {
    $stmt->bind_param('is', $usuarioId, $modoFiltroSqlValor);
} else {
    $stmt->bind_param('i', $usuarioId);
}
$stmt->execute();
$membresiasPagos = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

$movimientos = pagos_combinar_movimientos($pagos, $membresiasPagos);
usort($movimientos, function ($a, $b) {
    $aRequiereRevision = $a['estado'] === 'pendiente' && $a['metodo_pago'] !== 'stripe';
    $bRequiereRevision = $b['estado'] === 'pendiente' && $b['metodo_pago'] !== 'stripe';
    if ($aRequiereRevision !== $bRequiereRevision) {
        return $bRequiereRevision <=> $aRequiereRevision;
    }
    return strtotime($b['created_at']) <=> strtotime($a['created_at']);
});

// Regalos que recibió (acceso o descuento) y de quién (pedido 2026-12-10).
$regalosRecibidos = [];
try {
    $stmt = $conn->prepare("SELECT r.id, r.codigo, r.estado, r.created_at, r.aceptado_en, r.reclamado_en, r.vence_en, r.usuario_da_id,
            t.descuento_pct, COALESCE(c.titulo, e.titulo) AS contenido, IF(rc.curso_id IS NOT NULL, 'Curso', 'Evento') AS tipo,
            u.username_cache AS da_usuario, u.email_cache AS da_email
        FROM regalos r
        JOIN regalo_configuracion rc ON rc.id = r.configuracion_id
        LEFT JOIN cursos c ON c.id = rc.curso_id
        LEFT JOIN eventos e ON e.id = rc.evento_id
        LEFT JOIN regalo_tipos_descuento t ON t.id = r.tipo_descuento_id
        LEFT JOIN usuarios_perfil u ON u.id = r.usuario_da_id
        WHERE r.usuario_recibe_id = ? ORDER BY r.created_at DESC");
    $stmt->bind_param('i', $usuarioId);
    $stmt->execute();
    $regalosRecibidos = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
} catch (Throwable $e) {
    $regalosRecibidos = [];
}
$conDescuento = count(array_filter($pagos, fn($p) => !empty($p['cupon_id']) || !empty($p['promocion_id']) || !empty($p['regalo_id'])));

$qsVolver = 'usuario_id=' . $usuarioId . '&modo=' . urlencode($modoFiltro);
$pageTitle = 'Pagos de ' . $usuario['username_cache'];
include __DIR__ . '/_header.php';
?>
<a href="pagos.php?tab=usuarios&modo=<?= urlencode($modoFiltro) ?>" class="d-inline-block mb-3">&larr; Volver a Usuarios</a>
<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
  <h1 class="h4 mb-0">
    Pagos de <a href="../../index.php?action=perfil_publico&usuario=<?= (int) $usuario['id'] ?>" target="_blank"><?= htmlspecialchars($usuario['username_cache']) ?></a>
    <span class="text-muted small"><?= htmlspecialchars($usuario['email_cache']) ?></span>
  </h1>
  <div class="btn-group btn-group-sm" role="group">
    <a href="?usuario_id=<?= $usuarioId ?>&modo=reales" class="btn <?= $modoFiltro === 'reales' ? 'btn-primary' : 'btn-outline-primary' ?>">Reales</a>
    <a href="?usuario_id=<?= $usuarioId ?>&modo=prueba" class="btn <?= $modoFiltro === 'prueba' ? 'btn-primary' : 'btn-outline-primary' ?>">🧪 Prueba</a>
    <a href="?usuario_id=<?= $usuarioId ?>&modo=todos" class="btn <?= $modoFiltro === 'todos' ? 'btn-primary' : 'btn-outline-primary' ?>">Todos</a>
  </div>
</div>
<div class="alert alert-info small py-2">
  <strong>Cómo leer los estados:</strong> “Pendiente de revisión” requiere validar un comprobante manualmente.
  “Pago no completado” o “Suscripción no completada” significa que Stripe no confirmó el cobro y no requiere aprobación del administrador.
  El enlace <strong>Stripe <i class="bi bi-box-arrow-up-right"></i></strong> abre la operación exacta para consultar su estado.
</div>
<div class="card border-0 shadow-sm mb-3" id="cuponesRegalos"><div class="card-body">
  <h2 class="h6 mb-2"><i class="bi bi-gift"></i> Cupones, descuentos y regalos</h2>
  <p class="small text-muted mb-2"><?= $conDescuento ? $conDescuento . ' compra' . ($conDescuento === 1 ? '' : 's') . ' con cupón, promoción o regalo (se marcan bajo el monto en la tabla).' : 'Ninguna compra con cupón, promoción ni regalo' . ($modoFiltro !== 'todos' ? ' en este filtro' : '') . '.' ?></p>
  <?php if ($regalosRecibidos): ?>
  <div class="table-responsive"><table class="table table-sm align-middle mb-0">
    <thead><tr><th>Regalo recibido</th><th>Qué le regalaron</th><th>Quién se lo regaló</th><th>Estado</th><th>Fecha</th></tr></thead>
    <tbody>
    <?php foreach ($regalosRecibidos as $r):
        $estTxt = ['disponible' => ['Sin reclamar', 'bg-secondary'], 'reclamado' => ['Reclamado', 'bg-info text-dark'], 'aceptado' => ['Aceptado', 'bg-success'], 'revocado' => ['Revocado', 'bg-danger']][$r['estado']] ?? [$r['estado'], 'bg-secondary']; ?>
      <tr>
        <td><?= htmlspecialchars((string) $r['tipo']) ?>: <strong><?= htmlspecialchars((string) $r['contenido']) ?></strong></td>
        <td><?= $r['descuento_pct'] !== null ? 'Descuento ' . htmlspecialchars(rtrim(rtrim((string) $r['descuento_pct'], '0'), '.')) . '%' : 'Acceso completo' ?></td>
        <td><?php if ($r['usuario_da_id']): ?><a href="pagos_usuario.php?usuario_id=<?= (int) $r['usuario_da_id'] ?>"><?= htmlspecialchars((string) $r['da_usuario']) ?></a><br><span class="small text-muted"><?= htmlspecialchars((string) $r['da_email']) ?></span><?php else: ?><span class="text-muted">—</span><?php endif; ?></td>
        <td><span class="badge <?= $estTxt[1] ?>"><?= htmlspecialchars($estTxt[0]) ?></span></td>
        <td class="small"><?= htmlspecialchars(date('d/m/Y', strtotime((string) ($r['aceptado_en'] ?: $r['reclamado_en'] ?: $r['created_at'])))) ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php else: ?><p class="small text-muted mb-0">No ha recibido regalos.</p><?php endif; ?>
</div></div>
<div class="table-responsive">
<table class="table table-bordered bg-white">
  <thead><tr><th>Usuario</th><th>Tipo</th><th>Artículo</th><th>Cant.</th><th>Monto</th><th>Método</th><th>Fecha</th><th>Estado</th><th>Comprobante/Envío</th><th>Acciones</th></tr></thead>
  <tbody>
    <?php foreach ($movimientos as $p): ?>
      <?php pf_pintar_fila_pago($p, $estadoBadge, $qsVolver); ?>
    <?php endforeach; ?>
    <?php if (!$movimientos): ?><tr><td colspan="10" class="text-muted">Este usuario no tiene pagos <?= $modoFiltro === 'reales' ? 'reales' : ($modoFiltro === 'prueba' ? 'de prueba' : '') ?> todavía.</td></tr><?php endif; ?>
  </tbody>
</table>
</div>
<?php include __DIR__ . '/_pago_editar_modal.php'; ?>
<?php include __DIR__ . '/_pago_comprobantes_modal.php'; ?>
<?php include __DIR__ . '/_footer.php'; ?>
