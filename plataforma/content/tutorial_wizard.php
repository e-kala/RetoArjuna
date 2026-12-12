<?php
// Tutorial «Cómo usar el Wizard» (?action=tutorial_wizard), pedido por un
// promotor el 2026-12-12. Página pública: se puede compartir la liga antes de
// iniciar sesión. Capturas reales (cuenta demo local) en
// assets/img/tutorial-wizard/. Si cambian botones del Wizard o de Mi proceso,
// actualizar aquí el texto y, si hace falta, las capturas.
$twImg = static fn(string $archivo): string => 'assets/img/tutorial-wizard/' . $archivo . '.webp';
$twMiProceso = BASE_URL . '/panel/dashboard.php?action=mis_quizzes';
$twPasos = [
    [
        'grupo' => 'Hacer un Wizard',
        'titulo' => 'Encuentra el Wizard en tu lección',
        'img' => '01-tarjeta',
        'texto' => 'Entra a una lección de tu curso o evento, en la web o en la app. Si la lección tiene Wizard, verás la tarjeta <strong>«🧭 Wizard de esta lección»</strong>. Toca <strong>«Comenzar →»</strong>.',
        'tip' => 'Se abre dentro de la misma página: puedes seguir escuchando el audio de la lección mientras respondes.',
    ],
    [
        'titulo' => 'Acepta y comienza',
        'img' => '02-comenzar',
        'texto' => 'Algunos Wizards usan inteligencia artificial para adaptar las preguntas a lo que vas respondiendo y armarte un resumen al final. Si aparece la casilla, márcala y toca <strong>«Comenzar»</strong>.',
        'tip' => 'No es un chat ni una evaluación médica: solo usa tus respuestas de este ejercicio.',
    ],
    [
        'titulo' => 'Tu asistente en cada pregunta',
        'img' => '03-asistente',
        'texto' => 'Arriba de cada pregunta tienes al asistente:<ul class="mb-0 mt-2"><li><strong>▶ (botón amarillo):</strong> escucha la pregunta narrada.</li><li><strong>Ver texto:</strong> muestra la orientación completa.</li><li><strong>Salir y guardar:</strong> si no terminas, no pasa nada; al volver a abrir el Wizard sigues donde te quedaste.</li></ul>',
    ],
    [
        'titulo' => 'Responde a tu manera',
        'img' => '04-responder',
        'texto' => 'Escribe tu respuesta y toca <strong>«Continuar»</strong>. Si prefieres, toca <strong>«🎤 Responder hablando»</strong> y di tu respuesta en voz alta.',
        'tip' => 'Sé concreto: «dormir antes de las 11» funciona mejor que «estar más sano».',
    ],
    [
        'titulo' => 'Preguntas hechas para ti',
        'img' => '05-opciones',
        'texto' => 'Con lo que ya respondiste, las siguientes preguntas se ajustan a tu cambio. Toca la opción que más se parezca a lo que vives. Con <strong>«← Regresar»</strong> vuelves a la pregunta anterior.',
    ],
    [
        'titulo' => 'A veces puedes elegir varias',
        'img' => '06-varias',
        'texto' => 'Cuando dice <em>«Puedes elegir varios»</em>, marca todas las que apliquen y toca <strong>«Continuar»</strong>.',
    ],
    [
        'titulo' => 'Tu resumen personal',
        'img' => '07-resumen',
        'texto' => 'Al terminar verás un <strong>resumen</strong> de lo que trabajaste, tus respuestas guardadas y preguntas para seguir avanzando. Puedes repetirlo cuando quieras con <strong>«Hacerlo de nuevo»</strong>.',
    ],
    [
        'grupo' => 'Darle seguimiento en «Mi proceso»',
        'titulo' => 'Entra a «Mi proceso»',
        'img' => '08-mi-proceso',
        'texto' => 'En <strong>Mi espacio → pestaña «Mi proceso»</strong> están los cambios en los que estás trabajando, ordenados por área de tu vida. Toca <strong>«Ver detalle»</strong> para abrir uno, o <strong>«+ Añadir cambio»</strong> para empezar otro.',
    ],
    [
        'titulo' => 'Recuerda para qué lo haces',
        'img' => '09-detalle',
        'texto' => 'En el detalle de cada cambio ves y editas <strong>para qué quieres ese cambio</strong> y su estado: <em>Sigo trabajando</em>, <em>Lo puse en pausa</em> o <em>Lo he soltado</em>.',
        'tip' => 'Releer tu «para qué» ayuda mucho en los días en que cuesta.',
    ],
    [
        'titulo' => 'Arma tu menú de acciones',
        'img' => '10-ideas',
        'texto' => 'Añade acciones pequeñas con <strong>«+ Añadir acción»</strong>, o toca <strong>«✦ Pedir ideas a Arjuna»</strong>: te sugiere acciones según tu cambio. Marca las que te sirvan y confirma para agregarlas.',
    ],
    [
        'titulo' => 'Ponles fecha y marca cómo te fue',
        'img' => '11-acciones',
        'texto' => 'Toca <strong>«Asignar fecha»</strong> para programar cada acción. Cuando la hagas, márcala como <strong>Realizada</strong> y registra qué efecto tuvo: así ves qué te funciona de verdad.',
    ],
    [
        'titulo' => 'Llévalo a tu calendario',
        'img' => '12-calendario',
        'texto' => 'En <strong>«Calendario»</strong> ves todas tus acciones del mes. Con <strong>«Descargar todas (.ics)»</strong> o el botón de Google Calendar las pasas a la agenda de tu celular para que te lleguen recordatorios.',
    ],
];
?>
<main class="container" style="margin-top:143px;margin-bottom:60px;max-width:960px;">
  <header class="text-center mb-5">
    <span class="badge rounded-pill text-bg-warning mb-3">🧭 Tutorial</span>
    <h1 class="display-6 fw-bold mb-3">Cómo usar el Wizard</h1>
    <p class="lead text-muted mx-auto" style="max-width:640px;">El Wizard te acompaña a elegir un cambio concreto en tu vida y a sostenerlo con acciones. Tus respuestas se guardan, así que nunca empiezas de cero.</p>
    <div class="d-flex flex-wrap justify-content-center gap-2 mt-3">
      <a class="btn btn-outline-secondary btn-sm" href="#paso-1"><i class="bi bi-play-circle"></i> Hacer un Wizard</a>
      <a class="btn btn-outline-secondary btn-sm" href="#paso-8"><i class="bi bi-signpost-split"></i> Seguimiento en «Mi proceso»</a>
    </div>
  </header>

  <?php foreach ($twPasos as $i => $paso): $n = $i + 1; ?>
    <?php if (!empty($paso['grupo'])): ?>
      <h2 class="h4 fw-bold border-bottom pb-2 mb-4 mt-5"><?= htmlspecialchars($paso['grupo']) ?></h2>
    <?php endif; ?>
    <section class="row g-4 align-items-center mb-5" id="paso-<?= $n ?>">
      <div class="col-md-5 text-center <?= $i % 2 ? 'order-md-2' : '' ?>">
        <img src="<?= htmlspecialchars($twImg($paso['img'])) ?>" alt="<?= htmlspecialchars($paso['titulo']) ?>" loading="lazy" width="292" height="633"
          class="img-fluid rounded-4 shadow border" style="max-width:260px;">
      </div>
      <div class="col-md-7">
        <div class="d-flex align-items-center gap-2 mb-2">
          <span class="badge rounded-pill" style="background:#f7931e;font-size:1rem;"><?= $n ?></span>
          <h3 class="h5 fw-bold mb-0"><?= htmlspecialchars($paso['titulo']) ?></h3>
        </div>
        <div class="text-body-secondary"><?= $paso['texto'] ?></div>
        <?php if (!empty($paso['tip'])): ?>
          <div class="alert alert-warning small mt-3 mb-0"><i class="bi bi-lightbulb"></i> <?= htmlspecialchars($paso['tip']) ?></div>
        <?php endif; ?>
      </div>
    </section>
  <?php endforeach; ?>

  <section class="card border-0 shadow-sm mt-5">
    <div class="card-body p-4 text-center">
      <h2 class="h5 fw-bold">💡 Para sacarle provecho</h2>
      <p class="text-muted mb-3">Haz el Wizard de cada lección, elige un cambio pequeño y concreto, y entra a «Mi proceso» un par de veces por semana para marcar tus acciones.</p>
      <a class="btn fw-bold" style="background:#f7931e;color:#fff;" href="<?= htmlspecialchars($twMiProceso) ?>">Ir a Mi proceso</a>
    </div>
  </section>
</main>
