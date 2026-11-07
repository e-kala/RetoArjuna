<?php
require_once __DIR__.'/../backend/quiz_dinamico.php';
$pfTipoQuiz=$pfTipoQuiz??'';$pfContenidoQuizId=(int)($pfContenidoQuizId??0);
// En leccion.php el Wizard se abre en un modal sobre la misma página para no
// cortar el audio en reproducción (ver pf-wizard-modal más abajo); en
// curso/evento no hay audio que proteger, así que ahí sigue navegando normal.
$pfQuizModal=$pfQuizModal??false;
$pfQuizzesContenido=quiz_dinamico_de_contenido($conn,$pfTipoQuiz,$pfContenidoQuizId);
?>
<?php if($pfQuizzesContenido):?>
<div class="card border-0 shadow-sm p-3 mb-4">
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
<div class="modal fade" id="pfWizardModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-scrollable modal-lg pf-wizard-modal-dialog">
    <div class="modal-content pf-wizard-modal-content">
      <div class="modal-header">
        <h5 class="modal-title">Wizard</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
      </div>
      <div class="modal-body" id="pfWizardModalBody">
        <div class="text-center text-muted py-5"><div class="spinner-border spinner-border-sm me-2"></div>Cargando…</div>
      </div>
    </div>
  </div>
</div>
<style>
  /* top/bottom fijos en vez de vh/dvh: en el WebView de Android ya se
     documentó que 100dvh puede calcularse casi en cero (ver hoja inferior de
     navbar.php) — fijar al viewport con top/bottom + scroll interno evita el
     mismo problema aquí. */
  .pf-wizard-modal-dialog { height: calc(100% - 1rem); margin: .5rem; max-width: 720px; }
  @media (min-width: 576px) { .pf-wizard-modal-dialog { height: calc(100% - 3.5rem); margin: 1.75rem auto; } }
  .pf-wizard-modal-content { height: 100%; max-height: 100%; }
  #pfWizardModalBody { overflow-y: auto; -webkit-overflow-scrolling: touch; }
  #pfWizardModalBody .container { margin-top: 0 !important; margin-bottom: 0 !important; max-width: none !important; }
</style>
<script>
// Este fragmento se incluye desde leccion.php antes de que Bootstrap JS esté
// disponible (scripts.php lo carga al final del documento) — hay que esperar
// a DOMContentLoaded, si no `bootstrap` es undefined y el IIFE se autocancela
// en silencio, sin registrar el listener de click del botón "Comenzar →".
document.addEventListener('DOMContentLoaded', function(){
  const modalEl = document.getElementById('pfWizardModal');
  if (!modalEl || typeof bootstrap === 'undefined') return;
  const modal = new bootstrap.Modal(modalEl);
  const cuerpo = document.getElementById('pfWizardModalBody');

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

  document.addEventListener('click', function (e) {
    const boton = e.target.closest('.pf-wizard-abrir');
    if (!boton) return;
    modal.show();
    modalEl.dataset.ultimoUrl = boton.dataset.wizardUrl;
    cargarFragmento(boton.dataset.wizardUrl);
  });

  // Disparado por el propio fragmento (quiz_dinamico.php) cuando necesita
  // "navegar" (iniciar, avanzar a resultado, reintentar) sin salir de la
  // página — ver ES_EMBEBIDO/irA() en quiz_dinamico.php. url=null significa
  // "recarga el mismo Wizard que ya estaba abierto" (caso de iniciar()).
  document.addEventListener('pf:wizard-recargar', function (e) {
    const url = (e.detail && e.detail.url) || modalEl.dataset.ultimoUrl;
    if (!url) return;
    modalEl.dataset.ultimoUrl = url;
    cargarFragmento(url);
  });

  modalEl.addEventListener('hidden.bs.modal', function () {
    cuerpo.innerHTML = '<div class="text-center text-muted py-5"><div class="spinner-border spinner-border-sm me-2"></div>Cargando…</div>';
  });
});
</script>
<?php endif;?>
