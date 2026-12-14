// Agrega un botón "Descargar" debajo de cada <img> dentro del contenido
// guardado desde el editor (.pf-contenido-html en curso/evento/lección/
// producto, .pf-forum-post-body en el foro) — incluyendo las que están
// dentro de una sección colapsable (.pf-colapsable-embed), ya que ese HTML
// se muestra tal cual se guardó, sin pasar de nuevo por el editor.
//
// Un solo módulo genérico en vez de tocarlo en cada una de las páginas que
// renderizan contenido: cualquier <img> dentro de esos contenedores es
// candidata, sin importar el tipo de contenido ni si está anidada.
(function () {
  'use strict';

  function nombreDeArchivo(src) {
    try {
      const ruta = new URL(src, window.location.href).pathname;
      return ruta.split('/').pop() || 'imagen.png';
    } catch (e) {
      return 'imagen.png';
    }
  }

  function agregarBotonDescarga(img) {
    if (img.nextElementSibling && img.nextElementSibling.classList && img.nextElementSibling.classList.contains('pf-imagen-descargar')) {
      return; // ya tiene botón (por si el script corre más de una vez)
    }
    // Clases de Bootstrap (ya cargado en todo el sitio) en vez de un botón
    // propio — mismo look que el resto de botones de la plataforma.
    const enlace = document.createElement('a');
    enlace.className = 'pf-imagen-descargar btn btn-sm btn-outline-secondary';
    enlace.href = img.currentSrc || img.src;
    enlace.download = nombreDeArchivo(img.currentSrc || img.src);
    enlace.innerHTML = '<i class="bi bi-download"></i> Descargar imagen';
    img.insertAdjacentElement('afterend', enlace);
  }

  // Foro (2026-12-10, pedido de un admin): sin botón debajo de la imagen; en su lugar un
  // triangulito discreto arriba a la derecha que despliega las opciones.
  var ESTILOS_MENU = '.pf-img-menu-wrap{position:relative;display:block;width:fit-content;max-width:100%;line-height:0;margin:0 0 6px}'
    + '.pf-img-menu-wrap>img{margin:0!important}'
    + '.pf-img-menu-btn{position:absolute;top:8px;right:8px;width:28px;height:28px;display:grid;place-items:center;padding:0;border:0;border-radius:50%;'
    + 'background:rgba(25,22,18,.45);color:#fff;font-size:.8rem;line-height:1;opacity:.7;cursor:pointer;transition:opacity .15s,background .15s;z-index:2}'
    + '.pf-img-menu-wrap:hover .pf-img-menu-btn,.pf-img-menu-btn:focus-visible,.pf-img-menu-btn[aria-expanded="true"]{opacity:1;background:rgba(25,22,18,.7)}'
    + '.pf-img-menu-lista{position:absolute;top:40px;right:8px;z-index:5;min-width:210px;line-height:1.4}'
    + '.pf-forum-post-body .pf-img-menu-lista a.dropdown-item{color:var(--bs-dropdown-link-color,#212529);text-decoration:none}';

  function asegurarEstilosMenu() {
    if (document.getElementById('pfImgMenuEstilos')) return;
    var st = document.createElement('style');
    st.id = 'pfImgMenuEstilos';
    st.textContent = ESTILOS_MENU;
    document.head.appendChild(st);
  }

  function cerrarMenus(excepto) {
    document.querySelectorAll('.pf-img-menu-lista').forEach(function (l) {
      if (l === excepto) return;
      l.remove();
    });
    document.querySelectorAll('.pf-img-menu-btn[aria-expanded="true"]').forEach(function (b) {
      if (excepto && b.parentNode === excepto.parentNode) return;
      b.setAttribute('aria-expanded', 'false');
    });
  }

  function abrirMenu(boton, img) {
    var src = img.currentSrc || img.src;
    var lista = document.createElement('div');
    lista.className = 'pf-img-menu-lista dropdown-menu show shadow-sm';
    lista.setAttribute('role', 'menu');
    lista.innerHTML = '<a class="dropdown-item" role="menuitem" data-accion="descargar"><i class="bi bi-download me-2"></i>Descargar imagen</a>'
      + '<a class="dropdown-item" role="menuitem" data-accion="ver" target="_blank" rel="noopener"><i class="bi bi-arrows-fullscreen me-2"></i>Ver en tamaño completo</a>'
      + '<button type="button" class="dropdown-item" role="menuitem" data-accion="copiar"><i class="bi bi-link-45deg me-2"></i>Copiar enlace de la imagen</button>';
    var descargar = lista.querySelector('[data-accion="descargar"]');
    descargar.href = src;
    descargar.download = nombreDeArchivo(src);
    lista.querySelector('[data-accion="ver"]').href = src;
    lista.querySelector('[data-accion="copiar"]').addEventListener('click', function (e) {
      e.preventDefault();
      var url = new URL(src, window.location.href).href;
      var hecho = function () { e.target.closest('button').innerHTML = '<i class="bi bi-check2 me-2"></i>Enlace copiado'; setTimeout(function () { cerrarMenus(); }, 900); };
      if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(url).then(hecho).catch(function () { window.prompt('Copia el enlace:', url); });
      } else {
        window.prompt('Copia el enlace:', url);
      }
    });
    lista.addEventListener('click', function (e) {
      e.stopPropagation();
      if (e.target.closest('a.dropdown-item')) setTimeout(function () { cerrarMenus(); }, 50);
    });
    boton.insertAdjacentElement('afterend', lista);
    boton.setAttribute('aria-expanded', 'true');
  }

  function agregarMenuImagen(img) {
    if (img.closest('.pf-img-menu-wrap') || img.closest('.pf-forum-editor, .ql-editor, [contenteditable="true"]')) return;
    asegurarEstilosMenu();
    var envoltura = document.createElement('span');
    envoltura.className = 'pf-img-menu-wrap';
    img.parentNode.insertBefore(envoltura, img);
    envoltura.appendChild(img);
    // Imagen con ancho en % (recorte del editor, ajusteImagen de pf_editor.js):
    // la envoltura toma ese ancho y la imagen la llena; si no, width:fit-content
    // de la envoltura hace que el % se resuelva mal y la imagen se encoge.
    if (/%$/.test(img.style.width || '')) {
      envoltura.style.width = img.style.width;
      img.style.width = '100%';
    }
    var boton = document.createElement('button');
    boton.type = 'button';
    boton.className = 'pf-img-menu-btn';
    boton.setAttribute('aria-label', 'Opciones de la imagen');
    boton.setAttribute('aria-haspopup', 'menu');
    boton.setAttribute('aria-expanded', 'false');
    boton.innerHTML = '<i class="bi bi-caret-down-fill" aria-hidden="true"></i>';
    boton.addEventListener('click', function (e) {
      e.preventDefault(); // la imagen puede estar dentro de un enlace
      e.stopPropagation();
      var abierta = boton.getAttribute('aria-expanded') === 'true';
      cerrarMenus();
      if (!abierta) abrirMenu(boton, img);
    });
    envoltura.appendChild(boton);
  }

  document.addEventListener('click', function (e) {
    if (!e.target.closest || !e.target.closest('.pf-img-menu-lista')) cerrarMenus();
  });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape') cerrarMenus(); });

  function procesarContenedor(contenedor) {
    var esForo = contenedor.matches('.pf-forum-post-body') || !!contenedor.closest('.pf-forum-post-body');
    contenedor.querySelectorAll('img').forEach(esForo ? agregarMenuImagen : agregarBotonDescarga);
  }

  // Este script se carga en <head> en algunas páginas (foro/inc/header.php,
  // antes de que <body> exista) y al final de <body> en otras
  // (content/scripts.php) — se difiere a DOMContentLoaded solo cuando hace
  // falta, para no depender de dónde quede el <script> en cada sitio.
  function inicializar() {
    document.querySelectorAll('.pf-contenido-html, .pf-forum-post-body').forEach(procesarContenedor);

    // El foro arma la vista previa y algunos cuerpos de respuesta de forma
    // dinámica después de la carga inicial (ver foro/tema.php) — se observa
    // cualquier .pf-forum-post-body/.pf-contenido-html que aparezca
    // después, para no depender de que este script se vuelva a llamar a
    // mano en cada lugar donde se inserta contenido por AJAX.
    const observador = new MutationObserver(function (mutaciones) {
      mutaciones.forEach(function (m) {
        m.addedNodes.forEach(function (nodo) {
          if (nodo.nodeType !== Node.ELEMENT_NODE) return;
          if (nodo.matches && nodo.matches('.pf-contenido-html, .pf-forum-post-body')) {
            procesarContenedor(nodo);
          }
          if (nodo.querySelectorAll) {
            nodo.querySelectorAll('.pf-contenido-html, .pf-forum-post-body').forEach(procesarContenedor);
          }
        });
      });
    });
    observador.observe(document.body, { childList: true, subtree: true });
  }

  if (document.body) {
    inicializar();
  } else {
    document.addEventListener('DOMContentLoaded', inicializar);
  }
})();
