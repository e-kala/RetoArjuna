<?php
// Sección «Me gusta» de metricas.php: quién le dio corazón a cada curso,
// evento o producto. Un corazón a una lección cuenta para su curso/evento,
// igual que el número del catálogo (contenido_likes_totales_catalogo): la
// misma persona con varios corazones dentro del mismo curso es una sola.
// Acumulado (no depende del periodo) y, como el resto de Métricas, sin
// cuentas de admin ni de prueba.
require_once __DIR__ . '/../../backend/contenido_likes.php';
require_once __DIR__ . '/_filtro_tipo_usuario.php';
contenido_likes_asegurar_esquema($conn);

$mgFilas = $conn->query(
    "SELECT cl.tipo, cl.contenido_id, cl.created_at, u.id AS usuario_id, u.username_cache, u.email_cache,
            l.titulo AS leccion_titulo, l.curso_id AS leccion_curso_id, l.evento_id AS leccion_evento_id
     FROM contenido_likes cl
     JOIN usuarios_perfil u ON u.id = cl.usuario_id
     LEFT JOIN lecciones l ON cl.tipo = 'leccion' AND l.id = cl.contenido_id
     WHERE " . pf_filtro_tipo_usuario_sql('reales', 'u') . "
     ORDER BY cl.created_at DESC"
)->fetch_all(MYSQLI_ASSOC);

$mgGrupos = [];
foreach ($mgFilas as $f) {
    if ($f['tipo'] === 'leccion') {
        if (!empty($f['leccion_curso_id'])) { $tipo = 'curso'; $id = (int) $f['leccion_curso_id']; }
        elseif (!empty($f['leccion_evento_id'])) { $tipo = 'evento'; $id = (int) $f['leccion_evento_id']; }
        else continue; // lección huérfana
        $que = 'Lección «' . (string) $f['leccion_titulo'] . '»';
    } else {
        $tipo = $f['tipo']; $id = (int) $f['contenido_id'];
        $que = 'El ' . $tipo . ' completo';
    }
    $clave = $tipo . ':' . $id;
    $mgGrupos[$clave] ??= ['tipo' => $tipo, 'id' => $id, 'personas' => []];
    $uid = (int) $f['usuario_id'];
    $mgGrupos[$clave]['personas'][$uid] ??= ['usuario' => (string) $f['username_cache'], 'correo' => (string) $f['email_cache'], 'marcas' => [], 'ultima' => $f['created_at']];
    $mgGrupos[$clave]['personas'][$uid]['marcas'][] = $que;
}

$mgTitulos = [];
foreach (['curso' => 'SELECT id, titulo FROM cursos', 'evento' => 'SELECT id, titulo FROM eventos', 'producto' => 'SELECT id, nombre AS titulo FROM productos'] as $tipo => $sql) {
    $ids = array_column(array_filter($mgGrupos, fn($g) => $g['tipo'] === $tipo), 'id');
    if (!$ids) continue;
    foreach ($conn->query($sql . ' WHERE id IN (' . implode(',', array_map('intval', $ids)) . ')')->fetch_all(MYSQLI_ASSOC) as $t) {
        $mgTitulos[$tipo . ':' . (int) $t['id']] = (string) $t['titulo'];
    }
}
uasort($mgGrupos, fn($a, $b) => count($b['personas']) <=> count($a['personas']));
$mgPersonas = [];
foreach ($mgGrupos as $g) $mgPersonas += $g['personas'];

$mgEtiqueta = ['curso' => 'Curso', 'evento' => 'Evento', 'producto' => 'Producto'];
$mgColor = ['curso' => '#0d6efd', 'evento' => '#6f42c1', 'producto' => '#198754'];
$mgH = static fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
?>
<!-- Me gusta -->
<section id="me-gusta" class="card p-3 mb-4">
  <h2 class="h5 mb-1"><i class="bi bi-heart-fill" style="color:#dc3545;"></i> Me gusta</h2>
  <p class="text-muted small mb-3">Quién le dio corazón a cada curso, evento o producto (acumulado, no depende del periodo). Un corazón a una lección cuenta para su curso o evento; si la misma persona marcó varias cosas del mismo curso, cuenta una vez. <?= count($mgGrupos) ?> con corazones · <?= count($mgPersonas) ?> personas.</p>

  <?php if (!$mgGrupos): ?>
    <p class="text-muted small mb-0">Todavía nadie le ha dado corazón a nada.</p>
  <?php else: ?>
  <div class="d-flex flex-wrap gap-2 align-items-center mb-3">
    <div class="btn-group btn-group-sm" role="group" aria-label="Tipo">
      <button type="button" class="btn btn-dark" data-mg-clase="">Todos</button>
      <button type="button" class="btn btn-outline-secondary" data-mg-clase="curso">Cursos</button>
      <button type="button" class="btn btn-outline-secondary" data-mg-clase="evento">Eventos</button>
      <button type="button" class="btn btn-outline-secondary" data-mg-clase="producto">Productos</button>
    </div>
    <input type="search" id="buscarMeGusta" class="form-control form-control-sm" style="max-width:320px" placeholder="Buscar por título, usuario o correo…" autocomplete="off">
  </div>
  <div class="accordion" id="acordeonMeGusta">
    <?php foreach ($mgGrupos as $clave => $g): $n = count($g['personas']); $idAcc = 'mg' . md5($clave); ?>
      <div class="accordion-item pf-me-gusta-item" data-clase="<?= $g['tipo'] ?>" data-buscar="<?= $mgH(mb_strtolower(($mgTitulos[$clave] ?? '') . ' ' . implode(' ', array_map(fn($p) => $p['usuario'] . ' ' . $p['correo'], $g['personas'])))) ?>">
        <h3 class="accordion-header">
          <button class="accordion-button collapsed gap-2 py-2" type="button" data-bs-toggle="collapse" data-bs-target="#<?= $idAcc ?>">
            <span class="badge" style="background:<?= $mgColor[$g['tipo']] ?>;color:#fff;"><?= $mgEtiqueta[$g['tipo']] ?></span>
            <span class="fw-semibold small"><?= $mgH($mgTitulos[$clave] ?? ('#' . $g['id'] . ' (eliminado)')) ?></span>
            <span class="ms-auto me-2 text-nowrap small" style="color:#dc3545;"><i class="bi bi-heart-fill"></i> <?= $n ?></span>
          </button>
        </h3>
        <div id="<?= $idAcc ?>" class="accordion-collapse collapse" data-bs-parent="#acordeonMeGusta">
          <div class="accordion-body">
            <button type="button" class="btn btn-sm btn-outline-secondary mb-2 pf-copiar-correos" data-correos="<?= $mgH(implode(', ', array_filter(array_column($g['personas'], 'correo')))) ?>"><i class="bi bi-envelope"></i> Copiar correos (<?= $n ?>)</button>
            <div class="table-responsive">
              <table class="table table-sm small mb-0">
                <thead><tr><th>Usuario</th><th>Correo</th><th>Le dio corazón a</th><th>Último</th></tr></thead>
                <tbody>
                  <?php foreach ($g['personas'] as $uid => $p): ?>
                    <tr>
                      <td><a href="../../index.php?action=perfil_publico&amp;usuario=<?= (int) $uid ?>" target="_blank"><?= $mgH($p['usuario']) ?></a></td>
                      <td><?= $mgH($p['correo']) ?></td>
                      <td><?= $mgH(implode(' · ', array_unique($p['marcas']))) ?></td>
                      <td class="text-nowrap"><?= $mgH(date('d/m/Y H:i', strtotime($p['ultima']))) ?></td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          </div>
        </div>
      </div>
    <?php endforeach; ?>
  </div>
  <p class="text-muted small d-none mt-2 mb-0" id="meGustaSinResultados">Sin resultados.</p>
  <script>
  (function () {
    document.querySelectorAll('#me-gusta .pf-copiar-correos').forEach(function (btn) {
      btn.addEventListener('click', function () {
        navigator.clipboard.writeText(btn.dataset.correos).then(function () {
          $.notify('Correos copiados al portapapeles.', { className: 'success', position: 'top right', autoHideDelay: 2500 });
        }).catch(function () {
          $.notify('No se pudo copiar.', { className: 'error', position: 'top right', autoHideDelay: 3000 });
        });
      });
    });
    var buscar = document.getElementById('buscarMeGusta'), vacio = document.getElementById('meGustaSinResultados'), clase = '';
    function norm(v) { return v.normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase().trim(); }
    function aplicar() {
      var q = norm(buscar.value), n = 0;
      document.querySelectorAll('#me-gusta .pf-me-gusta-item').forEach(function (el) {
        var ok = (!clase || el.dataset.clase === clase) && (!q || norm(el.dataset.buscar).includes(q));
        el.classList.toggle('d-none', !ok); if (ok) n++;
      });
      vacio.classList.toggle('d-none', n > 0);
    }
    document.querySelectorAll('#me-gusta [data-mg-clase]').forEach(function (b) {
      b.addEventListener('click', function () {
        clase = b.dataset.mgClase;
        document.querySelectorAll('#me-gusta [data-mg-clase]').forEach(function (x) { x.className = 'btn ' + (x === b ? 'btn-dark' : 'btn-outline-secondary'); });
        aplicar();
      });
    });
    buscar.addEventListener('input', aplicar);
  })();
  </script>
  <?php endif; ?>
</section>
