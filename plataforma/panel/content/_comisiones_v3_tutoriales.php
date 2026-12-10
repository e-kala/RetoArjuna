<?php
// «Tu orientación básica» en la pestaña «Mi formación» de Promueve y gana: UNA
// sola lista (pedido 2026-12-09: antes eran dos tablas paralelas, orientación y
// tutoriales, y confundía). Cada tema de RED3_ORIENTACION es un tutorial guiado
// (RED3_ORIENTACION_TUTORIAL); después siguen los demás tutoriales de la página
// (Admin → Tutoriales). Cada fila: ✓ al terminar el tutorial + Empezar/Repetir;
// en los temas, además, si un(a) promotor(a) certificado(a) ya lo validó.
// Al terminar un recorrido, el motor (content/_tutoriales.php) emite
// «pf:tutorial-fin» y la fila se marca sin recargar. Se llega aquí al completar
// el registro y desde el paso 3; ahí arranca solo el primer tutorial pendiente.
// Lo incluye _comisiones_v3_pagina.php (solo promotor activo); usa $v3Orient,
// $v3Hechos, $v3Total y $v3Certificados de _comisiones_v3.php.
require_once __DIR__ . '/../../backend/tutoriales.php';
$tutH = static fn($t) => htmlspecialchars((string) $t, ENT_QUOTES);
$tutPagina = [];
$tutEstado = [];
try {
    tutoriales_asegurar_esquema($conn);
    $tutUsuarioActual = current_user();
    foreach ($conn->query("SELECT * FROM tutoriales WHERE activo = 1 AND pagina LIKE 'panel/dashboard.php?%' ORDER BY id")->fetch_all(MYSQLI_ASSOC) as $t) {
        parse_str((string) parse_url((string) $t['pagina'], PHP_URL_QUERY), $q);
        if (($q['action'] ?? '') !== 'comisiones') continue;
        if (!tutorial_usuario_en_audiencia($conn, (string) $t['audiencia'], $tutUsuarioActual)) continue;
        $t['_kit'] = in_array('*', $q, true); // se recorre dentro de un kit abierto
        $t['_url'] = $t['_kit'] ? '' : tutorial_destino_absoluto(tutorial_enlace($t));
        // Enlace para compartir con quien tenga dudas (pedido 2026-12-10): abre el recorrido
        // (pasando por el ingreso si no hay sesión). El del kit abre esta página y lanza el kit.
        $t['_compartir'] = $t['_kit']
            ? rtrim(SITE_URL, '/') . '/index.php?action=ingreso&volver=' . rawurlencode(rtrim(BASE_URL, '/') . '/panel/dashboard.php?action=comisiones&tutorial_kit=' . rawurlencode((string) $t['slug']))
            : tutorial_enlace_compartir($t);
        $tutPagina[$t['slug']] = $t;
    }
    $s = $conn->prepare('SELECT tutorial_id, completado FROM tutorial_vistos WHERE usuario_id = ?');
    $s->bind_param('i', $usuarioPerfilId);
    $s->execute();
    foreach ($s->get_result()->fetch_all(MYSQLI_ASSOC) as $v) $tutEstado[(int) $v['tutorial_id']] = (int) $v['completado'];
    $s->close();
} catch (Throwable $e) {
    $tutPagina = [];
}

// Filas: primero los temas (con su tutorial), luego los demás tutoriales.
$tutFilas = [];
foreach (RED3_ORIENTACION as $i => [$titulo, $texto]) {
    $slug = RED3_ORIENTACION_TUTORIAL[$i] ?? '';
    $tutFilas[] = ['titulo' => $titulo, 'texto' => $texto, 'tema' => $i, 't' => $tutPagina[$slug] ?? null];
    unset($tutPagina[$slug]);
}
$tutExtraOrden = ['pyg-referir' => 1, 'kit-promotor' => 2, 'pyg-formacion' => 3];
uasort($tutPagina, fn($a, $b) => [($tutExtraOrden[$a['slug']] ?? 9), (int) $a['id']] <=> [($tutExtraOrden[$b['slug']] ?? 9), (int) $b['id']]);
foreach ($tutPagina as $t) $tutFilas[] = ['titulo' => $t['titulo'], 'texto' => $t['_kit'] ? 'Se abre dentro de un kit: te muestra cada pieza para compartir.' : '', 'tema' => null, 't' => $t];

$tutConTutorial = array_values(array_filter($tutFilas, fn($f) => $f['t'] !== null));
$tutTotal = count($tutConTutorial);
$tutHechos = count(array_filter($tutConTutorial, fn($f) => ($tutEstado[(int) $f['t']['id']] ?? 0) === 1));
$tutPrimero = null; // primer pendiente que se abre directo: arranca solo al entrar a la orientación
foreach ($tutConTutorial as $f) { if (($tutEstado[(int) $f['t']['id']] ?? 0) !== 1 && $f['t']['_url'] !== '') { $tutPrimero = $f['t']; break; } }
$tutValidados = (int) ($v3Hechos ?? 0);
$tutTemas = count(RED3_ORIENTACION);
?>
<div class="card border-0 shadow-sm mb-4" id="comisionesOrientacion"<?= $tutPrimero ? ' data-primero-url="' . $tutH($tutPrimero['_url']) . '" data-primero-slug="' . $tutH($tutPrimero['slug']) . '"' : '' ?> data-total="<?= $tutTotal ?>"><div class="card-body">
  <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-1">
    <h3 class="h5 mb-0">Tu orientación básica</h3>
    <?php if ($tutTotal): ?><span class="badge <?= $tutHechos === $tutTotal ? 'bg-success' : 'bg-warning text-dark' ?>" data-tut-resumen><?= $tutHechos === $tutTotal ? 'Completa' : $tutHechos . ' de ' . $tutTotal ?></span><?php endif; ?>
  </div>
  <p class="small text-muted">Haz cada tutorial a tu ritmo: te lleva paso a paso por la plataforma, se marca con ✓ al terminarlo y puedes repetirlo cuando quieras.</p>
  <?php if ($tutTotal): ?><div class="progress mb-3" role="progressbar" aria-label="Avance de tu orientación" aria-valuenow="<?= $tutHechos ?>" aria-valuemin="0" aria-valuemax="<?= $tutTotal ?>"><div class="progress-bar bg-success" data-tut-barra style="width:<?= round($tutHechos / $tutTotal * 100) ?>%;transition:width .6s ease"></div></div><?php endif; ?>
  <div class="list-group list-group-flush">
  <?php foreach ($tutFilas as $n => $f): $t = $f['t']; $estado = $t ? ($tutEstado[(int) $t['id']] ?? null) : null; $hecho = $estado === 1;
      $valida = $f['tema'] !== null ? ($v3Orient[$f['tema']] ?? null) : null; ?>
    <div class="list-group-item px-0"<?= $t ? ' data-tut-slug="' . $tutH($t['slug']) . '" data-tut-hecho="' . ($hecho ? '1' : '0') . '"' : '' ?>>
      <div class="d-flex align-items-center gap-3">
        <span class="badge rounded-pill <?= $hecho ? 'bg-success' : 'bg-light text-dark border' ?>" data-tut-icono><?= $hecho ? '✓' : $n + 1 ?></span>
        <div class="flex-grow-1"><strong class="small"><?= $tutH($f['titulo']) ?></strong>
          <?php if ($f['texto'] !== ''): ?><div class="small text-muted"><?= $tutH($f['texto']) ?></div><?php endif; ?>
          <?php if ($f['tema'] !== null): ?><div class="small mt-1 <?= $valida ? 'text-success' : 'text-muted' ?>"><?= $valida
              ? '<i class="bi bi-patch-check-fill"></i> Validado' . ($valida['por'] !== '' ? ' por ' . $tutH($valida['por']) : '') . ' el ' . $tutH(date('d/m/Y', strtotime((string) $valida['fecha'])))
              : '<i class="bi bi-person-check"></i> Por validar con un(a) promotor(a) certificado(a)' ?></div><?php endif; ?>
        </div>
        <?php if ($t && $t['_compartir'] !== ''): ?>
        <button type="button" class="btn btn-sm btn-outline-secondary text-nowrap" data-tut-copiar="<?= $tutH($t['_compartir']) ?>" title="Copiar el enlace de este tutorial para compartirlo" aria-label="Copiar el enlace de «<?= $tutH($f['titulo']) ?>»"><i class="bi bi-link-45deg"></i><span class="d-none d-sm-inline"> Copiar enlace</span></button>
        <?php endif; ?>
        <?php if ($t && $t['_kit']): ?>
        <button type="button" class="btn btn-sm text-nowrap <?= $hecho ? 'btn-outline-dark' : 'btn-dark' ?>" data-tut-kit="<?= $tutH($t['slug']) ?>"><?= $hecho ? 'Repetir' : ($estado === 0 ? 'Retomar' : 'Empezar') ?></button>
        <?php elseif ($t): ?>
        <a class="btn btn-sm text-nowrap <?= $hecho ? 'btn-outline-dark' : 'btn-dark' ?>" href="<?= $tutH($t['_url']) ?>" data-tut-ir="<?= $tutH($t['slug']) ?>"><?= $hecho ? 'Repetir' : ($estado === 0 ? 'Retomar' : 'Empezar') ?></a>
        <?php endif; ?>
      </div>
    </div>
  <?php endforeach; ?>
  </div>
  <div class="small text-muted mt-3 border-top pt-3">
    <strong>Validación con un(a) promotor(a) certificado(a): <?= $tutValidados ?> de <?= $tutTemas ?> temas.</strong>
    Platica con esa persona los <?= $tutTemas ?> temas; ella los registra aquí. Mientras tanto puedes usar todas tus herramientas.
    <?php if ($tutValidados < $tutTemas): ?><br>Promotores certificados: <?= !empty($v3Certificados) ? implode(', ', array_map(fn($m) => $tutH($m['nombre']), $v3Certificados)) : 'todavía no hay; Academia Arjuna te contactará.' ?><?php endif; ?>
  </div>
</div></div>
<script>
(function () {
  var caja = document.getElementById('comisionesOrientacion');
  if (!caja || caja.dataset.listo) return;
  caja.dataset.listo = '1';
  // Recuerda qué recorrido se abrió desde aquí para volver a esta pestaña al terminarlo.
  caja.querySelectorAll('[data-tut-ir]').forEach(function (a) {
    a.addEventListener('click', function () { try { sessionStorage.setItem('pygTutVolver', a.dataset.tutIr); } catch (e) {} });
  });
  // Al abrir la orientación (paso 3, «Ver mi orientación» o recién registrado) arranca el primer tutorial pendiente.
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
  function abrirKit(slug) {
    var a = document.querySelector('#kitLista .pf-kit-item a[href*="kit="]') || document.querySelector('#kitLista a[href*="kit="]');
    if (!a) { alert('Aún no hay kits disponibles para abrir.'); return; }
    var u = new URL(a.href, location.href); u.searchParams.set('tour', slug); location.href = u.toString();
  }
  caja.querySelectorAll('[data-tut-kit]').forEach(function (b) {
    b.addEventListener('click', function () { abrirKit(b.dataset.tutKit); });
  });
  // Enlace compartido de un tutorial de kit (…&tutorial_kit=SLUG): lo lanza al entrar.
  try {
    var uKit = new URL(location.href), kitSlug = uKit.searchParams.get('tutorial_kit');
    if (kitSlug && caja.querySelector('[data-tut-kit="' + kitSlug.replace(/[^a-z0-9_-]/gi, '') + '"]')) setTimeout(function () { abrirKit(kitSlug); }, 400);
  } catch (e) {}
  // «Copiar enlace»: en celular abre el menú de compartir del teléfono; si no, lo copia.
  caja.querySelectorAll('[data-tut-copiar]').forEach(function (b) {
    b.addEventListener('click', function () {
      var url = b.dataset.tutCopiar, orig = b.innerHTML;
      function copiado() { b.innerHTML = '<i class="bi bi-check2"></i> Copiado'; setTimeout(function () { b.innerHTML = orig; }, 1600); }
      function copiar() {
        if (navigator.clipboard) navigator.clipboard.writeText(url).then(copiado).catch(function () { window.prompt('Copia este enlace:', url); });
        else window.prompt('Copia este enlace:', url);
      }
      if (navigator.share && matchMedia('(pointer: coarse)').matches) {
        navigator.share({ title: b.getAttribute('aria-label').replace(/^Copiar el enlace de /, ''), url: url }).catch(function (e) { if (e && e.name !== 'AbortError') copiar(); });
      } else copiar();
    });
  });
  function marcar(slug) {
    var fila = caja.querySelector('[data-tut-slug="' + slug + '"]');
    if (!fila) return;
    fila.dataset.tutHecho = '1';
    var ic = fila.querySelector('[data-tut-icono]'); ic.className = 'badge rounded-pill bg-success'; ic.textContent = '✓';
    var bt = fila.querySelector('[data-tut-ir],[data-tut-kit]'); if (bt) { bt.textContent = 'Repetir'; bt.classList.remove('btn-dark'); bt.classList.add('btn-outline-dark'); }
    var total = +caja.dataset.total, hechos = caja.querySelectorAll('[data-tut-hecho="1"]').length, barra = caja.querySelector('[data-tut-barra]');
    if (barra) barra.style.width = Math.round(hechos / total * 100) + '%';
    // Mismo avance en el paso 3 y en el aviso de arriba.
    document.querySelectorAll('[data-tut-paso],[data-tut-aviso]').forEach(function (el) { el.textContent = hechos + ' de ' + total + ' tutoriales'; });
    if (hechos === total) { var av = document.getElementById('pygAvisoOrientacion'); if (av) av.remove(); }
    var r = caja.querySelector('[data-tut-resumen]'); if (r) { r.textContent = hechos === total ? 'Completa' : hechos + ' de ' + total; r.className = 'badge ' + (hechos === total ? 'bg-success' : 'bg-warning text-dark'); }
  }
  document.addEventListener('pf:tutorial-fin', function (e) {
    var d = e.detail || {}, volver = null;
    try { volver = sessionStorage.getItem('pygTutVolver'); sessionStorage.removeItem('pygTutVolver'); } catch (x) {}
    if (d.completado) marcar(d.slug);
    if (volver !== d.slug) return;
    // De regreso a la orientación para que vea su avance.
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
