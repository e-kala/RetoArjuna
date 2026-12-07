<?php
// Ficha del Kit de promotor de UN curso, evento o producto (Mi espacio →
// Promueve y gana → Kit de promotor → Abrir kit). La incluye
// content/comisiones.php cuando llega ?kit=<id>&kit_tipo=<tipo> (sin
// kit_tipo = evento, como los enlaces viejos). $kitEvento es el contenido,
// sea del tipo que sea. Datos y reglas en backend/kit_promotor.php.
require_once __DIR__ . '/../../backend/kit_promotor.php';
kit_promotor_asegurar_esquema($conn);

$kitH = static fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$kitUrl = static fn(string $ruta) => preg_match('#^https?://#', $ruta) ? $ruta : rtrim(BASE_URL, '/') . '/' . ltrim($ruta, '/');
$kitEventoId = (int) $_GET['kit'];
$kitTipo = array_key_exists($_GET['kit_tipo'] ?? '', KIT_PROMOTOR_TIPOS) ? $_GET['kit_tipo'] : 'evento';
$kitTipoTxt = mb_strtolower(KIT_PROMOTOR_TIPOS[$kitTipo]);
$kitPromotor = comisiones_obtener_o_crear_promotor($conn, $usuarioPerfilId);
$kitEvento = kit_promotor_item($conn, $kitTipo, $kitEventoId);
?>
<?php if (empty($kitEmbebido)): ?><a href="dashboard.php?action=comisiones#kitPromotor" class="d-inline-block mb-3">&larr; Kit de promotor</a><?php endif; ?>
<?php if (($kitPromotor['estado'] ?? '') !== 'activo'): ?>
  <div class="alert alert-warning">Tu cuenta de promotor está bloqueada. Escríbenos si crees que es un error.</div>
<?php elseif (!$kitEvento): ?>
  <div class="alert alert-info">Este <?= $kitTipoTxt ?> ya no está disponible para promover (terminó, se ocultó o ya no da comisión).</div>
<?php else:
    $kitEnlace = kit_promotor_enlace($kitEvento, (string) $kitPromotor['codigo']);
    $kitVars = kit_promotor_variables($conn, $kitEvento, $kitEnlace);
    $kitMensajes = array_map(fn($m) => ['nombre' => (string) $m['nombre'], 'texto' => kit_promotor_render((string) $m['cuerpo'], $kitVars)], kit_promotor_mensajes($conn, $kitTipo, $kitEventoId));
    $kitImagenes = [];
    if (!empty($kitEvento['imagen_portada'])) $kitImagenes[] = ['titulo' => 'Portada', 'url' => $kitUrl((string) $kitEvento['imagen_portada'])];
    foreach (kit_promotor_archivos($conn, $kitTipo, $kitEventoId, 'imagen') as $a) $kitImagenes[] = ['titulo' => $a['titulo'] ?: 'Imagen', 'url' => $kitUrl($a['ruta'])];
    $kitDocumentos = kit_promotor_archivos($conn, $kitTipo, $kitEventoId, 'documento');
    $kitDocsGen = kit_promotor_docs($conn, $kitTipo, $kitEventoId, true); // documentos PDF armados por el admin
    $kitPct = rtrim(rtrim(number_format((float) $kitEvento['comision_pct'], 2), '0'), '.');
    // Piezas generadas en automático desde la landing, con QR del enlace personal.
    $kitInfo = kit_promotor_landing($conn, $kitEvento, $kitVars);
    $kitImgGenerada = $kitInfo['imagen'] !== '' ? $kitUrl($kitInfo['imagen']) : '';
?>
<script>
  // Datos del contenido abierto para los tutoriales guiados (content/_tutoriales.php): {contenido}, {comision}…
  window.PF_TUTORIAL_VARS = <?= json_encode(['contenido' => (string) $kitEvento['titulo'], 'comision' => $kitPct . '%', 'tipo' => mb_strtolower(KIT_PROMOTOR_TIPOS[$kitTipo]), 'enlace' => $kitEnlace], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
</script>
<div class="card border-0 shadow-sm mb-4" id="kitFicha" style="border-radius:16px;">
  <div class="card-body">
    <div class="d-flex gap-3 align-items-start mb-3">
      <img src="<?= $kitH($kitImagenes[0]['url'] ?? (rtrim(BASE_URL, '/') . '/../banner.png')) ?>" alt="" class="rounded" style="width:100px;height:100px;object-fit:cover;flex:none;">
      <div>
        <span class="badge rounded-pill" id="kitComision" style="background:#e8f6ee;color:#1e7a46;">Comisión <?= $kitPct ?>%</span> <span class="badge rounded-pill bg-light text-dark border"><?= KIT_PROMOTOR_TIPOS[$kitTipo] ?></span>
        <h2 class="h5 fw-bold mt-1 mb-1"><?= $kitH($kitEvento['titulo']) ?></h2>
        <div class="small text-muted"><?= $kitH(implode(' · ', array_unique(array_filter([$kitVars['{dias}'], $kitVars['{fechas}'], $kitVars['{hora}'], $kitVars['{lecciones}'], $kitVars['{duracion}'], $kitVars['{modalidad}'], $kitTipo === 'producto' ? $kitVars['{precio}'] : ''])))) ?></div>
        <div class="small">Comisión de referencia: <strong><?= $kitPct ?>%</strong> de cada venta con tu enlace</div>
      </div>
    </div>

    <div class="fw-semibold small mb-1">Mi enlace de promoción</div>
    <div class="small text-muted text-break mb-2" id="kitEnlace"><?= $kitH($kitEnlace) ?></div>
    <button type="button" class="btn btn-dark w-100 rounded-pill mb-4" id="kitCopiarEnlace"><i class="bi bi-copy"></i> Copiar mi enlace</button>

    <ul class="nav nav-pills nav-fill flex-nowrap mb-3 bg-light rounded-pill p-1" role="tablist">
      <li class="nav-item" role="presentation"><button class="nav-link active rounded-pill" data-bs-toggle="pill" data-bs-target="#kitTabWhatsapp" type="button" role="tab">WhatsApp</button></li>
      <li class="nav-item" role="presentation"><button class="nav-link rounded-pill" data-bs-toggle="pill" data-bs-target="#kitTabImagenes" type="button" role="tab">Imágenes <span class="badge bg-secondary"><?= count($kitImagenes) + 3 ?></span></button></li>
      <li class="nav-item" role="presentation"><button class="nav-link rounded-pill" data-bs-toggle="pill" data-bs-target="#kitTabDocumentos" type="button" role="tab">Documentos <span class="badge bg-secondary"><?= count($kitDocumentos) + count($kitDocsGen) + 1 ?></span></button></li>
    </ul>
    <style>#kitFicha .nav-pills .nav-link{color:#333;white-space:nowrap}@media (max-width:575px){#kitFicha .nav-pills .nav-link{padding:.4rem .5rem;font-size:.85rem}}#kitFicha .nav-pills .nav-link.active{background:#fff;color:#111;font-weight:600;box-shadow:0 1px 3px rgba(0,0,0,.12)}</style>

    <div class="tab-content">
      <div class="tab-pane fade show active" id="kitTabWhatsapp" role="tabpanel">
        <label class="form-label small fw-semibold" for="kitTipoMensaje">Elige el tipo de mensaje</label>
        <select class="form-select mb-3" id="kitTipoMensaje">
          <?php foreach ($kitMensajes as $i => $m): ?><option value="<?= $i ?>"><?= ($i + 1) . '. ' . $kitH($m['nombre']) ?></option><?php endforeach; ?>
        </select>
        <label class="form-label small fw-semibold" for="kitSaludo">Saludo personal opcional</label>
        <input type="text" class="form-control mb-3" id="kitSaludo" maxlength="300" placeholder="Ej. Hola, te comparto esta invitación…">
        <div class="small text-muted text-uppercase mb-1" style="letter-spacing:.03em;">Vista previa · Formato WhatsApp</div>
        <div id="kitVistaPrevia" class="rounded p-3 mb-3" style="background:#e7fbe4;color:#111;white-space:pre-wrap;word-break:break-word;"></div>
        <div class="d-flex flex-wrap gap-2">
          <a id="kitEnviarWhatsapp" href="#" target="_blank" rel="noopener" class="btn rounded-pill flex-grow-1" style="background:#25d366;color:#fff;"><i class="bi bi-whatsapp"></i> Enviar por WhatsApp</a>
          <button type="button" class="btn btn-outline-dark rounded-pill" id="kitCopiarMensaje"><i class="bi bi-copy"></i> Copiar mensaje</button>
        </div>
        <p class="small text-muted mt-2 mb-0">Para un <strong>estado de WhatsApp</strong>: copia el mensaje y pégalo en tu estado (o junto con una imagen de la pestaña Imágenes).</p>
      </div>

      <div class="tab-pane fade" id="kitTabImagenes" role="tabpanel">
        <div class="small fw-semibold mb-1">✨ Generadas para ti, con tu QR</div>
        <p class="small text-muted mb-2">Hechas en automático con la información <?= $kitInfo['hay_landing'] ? 'de la landing' : 'del ' . $kitTipoTxt ?>. El QR lleva a tu enlace personal: lo que se compre por ahí te genera comisión.</p>
        <div class="row g-3 mb-4" id="kitGeneradas">
          <?php foreach ([['historia', 'Historia / estado (1080×1920)', '9/16'], ['post', 'Post cuadrado (1080×1080)', '1/1'], ['qr', 'Solo tu QR (PNG)', '1/1']] as [$gid, $gtit, $gratio]): ?>
            <div class="col-6 col-md-4">
              <div class="border rounded p-2 h-100 d-flex flex-column" id="kitPieza<?= ucfirst($gid) ?>" style="border-color:#f6c500 !important;">
                <canvas class="w-100 rounded mb-2 bg-light pf-kit-canvas" data-pieza="<?= $gid ?>" style="aspect-ratio:<?= $gratio ?>;"></canvas>
                <div class="small mb-2"><?= $gtit ?></div>
                <div class="d-flex gap-1 mt-auto">
                  <button type="button" class="btn btn-sm btn-dark flex-grow-1 pf-kit-gen-descargar" data-pieza="<?= $gid ?>"><i class="bi bi-download"></i> Descargar</button>
                  <button type="button" class="btn btn-sm btn-outline-success d-none pf-kit-gen-compartir" data-pieza="<?= $gid ?>" title="Compartir con el mensaje elegido"><i class="bi bi-share"></i></button>
                </div>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
        <?php if ($kitImagenes): ?><div class="small fw-semibold mb-2">Imágenes del <?= $kitTipoTxt ?></div><?php endif; ?>
        <div class="row g-3">
          <?php foreach ($kitImagenes as $img): ?>
            <div class="col-6 col-md-4">
              <div class="border rounded p-2 h-100 d-flex flex-column">
                <img src="<?= $kitH($img['url']) ?>" alt="<?= $kitH($img['titulo']) ?>" class="img-fluid rounded mb-2" style="aspect-ratio:1;object-fit:cover;">
                <div class="small mb-2 text-truncate" title="<?= $kitH($img['titulo']) ?>"><?= $kitH($img['titulo']) ?></div>
                <div class="d-flex gap-1 mt-auto">
                  <a href="<?= $kitH($img['url']) ?>" download class="btn btn-sm btn-outline-dark flex-grow-1"><i class="bi bi-download"></i> Descargar</a>
                  <button type="button" class="btn btn-sm btn-outline-success d-none pf-kit-compartir-img" data-url="<?= $kitH($img['url']) ?>" title="Compartir imagen con mensaje"><i class="bi bi-share"></i></button>
                </div>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
      </div>

      <div class="tab-pane fade" id="kitTabDocumentos" role="tabpanel">
        <ul class="list-group">
          <li class="list-group-item d-flex justify-content-between align-items-center gap-2" id="kitVolante" style="background:#fffbea;">
            <span class="small">✨ <strong>Volante con tu QR</strong> <span class="text-muted">(PDF, generado <?= $kitInfo['hay_landing'] ? 'desde la landing' : 'con los datos del ' . $kitTipoTxt ?>)</span></span>
            <a href="kit_volante.php?tipo=<?= $kitTipo ?>&amp;id=<?= $kitEventoId ?>" target="_blank" class="btn btn-sm btn-dark flex-none"><i class="bi bi-file-earmark-pdf"></i> Abrir y guardar PDF</a>
          </li>
          <?php foreach ($kitDocsGen as $dg): ?>
            <li class="list-group-item d-flex justify-content-between align-items-center gap-2" style="background:#fffbea;">
              <span class="small">📘 <strong><?= $kitH(kit_promotor_render((string) $dg['titulo'], $kitVars)) ?></strong> <span class="text-muted">(PDF con tu QR)</span></span>
              <a href="kit_documento.php?doc=<?= (int) $dg['id'] ?>" target="_blank" class="btn btn-sm btn-dark flex-none"><i class="bi bi-file-earmark-pdf"></i> Abrir y guardar PDF</a>
            </li>
          <?php endforeach; ?>
          <?php foreach ($kitDocumentos as $d): $du = $kitUrl($d['ruta']); ?>
            <li class="list-group-item d-flex justify-content-between align-items-center gap-2">
              <span class="small text-truncate">📄 <?= $kitH($d['titulo'] ?: basename($d['ruta'])) ?> <span class="text-muted">(<?= strtoupper(pathinfo($d['ruta'], PATHINFO_EXTENSION)) ?>)</span></span>
              <span class="d-flex gap-1 flex-none">
                <a href="<?= $kitH($du) ?>" target="_blank" class="btn btn-sm btn-outline-secondary">Ver</a>
                <a href="<?= $kitH($du) ?>" download class="btn btn-sm btn-outline-dark"><i class="bi bi-download"></i> Descargar</a>
              </span>
            </li>
          <?php endforeach; ?>
        </ul>
      </div>
    </div>
  </div>
</div>
<script type="application/json" id="kitDatos"><?= json_encode(['mensajes' => $kitMensajes, 'enlace' => $kitEnlace, 'pieza' => [
    'titular' => $kitInfo['titular'], 'puntos' => array_slice($kitInfo['puntos'], 0, 3), 'imagen' => $kitImgGenerada,
    'chip' => kit_promotor_piezas_textos($kitTipo, $kitVars)['chip'], 'linea' => kit_promotor_piezas_textos($kitTipo, $kitVars)['linea'],
    'llamado' => $kitTipo === 'producto' ? 'Escanea y pídelo' : 'Escanea e inscríbete',
    'invita' => (string) (current_user()['username'] ?? ''), 'slug' => (string) $kitEvento['slug'],
]], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
<script src="https://cdn.jsdelivr.net/npm/qrcode-generator@1.4.4/qrcode.js"></script>
<script src="<?= $kitH(rtrim(BASE_URL, '/')) ?>/assets/kit_promotor_piezas.js?v=1"></script>
<script>
(function () {
  var datos = JSON.parse(document.getElementById('kitDatos').textContent);
  var sel = document.getElementById('kitTipoMensaje'), saludo = document.getElementById('kitSaludo');
  var vista = document.getElementById('kitVistaPrevia'), wa = document.getElementById('kitEnviarWhatsapp');
  function texto() {
    var m = datos.mensajes[+sel.value] || { texto: '' }, s = saludo.value.trim();
    return (s ? s + '\n\n' : '') + m.texto;
  }
  function esc(t) { return t.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;'); }
  function pintar() {
    var t = texto();
    // Mismo formato que WhatsApp: *negritas* y _cursivas_.
    vista.innerHTML = esc(t).replace(/\*([^*\n]+)\*/g, '<strong>$1</strong>').replace(/(^|\s)_([^_\n]+)_/g, '$1<em>$2</em>');
    // api.whatsapp.com y no wa.me: la redirección de wa.me cambia los emojis
    // por «�» (verificado: 🙌 llega como %EF%BF%BD) y en escritorio se pierde el formato.
    wa.href = 'https://api.whatsapp.com/send?text=' + encodeURIComponent(t);
  }
  function avisar(msg, ok) {
    if (window.jQuery && jQuery.notify) jQuery.notify(msg, { className: ok ? 'success' : 'error', position: 'top center', autoHideDelay: 2500 });
  }
  function copiar(t, boton, etiqueta) {
    navigator.clipboard.writeText(t).then(function () {
      var orig = boton.innerHTML; boton.innerHTML = '<i class="bi bi-check2"></i> ' + etiqueta;
      setTimeout(function () { boton.innerHTML = orig; }, 1600);
    }).catch(function () { avisar('No se pudo copiar; selecciona el texto y cópialo a mano.', false); });
  }
  sel.addEventListener('change', pintar);
  saludo.addEventListener('input', pintar);
  document.getElementById('kitCopiarEnlace').addEventListener('click', function () { copiar(datos.enlace, this, 'Enlace copiado'); });
  document.getElementById('kitCopiarMensaje').addEventListener('click', function () { copiar(texto(), this, 'Copiado'); });
  pintar();

  // En celulares con Web Share de archivos: compartir la imagen + el mensaje elegido.
  if (navigator.canShare) {
    document.querySelectorAll('.pf-kit-compartir-img').forEach(function (b) {
      b.classList.remove('d-none');
      b.addEventListener('click', function () {
        fetch(b.dataset.url).then(function (r) { return r.blob(); }).then(function (blob) {
          var archivo = new File([blob], 'imagen.' + ((blob.type.split('/')[1] || 'jpg').replace('jpeg', 'jpg')), { type: blob.type });
          var datosShare = { files: [archivo], text: texto() };
          if (!navigator.canShare(datosShare)) throw new Error('no-share');
          return navigator.share(datosShare);
        }).catch(function (e) {
          if (e && e.name === 'AbortError') return;
          avisar('Tu dispositivo no permite compartir la imagen directo; descárgala y compártela.', false);
        });
      });
    });
  }
})();
</script>
<?php endif; ?>
