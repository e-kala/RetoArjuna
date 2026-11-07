<?php
require_once __DIR__.'/../backend/quiz_dinamico.php';
$pfTipoQuiz=$pfTipoQuiz??'';$pfContenidoQuizId=(int)($pfContenidoQuizId??0);
// En leccion.php el Wizard se abre como panel dentro de la misma página (no
// modal) para que el reproductor de audio, si está sonando, se pueda seguir
// viendo y controlando al mismo tiempo — ver pf-wizard-panel más abajo. En
// curso/evento no hay audio que proteger, así que ahí sigue navegando normal.
$pfQuizModal=$pfQuizModal??false;
$pfQuizzesContenido=quiz_dinamico_de_contenido($conn,$pfTipoQuiz,$pfContenidoQuizId);
?>
<?php if($pfQuizzesContenido):?>
<div class="card border-0 shadow-sm p-3 mb-4" id="pfWizardTarjeta">
  <strong class="mb-2 d-block">🧭 Wizard de esta lección</strong>
  <?php foreach($pfQuizzesContenido as $pfQuiz):?>
    <div class="d-flex justify-content-between align-items-center gap-2 py-1">
      <div><?=htmlspecialchars($pfQuiz['titulo'])?><?php if($pfQuiz['descripcion']):?><div class="small text-muted"><?=htmlspecialchars(mb_strimwidth($pfQuiz['descripcion'],0,120,'…'))?></div><?php endif;?></div>
      <?php if($pfQuizModal):?>
        <button type="button" class="btn btn-sm btn-outline-primary flex-shrink-0 pf-wizard-abrir" data-wizard-url="?action=quiz_dinamico&id=<?=(int)$pfQuiz['id']?>">Comenzar →</button>
      <?php else:?>
        <a class="btn btn-sm btn-outline-primary flex-shrink-0" href="?action=quiz_dinamico&id=<?=(int)$pfQuiz['id']?>">Comenzar →</a>
      <?php endif;?>
    </div>
  <?php endforeach;?>
</div>
<?php endif;?>

<?php if($pfQuizModal && $pfQuizzesContenido):?>
<div id="pfWizardPanel" class="card border-0 shadow-sm p-3 p-md-4 mb-4 d-none">
  <div class="d-flex justify-content-between align-items-center mb-2">
    <strong>Wizard</strong>
    <button type="button" class="btn btn-sm btn-outline-secondary" id="pfWizardCerrar" aria-label="Cerrar Wizard">✕ Cerrar</button>
  </div>
  <div id="pfWizardPanelBody">
    <div class="text-center text-muted py-5"><div class="spinner-border spinner-border-sm me-2"></div>Cargando…</div>
  </div>
</div>
<style>
  #pfWizardPanelBody .container { margin-top: 0 !important; margin-bottom: 0 !important; max-width: none !important; }
</style>
<script>
document.addEventListener('DOMContentLoaded', function(){
  const panel = document.getElementById('pfWizardPanel');
  if (!panel) return;
  const cuerpo = document.getElementById('pfWizardPanelBody');
  const btnCerrar = document.getElementById('pfWizardCerrar');

  // Ancla el reproductor que esté sonando justo debajo del navbar mientras
  // el panel está abierto, para que se pueda pausar/buscar/cambiar velocidad
  // sin perder de vista el Wizard. Si no hay ningún audio sonando no se
  // ancla nada — el panel igual queda visible en su lugar normal del flujo.
  // El reproductor se vuelve position:fixed (ver leccion.php, no usa sticky
  // porque un ancestro tiene overflow:hidden) y por tanto sale del flujo del
  // documento — se deja un "hueco" del mismo alto en su lugar original para
  // que el resto del contenido no salte al anclar/desanclar.
  //
  // El anclaje solo se activa si el usuario ya hizo scroll hacia abajo más
  // allá de la posición original del reproductor (igual que haría
  // position:sticky): si está arriba en la página, en su lugar natural, el
  // reproductor NO se levanta por encima de ahí — eso es justo el defecto
  // reportado ("flota por encima de su div de origen" al hacer scroll hacia
  // arriba). anclarAudioActivo() decide QUÉ audio se podría anclar;
  // actualizarAnclaje() decide, por scroll, SI ya corresponde anclarlo.
  let huecoAnclaje = null;
  let audioCandidato = null; // el <audio> sonando, aunque aún no esté anclado por scroll

  function actualizarAnclaje(){
    if (!audioCandidato) return;
    // El anclaje visual solo tiene sentido mientras el panel del Wizard está
    // abierto (si está cerrado no hay nada que proteger de taparse). Si el
    // panel se cierra mientras el reproductor seguía anclado, se suelta aquí
    // mismo en vez de depender de que el usuario pause/reanude el audio.
    if (panel.classList.contains('d-none')) {
      if (audioCandidato.classList.contains('pf-audio-player-anclado')) {
        audioCandidato.classList.remove('pf-audio-player-anclado');
        audioCandidato.style.top = '';
        audioCandidato.style.left = '';
        audioCandidato.style.transform = '';
        audioCandidato.style.width = '';
        if (huecoAnclaje) { huecoAnclaje.remove(); huecoAnclaje = null; }
      }
      return;
    }
    const navbar = document.getElementById('navbar');
    const altoNavbar = navbar ? navbar.getBoundingClientRect().height : 0;
    const umbral = altoNavbar + 10;
    // huecoAnclaje marca el lugar original del reproductor incluso ya anclado;
    // si todavía no se ancló, el propio reproductor marca ese lugar.
    const referencia = huecoAnclaje || audioCandidato;
    const yaPaso = referencia.getBoundingClientRect().top <= umbral;
    if (yaPaso && !audioCandidato.classList.contains('pf-audio-player-anclado')) {
      const alto = audioCandidato.getBoundingClientRect().height;
      huecoAnclaje = document.createElement('div');
      huecoAnclaje.style.height = alto + 'px';
      audioCandidato.before(huecoAnclaje);
      audioCandidato.classList.add('pf-audio-player-anclado');
      audioCandidato.style.top = umbral + 'px';
    } else if (!yaPaso && audioCandidato.classList.contains('pf-audio-player-anclado')) {
      audioCandidato.classList.remove('pf-audio-player-anclado');
      audioCandidato.style.top = '';
      audioCandidato.style.left = '';
      audioCandidato.style.transform = '';
      audioCandidato.style.width = '';
      if (huecoAnclaje) { huecoAnclaje.remove(); huecoAnclaje = null; }
    }
  }

  function anclarAudioActivo(){
    // Una lección puede tener varios audios embebidos: hay que revisar TODOS
    // los <audio> y quedarse con el que esté sonando, no solo el primero del
    // DOM — querySelector() solo mira el primero, y si el usuario reproduce
    // un audio que no es el primero de la página, ese <audio> encontrado
    // seguía "paused" y nunca se anclaba nada (bug reportado: "le doy play y
    // ya no hace hover").
    const audioEl = Array.from(document.querySelectorAll('.pf-audio-player audio')).find(function (a) { return !a.paused; });
    const jugador = audioEl ? audioEl.closest('.pf-audio-player') : null;
    // Pausar NO debe soltar el anclaje — el reproductor debe seguir "sticky"
    // aunque esté en pausa (pedido explícito: "aunque esté en pausa debe
    // estar sticky"). Solo se reemplaza el candidato anclado cuando otro
    // audio DISTINTO empieza a sonar; si lo que pasó fue que el candidato
    // actual se pausó (jugador=null porque nada está sonando ya), se deja
    // tal cual estaba anclado.
    if (!jugador) { actualizarAnclaje(); return; }
    if (jugador === audioCandidato) { actualizarAnclaje(); return; }
    if (audioCandidato && audioCandidato.classList.contains('pf-audio-player-anclado')) {
      audioCandidato.classList.remove('pf-audio-player-anclado');
      audioCandidato.style.top = '';
      audioCandidato.style.left = '';
      audioCandidato.style.transform = '';
      audioCandidato.style.width = '';
      if (huecoAnclaje) { huecoAnclaje.remove(); huecoAnclaje = null; }
    }
    audioCandidato = jugador;
    actualizarAnclaje();
  }

  function soltarAudioAnclado(){
    if (audioCandidato) {
      audioCandidato.classList.remove('pf-audio-player-anclado');
      audioCandidato.style.top = '';
      audioCandidato.style.left = '';
      audioCandidato.style.transform = '';
      audioCandidato.style.width = '';
      audioCandidato = null;
    }
    if (huecoAnclaje) { huecoAnclaje.remove(); huecoAnclaje = null; }
  }

  async function cargarFragmento(url){
    cuerpo.innerHTML = '<div class="text-center text-muted py-5"><div class="spinner-border spinner-border-sm me-2"></div>Cargando…</div>';
    try {
      const separador = url.includes('?') ? '&' : '?';
      const res = await fetch(url + separador + 'embebido=1', { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
      const html = await res.text();
      cuerpo.innerHTML = html;
      // innerHTML no re-ejecuta <script> — el fragmento de quiz_dinamico.php
      // trae su propio <script> con la lógica del wizard, así que hay que
      // volver a crearlo como nodo nuevo para que el navegador lo corra.
      cuerpo.querySelectorAll('script').forEach(function (nodoViejo) {
        const nodoNuevo = document.createElement('script');
        if (nodoViejo.type) nodoNuevo.type = nodoViejo.type;
        nodoNuevo.text = nodoViejo.textContent;
        nodoViejo.replaceWith(nodoNuevo);
      });
      anclarAudioActivo();
    } catch (e) {
      cuerpo.innerHTML = '<p class="text-danger text-center py-5">No se pudo cargar el Wizard. Revisa tu conexión e intenta de nuevo.</p>';
    }
  }

  function abrirPanel(url){
    panel.classList.remove('d-none');
    panel.dataset.ultimoUrl = url;
    cargarFragmento(url);
    anclarAudioActivo();
    panel.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
  }

  function cerrarPanel(){
    panel.classList.add('d-none');
    cuerpo.innerHTML = '<div class="text-center text-muted py-5"><div class="spinner-border spinner-border-sm me-2"></div>Cargando…</div>';
    soltarAudioAnclado();
  }

  document.addEventListener('click', function (e) {
    const boton = e.target.closest('.pf-wizard-abrir');
    if (!boton) return;
    abrirPanel(boton.dataset.wizardUrl);
  });

  btnCerrar.addEventListener('click', cerrarPanel);

  // Disparado por el propio fragmento (quiz_dinamico.php) cuando necesita
  // "navegar" (iniciar, avanzar a resultado, reintentar) sin salir de la
  // página — ver ES_EMBEBIDO/irA() en quiz_dinamico.php. url=null significa
  // "recarga el mismo Wizard que ya estaba abierto" (caso de iniciar()).
  document.addEventListener('pf:wizard-recargar', function (e) {
    const url = (e.detail && e.detail.url) || panel.dataset.ultimoUrl;
    if (!url) return;
    panel.dataset.ultimoUrl = url;
    cargarFragmento(url);
  });

  // Se registra qué audio está sonando SIEMPRE, sin importar si el panel del
  // Wizard ya está abierto — si solo se hiciera caso cuando el panel ya
  // estaba abierto, dar play ANTES de abrir el Wizard dejaba audioCandidato
  // en null para siempre y el scroll nunca anclaba nada (bug reportado: "le
  // doy play y ya no hace hover"). actualizarAnclaje() es quien decide si el
  // anclaje visual corresponde mostrarse (ver guard de panel ahí mismo). El
  // evento 'pause' también pasa por aquí para detectar cuando un audio
  // DISTINTO al anclado empieza a sonar, pero anclarAudioActivo() ignora el
  // caso de que el propio candidato se pause (debe seguir "sticky" en pausa).
  document.addEventListener('play', anclarAudioActivo, true);
  document.addEventListener('pause', anclarAudioActivo, true);

  // El anclaje depende de la posición de scroll (ver actualizarAnclaje): solo
  // se activa una vez que el usuario ya pasó, hacia abajo, el lugar original
  // del reproductor — si vuelve a subir por encima de ese punto, se suelta.
  window.addEventListener('scroll', function(){ actualizarAnclaje(); }, { passive: true });
});
</script>
<?php endif;?>
