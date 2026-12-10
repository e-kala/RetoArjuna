<?php
// Lista de tutoriales en la pestaña «Mi formación» de Promueve y gana (pedido 2026-12-09): al completar el
// registro de promotor(a) se llega aquí. Lista los tutoriales guiados de esta
// página (Admin → Tutoriales, backend/tutoriales.php) con barra de avance,
// ✓ en los completados y «Repetir». Al terminar un recorrido, el motor
// (content/_tutoriales.php) emite «pf:tutorial-fin» y la lista se marca sin
// recargar. Lo incluye _comisiones_v3_pagina.php (solo promotor activo).
require_once __DIR__ . '/../../backend/tutoriales.php';
$tutH = static fn($t) => htmlspecialchars((string) $t, ENT_QUOTES);
$tutLista = [];
try {
    tutoriales_asegurar_esquema($conn);
    $tutUsuarioActual = current_user();
    // Mismo orden que los temas de la orientación básica (RED3_ORIENTACION_TUTORIAL), luego el resto.
    $tutOrden = ['promueve-y-gana' => 1, 'kit-promotor' => 2, 'pyg-ganancias' => 3, 'pyg-regalos' => 4, 'mi-red' => 5, 'pyg-formacion' => 6];
    foreach ($conn->query("SELECT * FROM tutoriales WHERE activo = 1 AND pagina LIKE 'panel/dashboard.php?%'")->fetch_all(MYSQLI_ASSOC) as $t) {
        parse_str((string) parse_url((string) $t['pagina'], PHP_URL_QUERY), $q);
        if (($q['action'] ?? '') !== 'comisiones') continue;
        if (!tutorial_usuario_en_audiencia($conn, (string) $t['audiencia'], $tutUsuarioActual)) continue;
        $t['_kit'] = in_array('*', $q, true); // se recorre dentro de un kit abierto
        $t['_url'] = $t['_kit'] ? '' : tutorial_destino_absoluto(tutorial_enlace($t));
        $tutLista[] = $t;
    }
    usort($tutLista, fn($a, $b) => [($tutOrden[$a['slug']] ?? 99), (int) $a['id']] <=> [($tutOrden[$b['slug']] ?? 99), (int) $b['id']]);
    $tutEstado = [];
    if ($tutLista) {
        $s = $conn->prepare('SELECT tutorial_id, completado FROM tutorial_vistos WHERE usuario_id = ?');
        $s->bind_param('i', $usuarioPerfilId);
        $s->execute();
        foreach ($s->get_result()->fetch_all(MYSQLI_ASSOC) as $v) $tutEstado[(int) $v['tutorial_id']] = (int) $v['completado'];
        $s->close();
    }
} catch (Throwable $e) {
    $tutLista = [];
}
if (!$tutLista) return;
$tutPrimero = null; // primer tutorial pendiente que se puede abrir directo: arranca solo al abrir la orientación
foreach ($tutLista as $t) { if (($tutEstado[(int) $t['id']] ?? 0) !== 1 && $t['_url'] !== '') { $tutPrimero = $t; break; } }
$tutHechos = count(array_filter($tutLista, fn($t) => ($tutEstado[(int) $t['id']] ?? 0) === 1));
$tutTotal = count($tutLista);
?>
<div class="card border-0 shadow-sm mb-4" id="pygTutoriales"<?= $tutPrimero ? ' data-primero-url="' . $tutH($tutPrimero['_url']) . '" data-primero-slug="' . $tutH($tutPrimero['slug']) . '"' : '' ?> data-hechos="<?= $tutHechos ?>" data-total="<?= $tutTotal ?>"><div class="card-body">
  <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-1">
    <h3 class="h5 mb-0">Tus tutoriales</h3>
    <span class="badge <?= $tutHechos === $tutTotal ? 'bg-success' : 'bg-warning text-dark' ?>" data-tut-resumen><?= $tutHechos === $tutTotal ? 'Completos' : $tutHechos . ' de ' . $tutTotal ?></span>
  </div>
  <p class="small text-muted">Recorridos cortos que te muestran, paso a paso y sobre la misma página, cómo usar cada herramienta. Se marcan con ✓ al terminarlos y puedes repetirlos cuando quieras.</p>
  <div class="progress mb-3" role="progressbar" aria-label="Avance de tus tutoriales" aria-valuenow="<?= $tutHechos ?>" aria-valuemin="0" aria-valuemax="<?= $tutTotal ?>"><div class="progress-bar bg-success" data-tut-barra style="width:<?= round($tutHechos / $tutTotal * 100) ?>%;transition:width .6s ease"></div></div>
  <div class="list-group list-group-flush">
  <?php foreach ($tutLista as $i => $t): $estado = $tutEstado[(int) $t['id']] ?? null; $hecho = $estado === 1; ?>
    <div class="list-group-item px-0" data-tut-slug="<?= $tutH($t['slug']) ?>" data-tut-hecho="<?= $hecho ? '1' : '0' ?>">
      <div class="d-flex align-items-center gap-3">
        <span class="badge rounded-pill <?= $hecho ? 'bg-success' : 'bg-light text-dark border' ?>" data-tut-icono><?= $hecho ? '✓' : $i + 1 ?></span>
        <div class="flex-grow-1"><strong class="small"><?= $tutH($t['titulo']) ?></strong>
          <div class="small text-muted" data-tut-estado><?= $hecho ? 'Completado' : ($estado === 0 ? 'Empezado, sin terminar' : 'Pendiente') ?><?= $t['_kit'] ? ' · se abre dentro de un kit' : '' ?></div></div>
        <?php if ($t['_kit']): ?>
        <button type="button" class="btn btn-sm <?= $hecho ? 'btn-outline-dark' : 'btn-dark' ?>" data-tut-kit="<?= $tutH($t['slug']) ?>"><?= $hecho ? 'Repetir' : ($estado === 0 ? 'Retomar' : 'Empezar') ?></button>
        <?php else: ?>
        <a class="btn btn-sm <?= $hecho ? 'btn-outline-dark' : 'btn-dark' ?>" href="<?= $tutH($t['_url']) ?>" data-tut-ir="<?= $tutH($t['slug']) ?>"><?= $hecho ? 'Repetir' : ($estado === 0 ? 'Retomar' : 'Empezar') ?></a>
        <?php endif; ?>
      </div>
    </div>
  <?php endforeach; ?>
  </div>
</div></div>
<script>
(function () {
  var caja = document.getElementById('pygTutoriales');
  if (!caja || caja.dataset.listo) return;
  caja.dataset.listo = '1';
  // Recuerda qué recorrido se abrió desde aquí para volver a esta pestaña al terminarlo.
  caja.querySelectorAll('[data-tut-ir]').forEach(function (a) {
    a.addEventListener('click', function () { try { sessionStorage.setItem('pygTutVolver', a.dataset.tutIr); } catch (e) {} });
  });
  // «Iniciar tutorial» de cada tema de la orientación (fuera de esta tarjeta) también vuelve aquí.
  document.querySelectorAll('#comisionesOrientacion [data-tut-ir]').forEach(function (a) {
    a.addEventListener('click', function () { try { sessionStorage.setItem('pygTutVolver', a.dataset.tutIr); } catch (e) {} });
  });
  // Al abrir la orientación básica (paso 3, «Ver mi orientación» o recién registrado) arranca el primer tutorial pendiente.
  function iniciarPendiente() {
    if (!caja.dataset.primeroUrl) return false;
    try { sessionStorage.setItem('pygTutVolver', caja.dataset.primeroSlug); } catch (e) {}
    location.href = caja.dataset.primeroUrl;
    return true;
  }
  document.querySelectorAll('[data-pyg-ir="formacion"]').forEach(function (b) { b.addEventListener('click', iniciarPendiente); });
  try {
    var uIni = new URL(location.href);
    if (uIni.searchParams.get('formacion') === 'iniciar') {
      uIni.searchParams.delete('formacion'); history.replaceState(history.state, '', uIni.pathname + uIni.search + uIni.hash);
      setTimeout(iniciarPendiente, 600);
    }
  } catch (e) {}
  // Kit: abre el primer kit del catálogo con su recorrido.
  caja.querySelectorAll('[data-tut-kit]').forEach(function (b) {
    b.addEventListener('click', function () {
      var a = document.querySelector('#kitLista .pf-kit-item a[href*="kit="]') || document.querySelector('#kitLista a[href*="kit="]');
      if (!a) { alert('Aún no hay kits disponibles para abrir.'); return; }
      var u = new URL(a.href, location.href); u.searchParams.set('tour', b.dataset.tutKit); location.href = u.toString();
    });
  });
  function marcar(slug) {
    var fila = caja.querySelector('[data-tut-slug="' + slug + '"]');
    if (!fila) return false;
    fila.dataset.tutHecho = '1';
    var ic = fila.querySelector('[data-tut-icono]'); ic.className = 'badge rounded-pill bg-success'; ic.textContent = '✓';
    var st = fila.querySelector('[data-tut-estado]'); st.textContent = 'Completado' + (st.textContent.indexOf('kit') >= 0 ? ' · se abre dentro de un kit' : '');
    var bt = fila.querySelector('[data-tut-ir],[data-tut-kit]'); bt.textContent = 'Repetir'; bt.classList.remove('btn-dark'); bt.classList.add('btn-outline-dark');
    var total = +caja.dataset.total, hechos = caja.querySelectorAll('[data-tut-hecho="1"]').length;
    caja.querySelector('[data-tut-barra]').style.width = Math.round(hechos / total * 100) + '%';
    var r = caja.querySelector('[data-tut-resumen]'); r.textContent = hechos === total ? 'Completos' : hechos + ' de ' + total; r.className = 'badge ' + (hechos === total ? 'bg-success' : 'bg-warning text-dark');
    return true;
  }
  document.addEventListener('pf:tutorial-fin', function (e) {
    var d = e.detail || {}, volver = null;
    try { volver = sessionStorage.getItem('pygTutVolver'); sessionStorage.removeItem('pygTutVolver'); } catch (x) {}
    if (d.completado) marcar(d.slug);
    if (volver !== d.slug) return;
    // De regreso a la lista para que vea su avance.
    var tab = document.getElementById('pyg-formacion-tab');
    if (tab && window.bootstrap) bootstrap.Tab.getOrCreateInstance(tab).show();
    setTimeout(function () {
      caja.scrollIntoView({ behavior: 'smooth', block: 'start' });
      var fila = caja.querySelector('[data-tut-slug="' + d.slug + '"]');
      if (fila) { fila.style.transition = 'background-color 1.2s'; fila.style.backgroundColor = '#fff3cd'; setTimeout(function () { fila.style.backgroundColor = ''; }, 1500); }
    }, 250);
  });
})();
</script>
