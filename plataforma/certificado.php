<?php
// Vista pública de verificación. Este archivo no emite certificados: reutiliza
// exclusivamente el registro creado por backend/certificados.php.
require_once __DIR__ . '/backend/conexion.php';
require_once __DIR__ . '/backend/certificados.php';
certificados_asegurar_esquema_archivo_externo($conn);

$codigo = trim((string) ($_GET['codigo'] ?? ''));
$cert = null;

if ($codigo !== '') {
    $stmt = $conn->prepare(
        "SELECT cert.codigo, cert.fecha_emision, cert.tipo, cert.nombre_certificado, cert.archivo_externo,
                u.username_cache, COALESCE(c.titulo, e.titulo) AS titulo
         FROM certificados cert
         LEFT JOIN cursos c ON c.id = cert.curso_id
         LEFT JOIN eventos e ON e.id = cert.evento_id
         JOIN usuarios_perfil u ON u.id = cert.usuario_id
         WHERE cert.codigo = ?
         LIMIT 1"
    );
    $stmt->bind_param('s', $codigo);
    $stmt->execute();
    $cert = $stmt->get_result()->fetch_assoc() ?: null;
    $stmt->close();
}

if (!$cert) {
    http_response_code(404);
}

// Certificado subido a mano por un admin (curso/evento de antes de la
// plataforma): se sirve el archivo real tal cual, sin pasar por la
// plantilla — no hay datos que imprimir porque el PDF/imagen ya es el
// certificado completo.
if ($cert && $cert['archivo_externo']) {
    $ruta = __DIR__ . '/' . $cert['archivo_externo'];
    if (is_file($ruta) && is_readable($ruta)) {
        $extension = strtolower(pathinfo($ruta, PATHINFO_EXTENSION));
        $mimes = ['pdf' => 'application/pdf', 'jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'];
        header('Content-Type: ' . ($mimes[$extension] ?? 'application/octet-stream'));
        header('Content-Length: ' . filesize($ruta));
        header('Content-Disposition: inline; filename="certificado-' . preg_replace('/[^A-Za-z0-9_-]/', '', $cert['codigo']) . '.' . $extension . '"');
        header('X-Content-Type-Options: nosniff');
        readfile($ruta);
        exit;
    }
    http_response_code(404);
    exit('El archivo del certificado no está disponible.');
}

$nombreMostrado = $cert
    ? trim((string) (($cert['nombre_certificado'] ?? '') ?: ($cert['username_cache'] ?? '')))
    : '';
$esEvento = $cert && ($cert['tipo'] ?? '') === 'evento';
$tituloPagina = $cert
    ? ($esEvento ? 'Reconocimiento de participación' : 'Certificado de finalización')
    : 'Certificado no encontrado';
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="robots" content="noindex, nofollow">
  <title><?= htmlspecialchars($tituloPagina, ENT_QUOTES) ?> · Academia Arjuna</title>
  <style>
    :root {
      --cert-ink: #111a31;
      --cert-gold: #b77d14;
      --cert-paper: rgb(251, 249, 244);
    }

    * { box-sizing: border-box; }
    html, body { min-height: 100%; }

    body {
      margin: 0;
      background: #ece8df;
      color: var(--cert-ink);
      font-family: "Segoe UI", Arial, sans-serif;
    }

    .cert-page {
      min-height: 100vh;
      display: grid;
      place-items: center;
      gap: 18px;
      padding: 28px;
    }

    .cert-actions {
      width: min(1120px, calc(100vw - 40px));
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 16px;
      color: #454950;
      font-size: .92rem;
    }

    .cert-actions p { margin: 0; }

    .cert-button {
      appearance: none;
      border: 1px solid #8f681c;
      border-radius: 999px;
      background: #171b24;
      color: #fff;
      cursor: pointer;
      font: inherit;
      font-weight: 700;
      padding: 11px 20px;
      white-space: nowrap;
    }

    .cert-button:hover { background: #2b303a; }
    .cert-button:focus-visible { outline: 3px solid rgba(183, 125, 20, .35); outline-offset: 3px; }

    /* El PNG se muestra completo, sin recorte, filtros ni transformación. Las
       firmas, logotipos, nombres y cargos permanecen en sus píxeles originales. */
    .certificate {
      container-type: inline-size;
      position: relative;
      width: min(1120px, calc(100vw - 40px));
      aspect-ratio: 1448 / 1086;
      overflow: hidden;
      background: var(--cert-paper);
      box-shadow: 0 24px 65px rgba(33, 26, 13, .16);
      print-color-adjust: exact;
      -webkit-print-color-adjust: exact;
    }

    .cert-template {
      position: absolute;
      inset: 0;
      width: 100%;
      height: 100%;
      display: block;
      object-fit: contain;
      pointer-events: none;
      user-select: none;
    }

    .cert-name {
      position: absolute;
      z-index: 1;
      top: 34.4%;
      right: 14.5%;
      left: 14.5%;
      height: 11.4%;
      display: grid;
      place-items: center;
      margin: 0;
      padding: 0 2%;
      color: var(--cert-ink);
      font-family: Georgia, "Times New Roman", serif;
      font-size: clamp(14px, 4.1cqw, 55px);
      font-weight: 400;
      line-height: 1.02;
      overflow-wrap: anywhere;
      text-align: center;
      text-wrap: balance;
    }

    /* Cubre solo el texto y la fecha fijos del ejemplo. Termina antes de la
       primera firma (aprox. 71.5% de la altura), que nunca se tapa ni altera. */
    .cert-content {
      position: absolute;
      z-index: 1;
      top: 50.6%;
      right: 12.5%;
      left: 12.5%;
      height: 20.2%;
      display: flex;
      flex-direction: column;
      align-items: center;
      justify-content: center;
      padding: 1.1% 3%;
      background: var(--cert-paper);
      color: var(--cert-ink);
      text-align: center;
    }

    .cert-copy {
      margin: 0;
      font-family: Georgia, "Times New Roman", serif;
      font-size: clamp(8px, 1.75cqw, 23px);
      line-height: 1.15;
    }

    .cert-title {
      max-width: 100%;
      margin: .45em auto .6em;
      color: var(--cert-gold);
      font-family: Georgia, "Times New Roman", serif;
      font-size: clamp(11px, 2.65cqw, 36px);
      font-weight: 400;
      line-height: 1.05;
      overflow-wrap: anywhere;
      text-wrap: balance;
    }

    .cert-meta {
      display: flex;
      align-items: center;
      justify-content: center;
      flex-wrap: wrap;
      gap: .35em 1.5em;
      color: #4e5360;
      font-size: clamp(7px, 1.05cqw, 14px);
      line-height: 1.25;
    }

    .cert-meta strong { color: var(--cert-ink); }

    .cert-code {
      border: 1px solid rgba(183, 125, 20, .42);
      border-radius: 999px;
      padding: .38em .9em;
      background: rgba(255, 253, 249, .92);
      letter-spacing: .035em;
    }

    .cert-not-found {
      width: min(680px, calc(100vw - 40px));
      min-height: 350px;
      display: grid;
      place-items: center;
      padding: 50px;
      border: 2px solid var(--cert-gold);
      background: #fffdf8;
      text-align: center;
      box-shadow: 0 18px 50px rgba(33, 26, 13, .12);
    }

    .cert-not-found h1 { font-family: Georgia, "Times New Roman", serif; font-size: 2rem; }
    .cert-not-found p { color: #666b75; }

    @media (max-width: 720px) {
      .cert-page { display: block; padding: 14px; }
      .cert-actions { width: 100%; align-items: flex-start; margin-bottom: 14px; }
      .cert-actions p { max-width: 52%; font-size: .8rem; }
      .certificate { width: 100%; }
      .cert-code { padding: .25em .65em; }
    }

    @page { size: A4 landscape; margin: 0; }

    @media print {
      html, body { width: 297mm; height: 210mm; background: #fff; }
      body { overflow: hidden; }
      .cert-page { min-height: 210mm; padding: 0; gap: 0; }
      .cert-actions { display: none !important; }
      .certificate {
        width: 280mm;
        height: 210mm;
        box-shadow: none;
      }
      .cert-not-found { width: 100%; }
    }
  </style>
</head>
<body>
  <main class="cert-page">
    <?php if ($cert): ?>
      <div class="cert-actions" aria-label="Acciones del certificado">
        <p>En la ventana de impresión elige <strong>Guardar como PDF</strong> y orientación horizontal.</p>
        <button type="button" class="cert-button" onclick="window.print()">Descargar / guardar PDF</button>
      </div>

      <article class="certificate" aria-label="<?= htmlspecialchars($tituloPagina, ENT_QUOTES) ?>">
        <img
          class="cert-template"
          src="assets/img/certificado-base-original.png"
          width="1448"
          height="1086"
          alt=""
          draggable="false"
        >
        <p class="cert-name"><?= htmlspecialchars($nombreMostrado, ENT_QUOTES) ?></p>
        <div class="cert-content">
          <p class="cert-copy"><?= $esEvento ? 'Por su participación en el evento' : 'Por haber completado el curso' ?></p>
          <h1 class="cert-title"><?= htmlspecialchars((string) $cert['titulo'], ENT_QUOTES) ?></h1>
          <div class="cert-meta">
            <span>Emitido el <strong><?= htmlspecialchars(date('d/m/Y', strtotime((string) $cert['fecha_emision'])), ENT_QUOTES) ?></strong></span>
            <span class="cert-code">Código de verificación: <strong><?= htmlspecialchars((string) $cert['codigo'], ENT_QUOTES) ?></strong></span>
          </div>
        </div>
      </article>
    <?php else: ?>
      <section class="cert-not-found">
        <div>
          <p>Academia Arjuna</p>
          <h1>Certificado no encontrado</h1>
          <p>Comprueba que el enlace y el código de verificación estén completos.</p>
        </div>
      </section>
    <?php endif; ?>
  </main>
</body>
</html>
