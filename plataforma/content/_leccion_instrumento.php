<?php
// Parcial incluido desde content/leccion.php cuando la lección tiene un
// instrumento interactivo activo. Solo arma el contenedor y los datos; el
// recorrido lo dibuja assets/leccion_instrumento.js con el estado que
// devuelve backend/leccion_instrumento_api.php (que es quien decide la página).
$tituloInstrumento = (string) ($instrumentoLeccion['documento']['titulo'] ?? 'Instrumento interactivo');
?>
<section class="card mt-4 pf-instrumento" id="pfInstrumento"
  data-leccion-id="<?= (int) $leccionId ?>"
  data-endpoint="<?= htmlspecialchars(BASE_URL . '/backend/leccion_instrumento_api.php', ENT_QUOTES) ?>"
  data-csrf="<?= htmlspecialchars(csrf_token(), ENT_QUOTES) ?>"
  data-base="<?= htmlspecialchars(BASE_URL, ENT_QUOTES) ?>">
  <div class="card-body">
    <h2 class="h5 mb-1"><i class="bi bi-compass"></i> <?= htmlspecialchars($tituloInstrumento) ?></h2>
    <?php if (!$usuario): ?>
      <p class="text-muted mb-0">Inicia sesión para completar este instrumento. Tu avance se guarda mientras lo haces.</p>
    <?php else: ?>
      <p class="small text-muted mb-3">Tu avance se guarda solo. Puedes cerrar la página y volver después.</p>
      <div id="pfInstrContenido" aria-live="polite"><p class="text-muted mb-0">Cargando…</p></div>
    <?php endif; ?>
  </div>
</section>
<style>
  /* Panel superpuesto sobre la imagen: 9 anclas. En móvil se apila debajo. */
  .pf-instr-escenario { position: relative; }
  .pf-instr-imagen { display: block; width: 100%; height: auto; border-radius: 12px; }
  .pf-instr-panel { background: #fff; border-radius: 12px; padding: 16px; }
  @media (min-width: 768px) {
    .pf-instr-escenario.tiene-imagen > .pf-instr-panel {
      position: absolute; width: min(46%, 420px); max-height: calc(100% - 24px); overflow: auto;
      box-shadow: 0 6px 20px rgba(0,0,0,.18);
    }
    .pf-instr-escenario > [data-ancla="arriba-izquierda"]  { top: 12px; left: 12px; }
    .pf-instr-escenario > [data-ancla="arriba-centro"]     { top: 12px; left: 50%; transform: translateX(-50%); }
    .pf-instr-escenario > [data-ancla="arriba-derecha"]    { top: 12px; right: 12px; }
    .pf-instr-escenario > [data-ancla="centro-izquierda"]  { top: 50%; left: 12px; transform: translateY(-50%); }
    .pf-instr-escenario > [data-ancla="centro"]            { top: 50%; left: 50%; transform: translate(-50%, -50%); }
    .pf-instr-escenario > [data-ancla="centro-derecha"]    { top: 50%; right: 12px; transform: translateY(-50%); }
    .pf-instr-escenario > [data-ancla="abajo-izquierda"]   { bottom: 12px; left: 12px; }
    .pf-instr-escenario > [data-ancla="abajo-centro"]      { bottom: 12px; left: 50%; transform: translateX(-50%); }
    .pf-instr-escenario > [data-ancla="abajo-derecha"]     { bottom: 12px; right: 12px; }
  }
</style>
<script src="<?= htmlspecialchars(BASE_URL, ENT_QUOTES) ?>/assets/leccion_instrumento.js?v=1"></script>
