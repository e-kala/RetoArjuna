// Botón «Compartir» (content/_compartir.php).
// - Pantallas táctiles con navigator.share → menú nativo del teléfono.
// - Si no, el dropdown de Bootstrap con las redes y «Copiar enlace».
(function () {
  const tactil = () => window.matchMedia('(hover: none)').matches;

  // En captura sobre window: Bootstrap registra su clic delegado en captura
  // sobre document, así que solo window corre antes que él (y que el clic de
  // las tarjetas) para usar el menú nativo en lugar del dropdown.
  window.addEventListener('click', function (event) {
    const boton = event.target.closest('.pf-compartir-boton');
    if (!boton || !navigator.share || !tactil()) return;
    event.preventDefault();
    event.stopPropagation();
    navigator.share({ title: boton.dataset.titulo, text: boton.dataset.titulo, url: boton.dataset.urlNativa })
      .catch(function (error) {
        // AbortError = la persona cerró el menú; cualquier otro error → mostrar el dropdown.
        if (error && error.name !== 'AbortError' && window.bootstrap) {
          window.bootstrap.Dropdown.getOrCreateInstance(boton).show();
        }
      });
  }, true);

  function copiar(texto) {
    if (navigator.clipboard && window.isSecureContext) return navigator.clipboard.writeText(texto);
    return new Promise(function (resolve, reject) {
      const area = document.createElement('textarea');
      area.value = texto;
      area.setAttribute('readonly', '');
      area.style.position = 'fixed';
      area.style.opacity = '0';
      document.body.appendChild(area);
      area.select();
      const ok = document.execCommand('copy');
      area.remove();
      ok ? resolve() : reject(new Error('copy'));
    });
  }

  window.addEventListener('click', function (event) {
    const item = event.target.closest('.pf-compartir-copiar');
    if (!item) return;
    event.preventDefault();
    event.stopPropagation();
    const etiqueta = item.querySelector('span');
    copiar(item.dataset.url)
      .then(function () { etiqueta.textContent = '¡Enlace copiado!'; })
      .catch(function () { window.prompt('Copia este enlace:', item.dataset.url); })
      .finally(function () {
        setTimeout(function () {
          etiqueta.textContent = 'Copiar enlace';
          const boton = item.closest('.pf-compartir')?.querySelector('.pf-compartir-boton');
          if (boton && window.bootstrap) window.bootstrap.Dropdown.getOrCreateInstance(boton).hide();
        }, 1400);
      });
  }, true); // captura en window: antes de que Bootstrap cierre el menú, para que se vea «¡Enlace copiado!»
})();
