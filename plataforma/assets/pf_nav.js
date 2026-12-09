/*
 * pf_nav.js — navegación asíncrona en toda la plataforma (sin recargar).
 *
 * Enlaces y formularios internos se piden con fetch() y se reemplaza el
 * contenido de <body> (y lo necesario de <head>) con el HTML nuevo, igual que
 * Turbo/PJAX: el servidor sigue renderizando las mismas páginas PHP, así que
 * las reglas de acceso no se duplican en JS. Atrás/adelante funcionan.
 *
 * Se carga en el <head> de cada layout, ANTES que cualquier otro script, para
 * poder registrar los listeners que pone cada página y quitarlos al salir de
 * ella (si no, un clic delegado de la página anterior seguiría respondiendo).
 *
 * Reglas para scripts de página (las cumple el código existente sin cambios):
 *  - Los <script> en línea se vuelven a ejecutar en cada visita. Sus
 *    const/let de nivel superior se pasan a var para que volver a la misma
 *    página no truene con «Identifier has already been declared».
 *  - Sus listeners en window/document/body e intervalos se quitan al salir.
 *  - DOMContentLoaded/load registrados durante el cambio se ejecutan al final.
 *  - Scripts externos (src) ya cargados no se vuelven a cargar; si necesitan
 *    re-inicializarse, escuchan el evento «pf:pagina» en document.
 *
 * Exclusiones (navegación normal): data-no-async / data-pf-nav="no" en el
 * enlace/form o un ancestro, target, download, otro dominio, backend/ (acciones
 * y descargas), pagos/checkout/Google/logout, archivos y <meta name="pf-nav"
 * content="recargar"> en la página destino.
 */
(function () {
  'use strict';
  if (window.pfNav) return;
  var soportado = !!(window.history && history.pushState && window.fetch && window.DOMParser && window.Promise && window.URL);

  // ---------- Registro de listeners e intervalos ----------
  var registro = []; // {obj, type, fn, opts, fuente}
  var intervalos = []; // {id, fuente}
  var diferidos = null; // durante un cambio: callbacks de DOMContentLoaded/load
  var proto = EventTarget.prototype;
  var addOrig = proto.addEventListener, remOrig = proto.removeEventListener;
  function rastreable(obj) { return obj === window || obj === document || obj === document.body; }
  function fuenteDe(fn) { try { return Function.prototype.toString.call(fn); } catch (e) { return ''; } }
  proto.addEventListener = function (type, fn, opts) {
    if (diferidos && fn && ((this === document && type === 'DOMContentLoaded') || (this === window && type === 'load'))) {
      diferidos.push(typeof fn === 'function' ? fn : fn.handleEvent.bind(fn));
      return;
    }
    if (typeof fn === 'function' && rastreable(this)) registro.push({ obj: this, type: type, fn: fn, opts: opts, fuente: fuenteDe(fn) });
    return addOrig.call(this, type, fn, opts);
  };
  proto.removeEventListener = function (type, fn, opts) {
    if (rastreable(this)) {
      for (var i = registro.length - 1; i >= 0; i--) {
        if (registro[i].obj === this && registro[i].type === type && registro[i].fn === fn) registro.splice(i, 1);
      }
    }
    return remOrig.call(this, type, fn, opts);
  };
  var setIntervalOrig = window.setInterval, clearIntervalOrig = window.clearInterval;
  window.setInterval = function (fn) {
    var id = setIntervalOrig.apply(window, arguments);
    if (typeof fn === 'function') intervalos.push({ id: id, fuente: fuenteDe(fn) });
    return id;
  };
  window.clearInterval = function (id) {
    intervalos = intervalos.filter(function (x) { return x.id !== id; });
    return clearIntervalOrig.call(window, id);
  };

  // Texto de los scripts en línea de la página actual: lo que se registró
  // desde ellos se reconoce porque su código fuente está ahí dentro.
  var textoPagina = '';
  function textoScripts(raiz) {
    var t = '';
    Array.prototype.forEach.call(raiz.querySelectorAll('script:not([src])'), function (s) { if (esEjecutable(s) || s.type === 'text/pf-ejecutado') t += '\n' + s.textContent; });
    return t;
  }
  function dePagina(fuente) { return fuente && fuente.length > 12 && textoPagina.indexOf(fuente) !== -1; }
  function limpiarPagina() {
    for (var i = registro.length - 1; i >= 0; i--) {
      var r = registro[i];
      if (dePagina(r.fuente)) { remOrig.call(r.obj, r.type, r.fn, r.opts); registro.splice(i, 1); }
    }
    intervalos = intervalos.filter(function (x) { if (dePagina(x.fuente)) { clearIntervalOrig.call(window, x.id); return false; } return true; });
    // Handlers de jQuery (.on) puestos por la página en document/window.
    var jq = window.jQuery;
    if (jq && jq._data) {
      [document, window].forEach(function (obj) {
        var evs = jq._data(obj, 'events');
        if (!evs) return;
        Object.keys(evs).forEach(function (tipo) {
          evs[tipo].slice().forEach(function (h) {
            if (dePagina(fuenteDe(h.handler))) jq(obj).off(h.origType + (h.namespace ? '.' + h.namespace : ''), h.selector, h.handler);
          });
        });
      });
    }
  }

  // ---------- const/let de nivel superior → var ----------
  // Recorre el código contando ({[ y saltando cadenas, plantillas, comentarios
  // y expresiones regulares; solo toca las palabras en profundidad 0.
  // conservar: nombres que se dejan como const/let (ver ejecutarScripts).
  // nombres: si se pasa un arreglo, se llena con los nombres convertidos.
  function aVar(c, conservar, nombres) {
    var out = '', i = 0, n = c.length, prof = 0, ultimo = '';
    var antesDeRegex = '(,=:[!&|?{};+-*%<>~^';
    while (i < n) {
      var ch = c[i], j;
      if (ch === '/' && c[i + 1] === '/') { j = c.indexOf('\n', i); if (j < 0) j = n; out += c.slice(i, j); i = j; continue; }
      if (ch === '/' && c[i + 1] === '*') { j = c.indexOf('*/', i + 2); j = j < 0 ? n : j + 2; out += c.slice(i, j); i = j; continue; }
      if (ch === '"' || ch === "'") {
        j = i + 1; while (j < n && c[j] !== ch && c[j] !== '\n') { if (c[j] === '\\') j++; j++; }
        out += c.slice(i, j + 1); i = j + 1; ultimo = 'a'; continue;
      }
      if (ch === '`') {
        j = i + 1; var d = 0;
        while (j < n) {
          if (c[j] === '\\') { j += 2; continue; }
          if (d === 0 && c[j] === '`') break;
          if (c[j] === '$' && c[j + 1] === '{') { d++; j += 2; continue; }
          if (d > 0 && c[j] === '{') d++;
          else if (d > 0 && c[j] === '}') d--;
          j++;
        }
        out += c.slice(i, j + 1); i = j + 1; ultimo = 'a'; continue;
      }
      if (ch === '/' && (ultimo === '' || antesDeRegex.indexOf(ultimo) !== -1 || /(?:return|typeof|case|in|of|delete|void|throw|new)$/.test(out.trimEnd()))) {
        j = i + 1; var clase = false;
        while (j < n && c[j] !== '\n') {
          if (c[j] === '\\') { j += 2; continue; }
          if (c[j] === '[') clase = true; else if (c[j] === ']') clase = false;
          else if (c[j] === '/' && !clase) break;
          j++;
        }
        if (c[j] === '/') { j++; while (j < n && /[a-z]/i.test(c[j])) j++; out += c.slice(i, j); i = j; ultimo = 'a'; continue; }
      }
      if (ch === '(' || ch === '[' || ch === '{') prof++;
      else if (ch === ')' || ch === ']' || ch === '}') prof = Math.max(0, prof - 1);
      if (prof === 0 && (ch === 'c' || ch === 'l') && !/[\w$.]/.test(c[i - 1] || '')) {
        var m = /^(const|let)(\s+)([\w$]+)?/.exec(c.slice(i, i + 80));
        if (m && /^[\w$\[{]/.test(c.charAt(i + m[1].length + m[2].length))) {
          if (nombres && m[3]) nombres.push(m[3]);
          if (!(conservar && m[3] && conservar.indexOf(m[3]) !== -1)) { out += 'var' + m[2]; i += m[1].length + m[2].length; ultimo = 'a'; continue; }
        }
      }
      if (!/\s/.test(ch)) ultimo = /[\w$]/.test(ch) ? 'a' : ch;
      out += ch; i++;
    }
    return out;
  }

  // ---------- Reglas de qué se intercepta ----------
  // Enlaces a backend/ son acciones o descargas; los formularios a backend/ sí
  // se envían por fetch (siguen la redirección y se pinta la página final).
  var EXCLUIR = /\/matomo\/|\/uploads\/|checkout|\/pagos\/|google|logout|\.(pdf|zip|csv|xlsx?|docx?|mp4|mp3|m4a|ogg|wav|jpe?g|png|gif|webp|svg|txt|xml|json|ics|apk)(\?|#|$)/i;
  var EXCLUIR_ENLACE = /\/backend\//i;
  function esEjecutable(s) { var t = (s.type || '').toLowerCase(); return t === '' || t === 'text/javascript' || t === 'application/javascript' || t === 'module'; }
  // El botón «Acceder con Google» (gsi/client, API por HTML) solo se pinta
  // al cargar su script; si ese script ya estaba, al llegar por navegación
  // asíncrona a ingreso/registro hay que inicializarlo y pintarlo a mano.
  // (Si el script aún no estaba, él mismo lo pinta al cargar.)
  function renderizarGoogle() {
    var cfg = document.getElementById('g_id_onload');
    var gid = window.google && google.accounts && google.accounts.id;
    if (!cfg || !gid) return;
    var cb = window[cfg.getAttribute('data-callback')];
    try {
      gid.initialize({ client_id: cfg.getAttribute('data-client_id'), callback: function (r) { if (typeof cb === 'function') cb(r); else if (typeof window[cfg.getAttribute('data-callback')] === 'function') window[cfg.getAttribute('data-callback')](r); }, auto_select: false });
      document.querySelectorAll('.g_id_signin').forEach(function (el) {
        if (el.querySelector('iframe')) return;
        gid.renderButton(el, { type: el.getAttribute('data-type') || 'standard', width: el.getAttribute('data-width') || undefined, theme: el.getAttribute('data-theme') || undefined, text: el.getAttribute('data-text') || undefined, shape: el.getAttribute('data-shape') || undefined });
      });
    } catch (e) { setTimeout(function () { throw e; }); }
  }

  function excluidoPor(el) { return !!(el && el.closest && el.closest('[data-no-async], [data-pf-nav="no"]')); }
  function urlInterna(href, esEnlace) {
    var u;
    try { u = new URL(href, location.href); } catch (e) { return null; }
    if (u.origin !== location.origin || !/^https?:$/.test(u.protocol)) return null;
    if (EXCLUIR.test(u.pathname + u.search)) return null;
    if (esEnlace && EXCLUIR_ENLACE.test(u.pathname)) return null;
    return u;
  }
  // ¿Hay cambios sin guardar? (avisos beforeunload de la página)
  function puedeSalir() {
    var ev = new Event('beforeunload', { cancelable: true });
    // En un Event normal returnValue vale true por defecto (alias de «no
    // cancelado»); aquí se vuelve un campo propio, como en BeforeUnloadEvent.
    Object.defineProperty(ev, 'returnValue', { value: '', writable: true });
    var bloquea = false;
    registro.filter(function (r) { return r.obj === window && r.type === 'beforeunload'; }).forEach(function (r) {
      try { var v = r.fn.call(window, ev); if (typeof v === 'string' || ev.defaultPrevented || ev.returnValue) bloquea = true; } catch (e) { /* nada */ }
    });
    if (typeof window.onbeforeunload === 'function') {
      try { var v2 = window.onbeforeunload(ev); if (typeof v2 === 'string' || ev.returnValue) bloquea = true; } catch (e) { /* nada */ }
    }
    return !bloquea || window.confirm('Hay cambios sin guardar en esta página. ¿Salir de todos modos?');
  }

  // ---------- Barra de progreso ----------
  var barra = null, barraTimer = null;
  function progreso(activo) {
    if (!document.body) return;
    if (!barra) {
      barra = document.createElement('div');
      barra.setAttribute('aria-hidden', 'true');
      barra.style.cssText = 'position:fixed;top:0;left:0;height:3px;width:0;background:#f7931e;z-index:2147483647;transition:width .25s ease,opacity .3s;opacity:0;pointer-events:none;box-shadow:0 0 6px rgba(247,147,30,.6)';
    }
    if (!barra.isConnected) document.documentElement.appendChild(barra);
    clearTimeout(barraTimer);
    if (activo) {
      barra.style.opacity = '1'; barra.style.width = '15%';
      barraTimer = setTimeout(function () { barra.style.width = '70%'; }, 250);
    } else {
      barra.style.width = '100%';
      barraTimer = setTimeout(function () { barra.style.opacity = '0'; barra.style.width = '0'; }, 250);
    }
  }

  // ---------- Carga e intercambio ----------
  var cargando = 0;
  function cargarScriptExterno(viejo) {
    return new Promise(function (ok) {
      var s = document.createElement('script');
      Array.prototype.forEach.call(viejo.attributes, function (a) { s.setAttribute(a.name, a.value); });
      s.async = false;
      s.onload = s.onerror = function () { ok(); };
      viejo.replaceWith(s);
    });
  }
  // jQuery y Bootstrap ya presentes no se vuelven a cargar (aunque venga de
  // otra URL): una segunda copia de jQuery borraría plugins como $.notify.
  function libreriaYaPresente(src) {
    var archivo = src.split('?')[0].split('/').pop();
    if (/^jquery([.-]\d[\d.]*)?(\.slim)?(\.min)?\.js$/i.test(archivo)) return !!window.jQuery;
    if (/^bootstrap([.-]\d[\d.]*)?(\.bundle)?(\.min)?\.js$/i.test(archivo)) return !!window.bootstrap;
    return false;
  }
  function srcAbsoluta(s) { try { return new URL(s.getAttribute('src'), location.href).href; } catch (e) { return s.getAttribute('src'); } }
  var scriptsCargados = {};
  function marcarCargados(raiz) {
    Array.prototype.forEach.call(raiz.querySelectorAll('script[src]'), function (s) { scriptsCargados[srcAbsoluta(s)] = true; });
  }
  function esMatomo(s) { return s.textContent.indexOf("_paq.push(['setTrackerUrl'") !== -1; }

  function actualizarHead(nuevoHead) {
    document.title = (nuevoHead.querySelector('title') || {}).textContent || document.title;
    var head = document.head;
    // Metadatos de la página (SEO/compartir): se reemplazan.
    head.querySelectorAll('meta[name]:not([name="viewport"]):not([name="csrf-token"]), meta[property], link[rel="canonical"], script[type="application/ld+json"]').forEach(function (m) { m.remove(); });
    nuevoHead.querySelectorAll('meta[name]:not([name="viewport"]):not([name="csrf-token"]), meta[property], link[rel="canonical"], script[type="application/ld+json"]').forEach(function (m) { head.appendChild(document.importNode(m, true)); });
    // Hojas de estilo: se agregan las que falten (esperando a que carguen
    // para no ver la página sin estilo) y luego se quitan las que sobran.
    var actuales = {};
    head.querySelectorAll('link[rel="stylesheet"]').forEach(function (l) { actuales[l.href] = l; });
    var nuevas = {}, esperas = [];
    nuevoHead.querySelectorAll('link[rel="stylesheet"]').forEach(function (l) {
      var href = new URL(l.getAttribute('href'), location.href).href;
      nuevas[href] = true;
      if (!actuales[href]) {
        var copia = document.importNode(l, true);
        esperas.push(new Promise(function (ok) { copia.onload = copia.onerror = ok; setTimeout(ok, 3000); }));
        head.appendChild(copia);
      }
    });
    return Promise.all(esperas).then(function () {
      Object.keys(actuales).forEach(function (href) { if (!nuevas[href]) actuales[href].remove(); });
      head.querySelectorAll('style').forEach(function (s) { s.remove(); });
      nuevoHead.querySelectorAll('style').forEach(function (s) { head.appendChild(document.importNode(s, true)); });
    });
  }

  // Los scripts en línea se ejecutan con eval indirecto (código global, como
  // un <script>): sus var y funciones quedan globales. Una carga normal del
  // navegador deja los const/let como variables globales léxicas que ni var
  // puede redeclarar; en eval ese choque es un SyntaxError que ocurre ANTES de
  // ejecutar nada, así que se reintenta dejando ese nombre como const/let
  // (dentro de eval quedan locales y ya no chocan).
  var REDECLARADO = /Identifier '([^']+)' has already been declared|redeclaration of (?:const|let|var|class|function) ([\w$]+)|duplicate variable: '([^']+)'/;
  function ejecutarEnLinea(texto) {
    // Un 'use strict' al inicio haría locales los var dentro de eval.
    texto = texto.replace(/^(\s*(?:\/\/[^\n]*\n|\/\*[\s\S]*?\*\/\s*)*)(['"])use strict\2;?/, '$1');
    var conservar = [];
    for (var intento = 0; intento < 30; intento++) {
      var codigo = aVar(texto, conservar);
      try {
        (0, eval)(codigo + '\n//# sourceURL=pf-pagina-' + (++contadorScripts) + '.js');
        return;
      } catch (e) {
        var m = e instanceof SyntaxError && REDECLARADO.exec(e.message);
        var nombre = m && (m[1] || m[2] || m[3]);
        if (nombre && conservar.indexOf(nombre) === -1) { conservar.push(nombre); continue; }
        if (nombre) { try { (0, eval)('{\n' + aVar(texto, conservar) + '\n}'); return; } catch (e2) { e = e2; } }
        setTimeout(function () { throw e; }); // se reporta como cualquier error de script
        return;
      }
    }
  }
  var contadorScripts = 0;
  function ejecutarScripts(raiz, url) {
    var lista = Array.prototype.slice.call(raiz.querySelectorAll('script'));
    var cadena = Promise.resolve();
    lista.forEach(function (viejo) {
      cadena = cadena.then(function () {
        if (!esEjecutable(viejo)) return;
        if (viejo.hasAttribute('src')) {
          var src = srcAbsoluta(viejo);
          if (scriptsCargados[src] || libreriaYaPresente(src)) return;
          scriptsCargados[src] = true;
          return cargarScriptExterno(viejo);
        }
        if (esMatomo(viejo)) {
          var paq = window._paq;
          if (paq && paq.push) { paq.push(['setCustomUrl', url]); paq.push(['setDocumentTitle', document.title]); paq.push(['trackPageView']); }
          return;
        }
        if ((viejo.type || '').toLowerCase() === 'module') {
          var s = document.createElement('script');
          Array.prototype.forEach.call(viejo.attributes, function (a) { s.setAttribute(a.name, a.value); });
          s.textContent = viejo.textContent;
          viejo.replaceWith(s);
          return;
        }
        var texto = viejo.textContent;
        var marca = document.createElement('script');
        marca.type = 'text/pf-ejecutado'; // queda en el DOM para reconocer sus listeners al salir
        marca.textContent = aVar(texto);
        viejo.replaceWith(marca);
        ejecutarEnLinea(texto);
      });
    });
    return cadena;
  }

  function aplicar(html, url, opciones) {
    var doc = new DOMParser().parseFromString(html, 'text/html');
    var meta = doc.querySelector('meta[name="pf-nav"]');
    if (meta && meta.getAttribute('content') === 'recargar') { location.assign(url); return Promise.resolve(); }
    if (!doc.body) { location.assign(url); return Promise.resolve(); }
    // La URL cambia ANTES de insertar nada: las rutas relativas del HTML nuevo
    // (CSS, imágenes, scripts) se resuelven contra la dirección de la página nueva.
    if (opciones.historial === 'push') history.pushState({ pfNav: true, y: 0 }, '', url);
    else if (opciones.historial === 'replace') history.replaceState({ pfNav: true, y: 0 }, '', url);
    return actualizarHead(doc.head).then(function () {
      limpiarPagina();
      // Ventanas modales abiertas por Bootstrap: su fondo y el bloqueo de scroll.
      document.querySelectorAll('.modal-backdrop, .offcanvas-backdrop').forEach(function (b) { b.remove(); });
      // <html> y <body>: atributos de la página nueva (clases de layout, etc.).
      Array.prototype.slice.call(document.body.attributes).forEach(function (a) { document.body.removeAttribute(a.name); });
      Array.prototype.forEach.call(doc.body.attributes, function (a) { document.body.setAttribute(a.name, a.value); });
      if (doc.documentElement.getAttribute('lang')) document.documentElement.setAttribute('lang', doc.documentElement.getAttribute('lang'));
      var nuevos = document.importNode(doc.body, true);
      textoPagina = '';
      // Se ejecutan como en una carga normal: el texto ya transformado es el
      // que se compara al salir de esta página.
      var temporal = document.createDocumentFragment();
      while (nuevos.firstChild) temporal.appendChild(nuevos.firstChild);
      document.body.replaceChildren(temporal);
      // Scripts del <head> nuevo (otro layout, p. ej. del sitio al panel admin):
      // se agregan al final de <body> para que corran antes que los de la página.
      var antesDe = document.body.firstChild; // en orden: jQuery antes que sus plugins
      Array.prototype.forEach.call(doc.head.querySelectorAll('script'), function (s) {
        if (!esEjecutable(s)) return;
        if (!s.hasAttribute('src')) {
          var igual = Array.prototype.some.call(document.head.querySelectorAll('script:not([src])'), function (x) { return x.textContent === s.textContent; });
          if (igual) return;
        }
        document.body.insertBefore(document.importNode(s, true), antesDe);
      });
      if (barra) document.documentElement.appendChild(barra);
      diferidos = [];
      return ejecutarScripts(document.body, url).then(function () {
        textoPagina = textoScripts(document);
        var pendientes = diferidos; diferidos = null;
        pendientes.forEach(function (fn) { try { fn.call(document, new Event('DOMContentLoaded')); } catch (e) { setTimeout(function () { throw e; }); } });
        document.dispatchEvent(new CustomEvent('pf:pagina', { detail: { url: url } }));
        renderizarGoogle();
        var destino = new URL(url, location.href);
        var anclaEl = destino.hash && document.getElementById(decodeURIComponent(destino.hash.slice(1)));
        if (typeof opciones.y === 'number') window.scrollTo(0, opciones.y);
        else if (anclaEl) anclaEl.scrollIntoView();
        else window.scrollTo(0, 0);
        var foco = document.querySelector('[autofocus]') || document.querySelector('main, h1');
        if (foco && foco.focus && !foco.hasAttribute('autofocus')) { foco.setAttribute('tabindex', '-1'); foco.focus({ preventScroll: true }); foco.removeAttribute('tabindex'); }
        else if (foco && foco.focus) foco.focus({ preventScroll: true });
      });
    });
  }

  function esHtml(res) { return /text\/html|application\/xhtml/i.test(res.headers.get('content-type') || ''); }
  function nombreDescarga(res) {
    var cd = res.headers.get('content-disposition') || '';
    var m = /filename\*?=(?:UTF-8'')?"?([^";]+)/i.exec(cd);
    return m ? decodeURIComponent(m[1]) : null;
  }

  function guardarScroll() {
    try { history.replaceState(Object.assign({}, history.state || {}, { pfNav: true, y: window.scrollY }), '', location.href); } catch (e) { /* sin historial */ }
  }

  function visitar(url, opciones) {
    opciones = opciones || {};
    var mia = ++cargando;
    progreso(true);
    var init = { credentials: 'same-origin', headers: { 'X-PF-Nav': '1' }, cache: 'no-store' };
    if (opciones.metodo === 'POST') { init.method = 'POST'; init.body = opciones.cuerpo; }
    return fetch(url, init).then(function (res) {
      if (mia !== cargando) return;
      if (!esHtml(res)) {
        // Descarga o respuesta que no es página: GET → navegación normal; POST → se baja el archivo.
        if (opciones.metodo === 'POST' && nombreDescarga(res)) {
          return res.blob().then(function (b) {
            var a = document.createElement('a'); a.href = URL.createObjectURL(b); a.download = nombreDescarga(res); document.body.appendChild(a); a.click(); a.remove();
            progreso(false);
          });
        }
        if (opciones.metodo === 'POST') { location.reload(); return; }
        location.assign(url); return;
      }
      var final = res.url || url;
      if (!urlInterna(final) && new URL(final).origin !== location.origin) { location.assign(final); return; }
      return res.text().then(function (html) {
        if (mia !== cargando) return;
        var dest = new URL(final, location.href);
        var hash = new URL(url, location.href).hash;
        if (hash && !dest.hash) dest.hash = hash;
        return aplicar(html, dest.href, { historial: opciones.historial || 'push', y: opciones.y }).then(function () { progreso(false); });
      });
    }).catch(function (e) {
      if (mia !== cargando) return;
      if (window.console) console.warn('[pfNav] navegación normal por error:', e);
      if (opciones.metodo === 'POST') { progreso(false); return Promise.reject(e); }
      location.assign(url);
    });
  }

  // ---------- Interceptores ----------
  // En window (fase de burbuja): corren después de los listeners de la página
  // en document, así un preventDefault() de la página se respeta.
  function alClic(e) {
    if (e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
    var a = e.target.closest && e.target.closest('a[href]');
    if (!a || excluidoPor(a)) return;
    if ((a.getAttribute('target') && a.getAttribute('target') !== '_self') || a.hasAttribute('download')) return;
    var href = a.getAttribute('href');
    if (!href || href.charAt(0) === '#' || /^(javascript|mailto|tel|sms|whatsapp):/i.test(href)) return;
    var u = urlInterna(a.href, true);
    if (!u) return;
    if (u.pathname === location.pathname && u.search === location.search && u.hash) return; // solo ancla
    e.preventDefault();
    if (!puedeSalir()) return;
    guardarScroll();
    visitar(u.href);
  }
  function alEnviar(e) {
    if (e.defaultPrevented) return;
    var form = e.target;
    if (!form || form.tagName !== 'FORM' || excluidoPor(form) || excluidoPor(e.submitter)) return;
    var target = (e.submitter && e.submitter.getAttribute('formtarget')) || form.getAttribute('target');
    if (target && target !== '_self') return;
    var metodo = ((e.submitter && e.submitter.getAttribute('formmethod')) || form.getAttribute('method') || 'GET').toUpperCase();
    if (metodo === 'DIALOG') return;
    var accion = (e.submitter && e.submitter.getAttribute('formaction')) || form.getAttribute('action') || location.href;
    var u = urlInterna(accion);
    if (!u) return;
    var datos;
    try { datos = new FormData(form, e.submitter || undefined); } catch (err) { datos = new FormData(form); if (e.submitter && e.submitter.name) datos.append(e.submitter.name, e.submitter.value); }
    e.preventDefault();
    if (metodo === 'GET' && !puedeSalir()) return;
    guardarScroll();
    if (metodo === 'GET') {
      u.search = new URLSearchParams(datos).toString();
      visitar(u.href);
      return;
    }
    // Evita el doble envío mientras llega la respuesta (doble clic).
    if (form.dataset.pfNavEnviando === '1') return;
    form.dataset.pfNavEnviando = '1';
    var boton = e.submitter;
    if (boton) boton.disabled = true;
    visitar(u.href, { metodo: 'POST', cuerpo: datos }).catch(function () {
      // Sin conexión o el servidor mandó a otro dominio: envío normal.
      delete form.dataset.pfNavEnviando;
      if (boton) boton.disabled = false;
      HTMLFormElement.prototype.submit.call(form);
    }).then(function () {
      if (form.isConnected) { delete form.dataset.pfNavEnviando; if (boton) boton.disabled = false; }
    });
  }

  window.pfNav = {
    soportado: soportado,
    /** Navega a una URL sin recargar (o normal si no se puede). */
    ir: function (url, opciones) {
      var u = soportado && urlInterna(url, true);
      if (!u) { location.assign(url); return; }
      guardarScroll();
      return visitar(u.href, opciones || {});
    },
    /** Vuelve a pedir la página actual y la reemplaza, conservando el scroll. */
    recargar: function () {
      if (!soportado || !urlInterna(location.href)) { location.reload(); return; }
      return visitar(location.href, { historial: 'replace', y: window.scrollY });
    },
    _aVar: aVar,
  };
  if (!soportado) return;

  if ('scrollRestoration' in history) history.scrollRestoration = 'manual';
  addOrig.call(window, 'click', alClic);
  addOrig.call(window, 'submit', alEnviar);
  addOrig.call(window, 'popstate', function (e) {
    if (!e.state || !e.state.pfNav) { location.reload(); return; }
    visitar(location.href, { historial: 'none', y: e.state.y || 0 });
  });
  // Carga inicial: estado en el historial y lo que ya está en la página.
  addOrig.call(document, 'DOMContentLoaded', function () {
    try { history.replaceState(Object.assign({}, history.state || {}, { pfNav: true }), '', location.href); } catch (e) { /* nada */ }
    marcarCargados(document);
    textoPagina = textoScripts(document);
  });
})();
