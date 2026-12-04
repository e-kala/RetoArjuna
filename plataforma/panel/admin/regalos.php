<?php
// Visibilidad completa de Prestaciones y regalos — quién da, quién recibe,
// cuándo y qué, tal como lo pide el checklist. Todo el estado se lee tal
// cual de `regalos` (backend/regalos.php), nunca se recalcula aquí.
require_once __DIR__ . '/../../backend/auth.php';
require_once __DIR__ . '/_filtro_tipo_usuario.php';
require_role('admin');
requerir_csrf_form();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['accion'] ?? '') === 'revocar') {
    $esAjax = es_peticion_ajax();
    $id = (int) ($_POST['id'] ?? 0);
    $stmt = $conn->prepare("UPDATE regalos SET estado = 'revocado' WHERE id = ? AND estado <> 'revocado'");
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $stmt->close();
    if ($esAjax) {
        echo json_encode(['success' => true, 'mensaje' => 'Regalo revocado.', 'estado_html' => '<span class="badge bg-dark">Revocado</span>', 'quitar_grupo' => true]);
        exit;
    }
    header('Location: regalos.php');
    exit;
}

// Aviso «Puedes regalar…» con recorrido guiado (MVP, ver regalo_avisar_elegibles()).
$avisoMsg = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['accion'] ?? '') === 'avisar') {
    $cfgId = (int) ($_POST['config_id'] ?? 0);
    $fila = $conn->query("SELECT curso_id, evento_id FROM regalo_configuracion WHERE id = {$cfgId}")->fetch_assoc();
    $cfg = $fila ? regalo_configuracion_publica($fila['curso_id'] !== null ? (int) $fila['curso_id'] : null, $fila['evento_id'] !== null ? (int) $fila['evento_id'] : null) : null;
    if ($cfg) {
        $r = regalo_avisar_elegibles($cfg, true);
        $avisoMsg = $r['enviados'] > 0 ? "Aviso enviado a {$r['enviados']} persona(s)." : 'No había nadie nuevo a quien avisar.';
    }
}
$avisoConfigs = [];
foreach ($conn->query('SELECT curso_id, evento_id FROM regalo_configuracion ORDER BY id DESC')->fetch_all(MYSQLI_ASSOC) as $fila) {
    $cfg = regalo_configuracion_publica($fila['curso_id'] !== null ? (int) $fila['curso_id'] : null, $fila['evento_id'] !== null ? (int) $fila['evento_id'] : null);
    if ($cfg) {
        $avisoConfigs[] = ['config' => $cfg, 'estado' => regalo_avisar_elegibles($cfg)];
    }
}

$tipoUsuario = pf_tipo_usuario_actual();
// Filtra por quien REGALA (uda) — es el usuario "dueño" de la fila; quien
// recibe (urec) puede o no tener cuenta todavía (el regalo puede seguir
// "disponible", sin reclamar).
$filtroTipoUsuarioSql = pf_filtro_tipo_usuario_sql($tipoUsuario, 'uda');
$whereTipoUsuario = $filtroTipoUsuarioSql ? "WHERE {$filtroTipoUsuarioSql}" : '';

$regalos = $conn->query(
    "SELECT r.*, t.descuento_pct AS tipo_descuento_pct, c.curso_id, c.evento_id,
            cu.titulo AS curso_titulo, cu.slug AS curso_slug, ev.titulo AS evento_titulo, ev.slug AS evento_slug,
            uda.username_cache AS da_username, urec.username_cache AS recibe_username
     FROM regalos r
     JOIN regalo_configuracion c ON c.id = r.configuracion_id
     LEFT JOIN regalo_tipos_descuento t ON t.id = r.tipo_descuento_id
     LEFT JOIN cursos cu ON cu.id = c.curso_id
     LEFT JOIN eventos ev ON ev.id = c.evento_id
     JOIN usuarios_perfil uda ON uda.id = r.usuario_da_id
     LEFT JOIN usuarios_perfil urec ON urec.id = r.usuario_recibe_id
     {$whereTipoUsuario}
     ORDER BY r.created_at DESC"
)->fetch_all(MYSQLI_ASSOC);

$estadoLabel = [
    'disponible' => '<span class="badge bg-secondary">Disponible</span>',
    'reclamado' => '<span class="badge" style="background:#f7931e;">Reclamado</span>',
    'aceptado' => '<span class="badge bg-success">Aceptado</span>',
    'revocado' => '<span class="badge bg-dark">Revocado</span>',
];

$pageTitle = 'Regalos';
include __DIR__ . '/_header.php';
?>
<h1 class="h4 mb-3">🎁 Prestaciones y regalos</h1>
<p class="text-muted small">
  Cada fila es un enlace de regalo generado por un usuario. Configura qué cursos/eventos se pueden regalar desde
  su propio formulario de edición (sección "Prestaciones y regalos").
</p>
<div class="card p-3 mb-4" style="background:#fff8ec;border-color:#f7931e;">
  <h2 class="h6 mb-1">📣 Avisar a quienes pueden regalar <span class="badge bg-secondary">MVP</span></h2>
  <p class="text-muted small mb-2">Envía una notificación a cada persona que hoy puede generar un regalo de ese curso o evento. Al abrirla, verá un recorrido paso a paso de cómo regalar. A quien ya se le avisó no se le repite.</p>
  <?php if ($avisoMsg): ?><div class="alert alert-success py-2 small"><?= htmlspecialchars($avisoMsg) ?></div><?php endif; ?>
  <?php if (!$avisoConfigs): ?>
    <p class="small mb-0">Ningún curso o evento tiene regalos activos. Actívalos en su formulario de edición (sección «Prestaciones y regalos»).</p>
  <?php else: ?>
    <ul class="list-group">
      <?php foreach ($avisoConfigs as $a): $e = $a['estado']; $pend = $e['elegibles'] - $e['ya_avisados']; ?>
        <li class="list-group-item d-flex flex-wrap justify-content-between align-items-center gap-2">
          <span class="small">
            <span class="badge" style="background:<?= $a['config']['curso_id'] !== null ? '#0d6efd' : '#6f42c1' ?>;color:#fff;"><?= $a['config']['curso_id'] !== null ? 'Curso' : 'Evento' ?></span>
            <a href="../../<?= htmlspecialchars($e['enlace']) ?>" target="_blank" title="Ver el recorrido"><?= htmlspecialchars($e['titulo'] ?? '') ?></a>
            — <?= (int) $e['elegibles'] ?> pueden regalar · <?= (int) $e['ya_avisados'] ?> ya avisados
          </span>
          <form method="post" class="m-0">
            <?= csrf_field() ?>
            <input type="hidden" name="accion" value="avisar">
            <input type="hidden" name="config_id" value="<?= (int) $a['config']['id'] ?>">
            <button class="btn btn-sm" style="background:#f7931e;color:#fff;" <?= $pend > 0 ? '' : 'disabled' ?>>Enviar aviso<?= $pend > 0 ? " ({$pend})" : '' ?></button>
          </form>
        </li>
      <?php endforeach; ?>
    </ul>
  <?php endif; ?>
</div>
<div data-filtro-region>
<?= pf_filtro_tipo_usuario_botones($tipoUsuario, 'regalos.php') ?>
<div class="table-responsive">
<table class="table table-bordered bg-white">
  <thead><tr><th>Contenido</th><th>Descuento</th><th>Quién regala</th><th>Quién recibe</th><th>Estado</th><th>Generado</th><th>Aceptado</th><th>Acciones</th></tr></thead>
  <tbody>
    <?php foreach ($regalos as $r): ?>
      <tr>
        <td>
          <?php if ($r['curso_titulo']): ?>
            <a href="../../index.php?action=curso&slug=<?= urlencode($r['curso_slug']) ?>" target="_blank"><?= htmlspecialchars($r['curso_titulo']) ?></a>
          <?php elseif ($r['evento_titulo']): ?>
            <a href="../../index.php?action=evento&slug=<?= urlencode($r['evento_slug']) ?>" target="_blank"><?= htmlspecialchars($r['evento_titulo']) ?></a>
          <?php endif; ?>
        </td>
        <td><?= $r['tipo_descuento_id'] === null ? 'Acceso completo' : ((float) $r['tipo_descuento_pct']) . '%' ?></td>
        <td><a href="../../index.php?action=perfil_publico&usuario=<?= (int) $r['usuario_da_id'] ?>" target="_blank"><?= htmlspecialchars($r['da_username']) ?></a></td>
        <td><?php if ($r['usuario_recibe_id']): ?><a href="../../index.php?action=perfil_publico&usuario=<?= (int) $r['usuario_recibe_id'] ?>" target="_blank"><?= htmlspecialchars((string) $r['recibe_username']) ?></a><?php else: ?>—<?php endif; ?></td>
        <td data-ajax-estado><?= $estadoLabel[$r['estado']] ?? htmlspecialchars($r['estado']) ?></td>
        <td><?= htmlspecialchars(date('d/m/Y H:i', strtotime($r['created_at']))) ?></td>
        <td><?= $r['aceptado_en'] ? htmlspecialchars(date('d/m/Y H:i', strtotime($r['aceptado_en']))) : '—' ?></td>
        <td>
          <?php if ($r['estado'] !== 'revocado'): ?>
            <form method="post" data-ajax="eliminar" data-confirm="¿Revocar este regalo? Ya no se podrá reclamar ni usar.">
              <?= csrf_field() ?>
              <input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
              <input type="hidden" name="accion" value="revocar">
              <button class="btn btn-sm btn-outline-danger">Revocar</button>
            </form>
          <?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$regalos): ?><tr><td colspan="8" class="text-muted">Nadie ha generado un regalo todavía.</td></tr><?php endif; ?>
  </tbody>
</table>
</div>
</div>
<?php include __DIR__ . '/_footer.php'; ?>
