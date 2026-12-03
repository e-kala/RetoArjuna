<?php
// Recorrido guiado «Cómo regalar» (MVP 2026-12-02, solo pruebas). Se lanza
// al abrir curso/evento con &tour=regalo — el enlace de la notificación que
// manda panel/admin/regalos.php (regalo_avisar_elegibles()). Lo incluyen
// evento_detalle.php y curso_detalle.php al final; usa $regaloConfig y
// $regaloOpciones de esas páginas y el elemento #btnRegalar (botón del
// evento / tarjeta del curso). driver.js se carga solo cuando hace falta.
if (($_GET['tour'] ?? '') !== 'regalo') {
    return;
}
// Ahora es el tutorial editable «regalo» (Admin → Tutoriales, motor en
// content/_tutoriales.php). Este código queda solo como respaldo si ese
// tutorial no existe o está desactivado.
if (is_file(__DIR__ . '/../backend/tutoriales.php')) {
    require_once __DIR__ . '/../backend/tutoriales.php';
    tutoriales_asegurar_esquema($conn);
    $tutRegalo = tutorial_por_slug($conn, 'regalo');
    if ($tutRegalo && (int) $tutRegalo['activo']) return;
}
$tourPuedeRegalar = !empty($regaloConfig) && !empty($regaloOpciones);
$tourPuedeGenerar = $tourPuedeRegalar && (bool) array_filter($regaloOpciones, fn($op) => $op['estado']['puede_generar']);
?>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/driver.js@1.3.1/dist/driver.css">
<style>
  .driver-popover.pf-tour-regalo{border-top:4px solid #f7931e;max-width:340px}
  .driver-popover.pf-tour-regalo .driver-popover-title{font-size:1.05rem}
  .driver-popover.pf-tour-regalo .driver-popover-next-btn{background:#f7931e;color:#fff;text-shadow:none;border-color:#f7931e}
</style>
<script src="https://cdn.jsdelivr.net/npm/driver.js@1.3.1/dist/driver.js.iife.js"></script>
<script>
window.addEventListener('load', function () {
  // Quita &tour=regalo de la URL para que recargar no repita el recorrido.
  try {
    var u = new URL(location.href); u.searchParams.delete('tour');
    history.replaceState(null, '', u.pathname + u.search + u.hash);
  } catch (e) {}

  function avisar(texto) {
    if (window.jQuery && jQuery.notify) jQuery.notify(texto, { className: 'info', position: 'top center', autoHideDelay: 6000 });
  }
  <?php if (!$tourPuedeRegalar): ?>
  avisar(<?= json_encode(empty($usuario) ? 'Inicia sesión para ver cómo regalar este contenido.' : 'Por ahora no tienes regalos disponibles en este contenido.') ?>);
  return;
  <?php else: ?>
  if (!window.driver || !window.driver.js) { avisar('No se pudo cargar la guía. Busca el botón 🎁 Regalar.'); return; }

  var modalEl = document.getElementById('modalRegalarEvento'); // solo existe en eventos
  var esEvento = !!modalEl;
  var cosa = esEvento ? 'evento' : 'curso';
  var puedeGenerar = <?= $tourPuedeGenerar ? 'true' : 'false' ?>;
  var tour;

  var pasos = [{
    element: '#btnRegalar',
    popover: {
      title: '🎁 Puedes regalar este ' + cosa,
      description: esEvento
        ? 'Con este botón compartes el ' + cosa + ' con alguien especial: un acceso completo o un descuento, según lo disponible para ti.'
        : 'Aquí compartes el ' + cosa + ' con alguien especial: un acceso completo o un descuento, según lo disponible para ti.'
    }
  }];
  if (esEvento) {
    // Al avanzar, abre el modal y continúa cuando ya se ve.
    pasos[0].popover.onNextClick = function () {
      var m = bootstrap.Modal.getOrCreateInstance(modalEl, { focus: false });
      modalEl.addEventListener('shown.bs.modal', function () { tour.moveNext(); }, { once: true });
      m.show();
    };
    pasos.push({
      element: '#modalRegalarEvento .modal-body',
      popover: {
        title: 'Elige qué regalar', side: 'bottom', align: 'start',
        description: 'Cada opción indica cuántos enlaces te quedan disponibles.',
        // Este paso vive dentro del modal: volver atrás lo cierra.
        onPrevClick: function () {
          modalEl.addEventListener('hidden.bs.modal', function () { tour.movePrevious(); }, { once: true });
          bootstrap.Modal.getOrCreateInstance(modalEl).hide();
        }
      }
    });
  }
  if (puedeGenerar) {
    pasos.push({
      element: '.pf-btn-generar-regalo',
      popover: { side: 'bottom', align: 'end', title: 'Genera tu enlace', description: 'Al pulsar «Generar enlace» se crea un enlace único para una sola persona. Debajo aparece el botón «Copiar enlace».' }
    });
  }
  pasos.push({
    popover: {
      title: 'Compártelo',
      description: 'Envía el enlace por WhatsApp, correo o como prefieras. Tu invitado lo abre, inicia sesión o crea su cuenta y recibe el regalo. Aquí mismo verás si ya lo aceptó.'
        + (puedeGenerar ? '' : '<br><br><em>Por ahora ya usaste todos tus enlaces disponibles.</em>')
    }
  });

  tour = window.driver.js.driver({
    showProgress: true,
    progressText: '{{current}} de {{total}}',
    nextBtnText: 'Siguiente',
    prevBtnText: 'Atrás',
    doneBtnText: '¡Listo!',
    popoverClass: 'pf-tour-regalo',
    allowClose: true,
    steps: pasos
  });
  tour.drive();
  <?php endif; ?>
});
</script>
