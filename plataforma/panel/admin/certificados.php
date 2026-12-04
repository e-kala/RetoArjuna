<?php
require_once __DIR__ . '/../../backend/auth.php';
require_once __DIR__ . '/../../backend/uploads.php';
require_once __DIR__ . '/../../backend/certificados.php';
require_once __DIR__ . '/_filtro_tipo_usuario.php';
require_role('admin');
requerir_csrf_form();

// Eliminar certificado: para corregir emisiones equivocadas (ej. progreso
// reseteado tras "reiniciar cuenta" en usuarios.php, o datos erróneos) sin
// tener que tocar la base de datos a mano. No revoca nada más (el acceso al
// curso/evento no depende de esta tabla) — solo borra el reconocimiento.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['accion'] ?? '') === 'eliminar_certificado') {
    $certificadoId = (int) ($_POST['certificado_id'] ?? 0);
    $stmt = $conn->prepare('DELETE FROM certificados WHERE id = ?');
    $stmt->bind_param('i', $certificadoId);
    $stmt->execute();
    $stmt->close();
    if (es_peticion_ajax()) {
        echo json_encode(['success' => true, 'eliminado' => true, 'mensaje' => 'Certificado eliminado.']);
        exit;
    }
    header('Location: certificados.php');
    exit;
}

// Subir certificado manual: cursos/eventos tomados antes de que existiera
// la plataforma, de los que el admin ya tiene el PDF/imagen real — no pasa
// por la plantilla generada, ver certificado_subir_manual().
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['accion'] ?? '') === 'subir_certificado_manual') {
    $usuarioId = (int) ($_POST['usuario_id'] ?? 0);
    $tipoManual = ($_POST['tipo'] ?? '') === 'evento' ? 'evento' : 'curso';
    $contenidoId = (int) ($_POST['contenido_id'] ?? 0);
    $mensajeError = '';

    if (!$usuarioId || !$contenidoId) {
        $mensajeError = 'Elige el usuario y el curso/evento.';
    } else {
        try {
            $rutaArchivo = procesar_subida_certificado_externo('archivo');
            certificado_subir_manual($conn, $usuarioId, $tipoManual, $contenidoId, $rutaArchivo);
        } catch (RuntimeException $e) {
            $mensajeError = $e->getMessage();
        }
    }

    if (es_peticion_ajax()) {
        if ($mensajeError !== '') {
            echo json_encode(['success' => false, 'mensaje' => $mensajeError]);
        } else {
            echo json_encode(['success' => true, 'redirect' => 'certificados.php']);
        }
        exit;
    }
    header('Location: certificados.php');
    exit;
}

$tipoFiltro = $_GET['tipo'] ?? 'todos';
if (!in_array($tipoFiltro, ['curso', 'evento', 'todos'], true)) {
    $tipoFiltro = 'todos';
}
$tipoUsuario = pf_tipo_usuario_actual('tipo_usuario');
$busqueda = trim((string) ($_GET['q'] ?? ''));

$condiciones = [];
$parametros = [];
$tipos = '';
if ($tipoFiltro !== 'todos') {
    $condiciones[] = 'cert.tipo = ?';
    $parametros[] = $tipoFiltro;
    $tipos .= 's';
}
$filtroTipoUsuarioSql = pf_filtro_tipo_usuario_sql($tipoUsuario, 'u');
if ($filtroTipoUsuarioSql) {
    $condiciones[] = $filtroTipoUsuarioSql;
}
if ($busqueda !== '') {
    $condiciones[] = '(u.username_cache LIKE ? OR u.email_cache LIKE ? OR c.titulo LIKE ? OR e.titulo LIKE ? OR cert.codigo LIKE ?)';
    $like = '%' . $busqueda . '%';
    array_push($parametros, $like, $like, $like, $like, $like);
    $tipos .= 'sssss';
}
$whereSql = $condiciones ? ('WHERE ' . implode(' AND ', $condiciones)) : '';

$sql = "SELECT cert.id, cert.codigo, cert.tipo, cert.nombre_certificado, cert.archivo_externo, cert.fecha_emision,
               u.id AS usuario_id, u.username_cache, u.email_cache,
               COALESCE(c.titulo, e.titulo) AS titulo
        FROM certificados cert
        JOIN usuarios_perfil u ON u.id = cert.usuario_id
        LEFT JOIN cursos c ON c.id = cert.curso_id
        LEFT JOIN eventos e ON e.id = cert.evento_id
        {$whereSql}
        ORDER BY cert.fecha_emision DESC
        LIMIT 300";
$stmt = $conn->prepare($sql);
if ($tipos !== '') {
    $stmt->bind_param($tipos, ...$parametros);
}
$stmt->execute();
$certificados = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

$totalCertificados = (int) $conn->query('SELECT COUNT(*) t FROM certificados')->fetch_assoc()['t'];

$usuariosModal = $conn->query('SELECT id, username_cache, email_cache FROM usuarios_perfil ORDER BY username_cache ASC')->fetch_all(MYSQLI_ASSOC);
$cursosModal = $conn->query('SELECT id, titulo FROM cursos ORDER BY titulo ASC')->fetch_all(MYSQLI_ASSOC);
$eventosModal = $conn->query('SELECT id, titulo FROM eventos ORDER BY titulo ASC')->fetch_all(MYSQLI_ASSOC);

$pageTitle = 'Certificados';
include __DIR__ . '/_header.php';
?>
<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
  <h1 class="h4 mb-0">Certificados <span class="text-muted small">(<?= $totalCertificados ?> emitidos en total)</span></h1>
  <button type="button" class="btn btn-sm btn-success" data-bs-toggle="modal" data-bs-target="#modalCertificadoManual">
    <i class="bi bi-upload"></i> Subir certificado manual
  </button>
</div>
<p class="text-muted small">
  Para cursos/talleres tomados antes de que existiera la plataforma: sube el PDF o foto del certificado real que ya
  entregaste. El usuario lo verá en "Mis reconocimientos" tal cual, sin pasar por la plantilla.
</p>

<div class="modal fade" id="modalCertificadoManual" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog">
    <div class="modal-content">
      <form method="post" enctype="multipart/form-data" data-ajax-form>
        <?= csrf_field() ?>
        <input type="hidden" name="accion" value="subir_certificado_manual">
        <div class="modal-header">
          <h5 class="modal-title">Subir certificado manual</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body">
          <div class="mb-3">
            <label class="form-label">Usuario</label>
            <select name="usuario_id" class="form-select" required>
              <option value="">— Elige un usuario —</option>
              <?php foreach ($usuariosModal as $u): ?>
                <option value="<?= (int) $u['id'] ?>"><?= htmlspecialchars($u['username_cache']) ?> (<?= htmlspecialchars($u['email_cache']) ?>)</option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="mb-3">
            <label class="form-label">Tipo</label>
            <select name="tipo" id="selectTipoCertManual" class="form-select">
              <option value="curso">Curso</option>
              <option value="evento">Evento</option>
            </select>
          </div>
          <div class="mb-3" id="bloqueCursoCertManual">
            <label class="form-label">Curso</label>
            <select name="contenido_id" class="form-select">
              <option value="">— Elige un curso —</option>
              <?php foreach ($cursosModal as $c): ?>
                <option value="<?= (int) $c['id'] ?>"><?= htmlspecialchars($c['titulo']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="mb-3 d-none" id="bloqueEventoCertManual">
            <label class="form-label">Evento</label>
            <select name="contenido_id_evento" class="form-select">
              <option value="">— Elige un evento —</option>
              <?php foreach ($eventosModal as $e): ?>
                <option value="<?= (int) $e['id'] ?>"><?= htmlspecialchars($e['titulo']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="mb-1">
            <label class="form-label">Archivo del certificado (PDF, JPG, PNG o WEBP, máx. 15 MB)</label>
            <input type="file" name="archivo" class="form-control" accept=".pdf,.jpg,.jpeg,.png,.webp" required>
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
          <button type="submit" class="btn btn-success">Subir certificado</button>
        </div>
      </form>
    </div>
  </div>
</div>
<script>
  (function () {
    var selectTipo = document.getElementById('selectTipoCertManual');
    var bloqueCurso = document.getElementById('bloqueCursoCertManual');
    var bloqueEvento = document.getElementById('bloqueEventoCertManual');
    var selectCurso = bloqueCurso.querySelector('select');
    var selectEvento = bloqueEvento.querySelector('select');
    if (!selectTipo) return;
    selectTipo.addEventListener('change', function () {
      var esEvento = this.value === 'evento';
      bloqueCurso.classList.toggle('d-none', esEvento);
      bloqueEvento.classList.toggle('d-none', !esEvento);
      // El backend siempre lee "contenido_id" — al cambiar de tipo, el select
      // visible toma ese name y el oculto se libera para no mandar un id que
      // no corresponde al tipo elegido.
      selectCurso.name = esEvento ? 'contenido_id_evento' : 'contenido_id';
      selectEvento.name = esEvento ? 'contenido_id' : 'contenido_id_evento';
    });
  })();
</script>

<div data-filtro-region data-filtros-servidor>
<form method="get" class="row g-2 mb-3">
  <div class="col-auto">
    <div class="btn-group btn-group-sm" role="group">
      <a href="?tipo=todos&amp;tipo_usuario=<?= $tipoUsuario ?><?= $busqueda !== '' ? '&q=' . urlencode($busqueda) : '' ?>" class="btn <?= $tipoFiltro === 'todos' ? 'btn-primary' : 'btn-outline-primary' ?>">Todos</a>
      <a href="?tipo=curso&amp;tipo_usuario=<?= $tipoUsuario ?><?= $busqueda !== '' ? '&q=' . urlencode($busqueda) : '' ?>" class="btn <?= $tipoFiltro === 'curso' ? 'btn-primary' : 'btn-outline-primary' ?>">Cursos</a>
      <a href="?tipo=evento&amp;tipo_usuario=<?= $tipoUsuario ?><?= $busqueda !== '' ? '&q=' . urlencode($busqueda) : '' ?>" class="btn <?= $tipoFiltro === 'evento' ? 'btn-primary' : 'btn-outline-primary' ?>">Eventos</a>
    </div>
  </div>
  <div class="col-auto flex-grow-1" style="max-width:320px;">
    <input type="hidden" name="tipo" value="<?= htmlspecialchars($tipoFiltro) ?>">
    <input type="hidden" name="tipo_usuario" value="<?= htmlspecialchars($tipoUsuario) ?>">
    <input type="search" name="q" class="form-control form-control-sm" placeholder="Buscar por usuario, email, título o código…" value="<?= htmlspecialchars($busqueda) ?>">
  </div>
  <div class="col-auto">
    <button type="submit" class="btn btn-sm btn-outline-secondary">Buscar</button>
  </div>
</form>
<?= pf_filtro_tipo_usuario_botones($tipoUsuario, 'certificados.php', 'tipo=' . $tipoFiltro . ($busqueda !== '' ? '&q=' . urlencode($busqueda) : ''), 'tipo_usuario') ?>

<div class="table-responsive">
<table class="table table-bordered bg-white">
  <thead><tr><th>Usuario</th><th>Tipo</th><th>Curso/Evento</th><th>Nombre en certificado</th><th>Origen</th><th>Código</th><th>Emitido</th><th>Acciones</th></tr></thead>
  <tbody>
    <?php foreach ($certificados as $c): ?>
      <tr>
        <td>
          <a href="pagos_usuario.php?usuario_id=<?= (int) $c['usuario_id'] ?>"><?= htmlspecialchars((string) $c['username_cache']) ?></a>
          <br><span class="text-muted small"><?= htmlspecialchars((string) $c['email_cache']) ?></span>
        </td>
        <td><?= $c['tipo'] === 'evento' ? 'Evento' : 'Curso' ?></td>
        <td><?= htmlspecialchars((string) $c['titulo']) ?></td>
        <td><?= htmlspecialchars((string) ($c['nombre_certificado'] ?: $c['username_cache'])) ?></td>
        <td><?= $c['archivo_externo'] ? '<span class="badge bg-warning text-dark">Subido a mano</span>' : '<span class="badge bg-light text-dark border">Generado</span>' ?></td>
        <td><span class="small text-muted"><?= htmlspecialchars($c['codigo']) ?></span></td>
        <td><?= htmlspecialchars(date('d/m/Y', strtotime($c['fecha_emision']))) ?></td>
        <td class="d-flex gap-1">
          <a href="../../certificado.php?codigo=<?= urlencode($c['codigo']) ?>" target="_blank" class="btn btn-sm btn-outline-secondary">Ver</a>
          <form method="post" data-ajax="eliminar_certificado" data-confirm="¿Eliminar este certificado? Esto no revoca el acceso del usuario al curso/evento, solo borra el reconocimiento.">
            <?= csrf_field() ?>
            <input type="hidden" name="accion" value="eliminar_certificado">
            <input type="hidden" name="certificado_id" value="<?= (int) $c['id'] ?>">
            <button type="submit" class="btn btn-sm btn-outline-danger">Eliminar</button>
          </form>
        </td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$certificados): ?><tr><td colspan="8" class="text-muted">No hay certificados que coincidan.</td></tr><?php endif; ?>
  </tbody>
</table>
</div>
</div>
<?php include __DIR__ . '/_footer.php'; ?>
