<?php
// «Promueve y gana» con roles v3 (decisiones del 2026-12-09): recorrido de 5
// pasos y pestañas internas. Recibe en $pygB las secciones ya impresas por
// content/comisiones.php y sus parciales (ver _pyg.php); aquí solo se acomodan.
//   Sin activar: 1 Beneficios · 2 Solicita unirte (registro + términos,
//   _comisiones_v3_solicitud.php) + historial si lo hay.
//   Activo: Herramientas · Mi red · Mi formación · Ganancias. La orientación
//   (paso 3) no bloquea nada: la registra un promotor certificado.
require_once __DIR__ . '/../../backend/tutoriales.php';
$pygH = static fn($t) => htmlspecialchars((string) $t, ENT_QUOTES);
$pygJunta = static function (array $claves) use ($pygB): string {
    $html = '';
    foreach ($claves as $k) $html .= $pygB[$k] ?? '';
    return trim($html);
};
$pygHechos = (int) ($v3Hechos ?? 0);
$pygTotal = count(RED3_ORIENTACION);
// Orientación básica = una sola lista de tutoriales (_comisiones_v3_tutoriales.php, pedido 2026-12-09).
// El paso 3 y el aviso muestran ese mismo avance ($tutHechos de $tutTotal); la validación con el
// promotor certificado ($pygHechos) se ve dentro de la lista.
$pygTutoriales = '';
$tutHechos = $tutTotal = 0;
if ($v3Activo) { ob_start(); include __DIR__ . '/_comisiones_v3_tutoriales.php'; $pygTutoriales = trim(ob_get_clean()); }
$pygOrientLista = $tutTotal > 0 ? $tutHechos >= $tutTotal : $pygHechos >= $pygTotal;
$pygOrientTxt = $tutTotal > 0 ? $tutHechos . ' de ' . $tutTotal . ' tutoriales' : $pygHechos . ' de ' . $pygTotal . ' temas';
$pygHistorial = $movimientos || $retiros || $resumen;
$pygSuspendido = in_array($promotor['estado'], ['suspendido', 'retirado', 'bloqueado'], true);
$pygPendientesRed = count($v3Recibidos ?? []) + count($v11Recibidas ?? []);
// Ya está en un equipo (aceptó una invitación) y aún no es activo(a): no necesita
// ver los beneficios ni «solicitar»; solo el formulario (pedido 2026-12-09).
$pygEnEquipo = !$v3Activo && red_patrocinador_id($conn, (int) $usuarioPerfilId, true) !== null;
// Con invitación pendiente: invitación + beneficios en una sola tarjeta, y se une aceptándola (no «solicitando»).
$pygInvitado = !$v3Activo && !$pygSuspendido && !$pygEnEquipo && !empty($v11Recibidas);

// [número, título, estado (hecho|actual|disponible|pendiente), pestaña destino]
$pygPasos = [
    [1, 'Beneficios', ($v3Activo || $pygEnEquipo) ? 'hecho' : 'actual', ''],
    [2, 'Solicita unirte', $v3Activo ? 'hecho' : ($pygSuspendido ? 'pendiente' : 'actual'), ''],
    [3, 'Orientación básica', !$v3Activo ? 'pendiente' : ($pygOrientLista ? 'hecho' : 'actual'), 'formacion'],
    [4, 'Tus herramientas', $v3Activo ? 'disponible' : 'pendiente', 'herramientas'],
    [5, 'Formación y equipo', $v3Activo ? 'disponible' : 'pendiente', 'red'],
];
// «Registrar a una persona» va en Mi red, después de las invitaciones pendientes.
$pygRegistrar = '';
if ($v3Activo) { ob_start(); include __DIR__ . '/_comisiones_v3_registrar.php'; $pygRegistrar = ob_get_clean(); }
// «¿Te compraron sin tu enlace?» va al inicio de Ganancias.
$pygVentaSinEnlace = '';
if ($v3Activo) { ob_start(); include __DIR__ . '/_comisiones_v3_venta_sin_enlace.php'; $pygVentaSinEnlace = ob_get_clean(); }
// Lista de tutoriales (va en «Mi formación»): a donde se llega al completar el registro (pedido 2026-12-09).
$pygPestanas = [
    'herramientas' => ['Herramientas', $pygJunta(['enlace', 'kit', 'enlaces', 'regalos', 'descuentos', 'cartera'])],
    // «Mi formación» (pedido 2026-12-09): orientación básica (cada tema con «Iniciar tutorial»), lista de tutoriales y formación continua.
    'formacion' => ['Mi formación', trim(($pygTutoriales !== '' ? $pygTutoriales : $pygJunta(['orientacion'])) . $pygJunta(['formacion']))],
    'red' => ['Mi red', trim($pygJunta(['invitaciones']) . $pygRegistrar . $pygJunta(['vinculos', 'red', 'vinculo']))],
    'ganancias' => ['Ganancias', trim($pygJunta(['reserva', 'saldos']) . $pygVentaSinEnlace . $pygJunta(['pagos', 'movimientos', 'retiros', 'ayuda']))],
];
$pygPestanas = array_filter($pygPestanas, fn($p) => $p[1] !== '');
?>
<?php // Barra de 5 pasos: oculta mientras aún no es promotor(a) activo(a) (etapa «Solicita unirte»), a pedido del admin (2026-12-09). ?>
<nav aria-label="Tu recorrido en Promueve y gana" class="mb-4<?= $v3Activo ? '' : ' d-none' ?>" id="pygPasos">
  <ol class="list-unstyled row row-cols-2 row-cols-md-5 g-2 mb-0">
  <?php foreach ($pygPasos as [$n, $titulo, $estado, $destino]):
      $clase = ['hecho' => 'border-success bg-success-subtle', 'actual' => 'border-dark bg-white shadow-sm', 'disponible' => 'border bg-white', 'pendiente' => 'border bg-light text-muted'][$estado];
      $icono = ['hecho' => '<span class="badge rounded-pill bg-success">✓</span>', 'actual' => '<span class="badge rounded-pill bg-dark">' . $n . '</span>', 'disponible' => '<span class="badge rounded-pill bg-light text-dark border">' . $n . '</span>', 'pendiente' => '<span class="badge rounded-pill bg-light text-muted border">' . $n . '</span>'][$estado];
      $sub = ['hecho' => 'Listo', 'actual' => $n === 3 ? $pygOrientTxt : ($n === 1 ? 'Conoce el programa' : ($pygInvitado ? 'Acepta tu invitación' : 'Completa tu registro')), 'disponible' => 'Disponible', 'pendiente' => 'Después de incorporarte'][$estado];
      $usable = $destino !== '' && isset($pygPestanas[$destino]) && $estado !== 'pendiente';
      $abreSolicitud = $n === 2 && $estado === 'actual' && !$pygInvitado; ?>
    <li class="col">
      <?php if ($usable || $abreSolicitud): ?><button type="button" class="w-100 text-start rounded-3 p-2 h-100 <?= $clase ?>" style="border-style:solid;border-width:1px" <?= $abreSolicitud ? 'data-pyg-solicitar' : 'data-pyg-ir="' . $destino . '"' ?><?= $estado === 'actual' ? ' aria-current="step"' : '' ?>><?php else: ?><div class="rounded-3 p-2 h-100 <?= $clase ?>" style="border-style:solid;border-width:1px"<?= $estado === 'actual' ? ' aria-current="step"' : '' ?>><?php endif; ?>
        <div class="d-flex align-items-center gap-2"><?= $icono ?><strong class="small"><?= $pygH($titulo) ?></strong></div>
        <div class="small text-muted mt-1"<?= $n === 3 ? ' data-tut-paso' : '' ?>><?= $pygH($sub) ?></div>
      <?= ($usable || $abreSolicitud) ? '</button>' : '</div>' ?>
    </li>
  <?php endforeach; ?>
  </ol>
</nav>

<?php if (!$v3Activo): ?>
  <?= $pygInvitado ? '' : $pygJunta(['invitaciones']) ?>
  <?php if ($pygSuspendido): ?>
    <?= $pygJunta(['terminos']) ?>
  <?php else: ?>
    <?php if ($pygInvitado) include __DIR__ . '/_comisiones_v3_invitado.php'; elseif (!$pygEnEquipo) echo $pygJunta(['conoce']); ?>
    <?php include __DIR__ . '/_comisiones_v3_solicitud.php'; ?>
  <?php endif; ?>
  <?php if ($pygHistorial): ?>
    <h3 class="h5 mt-4 mb-3">Tu historial</h3>
    <p class="small text-muted">Lo que generaste antes se conserva: puedes consultarlo y cobrar tu saldo disponible.</p>
    <?= $pygJunta(['reserva', 'saldos', 'pagos', 'movimientos', 'retiros']) ?>
  <?php endif; ?>
<?php else: ?>
  <?php if (!$pygOrientLista): ?>
  <div class="alert alert-warning d-flex flex-wrap justify-content-between align-items-center gap-2" id="pygAvisoOrientacion">
    <span><strong>Tu orientación básica: <span data-tut-aviso><?= $pygH($pygOrientTxt) ?></span>.</strong> Hazlos a tu ritmo; mientras tanto puedes usar todas tus herramientas.</span>
    <button type="button" class="btn btn-sm btn-dark" data-pyg-ir="formacion">Ver mi orientación</button>
  </div>
  <?php endif; ?>
  <ul class="nav nav-underline mb-3 flex-nowrap overflow-auto" role="tablist" id="pygPestanas">
  <?php $pygPrimera = true; foreach ($pygPestanas as $id => [$titulo, $html]): ?>
    <li class="nav-item" role="presentation"><button class="nav-link text-dark text-nowrap<?= $pygPrimera ? ' active' : '' ?>" id="pyg-<?= $id ?>-tab" data-bs-toggle="tab" data-bs-target="#pyg-<?= $id ?>" type="button" role="tab" aria-controls="pyg-<?= $id ?>" aria-selected="<?= $pygPrimera ? 'true' : 'false' ?>"><?= $pygH($titulo) ?><?php if ($id === 'red' && $pygPendientesRed): ?> <span class="badge rounded-pill bg-danger"><?= $pygPendientesRed ?></span><?php endif; ?></button></li>
  <?php $pygPrimera = false; endforeach; ?>
  </ul>
  <div class="tab-content">
  <?php $pygPrimera = true; foreach ($pygPestanas as $id => [$titulo, $html]): ?>
    <div class="tab-pane fade<?= $pygPrimera ? ' show active' : '' ?>" id="pyg-<?= $id ?>" role="tabpanel" aria-labelledby="pyg-<?= $id ?>-tab" tabindex="0"><?= $html ?></div>
  <?php $pygPrimera = false; endforeach; ?>
  </div>
  <script>
  // Corre al cargar la página completa (Bootstrap llega al final del body) o
  // en cuanto se inyecta la pestaña por AJAX desde el dashboard (ya cargado).
  (function (iniciar) {
    if (typeof bootstrap !== 'undefined') iniciar(); else document.addEventListener('DOMContentLoaded', iniciar);
  })(function () {
    function mostrar(id, desplazar) {
      var b = document.getElementById('pyg-' + id + '-tab');
      if (!b || typeof bootstrap === 'undefined') return;
      bootstrap.Tab.getOrCreateInstance(b).show();
      if (desplazar) document.getElementById('pygPestanas').scrollIntoView({ behavior: 'smooth', block: 'start' });
    }
    document.querySelectorAll('[data-pyg-ir]').forEach(function (el) {
      el.addEventListener('click', function () { mostrar(el.dataset.pygIr, true); });
    });
    document.querySelectorAll('#pygPestanas [data-bs-toggle="tab"]').forEach(function (b) {
      b.addEventListener('shown.bs.tab', function () { history.replaceState(history.state, '', '#' + b.dataset.bsTarget.slice(1)); });
    });
    // Abre la pestaña de la URL (#pyg-red…) o la que contiene un ancla (#comisionesAyuda…).
    function desdeHash() {
      var h = location.hash.slice(1);
      if (!h) return;
      if (h.indexOf('pyg-') === 0) { mostrar(h.slice(4), false); return; }
      var el = document.getElementById(h), p = el && el.closest('.tab-pane');
      if (p) { mostrar(p.id.slice(4), false); setTimeout(function () { el.scrollIntoView(); }, 200); }
    }
    desdeHash();
    if (window.pygHashchange) window.removeEventListener('hashchange', window.pygHashchange);
    window.pygHashchange = desdeHash;
    window.addEventListener('hashchange', desdeHash);
    document.querySelectorAll('#pyg-ganancias a[href^="#"]').forEach(function (a) { a.addEventListener('click', function () { setTimeout(function () { history.replaceState(history.state, '', '#pyg-ganancias'); }, 0); }); });
  });
  </script>
<?php endif; ?>
