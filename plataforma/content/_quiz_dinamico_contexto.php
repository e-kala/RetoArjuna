<?php
require_once __DIR__.'/../backend/quiz_dinamico.php';
$pfTipoQuiz=$pfTipoQuiz??'';$pfContenidoQuizId=(int)($pfContenidoQuizId??0);
// En leccion.php el Wizard se abre como panel dentro de la misma página (no
// modal) para que el reproductor de audio, si está sonando, se pueda seguir
// viendo y controlando al mismo tiempo — el anclaje/fijado del reproductor
// vive en leccion.php (independiente del Wizard, ver pf-audio-fijar-toggle),
// este archivo solo abre/cierra el panel y carga su contenido. En
// curso/evento no hay audio que proteger, así que ahí sigue navegando normal.
$pfQuizModal=$pfQuizModal??false;
$pfQuizzesContenido=quiz_dinamico_de_contenido($conn,$pfTipoQuiz,$pfContenidoQuizId);
// Wizards sustituidos en esta lección que la persona dejó a medias: los
// puede terminar en su versión (3a Actualización, backend/wizard_ubicaciones.php).
$pfQuizzesSustituidos=[];
if($pfTipoQuiz==='leccion'&&!empty($_SESSION['usuario_perfil_id'])){
  require_once __DIR__.'/../backend/wizard_ubicaciones.php';
  $pfQuizzesSustituidos=wizard_sustituidos_en_curso($conn,$pfContenidoQuizId,(int)$_SESSION['usuario_perfil_id']);
  foreach($pfQuizzesSustituidos as &$pfQs){$pfQs['sustituido']=true;}unset($pfQs);
  $pfQuizzesContenido=array_merge($pfQuizzesContenido,$pfQuizzesSustituidos);
}
// Cadena por cambio: «Abrir lección y continuar» llega con ?cambio= y
// &abrir_wizard=1; el cambio viaja al Wizard y el panel se abre solo.
$pfCambioCtx=null;
if($pfTipoQuiz==='leccion'&&!empty($_SESSION['usuario_perfil_id'])&&(int)($_GET['cambio']??0)>0){
  $pfCambioCtx=quiz_dinamico_cambio_propio($conn,(int)$_SESSION['usuario_perfil_id'],(int)$_GET['cambio']);
}
$pfSufijoCambio=$pfCambioCtx?'&cambio='.(int)$pfCambioCtx['id']:'';
?>
<?php if($pfQuizzesContenido):?>
<div class="card border-0 shadow-sm p-3 mb-4" id="pfWizardTarjeta">
  <div class="d-flex justify-content-between align-items-baseline gap-2 mb-2"><strong>🧭 Wizard de esta lección</strong><a class="small text-muted" href="?action=tutorial_wizard">¿Cómo funciona?</a></div>
  <?php if($pfCambioCtx):?><div class="small mb-2"><span class="badge text-bg-warning-subtle border text-dark fw-normal">Cambio · <?=htmlspecialchars($pfCambioCtx['cambio'])?></span> <a class="small" href="?action=leccion&amp;id=<?=(int)$pfContenidoQuizId?>#pfWizardTarjeta">Quitar</a></div><?php endif;?>
  <?php foreach($pfQuizzesContenido as $pfQuiz):?>
    <div class="d-flex justify-content-between align-items-center gap-2 py-1">
      <div><?=htmlspecialchars($pfQuiz['titulo'])?> <span class="badge text-bg-light border fw-normal">ID <?=(int)$pfQuiz['id']?></span><?php if(!empty($pfQuiz['sustituido'])):?><div class="small text-muted">Recorrido que empezaste antes de que se actualizara este Wizard: puedes terminarlo aquí.</div><?php endif;?><?php if(!empty($pfQuiz['descripcion'])):?><div class="small text-muted"><?=htmlspecialchars(mb_strimwidth($pfQuiz['descripcion'],0,120,'…'))?></div><?php endif;?></div>
      <?php if($pfQuizModal):?>
        <button type="button" class="btn btn-sm btn-outline-primary flex-shrink-0 pf-wizard-abrir" data-wizard-url="?action=quiz_dinamico&id=<?=(int)$pfQuiz['id']?><?=empty($pfQuiz['sustituido'])?$pfSufijoCambio:''?>"><?=!empty($pfQuiz['sustituido'])?'Terminar →':'Comenzar →'?></button>
      <?php else:?>
        <a class="btn btn-sm btn-outline-primary flex-shrink-0" href="?action=quiz_dinamico&id=<?=(int)$pfQuiz['id']?><?=$pfSufijoCambio?>&amp;volver=<?=rawurlencode((string)($_SERVER['REQUEST_URI']??''))?>">Comenzar →</a>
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
    } catch (e) {
      cuerpo.innerHTML = '<p class="text-danger text-center py-5">No se pudo cargar el Wizard. Revisa tu conexión e intenta de nuevo.</p>';
    }
  }

  function abrirPanel(url){
    panel.classList.remove('d-none');
    panel.dataset.ultimoUrl = url;
    cargarFragmento(url);
    panel.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
  }

  function cerrarPanel(){
    panel.classList.add('d-none');
    cuerpo.innerHTML = '<div class="text-center text-muted py-5"><div class="spinner-border spinner-border-sm me-2"></div>Cargando…</div>';
  }

  document.addEventListener('click', function (e) {
    const boton = e.target.closest('.pf-wizard-abrir');
    if (!boton) return;
    abrirPanel(boton.dataset.wizardUrl);
  });

  btnCerrar.addEventListener('click', cerrarPanel);

  if (new URLSearchParams(location.search).get('abrir_wizard') === '1') {
    const primero = document.querySelector('.pf-wizard-abrir');
    if (primero) abrirPanel(primero.dataset.wizardUrl);
  }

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
});
</script>
<?php endif;?>
