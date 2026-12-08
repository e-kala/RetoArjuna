<?php
// PROPUESTA (solo pruebas): portada pensada para quien llega por primera vez.
// Página independiente para revisarla sin tocar index.php. No se indexa.
// Si se aprueba, sus secciones se pasan a index.php y este archivo se borra.
// En pruebas.arjuna.mx index.php la carga como portada ($propuestaComoPortada).
require_once __DIR__ . '/plataforma/backend/auth.php';
require_once __DIR__ . '/plataforma/backend/seo.php';

$usuario = current_user();
$esMiembro = $usuario ? usuario_tiene_membresia_activa($usuario['id']) : false;
$propuestaComoPortada = $propuestaComoPortada ?? false;
$plataformaUrl = BASE_URL;
$h = static fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$registro = $plataformaUrl . '/index.php?action=registro';
$videoWeb = 'plataforma/assets/video/arjuna-presentacion-720.mp4?v=4';
$videoHd = 'plataforma/assets/video/arjuna-presentacion-1080.mp4?v=4';
$videoPoster = 'plataforma/assets/video/arjuna-presentacion-poster.jpg?v=2';
$faq = [
    ['¿Qué es Academia Arjuna?', 'Es una plataforma en español con cursos, eventos en vivo y comunidad para aplicar la sabiduría de la Bhagavad Gita a la vida diaria: decisiones, trabajo, relaciones y propósito. Antes la conocías como Reto Arjuna (retoarjuna.org).'],
    ['¿Necesito saber algo de la Bhagavad Gita o de filosofía?', 'No. Todo empieza desde cero y en lenguaje cotidiano. Si ya la conoces, encontrarás cursos y encuentros para profundizar.'],
    ['¿Es religioso?', 'Las enseñanzas vienen de la Bhagavad Gita y de la tradición del Vedanta, y se comparten como herramientas prácticas. No necesitas pertenecer a ninguna tradición para participar; tomas lo que te sirva para tu vida.'],
    ['¿Cuánto cuesta?', 'Crear tu Cuenta Arjuna es gratis y te da acceso a cursos gratuitos, al foro y a Mi espacio. Algunos cursos y eventos, como el Reto Arjuna, tienen costo.' . ($usuario ? ' La Membresía Camino Arjuna suma encuentros y acompañamiento continuo.' : '')],
    ['¿Es en línea o presencial?', 'Ambas. Los cursos son en línea y a tu ritmo; los eventos pueden ser en vivo por internet o presenciales.'],
    ['¿Quién está detrás?', 'Academia Arjuna es un proyecto de Krishna West México, con facilitadores que acompañan los encuentros y el foro.'],
];
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
  <?php seo_render_meta([
    'titulo' => $propuestaComoPortada ? 'Academia Arjuna · Reto Arjuna | Bhagavad Gita y Sri Krishna' : 'Propuesta de portada — Academia Arjuna',
    'descripcion' => $propuestaComoPortada ? 'Academia Arjuna: cursos, eventos en vivo y comunidad para aplicar la sabiduría de la Bhagavad Gita a tu vida diaria.' : 'Propuesta interna de portada para Academia Arjuna.',
    'imagen' => seo_url_absoluta('/plataforma/digital-creative/img/banner.jpg'),
    'url' => seo_raiz() . ($propuestaComoPortada ? '/' : '/propuesta-inicio.php'),
    'indexable' => false,
    'tipo' => 'website',
  ]); ?>
  <link rel="icon" href="plataforma/digital-creative/img/favicon.ico">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.5/dist/css/bootstrap.min.css" rel="stylesheet"
    integrity="sha384-SgOJa3DmI69IUzQ2PVdRZhwQ+dy64/BUtbMJw1MZ8t5HZApcHrRKUc4W0kG879m7" crossorigin="anonymous">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.12.1/font/bootstrap-icons.min.css">
  <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Manrope:wght@400;500;600;700;800&display=swap">
  <link rel="stylesheet" href="plataforma/assets/css/platform.css?v=3.32">
  <style>
    /* Solo para la propuesta. */
    .pr-video { position: relative; aspect-ratio: 16/9; border-radius: 1.25rem; overflow: hidden; background: #111 center/cover no-repeat; box-shadow: 0 20px 50px rgba(0,0,0,.25); }
    .pr-video button { position: absolute; inset: 0; width: 100%; border: 0; background: linear-gradient(0deg, rgba(0,0,0,.55), rgba(0,0,0,.05) 60%); color: #fff; display: flex; flex-direction: column; align-items: center; justify-content: center; gap: .5rem; cursor: pointer; }
    .pr-video .pr-play { width: 84px; height: 84px; border-radius: 50%; background: #f6c500; color: #171717; display: flex; align-items: center; justify-content: center; font-size: 2.6rem; padding-left: 6px; transition: transform .2s; }
    .pr-video button:hover .pr-play { transform: scale(1.08); }
    .pr-video video { width: 100%; height: 100%; display: block; }
    .pr-barra { position: sticky; top: env(safe-area-inset-top, 0px); z-index: 1030; }
    [data-variante="b"] .pr-solo-a, [data-variante="a"] .pr-solo-b { display: none !important; }
  </style>
</head>
<body class="pf-body pf-home-body" data-variante="a">

  <div class="pr-barra text-white small py-2 px-3 d-flex flex-wrap align-items-center gap-2 justify-content-center" style="background:#5a2d82;">
    <span><i class="bi bi-eye"></i> <b><?= $propuestaComoPortada ? 'Portada nueva' : 'Propuesta de portada' ?></b> (solo en pruebas; producción no cambió).</span>
    <span class="d-flex align-items-center gap-1">Tono del encabezado:
      <button type="button" class="btn btn-sm btn-light py-0" data-ver="a">A · La Gita al frente</button>
      <button type="button" class="btn btn-sm btn-outline-light py-0" data-ver="b">B · Puerta suave</button>
    </span>
    <a class="text-white" href="./?portada=actual">Ver portada anterior</a>
  </div>

  <?php $navPrefijo = ''; include 'plataforma/content/navbar.php'; ?>
  <main>

  <!-- 1. Encabezado: qué es, en una frase -->
  <section class="py-5" style="background:linear-gradient(180deg,#fffaf0,#fff);">
    <div class="container py-lg-4">
      <div class="row align-items-center g-4 g-lg-5">
        <div class="col-lg-6">
          <span class="d-inline-flex align-items-center gap-2 small fw-bold text-uppercase mb-3" style="color:#c96a00;letter-spacing:.08em;"><i class="bi bi-bullseye"></i> Academia Arjuna · antes Reto Arjuna</span>
          <h1 class="fw-bold mb-3 pr-solo-a" style="font-size:clamp(2rem,4.5vw,3.2rem);line-height:1.1;">La sabiduría de la <span style="color:#c96a00;">Bhagavad Gita</span>, aplicada a tu vida diaria</h1>
          <h1 class="fw-bold mb-3 pr-solo-b" style="font-size:clamp(2rem,4.5vw,3.2rem);line-height:1.1;">Claridad para decidir y avanzar, incluso cuando todo pesa</h1>
          <p class="lead mb-2 pr-solo-a">Cursos, encuentros en vivo y una comunidad para tomar decisiones con claridad, mantener la calma bajo presión y sostener una práctica que sí cambia tu día a día.</p>
          <p class="lead mb-2 pr-solo-b">Aprende herramientas prácticas basadas en la Bhagavad Gita, un clásico de la sabiduría de la India, con cursos, encuentros en vivo y personas que te acompañan.</p>
          <p class="text-muted mb-4">Sin experiencia previa. Empiezas gratis.</p>
          <div class="d-flex flex-wrap gap-2">
            <?php if ($usuario): ?>
              <a class="btn btn-lg fw-bold" style="background:#f7931e;color:#1d1d1d;" href="<?= $h($plataformaUrl) ?>/panel/dashboard.php">Continuar mi camino <i class="bi bi-arrow-right"></i></a>
            <?php else: ?>
              <a class="btn btn-lg fw-bold" style="background:#f7931e;color:#1d1d1d;" href="<?= $h($registro) ?>">Crear mi Cuenta Arjuna gratis</a>
            <?php endif; ?>
            <a class="btn btn-lg btn-outline-dark" href="#que-es">Ver de qué se trata (1 min) <i class="bi bi-play-circle"></i></a>
          </div>
        </div>
        <div class="col-lg-6">
          <img src="plataforma/assets/img/inicio/camino-luz.jpg" class="img-fluid rounded-4 shadow" width="1672" height="941" alt="Una persona camina por un sendero de luz hacia la flecha de Arjuna" fetchpriority="high">
        </div>
      </div>
    </div>
  </section>

  <!-- 2. Qué es + video -->
  <section id="que-es" class="py-5">
    <div class="container py-lg-3">
      <div class="row align-items-center g-4 g-lg-5">
        <div class="col-lg-5">
          <span class="small fw-bold text-uppercase" style="color:#c96a00;letter-spacing:.08em;">¿Qué es Arjuna?</span>
          <h2 class="fw-bold mt-2 mb-3">Una academia para vivir con más claridad</h2>
          <p>Hace más de 5,000 años, <b>Arjuna</b>, el mejor guerrero de su tiempo, se quedó paralizado antes de la batalla más importante de su vida. Su amigo y guía, <b>Krishna</b>, le respondió con una conversación que hoy conocemos como la <b>Bhagavad Gita</b>.</p>
          <p>Hoy nuestras batallas son otras: decisiones, trabajo, relaciones, ansiedad. <b>Academia Arjuna</b> toma esa sabiduría y la convierte en cursos, prácticas y encuentros para tu vida real.</p>
          <ul class="list-unstyled small mb-0">
            <li class="mb-2"><i class="bi bi-check-circle-fill me-2" style="color:#1e7d3c;"></i>En español, en línea y a tu ritmo</li>
            <li class="mb-2"><i class="bi bi-check-circle-fill me-2" style="color:#1e7d3c;"></i>Con facilitadores reales y encuentros en vivo</li>
            <li><i class="bi bi-check-circle-fill me-2" style="color:#1e7d3c;"></i>Un proyecto de Krishna West México</li>
          </ul>
        </div>
        <div class="col-lg-7">
          <div class="pr-video" id="prVideo" style="background-image:url('<?= $h($videoPoster) ?>');">
            <button type="button" aria-label="Reproducir el video de presentación">
              <span class="pr-play"><i class="bi bi-play-fill"></i></span>
              <span class="fw-bold">¿Qué es Academia Arjuna? · 1 min</span>
            </button>
          </div>
          <p class="small text-muted mt-2 mb-0">Presentación de 1 minuto, narrada con voz generada por IA. <a href="<?= $h($videoHd) ?>" download>Descargar en HD</a> para compartir.</p>
        </div>
      </div>
    </div>
  </section>

  <!-- 3. Qué puedes lograr -->
  <section class="py-5" style="background:#171717;color:#fff;">
    <div class="container py-lg-3">
      <div class="text-center mb-5">
        <span class="small fw-bold text-uppercase" style="color:#f6c500;letter-spacing:.08em;">Qué puedes lograr</span>
        <h2 class="fw-bold mt-2 text-white">Lo que cambia cuando practicas</h2>
      </div>
      <div class="row row-cols-1 row-cols-sm-2 row-cols-lg-4 g-4">
        <?php foreach ([
          ['bi-signpost-split', 'Claridad para decidir', 'Distinguir lo importante de lo urgente y elegir sin quedarte paralizado.'],
          ['bi-wind', 'Calma bajo presión', 'Herramientas para responder en vez de reaccionar cuando todo se complica.'],
          ['bi-sunrise', 'Una práctica diaria', 'Hábitos pequeños y sostenibles que se notan en tu semana.'],
          ['bi-people', 'Comunidad y guía', 'Personas que caminan contigo y te ayudan a no soltar el proceso.'],
        ] as [$ic, $tt, $tx]): ?>
          <div class="col">
            <div class="h-100 p-4 rounded-4" style="background:rgba(255,255,255,.06);border:1px solid rgba(246,197,0,.3);">
              <i class="bi <?= $ic ?> fs-2" style="color:#f6c500;"></i>
              <h3 class="h5 fw-bold mt-3 text-white"><?= $tt ?></h3>
              <p class="small mb-0" style="color:#cfcfcf;"><?= $tx ?></p>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    </div>
  </section>

  <!-- 4. Cómo funciona -->
  <section class="py-5">
    <div class="container py-lg-3">
      <div class="text-center mb-5">
        <span class="small fw-bold text-uppercase" style="color:#c96a00;letter-spacing:.08em;">Cómo funciona</span>
        <h2 class="fw-bold mt-2">Tres pasos, a tu ritmo</h2>
      </div>
      <div class="row row-cols-1 row-cols-md-3 g-4 text-center">
        <?php foreach ([
          ['1', 'Crea tu Cuenta Arjuna gratis', 'Entras a Mi espacio, donde guardas tu progreso y tu proceso de cambio.'],
          ['2', 'Elige por dónde empezar', $usuario ? 'Un curso a tu ritmo, el próximo Reto Arjuna en vivo o la Membresía Camino Arjuna.' : 'Un curso a tu ritmo o el próximo Reto Arjuna en vivo.'],
          ['3', 'Practica con acompañamiento', 'Lecciones cortas, encuentros en vivo, foro y certificado al completar.'],
        ] as [$n, $tt, $tx]): ?>
          <div class="col">
            <div class="mx-auto mb-3 d-flex align-items-center justify-content-center rounded-circle fw-bold fs-4" style="width:56px;height:56px;background:#f6c500;color:#171717;"><?= $n ?></div>
            <h3 class="h5 fw-bold"><?= $tt ?></h3>
            <p class="text-muted small mb-0"><?= $tx ?></p>
          </div>
        <?php endforeach; ?>
      </div>
    </div>
  </section>

  <!-- 5. Elige tu ruta (las tres de la portada actual) -->
  <section id="elige-tu-camino" class="pf-path-section">
    <div class="container py-4">
      <div class="pf-section-title mb-5">
        <span class="pf-home-kicker">Elige según tu momento</span>
        <h2>¿Por dónde quieres empezar?</h2>
      </div>
      <div class="pf-path-grid">
        <a class="pf-path-card pf-path-card-featured" href="<?= $h($plataformaUrl) ?>/index.php?action=proximo_evento">
          <span class="pf-path-number" aria-hidden="true" data-n="01"></span><i class="bi bi-compass pf-path-icon"></i>
          <p class="pf-path-label">Necesito claridad y un punto de partida</p>
          <h3>Vivir el próximo Reto Arjuna</h3>
          <p>Práctica guiada en vivo para reconocer tus bloqueos, ordenar lo importante y dar pasos concretos.</p>
          <span class="pf-path-link">Conocer el próximo reto <i class="bi bi-arrow-right"></i></span>
        </a>
        <a class="pf-path-card" href="<?= $h($plataformaUrl) ?>/index.php?action=cursos">
          <span class="pf-path-number" aria-hidden="true" data-n="02"></span><i class="bi bi-journal-bookmark pf-path-icon"></i>
          <p class="pf-path-label">Quiero profundizar a mi propio ritmo</p>
          <h3>Aprender con un curso</h3>
          <p>Lecciones en audio y video sobre la Gita y su aplicación diaria. Tu progreso queda guardado.</p>
          <span class="pf-path-link">Ver cursos disponibles <i class="bi bi-arrow-right"></i></span>
        </a>
        <?php if ($usuario): /* Membresía solo con sesión iniciada (checklist G02: el Visitante no ve promociones de membresía). */ ?>
        <a class="pf-path-card" href="<?= $h($esMiembro ? $plataformaUrl . '/panel/dashboard.php?action=membresia' : $plataformaUrl . '/index.php?action=membresia') ?>">
          <span class="pf-path-number" aria-hidden="true" data-n="03"></span><i class="bi bi-people pf-path-icon"></i>
          <p class="pf-path-label">Busco constancia y acompañamiento</p>
          <h3><?= $esMiembro ? 'Tu Membresía Camino Arjuna' : 'Membresía Camino Arjuna' ?></h3>
          <p>Encuentros, materiales y una comunidad que te ayuda a sostener lo aprendido.</p>
          <span class="pf-path-link"><?= $esMiembro ? 'Ir a mi membresía' : 'Conocer la membresía' ?> <i class="bi bi-arrow-right"></i></span>
        </a>
        <?php else: ?>
        <a class="pf-path-card" href="<?= $h($plataformaUrl) ?>/foro/">
          <span class="pf-path-number" aria-hidden="true" data-n="03"></span><i class="bi bi-people pf-path-icon"></i>
          <p class="pf-path-label">Busco constancia y acompañamiento</p>
          <h3>Conversar en comunidad</h3>
          <p>Un foro para compartir dudas y avances con otras personas que también practican.</p>
          <span class="pf-path-link">Conocer el foro <i class="bi bi-arrow-right"></i></span>
        </a>
        <?php endif; ?>
      </div>
    </div>
  </section>

  <!-- 6. De dónde viene -->
  <section class="py-5" style="background:#fffaf0;border-top:1px solid #f1e6cf;border-bottom:1px solid #f1e6cf;">
    <div class="container py-lg-3">
      <div class="row align-items-center g-4 g-lg-5">
        <div class="col-lg-6 order-lg-2">
          <span class="small fw-bold text-uppercase" style="color:#c96a00;letter-spacing:.08em;">¿De dónde viene?</span>
          <h2 class="fw-bold mt-2 mb-3">Una sabiduría de miles de años, en lenguaje de hoy</h2>
          <p>La <b>Bhagavad Gita</b> («la canción de lo divino») es uno de los textos más leídos del mundo. En ella, <b>Sri Krishna</b> guía a Arjuna para actuar con propósito, sin quedar atrapado en el miedo ni en el resultado.</p>
          <p>Es parte del <b>Vedanta</b>, la tradición filosófica de la India que pregunta quiénes somos y cómo vivir bien. En Academia Arjuna la estudiamos <b>para aplicarla</b>: cada enseñanza termina en una práctica concreta para tu semana.</p>
          <p class="small text-muted mb-0">Academia Arjuna es un proyecto de <a href="https://www.krishnawest.com/" target="_blank" rel="noopener">Krishna West México</a>.</p>
        </div>
        <div class="col-lg-6 order-lg-1">
          <img src="plataforma/assets/img/inicio/caos-a-claridad.jpg" loading="lazy" class="img-fluid rounded-4 shadow" width="1448" height="1086" alt="Pensamientos enredados que se ordenan en una flecha de luz">
        </div>
      </div>
    </div>
  </section>

  <!-- 7. Equipo (igual que hoy) -->
  <section class="py-5">
    <div class="container py-4">
      <div class="text-center mb-5">
        <h2 class="fw-bold">Caminas en compañía</h2>
        <p class="text-muted">Personas reales sosteniendo el proceso contigo, no solo un curso grabado.</p>
      </div>
      <div class="row row-cols-1 row-cols-md-3 g-4">
        <?php foreach ([
          ['team-1-192.webp', 'Srivas', 'Facilitador de cursos y retos', 'Traduce enseñanzas clásicas en herramientas prácticas para sostener decisiones reales cuando hay presión en la vida diaria.'],
          ['team-2-192.webp', 'Nimai', 'Encuentros en vivo y soporte', 'Sostiene el proceso con claridad y ejecución: resuelve dudas, modera el foro y acompaña la práctica aplicada al día.'],
          ['team-3-192.webp', 'Krishna', 'Facilitador de encuentros en vivo', 'Co-guía los encuentros y ayuda a aterrizar la práctica diaria para convertir claridad en acciones posibles y sostenibles.'],
        ] as [$img, $nom, $rol, $tx]): ?>
          <div class="col">
            <div class="card h-100 border-0 shadow-sm text-center p-3"><div class="card-body">
              <img src="plataforma/digital-creative/img/<?= $img ?>" width="96" height="96" loading="lazy" alt="<?= $nom ?>" class="rounded-circle object-fit-cover mb-3" style="width:96px;height:96px;">
              <h3 class="h5 fw-bold mb-0"><?= $nom ?></h3>
              <p class="small fw-bold mb-2" style="color:#c96a00;"><?= $rol ?></p>
              <p class="small text-muted mb-0"><?= $tx ?></p>
            </div></div>
          </div>
        <?php endforeach; ?>
      </div>
    </div>
  </section>

  <!-- 8. Promueve y gana -->
  <section class="py-5">
    <div class="container">
      <div class="rounded-4 p-4 p-lg-5" style="background:linear-gradient(135deg,#2b1a00,#5a3b00);color:#fff;">
        <div class="row align-items-center g-4">
          <div class="col-lg-7">
            <span class="small fw-bold text-uppercase" style="color:#f6c500;letter-spacing:.08em;">¿Ya estudias la Gita?</span>
            <h2 class="fw-bold mt-2 text-white">Comparte Academia Arjuna</h2>
            <p class="mb-3" style="color:#f1e6cf;">Si estas enseñanzas te han ayudado, puedes compartirlas con más personas. En <b>Promueve y gana</b> encuentras tu enlace personal, mensajes listos para WhatsApp, imágenes y volantes con tu código QR.</p>
            <ul class="small mb-0" style="color:#f1e6cf;">
              <li>Kit de Promotor con materiales listos para compartir</li>
              <li>Comisión por las compras realizadas con tu enlace, según las condiciones del programa</li>
              <li>Encuentros y comunidad para seguir profundizando</li>
            </ul>
          </div>
          <div class="col-lg-5 text-lg-end">
            <a class="btn btn-lg fw-bold mb-2" style="background:#f6c500;color:#171717;" href="<?= $h($usuario ? $plataformaUrl . '/panel/dashboard.php?action=comisiones' : $registro) ?>">Conocer Promueve y gana <i class="bi bi-megaphone"></i></a>
            <div class="small" style="color:#f1e6cf;"><?= $usuario ? 'Está en Mi espacio.' : 'Crea tu Cuenta Arjuna o inicia sesión para conocer el programa.' ?></div>
          </div>
        </div>
      </div>
    </div>
  </section>

  <!-- 9. Preguntas frecuentes -->
  <section class="py-5" style="background:var(--pf-surface,#fafafa);">
    <div class="container" style="max-width:820px;">
      <h2 class="fw-bold text-center mb-4">Preguntas frecuentes</h2>
      <div class="accordion" id="prFaq">
        <?php foreach ($faq as $i => [$q, $a]): ?>
          <div class="accordion-item">
            <h3 class="accordion-header"><button class="accordion-button<?= $i ? ' collapsed' : '' ?>" type="button" data-bs-toggle="collapse" data-bs-target="#prFaq<?= $i ?>"><?= $h($q) ?></button></h3>
            <div id="prFaq<?= $i ?>" class="accordion-collapse collapse<?= $i ? '' : ' show' ?>" data-bs-parent="#prFaq"><div class="accordion-body"><?= $h($a) ?></div></div>
          </div>
        <?php endforeach; ?>
      </div>
    </div>
  </section>

  <!-- 10. Cierre -->
  <section class="py-5">
    <div class="container">
      <div class="p-5 rounded-4 text-center text-white" style="background:#000;">
        <img src="plataforma/assets/img/instrumento_logo_arjuna.png" width="177" height="74" alt="Arjuna" class="mb-3">
        <h2 class="fw-bold text-white">Tu siguiente paso empieza hoy</h2>
        <?php if ($usuario): ?>
        <p class="mb-4" style="opacity:.75;">Retoma tu práctica donde la dejaste.</p>
        <a class="btn btn-lg fw-bold" style="background:#f7931e;color:#1d1d1d;" href="<?= $h($plataformaUrl) ?>/panel/dashboard.php">Ir a Mi espacio</a>
        <?php else: ?>
        <p class="mb-4" style="opacity:.75;">Crea tu Cuenta Arjuna gratis y elige tu primera práctica.</p>
        <a class="btn btn-lg fw-bold" style="background:#f7931e;color:#1d1d1d;" href="<?= $h($registro) ?>">Empezar gratis</a>
        <?php endif; ?>
      </div>
    </div>
  </section>

  </main>
  <?php $navPrefijo = ''; include 'plataforma/content/footer.php'; ?>

  <script type="application/ld+json"><?= json_encode(['@context' => 'https://schema.org', '@type' => 'FAQPage', 'mainEntity' => array_map(fn($f) => ['@type' => 'Question', 'name' => $f[0], 'acceptedAnswer' => ['@type' => 'Answer', 'text' => $f[1]]], $faq)], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) ?></script>
  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.5/dist/js/bootstrap.bundle.min.js"></script>
  <script>
  (function () {
    // Selector de tono A/B (solo propuesta).
    document.querySelectorAll('[data-ver]').forEach(function (b) {
      b.addEventListener('click', function () {
        document.body.dataset.variante = b.dataset.ver;
        document.querySelectorAll('[data-ver]').forEach(function (x) {
          var on = x === b; x.classList.toggle('btn-light', on); x.classList.toggle('btn-outline-light', !on);
        });
      });
    });
    // Video: solo carga al pulsar play (no pesa en la portada).
    var caja = document.getElementById('prVideo');
    caja.querySelector('button').addEventListener('click', function () {
      var v = document.createElement('video');
      v.src = <?= json_encode($videoWeb, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) ?>; v.controls = true; v.autoplay = true; v.playsInline = true;
      caja.innerHTML = ''; caja.appendChild(v);
      var p = v.play(); if (p && p.catch) p.catch(function () {});
    });
  })();
  </script>
</body>
</html>
