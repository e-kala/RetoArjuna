// Aviso de "tu sesión se cerró automáticamente", para cualquier usuario
// logueado en cualquier parte del sitio — sondea backend/session_check.php
// cada pocos minutos; en cuanto detecta que ya no hay sesión (expiró sola,
// no por un logout manual — ese ya tiene su propio aviso en navbar.php),
// muestra un aviso fijo una sola vez. La URL de sondeo viene en el propio
// <script src="...session_watch.js" data-check-url="...">, porque cada
// layout del sitio (index.php, panel de usuario, panel admin, foro) está a
// una profundidad relativa distinta de backend/session_check.php.
(function () {
  const scriptActual = document.currentScript;
  const urlSondeo = scriptActual && scriptActual.dataset.checkUrl;
  if (!urlSondeo) {
    return;
  }
  // Prefijo relativo hacia la raíz de plataforma/ ('', '../' o '../../'
  // según la profundidad de la página actual) — se deriva de la propia URL
  // de sondeo en vez de venir fijo, porque este mismo script se carga desde
  // 4 profundidades distintas (index.php, panel de usuario, panel admin, foro).
  const prefijo = urlSondeo.replace(/backend\/session_check\.php$/, '');

  const INTERVALO_MS = 3 * 60 * 1000;

  // Compartido con panel/admin/_autosave.js y el botón "Guardar borrador" de
  // leccion_form.php, para no apilar el mismo aviso dos veces si ambos lo
  // detectan casi al mismo tiempo. Siempre redirige a iniciar sesión — con
  // "volver" a la página actual, para regresar aquí mismo tras loguearse de
  // nuevo (mismo mecanismo que ya usan los botones "Iniciar sesión" del navbar).
  /* ---------------------------------------------------------------------
   * Borradores: lo que el usuario escribe en campos de texto se guarda en
   * este navegador (por usuario y por página). Solo se RESTAURA si la sesión
   * se cerró en medio: porque este script detectó que expiró, o porque al
   * volver la huella de sesión es otra (p. ej. un envío rebotó al login).
   * Si la página se deja normalmente o el envío funcionó con la misma
   * sesión, el borrador se descarta. Los editores enriquecidos (foro, admin)
   * tienen su propio guardado y no se tocan aquí.
   * ------------------------------------------------------------------- */
  const usuarioId = scriptActual.dataset.usuario || '';
  const huellaSesion = scriptActual.dataset.sesion || '';
  const CLAVE_BORRADORES = 'pfBorradores:' + usuarioId;
  const VIDA_BORRADOR_MS = 12 * 60 * 60 * 1000;
  function clavePagina() { return window.location.pathname + window.location.search.replace(/([?&])(volver|sesion)=[^&]*/g, '$1').replace(/[?&]+$/, ''); }
  let paginaActual = clavePagina();
  // Navegación sin recargar (pf_nav.js): la página cambia sin volver a cargar este script.
  document.addEventListener('pf:pagina', function () { paginaActual = clavePagina(); }, true);

  function leerBorradores() {
    try { return JSON.parse(localStorage.getItem(CLAVE_BORRADORES) || '{}') || {}; } catch (e) { return {}; }
  }
  function escribirBorradores(todos) {
    try {
      if (Object.keys(todos).length) localStorage.setItem(CLAVE_BORRADORES, JSON.stringify(todos));
      else localStorage.removeItem(CLAVE_BORRADORES);
    } catch (e) { /* almacenamiento lleno o bloqueado: se ignora */ }
  }

  function campoValido(el) {
    if (!el || el.disabled || el.readOnly) return false;
    if (el.closest('[data-no-borrador], .pf-editor, .pf-editor-superficie, #loginForm')) return false;
    const tipo = (el.getAttribute('type') || 'text').toLowerCase();
    if (el.tagName === 'INPUT' && ['text', 'url', 'tel', 'number'].indexOf(tipo) === -1) return false;
    if (el.tagName !== 'INPUT' && el.tagName !== 'TEXTAREA') return false;
    const nombre = (el.id || '') + ' ' + (el.name || '') + ' ' + (el.getAttribute('autocomplete') || '');
    return !/pass|csrf|token|tarjeta|card|cvc|cvv|buscar|search|filtro|one-time-code/i.test(nombre);
  }
  // Clave estable del campo dentro de la página (id > name > data-campo > posición).
  function claveCampo(el) {
    if (el.id) return 'id:' + el.id;
    if (el.name) {
      const iguales = Array.prototype.filter.call(document.getElementsByName(el.name), campoValido);
      return 'n:' + el.name + ':' + Math.max(0, iguales.indexOf(el));
    }
    if (el.dataset.campo) return 'c:' + el.dataset.campo + ':' + (el.dataset.lista || '');
    const todos = Array.prototype.filter.call(document.querySelectorAll(el.tagName.toLowerCase()), campoValido);
    return 'i:' + el.tagName + ':' + todos.indexOf(el);
  }

  let pendienteGuardar = null;
  function registrarCampo(el) {
    const todos = leerBorradores();
    const entrada = todos[paginaActual] || { campos: {} };
    entrada.sesion = huellaSesion;
    entrada.t = Date.now();
    entrada.estado = entrada.estado === 'recuperable' ? 'recuperable' : 'escribiendo';
    const valor = String(el.value || '').slice(0, 20000);
    const clave = claveCampo(el);
    if (valor.trim() === '') delete entrada.campos[clave];
    else entrada.campos[clave] = valor;
    if (Object.keys(entrada.campos).length > 40) return;
    if (Object.keys(entrada.campos).length) todos[paginaActual] = entrada; else delete todos[paginaActual];
    escribirBorradores(todos);
  }

  if (usuarioId) {
    document.addEventListener('input', function (e) {
      if (!e.isTrusted || !campoValido(e.target)) return;
      const el = e.target;
      clearTimeout(pendienteGuardar);
      pendienteGuardar = setTimeout(function () { registrarCampo(el); }, 400);
    }, true);

    // Al enviar un formulario, el borrador se marca: si al volver la sesión es
    // la misma, el envío se procesó (se descarta); si es otra, se restaura.
    document.addEventListener('submit', function () {
      clearTimeout(pendienteGuardar);
      const todos = leerBorradores();
      if (todos[paginaActual]) { todos[paginaActual].estado = 'enviado'; todos[paginaActual].t = Date.now(); escribirBorradores(todos); }
    }, true);

    // Salir de la página normalmente descarta lo que se estaba escribiendo
    // (salvo envíos y borradores ya marcados como recuperables).
    window.addEventListener('pagehide', function () {
      const todos = leerBorradores();
      const entrada = todos[paginaActual];
      if (entrada && entrada.estado === 'escribiendo' && !sesionPerdida) { delete todos[paginaActual]; escribirBorradores(todos); }
    });

    // Cerrar sesión a mano borra los borradores de este usuario en este navegador.
    document.addEventListener('click', function (e) {
      const enlace = e.target.closest && e.target.closest('a[href*="backend/logout.php"]');
      if (enlace) { try { localStorage.removeItem(CLAVE_BORRADORES); } catch (err) { /* nada */ } }
    }, true);
  }

  let sesionPerdida = false;
  // La sesión expiró: todo lo escrito en esta página queda para recuperarse al volver.
  function congelarBorradores() {
    sesionPerdida = true;
    if (!usuarioId) return;
    clearTimeout(pendienteGuardar);
    document.querySelectorAll('input, textarea').forEach(function (el) {
      if (campoValido(el) && String(el.value || '').trim() !== '' && el.dataset.pfBorradorTocado === '1') registrarCampo(el);
    });
    const todos = leerBorradores();
    if (todos[paginaActual]) { todos[paginaActual].estado = 'recuperable'; escribirBorradores(todos); }
  }
  document.addEventListener('input', function (e) { if (e.isTrusted && e.target && e.target.dataset) e.target.dataset.pfBorradorTocado = '1'; }, true);

  // Al cargar: limpia lo vencido, descarta envíos hechos con esta misma sesión
  // y restaura lo que quedó de una sesión que se cerró.
  function aviso(texto) {
    if (window.jQuery && jQuery.notify) { jQuery.notify(texto, { className: 'info', position: 'top right', autoHideDelay: 9000 }); return; }
    const caja = document.createElement('div');
    caja.setAttribute('role', 'status');
    caja.textContent = texto;
    caja.style.cssText = 'position:fixed;right:16px;bottom:calc(16px + env(safe-area-inset-bottom,0px));z-index:2000;max-width:min(360px,calc(100vw - 32px));background:#2b241b;color:#fff;padding:12px 16px;border-radius:12px;box-shadow:0 8px 24px rgba(0,0,0,.25);font-size:.95rem';
    document.body.appendChild(caja);
    setTimeout(function () { caja.remove(); }, 9000);
  }
  function restaurarBorradores() {
    if (!usuarioId) return;
    const todos = leerBorradores();
    const ahora = Date.now();
    Object.keys(todos).forEach(function (pagina) {
      const e = todos[pagina];
      if (!e || !e.t || ahora - e.t > VIDA_BORRADOR_MS) { delete todos[pagina]; return; }
      // Enviado o dejado con esta MISMA sesión: no hubo cierre de sesión en medio.
      if (e.sesion === huellaSesion && e.estado !== 'recuperable') { if (pagina !== paginaActual || e.estado === 'enviado') delete todos[pagina]; return; }
      if (e.sesion !== huellaSesion && e.estado !== 'recuperable') e.estado = 'recuperable';
    });
    escribirBorradores(todos);

    const entrada = todos[paginaActual];
    if (!entrada || entrada.estado !== 'recuperable') return;
    const faltan = Object.assign({}, entrada.campos);
    let restaurados = 0;
    function intentar() {
      Object.keys(faltan).forEach(function (clave) {
        const el = Array.prototype.find.call(document.querySelectorAll('input, textarea'), function (c) { return campoValido(c) && claveCampo(c) === clave; });
        if (!el) return;
        const borrador = faltan[clave];
        const actual = String(el.value || '');
        delete faltan[clave];
        // Solo si el campo está vacío o el borrador continúa lo que ya hay (nunca pisa otra cosa).
        if (actual === borrador || (actual !== '' && borrador.indexOf(actual) !== 0)) return;
        el.value = borrador;
        el.dataset.pfBorradorTocado = '1';
        el.dispatchEvent(new Event('input', { bubbles: true }));
        el.dispatchEvent(new Event('change', { bubbles: true }));
        restaurados++;
      });
    }
    let terminado = false;
    function terminar() {
      if (terminado) return;
      terminado = true;
      observador.disconnect();
      const t = leerBorradores();
      delete t[paginaActual];
      escribirBorradores(t);
      if (restaurados) {
        aviso('Recuperamos lo que estabas escribiendo antes de que se cerrara tu sesión. Revísalo y guárdalo o envíalo de nuevo.');
        // Lo restaurado vuelve a ser un borrador normal de esta sesión.
        document.querySelectorAll('input, textarea').forEach(function (c) { if (campoValido(c) && c.dataset.pfBorradorTocado === '1') registrarCampo(c); });
      }
    }
    // Algunos campos (Wizards, instrumento) se dibujan después: se observa un rato.
    const observador = new MutationObserver(function () { intentar(); if (!Object.keys(faltan).length) terminar(); });
    intentar();
    if (!Object.keys(faltan).length) { terminar(); return; }
    observador.observe(document.body, { childList: true, subtree: true });
    setTimeout(terminar, 30000);
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', restaurarBorradores);
  else restaurarBorradores();
  document.addEventListener('pf:pagina', restaurarBorradores); // navegación sin recargar (pf_nav.js)

  window.pfAvisarSesionCerrada = window.pfAvisarSesionCerrada || (function () {
    let avisado = false;
    return function () {
      congelarBorradores();
      if (avisado) {
        return;
      }
      avisado = true;
      if (window.jQuery && jQuery.notify) {
        jQuery.notify(
          'Tu sesión se cerró automáticamente. Te llevamos a iniciar sesión de nuevo — al volver a entrar, regresas aquí mismo.',
          { className: 'warn', position: 'top right', autoHide: false }
        );
      }
      setTimeout(function () {
        const volver = encodeURIComponent(window.location.pathname + window.location.search);
        window.location.href = prefijo + 'index.php?action=ingreso&volver=' + volver;
      }, 3000);
    };
  })();

  async function sondear() {
    try {
      const res = await fetch(urlSondeo, { credentials: 'same-origin', cache: 'no-store' });
      const data = await res.json();
      if (!data.logged_in) {
        clearInterval(temporizador);
        window.pfAvisarSesionCerrada();
      }
    } catch (e) {
      // Error de red — se reintenta en el siguiente sondeo.
    }
  }

  const temporizador = setInterval(sondear, INTERVALO_MS);
  // Al volver a la pestaña (p. ej. tras bloquear el celular) se revisa de
  // inmediato, antes de que la persona siga escribiendo en una sesión cerrada.
  document.addEventListener('visibilitychange', function () {
    if (document.visibilityState === 'visible') sondear();
  });
})();
