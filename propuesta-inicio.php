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
$videoWeb = 'plataforma/assets/video/arjuna-presentacion-720.mp4?v=5';
$videoHd = 'plataforma/assets/video/arjuna-presentacion-1080.mp4?v=5';
$videoPoster = 'plataforma/assets/video/arjuna-presentacion-poster.jpg?v=2';
// Estado para los CTA adaptativos (copy V3): visitante, con sesión sin
// experiencia iniciada, o con experiencia en curso (inscripción a un curso o
// evento, progreso registrado o membresía activa).
$tieneExperiencia = false;
if ($usuario) {
    $uid = (int) $usuario['id'];
    $stmt = $conn->prepare('SELECT (EXISTS(SELECT 1 FROM curso_inscripciones WHERE usuario_id = ?) OR EXISTS(SELECT 1 FROM evento_inscripciones WHERE usuario_id = ?) OR EXISTS(SELECT 1 FROM progreso WHERE usuario_id = ?)) AS hay');
    $stmt->bind_param('iii', $uid, $uid, $uid);
    $stmt->execute();
    $tieneExperiencia = $esMiembro || (bool) ($stmt->get_result()->fetch_assoc()['hay'] ?? false);
    $stmt->close();
}
$ingreso = $plataformaUrl . '/index.php?action=ingreso';
$miEspacio = $plataformaUrl . '/panel/dashboard.php';
// CTA principal (Hero y cierre usan la misma lógica).
if (!$usuario) {
    $ctaPrincipal = ['Crear mi cuenta', $registro];
} elseif ($tieneExperiencia) {
    $ctaPrincipal = ['Continuar mi proceso', $miEspacio];
} else {
    $ctaPrincipal = ['Elegir mi punto de partida', '#elige-tu-camino'];
}
$faq = [
    ['¿Qué es Academia Arjuna?', 'Es un espacio educativo para aprender y practicar las enseñanzas de la Bhagavad-gita y compartir tus experiencias al aplicarlas en tu vida cotidiana.'],
    ['¿Necesito conocer la Bhagavad-gita?', 'No. Puedes comenzar desde cero, con lenguaje claro y situaciones cotidianas.'],
    ['¿Qué es el Reto Arjuna?', 'Reto Arjuna: un encuentro con tu mejor versión. En su modalidad online es un recorrido guiado de 9 días para reconocerla y hacerla más presente en tu vida diaria.'],
    ['¿Cómo puedo empezar?', 'Crea tu cuenta gratis o inicia sesión si ya tienes una. En Mi espacio puedes elegir tu punto de partida o continuar las experiencias en las que ya participas.'],
    ['¿Cuánto cuesta?', 'Crear tu cuenta es gratis. Consulta la información de cada curso, encuentro o membresía para conocer su precio o aportación, cuando corresponda, y lo que incluye.'],
    ['¿Es en línea o presencial?', 'Academia Arjuna reúne experiencias educativas en línea y presenciales. Actualmente puedes participar en cursos a tu ritmo y encuentros en línea; estamos preparando actividades presenciales en distintas localidades. Consulta la modalidad, las fechas y la sede, cuando corresponda, en la información de cada actividad.'],
    ['¿Quién facilita las experiencias?', 'Srivas, Krishna y Nimai forman parte del equipo de facilitadores de Academia Arjuna.'],
    ['¿Qué tipo de espacio es Academia Arjuna?', 'Es un espacio para estudiar, reflexionar y practicar ideas de la Bhagavad-gita en la vida diaria, abierto a personas con distintos intereses y experiencias.'],
    ['¿Puedo participar independientemente de mis creencias?', 'Sí. Academia Arjuna está abierta a personas con distintas creencias. Te invitamos a conocer y practicar las enseñanzas de Krishna en la Bhagavad-gita, sin importar tu afiliación religiosa y sin necesidad de pertenecer a una religión determinada.'],
    ['¿Qué es la Membresía Camino Arjuna?', 'Es una opción para dar continuidad a tu práctica en comunidad, compartir experiencias y participar en encuentros con acompañamiento. Conoce sus condiciones y lo que incluye en la sección de la membresía.'],
];
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
  <?php seo_render_meta([
    'titulo' => $propuestaComoPortada ? 'Academia Arjuna · antes Reto Arjuna | Bhagavad-gita para tu vida diaria' : 'Propuesta de portada — Academia Arjuna',
    'descripcion' => $propuestaComoPortada ? 'Academia Arjuna: cursos online a tu ritmo, encuentros en vivo y comunidad para aprender y practicar las enseñanzas de la Bhagavad-gita en tu vida diaria.' : 'Propuesta interna de portada para Academia Arjuna.',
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
          <h1 class="fw-bold mb-3 pr-solo-a" style="font-size:clamp(2rem,4.5vw,3.2rem);line-height:1.1;">La sabiduría de la <span style="color:#c96a00;">Bhagavad-gita</span>, aplicada a tu vida diaria</h1>
          <h1 class="fw-bold mb-3 pr-solo-b" style="font-size:clamp(2rem,4.5vw,3.2rem);line-height:1.1;">Claridad para decidir y avanzar, incluso cuando todo pesa</h1>
          <p class="lead mb-2">Cursos online a tu ritmo, encuentros online en vivo y una comunidad que te acompaña en los procesos de transformación que elijas o tengas que experimentar.</p>
          <p class="text-muted mb-4">Empieza desde tu momento actual y avanza a tu ritmo.</p>
          <div class="d-flex flex-wrap gap-2">
            <a class="btn btn-lg fw-bold" style="background:#f7931e;color:#1d1d1d;" href="<?= $h($ctaPrincipal[1]) ?>"><?= $h($ctaPrincipal[0]) ?> <i class="bi bi-arrow-right"></i></a>
            <?php if (!$usuario): ?>
              <a class="btn btn-lg btn-outline-dark" href="<?= $h($ingreso) ?>">Iniciar sesión</a>
            <?php elseif ($tieneExperiencia): ?>
              <a class="btn btn-lg btn-outline-dark" href="#elige-tu-camino">Explorar experiencias</a>
            <?php else: ?>
              <a class="btn btn-lg btn-outline-dark" href="<?= $h($miEspacio) ?>">Ir a Mi espacio</a>
            <?php endif; ?>
          </div>
          <a class="d-inline-flex align-items-center gap-1 mt-3 fw-bold text-dark" href="#que-es"><i class="bi bi-play-circle"></i> Conocer Academia Arjuna (1 min)</a>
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
          <span class="small fw-bold text-uppercase" style="color:#c96a00;letter-spacing:.08em;">¿Qué es Academia Arjuna?</span>
          <h2 class="fw-bold mt-2 mb-3">Una academia para vivir con más claridad</h2>
          <p><b>Academia Arjuna</b> es un espacio educativo para aprender y practicar las enseñanzas de la <b>Bhagavad-gita</b> y compartir tus experiencias en situaciones reales de decisiones, trabajo, relaciones y propósito.</p>
          <p>La Bhagavad-gita es el diálogo donde <b>Arjuna</b> recibe orientación de <b>Krishna</b> sobre cómo actuar con claridad, responsabilidad e integridad, después de quedar paralizado ante una situación que le exigía actuar de una manera profundamente difícil y desagradable para él.</p>
          <ul class="list-unstyled small mb-0">
            <li class="mb-2"><i class="bi bi-check-circle-fill me-2" style="color:#1e7d3c;"></i>Cursos a tu ritmo</li>
            <li><i class="bi bi-check-circle-fill me-2" style="color:#1e7d3c;"></i>Encuentros y acompañamiento</li>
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
          ['bi-signpost-split', 'Claridad para decidir', 'Aprende a ordenar tus prioridades y reconocer qué paso dar.'],
          ['bi-wind', 'Calma bajo presión', 'Entrena para responder en vez de reaccionar cuando todo se complica.'],
          ['bi-hand-index-thumb', 'Responsabilidad en acción', 'Aprende a reconocer qué está y qué no está en tus manos y actúa en consecuencia.'],
          ['bi-shield-check', 'Integridad cotidiana', 'Actúa con mayor coherencia respecto a lo que realmente valoras.'],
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
        <h2 class="fw-bold mt-2">Paso a paso, a tu ritmo</h2>
      </div>
      <?php
        // Visitante: empieza por crear la cuenta; con sesión, por Mi espacio.
        $pasos = [];
        if (!$usuario) $pasos[] = ['Crea tu cuenta', 'Es gratis.'];
        $pasos[] = ['Entra a Mi espacio', 'Consulta tus cursos y encuentros, tus materiales y tu avance.'];
        $pasos[] = ['Elige tu punto de partida', 'Participa en el próximo Reto Arjuna, elige un curso a tu ritmo o conoce las opciones de comunidad.'];
        $pasos[] = ['Aprende, practica y comparte', 'Lleva las enseñanzas a situaciones reales de tu vida y comparte tus experiencias en los foros y encuentros de las actividades en las que participes.'];
      ?>
      <div class="row row-cols-1 row-cols-md-2 row-cols-lg-<?= count($pasos) ?> g-4 text-center">
        <?php foreach ($pasos as $k => [$tt, $tx]): $n = $k + 1; ?>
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
          <p class="pf-path-label">Modalidad online · 9 días</p>
          <h3>Reto Arjuna: un encuentro con tu mejor versión</h3>
          <p>9 días para reconocerla y hacerla más presente en tu vida diaria.</p>
          <span class="pf-path-link">Conocer el próximo Reto Arjuna <i class="bi bi-arrow-right"></i></span>
        </a>
        <a class="pf-path-card" href="<?= $h($plataformaUrl) ?>/index.php?action=cursos">
          <span class="pf-path-number" aria-hidden="true" data-n="02"></span><i class="bi bi-journal-bookmark pf-path-icon"></i>
          <p class="pf-path-label">A tu propio ritmo</p>
          <h3>Cursos a tu ritmo</h3>
          <p>Aprende y practica las enseñanzas de la Bhagavad-gita a través de lecciones y ejercicios que puedes integrar en tu vida cotidiana.</p>
          <span class="pf-path-link">Explorar los cursos <i class="bi bi-arrow-right"></i></span>
        </a>
        <?php /* Copy V3: las tres rutas son informativas y visibles también sin sesión. */ ?>
        <a class="pf-path-card" href="<?= $h($esMiembro ? $plataformaUrl . '/panel/dashboard.php?action=membresia' : $plataformaUrl . '/index.php?action=membresia') ?>">
          <span class="pf-path-number" aria-hidden="true" data-n="03"></span><i class="bi bi-people pf-path-icon"></i>
          <p class="pf-path-label">Constancia y acompañamiento</p>
          <h3>Caminar en comunidad</h3>
          <p>Comparte experiencias, participa en encuentros y encuentra acompañamiento para dar continuidad a tu práctica.</p>
          <span class="pf-path-link"><?= $esMiembro ? 'Ir a mi Membresía Camino Arjuna' : 'Conocer Membresía Camino Arjuna' ?> <i class="bi bi-arrow-right"></i></span>
        </a>
      </div>
    </div>
  </section>

  <!-- 6. De dónde viene -->
  <section class="py-5" style="background:#fffaf0;border-top:1px solid #f1e6cf;border-bottom:1px solid #f1e6cf;">
    <div class="container py-lg-3">
      <div class="row align-items-center g-4 g-lg-5">
        <div class="col-lg-6 order-lg-2">
          <span class="small fw-bold text-uppercase" style="color:#c96a00;letter-spacing:.08em;">¿De dónde viene?</span>
          <h2 class="fw-bold mt-2 mb-3">Una sabiduría y práctica antigua, en lenguaje de hoy</h2>
          <p>La <b>Bhagavad-gita</b> es un clásico de la tradición filosófica de la India. En ella, <b>Krishna</b> aborda preguntas que siguen siendo relevantes: quiénes somos, qué orienta nuestras decisiones y cómo actuar ante las circunstancias de la vida.</p>
          <p class="mb-0">En Academia Arjuna estudiamos sus enseñanzas <b>para llevarlas a la práctica</b>, con un lenguaje accesible a personas de distintos trasfondos.</p>
        </div>
        <div class="col-lg-6 order-lg-1">
          <img src="plataforma/assets/img/inicio/caos-a-claridad.jpg" loading="lazy" class="img-fluid rounded-4 shadow" width="1448" height="1086" alt="Pensamientos enredados que se ordenan en una flecha de luz">
        </div>
      </div>
    </div>
  </section>

  <!-- 7. Equipo e institución -->
  <section class="py-5">
    <div class="container py-4">
      <div class="text-center mb-5">
        <h2 class="fw-bold">No caminas solo</h2>
        <p class="text-muted">Conoce a los cofundadores de Academia Arjuna.</p>
      </div>
      <div class="row row-cols-1 row-cols-sm-2 row-cols-lg-4 g-4">
        <?php foreach ([
          ['team-1-192.webp', 'Srivas', 'Cofundador, Director general y Facilitador'],
          ['team-3-192.webp', 'Krishna', 'Cofundador y Facilitador'],
          ['team-2-192.webp', 'Nimai', 'Cofundador y Facilitador'],
          ['team-4-192.webp', 'Eka', 'Cofundador · Desarrollo web'],
        ] as [$img, $nom, $rol]): ?>
          <div class="col">
            <div class="card h-100 border-0 shadow-sm text-center p-3"><div class="card-body">
              <?php if ($img): ?>
                <img src="plataforma/digital-creative/img/<?= $img ?>" width="96" height="96" loading="lazy" alt="<?= $nom ?>" class="rounded-circle object-fit-cover mb-3" style="width:96px;height:96px;">
              <?php else: ?>
                <span class="d-inline-flex align-items-center justify-content-center rounded-circle fw-bold fs-2 mb-3" style="width:96px;height:96px;background:#f6c500;color:#171717;" aria-hidden="true"><?= mb_substr($nom, 0, 1) ?></span>
              <?php endif; ?>
              <h3 class="h5 fw-bold mb-1"><?= $nom ?></h3>
              <p class="small fw-bold mb-0" style="color:#c96a00;"><?= $rol ?></p>
            </div></div>
          </div>
        <?php endforeach; ?>
      </div>
      <div class="text-center mx-auto mt-5" style="max-width:760px;">
        <h3 class="h5 fw-bold"><a href="https://www.krishnawest.com/" target="_blank" rel="noopener" class="text-dark">Krishna West México</a></h3>
        <p class="text-muted mb-0">Academia Arjuna es una iniciativa educativa de Krishna West México. Compartimos las enseñanzas de Krishna y la práctica del servicio amoroso a Dios, siguiendo la tradición transmitida por Srila Prabhupada, de una manera cercana a nuestra cultura y fiel a sus principios.</p>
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
        <h2 class="fw-bold text-white">Tu siguiente paso puede empezar hoy</h2>
        <p class="mb-4" style="opacity:.75;">Elige la forma de aprender, practicar y compartir que mejor se ajuste a tu momento.</p>
        <a class="btn btn-lg fw-bold" style="background:#f7931e;color:#1d1d1d;" href="<?= $h($ctaPrincipal[1]) ?>"><?= $h($ctaPrincipal[0]) ?></a>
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
