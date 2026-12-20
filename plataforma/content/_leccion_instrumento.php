<?php
// Parcial incluido desde content/leccion.php cuando la lección tiene un
// instrumento interactivo activo. Solo arma el contenedor y los datos; el
// recorrido lo dibuja assets/leccion_instrumento.js con el estado que
// devuelve backend/leccion_instrumento_api.php (que es quien decide la página).
// Estilo «cuaderno»: replica el formato de los instrumentos en PDF (cabecera
// negra con logo, títulos con subrayado amarillo, notas y pie con número).
$tituloInstrumento = (string) ($instrumentoLeccion['documento']['titulo'] ?? 'Instrumento interactivo');
?>
<section class="card mt-4 pf-instrumento" id="pfInstrumento"
  data-leccion-id="<?= (int) $leccionId ?>"
  <?php if ($revisionInstrumento !== null): ?>data-revision-cambio="<?= $revisionInstrumento ?>"<?php endif; ?>
  data-endpoint="<?= htmlspecialchars(BASE_URL . '/backend/leccion_instrumento_api.php', ENT_QUOTES) ?>"
  data-csrf="<?= htmlspecialchars(csrf_token(), ENT_QUOTES) ?>"
  data-base="<?= htmlspecialchars(BASE_URL, ENT_QUOTES) ?>"
  data-logo="<?= htmlspecialchars(BASE_URL . '/assets/img/instrumento_logo_arjuna.png', ENT_QUOTES) ?>">
  <div class="card-body">
    <div class="small text-muted mb-1">Instrumento interactivo · ID <?= (int) $instrumentoLeccion['id'] ?> · versión <?= (int) ($instrumentoLeccion['version'] ?? 1) ?></div>
    <h2 class="h5 mb-1"><i class="bi bi-compass"></i> <?= htmlspecialchars($tituloInstrumento) ?></h2>
    <?php if (!empty($instrumentoLeccion['objetivo']) || !empty($instrumentoLeccion['criterio'])): ?>
      <div class="small text-muted mb-2"><?php if (!empty($instrumentoLeccion['objetivo'])): ?><div><strong>Objetivo pedagógico:</strong> <?= htmlspecialchars((string) $instrumentoLeccion['objetivo']) ?></div><?php endif; ?><?php if (!empty($instrumentoLeccion['criterio'])): ?><div><strong>Criterio observable:</strong> <?= htmlspecialchars((string) $instrumentoLeccion['criterio']) ?></div><?php endif; ?></div>
    <?php endif; ?>
    <?php if (!$usuario): ?>
      <p class="text-muted mb-0"><a href="<?= htmlspecialchars(BASE_URL . '/index.php?action=ingreso&volver=' . rawurlencode(leccion_instrumento_url($leccionId, $revisionInstrumento ?? 0)), ENT_QUOTES) ?>">Inicia sesión</a> para completar este instrumento.</p>
    <?php else: ?>
      <?php if ($revisionInstrumento !== null): ?>
        <div class="d-flex flex-wrap gap-3 small mb-3">
          <a href="<?= htmlspecialchars(BASE_URL . '/panel/dashboard.php?action=mis_quizzes&cambio=' . $revisionInstrumento, ENT_QUOTES) ?>">← Volver al cambio</a>
          <a href="<?= htmlspecialchars(leccion_instrumento_url($leccionId), ENT_QUOTES) ?>">Abrir el Wizard completo</a>
        </div>
      <?php else: ?>
        <p class="small text-muted mb-3">Tu avance se guarda solo. Puedes cerrar la página y volver después.</p>
      <?php endif; ?>
      <div id="pfInstrContenido" aria-live="polite"><p class="text-muted mb-0">Cargando…</p></div>
    <?php endif; ?>
  </div>
</section>
<style>
  #pfInstrumento { scroll-margin-top: 8rem; }
  .pf-instrumento { --instr-amarillo: #ffc400; --instr-negro: #050505; --instr-crema: #f6f4ef; --instr-texto: #222; --instr-gris: #66615b; --instr-verde: #4a7c59; --instr-verde-fondo: #eeebe4; }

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

  /* Bloques (válidos en ambos estilos) */
  .pf-instr-titulo { font-weight: 800; font-size: 1.6rem; color: var(--instr-texto); margin: .2rem 0 1.1rem; padding-bottom: .35rem; position: relative; }
  .pf-instr-titulo::after { content: ""; position: absolute; left: 0; bottom: 0; width: 3.6rem; height: 4px; background: var(--instr-amarillo); border-radius: 2px; }
  .pf-instr-subtitulo { font-weight: 700; font-size: 1.2rem; color: var(--instr-texto); margin: 0 0 .9rem; }
  .pf-instr-parrafo { color: var(--instr-gris); font-size: 1.05rem; line-height: 1.5; margin-bottom: 1rem; white-space: pre-line; }
  .pf-instr-enfasis { color: var(--instr-texto); font-weight: 700; font-size: 1.05rem; margin-bottom: 1rem; white-space: pre-line; }
  .pf-instr-llamado { color: var(--instr-amarillo); font-weight: 800; font-size: 1.25rem; margin: 1rem 0; }
  .pf-instr-cita { margin: 0 0 1rem; }
  .pf-instr-cita-etiqueta { display: inline-block; background: var(--instr-amarillo); color: #111; font-weight: 700; font-size: .78rem; letter-spacing: .02em; padding: .35rem 2.2rem; border-radius: 999px; margin-bottom: .8rem; }
  .pf-instr-cita blockquote { font-weight: 700; font-size: 1.3rem; line-height: 1.3; color: var(--instr-texto); }
  .pf-instr-nota { border-left: 6px solid var(--instr-amarillo); background: #fff; border-radius: 0 14px 14px 0; padding: 14px 18px; margin: 1.2rem 0; color: var(--instr-gris); }
  .pf-instr-nota strong { color: var(--instr-texto); }
  .pf-instr-nota-verde { border-left-color: var(--instr-verde); background: var(--instr-verde-fondo); }
  .pf-instr-lista { list-style: none; padding-left: 0; margin: 0 0 1rem; }
  .pf-instr-lista li { display: flex; gap: .8rem; align-items: flex-start; margin-bottom: .55rem; color: var(--instr-texto); font-size: 1.05rem; }
  .pf-instr-lista-vin .pf-instr-marca { flex: 0 0 .7rem; height: .7rem; margin-top: .45rem; border-radius: 50%; background: var(--instr-amarillo); }
  .pf-instr-lista-num li { margin-bottom: 1.4rem; align-items: center; }
  .pf-instr-lista-num .pf-instr-marca, .pf-instr-num { flex: 0 0 2rem; width: 2rem; height: 2rem; border-radius: 50%; background: var(--instr-amarillo); color: #111; font-weight: 700; font-size: .85rem; display: inline-flex; align-items: center; justify-content: center; }

  /* Preguntas */
  .pf-instrumento .pf-instr-etiqueta { font-weight: 700; color: var(--instr-texto); font-size: 1.15rem; }
  .pf-instr-caja { border-radius: 2px; border: 1px solid #cfd6dc; background: #fff; min-height: 3rem; }
  .pf-instr-opcion { margin-bottom: .55rem; font-size: 1.05rem; }
  .pf-instr-opcion .form-check-input { width: 1.15em; height: 1.15em; margin-top: .2em; }
  .pf-instr-item { margin-bottom: .8rem !important; }

  /* Estilo cuaderno (formato PDF) */
  .pf-cuaderno { background: var(--instr-crema); border-radius: 14px; overflow: hidden; overflow: clip; box-shadow: 0 2px 10px rgba(0,0,0,.08); }
  .pf-cuaderno-cabecera { background: var(--instr-negro); color: #fff; font-weight: 700; font-size: .85rem; letter-spacing: .02em; padding: 14px 20px; display: flex; justify-content: space-between; align-items: center; }
  .pf-cuaderno-logo { height: 30px; width: auto; }
  .pf-cuaderno-cuerpo { padding: 20px 22px 8px; }
  .pf-cuaderno-pie { display: flex; justify-content: space-between; color: var(--instr-gris); font-size: .78rem; padding: 6px 22px 16px; }
  .pf-cuaderno-portada { background: var(--instr-negro); }
  .pf-cuaderno-portada .pf-cuaderno-cuerpo { padding: 0 22px 18px; }
  .pf-cuaderno-portada-img { display: block; width: 100%; max-width: 560px; margin: 0 auto 1.4rem; height: auto; }
  .pf-instrumento .pf-cuaderno-portada-titulo { color: #fff; font-weight: 800; font-size: 2.1rem; margin-bottom: .6rem; }
  .pf-cuaderno-portada .pf-instr-subtitulo { color: var(--instr-amarillo); }
  .pf-cuaderno-portada .pf-instr-parrafo, .pf-cuaderno-portada .pf-instr-enfasis { color: #fff; }
  .pf-cuaderno-portada .pf-instr-llamado { font-size: .95rem; letter-spacing: .03em; }
  .pf-cuaderno-portada .pf-cuaderno-pie { color: #9a958d; }
  /* Cambio activo de Mi Proceso */
  .pf-instr-cambio-tarjeta { display: flex; align-items: center; gap: 14px; background: #fff7dc; border: 1.5px solid #ebbd29; padding: 16px 18px; border-radius: 11px; }
  .pf-instr-cambio-check { flex: none; border-radius: 50%; background: var(--instr-amarillo); padding: 4px 10px; font-weight: 900; }
  .pf-instr-cambio-texto { font-size: 1.1rem; font-weight: 750; color: var(--instr-texto); overflow-wrap: anywhere; }
  /* overflow:hidden en un ancestro anula position:sticky; clip recorta igual sin anularlo. */
  .pf-leccion-card:has(.pf-instr-cambio-fija) { overflow: clip; }
  .pf-instr-cambio-fija { position: sticky; z-index: 3; background: var(--instr-crema); padding: 4px 0 8px; }
  .pf-instr-cambio-fija .pf-instr-cambio-tarjeta { box-shadow: 0 5px 18px rgba(0,0,0,.08); }
  .pf-instr-otros { border: 1px solid #d4d5d9; border-radius: 10px; margin-top: 12px; overflow: hidden; background: #fff; }
  .pf-instr-otros-boton { border: 0; background: #f8f8f7; width: 100%; padding: 12px 14px; display: flex; justify-content: space-between; text-align: left; font-weight: 600; }
  .pf-instr-otros-boton:hover { background: #f0f3fc; }
  .pf-instr-otros-cuerpo { padding: 12px 14px; border-top: 1px solid #e4e4e7; }
  .pf-instr-otro { display: flex; gap: 10px; align-items: flex-start; margin: 0 0 8px; padding: 10px 12px; border: 1px solid #e0e0e4; border-radius: 8px; cursor: pointer; background: #fff; }
  .pf-instr-otro:has(input:checked) { background: #e9f0ff; border-color: #7c9cec; }
  .pf-cuaderno-portada .pf-instr-cambio > p { color: #fff; }
  /* Modo presentación: barra de sincronía y video de YouTube flotante */
  .pf-instr-sinc { background: var(--instr-crema); border-radius: 10px; padding: 8px 12px; }
  iframe.ql-video.pf-instr-video-flotante {
    position: fixed; right: 16px; bottom: calc(16px + env(safe-area-inset-bottom, 0px)); z-index: 1030;
    width: min(360px, calc(100vw - 32px)) !important; height: auto; aspect-ratio: 16 / 9;
    border-radius: 10px; box-shadow: 0 10px 28px rgba(0,0,0,.35);
  }
  @media (max-width: 575.98px) {
    iframe.ql-video.pf-instr-video-flotante { width: 55vw !important; }
    .pf-cuaderno-cuerpo { padding: 16px 16px 6px; }
    .pf-instr-titulo { font-size: 1.4rem; }
    .pf-instrumento .pf-cuaderno-portada-titulo { font-size: 1.8rem; }
    /* En celular la tarjeta fija se compacta para no tapar las preguntas. */
    .pf-instr-cambio-fija.pegada > p { display: none; }
    .pf-instr-cambio-fija.pegada .pf-instr-cambio-tarjeta { padding: 8px 12px; gap: 10px; }
    .pf-instr-cambio-fija.pegada .pf-instr-cambio-texto { font-size: .95rem; }
    .pf-instr-cambio-fija.pegada .pf-instr-cambio-tarjeta .small { display: none; }
  }
</style>
<link rel="stylesheet" href="<?= htmlspecialchars(BASE_URL, ENT_QUOTES) ?>/assets/leccion_instrumento_html.css?v=2">
<script src="<?= htmlspecialchars(BASE_URL, ENT_QUOTES) ?>/assets/leccion_instrumento.js?v=16"></script>
