/*
 * Tablas del panel de admin (2026-12-03). Un solo lugar para que TODAS las
 * tablas se comporten igual; lo carga panel/admin/_footer.php.
 *
 * 1. Títulos fijos: CSS en platform.css (.pf-admin-body .table-responsive
 *    con max-height y thead sticky). Aquí solo se marca la columna de
 *    «Acciones» fija (antes vivía en _footer.php).
 *
 * 2. Buscador + filtros por columna en el navegador, sin recargar, para
 *    tablas con 5+ filas: el buscador ignora acentos y mayúsculas; los
 *    filtros salen solos para columnas con pocos valores repetidos (estado,
 *    método, rol…). Se recalculan si la tabla cambia (búsquedas en vivo,
 *    borrados por Ajax). Se omite:
 *      - en tablas con data-sin-filtros o dentro de [data-filtros-servidor]
 *        (la página ya filtra en el servidor);
 *      - en tablas que son formularios de captura (inputs de texto, textarea);
 *      - el buscador, si la página ya tiene su propio input[type=search].
 *
 * 3. Filtros del servidor asíncronos: si la página marca zonas con
 *    [data-filtro-region], los <form method="get"> y los enlaces a la misma
 *    página (botones Todos/Reales/Prueba, «Limpiar») se cargan con fetch y
 *    solo se reemplazan esas zonas; la URL se actualiza con replaceState.
 *    Si algo no cuadra (sesión vencida, otra estructura), cae a navegación
 *    normal, así que nunca deja la página a medias.
 */
(function () {
  'use strict';
  var main = document.querySelector('.ra-admin-content');
  if (!main) return;

  function norm(s) {
    return String(s || '').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase().replace(/\s+/g, ' ').trim();
  }
  function esc(s) {
    return String(s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; });
  }

  /* ---------- 2. Buscador y filtros en el navegador ---------- */

  var estados = {}; // índice de tabla → { q, filtros: {col: valor} }
  var FECHA = /^(\d{1,2}\/\d{1,2}\/\d{2,4}|\d{4}-\d{2}-\d{2})/;

  function tablas() { return Array.prototype.slice.call(main.querySelectorAll('.table-responsive > table')); }

  function filasDatos(tabla) {
    var cuerpo = tabla.tBodies[0];
    if (!cuerpo) return [];
    return Array.prototype.filter.call(cuerpo.rows, function (tr) {
      return !tr.classList.contains('pf-tabla-vacia') && tr.cells.length > 1;
    });
  }

  function valorCelda(td) {
    if (!td) return '';
    var badges = td.querySelectorAll('.badge');
    if (badges.length === 1) return badges[0].textContent.replace(/\s+/g, ' ').trim();
    var sel = td.querySelector('select');
    if (sel && sel.selectedIndex >= 0) return sel.options[sel.selectedIndex].text.replace(/\s+/g, ' ').trim();
    return (td.innerText || td.textContent || '').split('\n')[0].replace(/\s+/g, ' ').trim();
  }

  function cabeceras(tabla) {
    var filas = tabla.tHead ? tabla.tHead.rows : [];
    return filas.length ? Array.prototype.slice.call(filas[filas.length - 1].cells) : [];
  }

  function columnasFiltrables(tabla) {
    var ths = cabeceras(tabla);
    var filas = filasDatos(tabla);
    var columnas = [];
    ths.forEach(function (th, i) {
      var titulo = (th.textContent || '').replace(/\s+/g, ' ').trim();
      if (!titulo || norm(titulo) === 'acciones' || th.colSpan > 1) return;
      var valores = {};
      var conValor = 0;
      var invalida = false;
      filas.forEach(function (tr) {
        var v = valorCelda(tr.cells[i]);
        if (!v) return;
        if (v.length > 40 || FECHA.test(v)) { invalida = true; return; }
        conValor++;
        valores[v] = (valores[v] || 0) + 1;
      });
      var lista = Object.keys(valores);
      if (invalida || lista.length < 2 || lista.length > 12 || lista.length >= conValor) return;
      lista.sort(function (a, b) { return a.localeCompare(b, 'es'); });
      columnas.push({ indice: i, titulo: titulo, valores: lista });
    });
    return columnas;
  }

  function aplicar(tabla, idx) {
    var est = estados[idx];
    var palabras = norm(est.q).split(' ').filter(Boolean);
    var filas = filasDatos(tabla);
    var visibles = 0;
    filas.forEach(function (tr) {
      var ok = true;
      if (palabras.length) {
        var texto = norm(tr.innerText || tr.textContent);
        ok = palabras.every(function (p) { return texto.indexOf(p) !== -1; });
      }
      if (ok) {
        Object.keys(est.filtros).forEach(function (col) {
          if (ok && est.filtros[col] !== '' && valorCelda(tr.cells[col]) !== est.filtros[col]) ok = false;
        });
      }
      tr.hidden = !ok;
      if (ok) visibles++;
    });
    var barra = tabla.closest('.table-responsive').previousElementSibling;
    if (barra && barra.classList.contains('pf-tabla-herramientas')) {
      var conteo = barra.querySelector('.pf-tabla-conteo');
      var filtrando = palabras.length || Object.keys(est.filtros).some(function (c) { return est.filtros[c] !== ''; });
      conteo.textContent = filtrando ? visibles + ' de ' + filas.length : filas.length + ' en total';
      conteo.classList.toggle('text-danger', filtrando && visibles === 0);
      var limpiar = barra.querySelector('.pf-tabla-limpiar');
      if (limpiar) limpiar.hidden = !filtrando;
    }
  }

  function pintarSelects(barra, tabla, idx) {
    var est = estados[idx];
    var zona = barra.querySelector('.pf-tabla-selects');
    var columnas = columnasFiltrables(tabla);
    var vigentes = {};
    zona.innerHTML = columnas.map(function (c) {
      var actual = est.filtros[c.indice] || '';
      if (actual && c.valores.indexOf(actual) === -1) c.valores.push(actual);
      vigentes[c.indice] = actual;
      return '<select class="form-select form-select-sm w-auto" data-col="' + c.indice + '" aria-label="Filtrar por ' + esc(c.titulo) + '">' +
        '<option value="">' + esc(c.titulo) + ': todos</option>' +
        c.valores.map(function (v) { return '<option value="' + esc(v) + '"' + (v === actual ? ' selected' : '') + '>' + esc(v) + '</option>'; }).join('') +
        '</select>';
    }).join('');
    est.filtros = vigentes;
  }

  function mejorarTabla(tabla, idx, paginaTieneBuscador) {
    var cont = tabla.closest('.table-responsive');
    // Columna «Acciones» fija (antes en _footer.php).
    var ultima = tabla.querySelector('thead tr > th:last-child');
    if (ultima && norm(ultima.textContent) === 'acciones') cont.classList.add('pf-tabla-acciones-fijas');

    if (tabla.dataset.pfTablaLista) return;
    tabla.dataset.pfTablaLista = '1';
    if (tabla.hasAttribute('data-sin-filtros') || tabla.closest('[data-filtros-servidor]')) return;
    if (!tabla.tHead || !tabla.tBodies[0]) return;
    // Tablas que son formularios de captura (campos de texto en las filas) no
    // se filtran; los selects de edición en línea (p. ej. rol) sí se leen.
    if (tabla.tBodies[0].querySelector('textarea, input:not([type=hidden]):not([type=checkbox]):not([type=radio]):not([type=submit]):not([type=button])')) return;

    var conBuscador = !paginaTieneBuscador;
    var barra = null;
    estados[idx] = estados[idx] || { q: '', filtros: {} };

    function construir() {
      if (barra || filasDatos(tabla).length < 5) return;
      if (!conBuscador && !columnasFiltrables(tabla).length) return;
      barra = document.createElement('div');
      barra.className = 'pf-tabla-herramientas d-flex flex-wrap gap-2 align-items-center mb-2';
      barra.innerHTML =
        (conBuscador ? '<div class="input-group input-group-sm pf-tabla-buscar-grupo"><span class="input-group-text"><i class="bi bi-search"></i></span>' +
          '<input type="search" class="form-control pf-tabla-buscar" placeholder="Buscar en la tabla" aria-label="Buscar en la tabla" autocomplete="off"></div>' : '') +
        '<div class="pf-tabla-selects d-flex flex-wrap gap-2"></div>' +
        '<button type="button" class="btn btn-sm btn-link text-secondary pf-tabla-limpiar" hidden><i class="bi bi-x-lg"></i> Limpiar</button>' +
        '<span class="small text-muted ms-auto pf-tabla-conteo"></span>';
      cont.parentNode.insertBefore(barra, cont);
      var buscar = barra.querySelector('.pf-tabla-buscar');
      if (buscar) {
        buscar.value = estados[idx].q;
        buscar.addEventListener('input', function () { estados[idx].q = buscar.value; aplicar(tabla, idx); });
      }
      barra.addEventListener('change', function (e) {
        var sel = e.target.closest('select[data-col]');
        if (!sel) return;
        estados[idx].filtros[sel.dataset.col] = sel.value;
        aplicar(tabla, idx);
      });
      barra.querySelector('.pf-tabla-limpiar').addEventListener('click', function () {
        estados[idx] = { q: '', filtros: {} };
        if (buscar) buscar.value = '';
        pintarSelects(barra, tabla, idx);
        aplicar(tabla, idx);
      });
    }

    function refrescar() {
      construir();
      if (!barra) return;
      pintarSelects(barra, tabla, idx);
      aplicar(tabla, idx);
    }
    refrescar();

    // Si la tabla se vuelve a pintar (búsqueda en vivo, borrado por Ajax),
    // se recalculan opciones y conteo con las filas nuevas.
    var pendiente = null;
    new MutationObserver(function () {
      clearTimeout(pendiente);
      pendiente = setTimeout(refrescar, 60);
    }).observe(tabla.tBodies[0], { childList: true });
  }

  function mejorarTodo() {
    var paginaTieneBuscador = !!main.querySelector('input[type=search]:not(.pf-tabla-buscar)');
    tablas().forEach(function (t, i) { mejorarTabla(t, i, paginaTieneBuscador); });
  }
  mejorarTodo();

  /* ---------- 3. Filtros del servidor sin recargar ---------- */

  function regiones() { return main.querySelectorAll('[data-filtro-region]'); }
  if (!regiones().length) return;

  var controlador = null;

  function urlDeForm(form) {
    var params = new URLSearchParams();
    new FormData(form).forEach(function (v, k) { if (String(v) !== '') params.append(k, v); });
    var accion = form.getAttribute('action') || location.pathname;
    var u = new URL(accion, location.href);
    u.search = params.toString();
    return u.toString();
  }

  function sincronizarForms(doc, origen) {
    var nuevos = doc.querySelectorAll('.ra-admin-content form[method="get"], .ra-admin-content form[method="GET"]');
    var actuales = main.querySelectorAll('form[method="get"], form[method="GET"]');
    Array.prototype.forEach.call(actuales, function (form, i) {
      var par = nuevos[i];
      if (!par || form.closest('[data-filtro-region]')) return;
      Array.prototype.forEach.call(form.elements, function (el) {
        if (!el.name) return;
        // El form que originó la búsqueda conserva lo que el usuario está
        // escribiendo; solo se actualizan sus campos ocultos.
        if (form === origen && el.type !== 'hidden') return;
        var otro = par.elements[el.name];
        if (!otro || otro.length > 1 && !otro.tagName) return;
        if (el.type === 'checkbox' || el.type === 'radio') el.checked = otro.checked;
        else el.value = otro.value;
      });
    });
  }

  function cargar(url, origen) {
    if (controlador) controlador.abort();
    controlador = new AbortController();
    main.classList.add('pf-filtrando');
    fetch(url, { credentials: 'same-origin', signal: controlador.signal })
      .then(function (r) {
        if (!r.ok) throw new Error('HTTP ' + r.status);
        if (r.redirected && new URL(r.url).pathname !== location.pathname) throw new Error('redirigido');
        return r.text();
      })
      .then(function (html) {
        var doc = new DOMParser().parseFromString(html, 'text/html');
        var nuevas = doc.querySelectorAll('.ra-admin-content [data-filtro-region]');
        var actuales = regiones();
        if (nuevas.length !== actuales.length) throw new Error('estructura distinta');
        // Si el usuario está escribiendo en un campo que vive dentro de una
        // zona, se conserva lo tecleado (pudo seguir escribiendo mientras
        // llegaba la respuesta), el foco y el cursor.
        var activo = document.activeElement;
        var foco = activo && activo.name && activo.closest('[data-filtro-region]') && /^(search|text)$/.test(activo.type)
          ? { name: activo.name, value: activo.value, ini: activo.selectionStart, fin: activo.selectionEnd } : null;
        Array.prototype.forEach.call(actuales, function (r, i) { r.replaceWith(document.importNode(nuevas[i], true)); });
        if (foco) {
          var nuevo = main.querySelector('[data-filtro-region] [name="' + foco.name.replace(/"/g, '') + '"]');
          if (nuevo) {
            nuevo.value = foco.value;
            nuevo.focus();
            try { nuevo.setSelectionRange(foco.ini, foco.fin); } catch (err) { /* tipo sin selección */ }
          }
        }
        sincronizarForms(doc, origen);
        history.replaceState(history.state, '', url);
        main.classList.remove('pf-filtrando');
        mejorarTodo();
        document.dispatchEvent(new CustomEvent('pf:filtro-actualizado'));
      })
      .catch(function (e) {
        if (e && e.name === 'AbortError') return;
        main.classList.remove('pf-filtrando');
        (window.pfNav ? pfNav.ir(url) : location.assign(url));
      });
  }

  function formFiltro(el) {
    var f = el && el.closest('form');
    return f && (f.getAttribute('method') || '').toLowerCase() === 'get' && main.contains(f) ? f : null;
  }

  main.addEventListener('submit', function (e) {
    var f = formFiltro(e.target);
    if (!f) return;
    e.preventDefault();
    cargar(urlDeForm(f), f);
  });

  main.addEventListener('change', function (e) {
    var f = formFiltro(e.target);
    if (!f || e.target.matches('input[type=search], input[type=text]')) return;
    cargar(urlDeForm(f), f);
  });

  var espera = null;
  main.addEventListener('input', function (e) {
    var f = formFiltro(e.target);
    if (!f || !e.target.matches('input[type=search], input[type=text]')) return;
    clearTimeout(espera);
    espera = setTimeout(function () { cargar(urlDeForm(f), f); }, 350);
  });

  main.addEventListener('click', function (e) {
    // [data-filtro-limpiar]: vacía los campos visibles de su form y recarga.
    var limpiar = e.target.closest('[data-filtro-limpiar]');
    var fl = limpiar && formFiltro(limpiar);
    if (fl) {
      e.preventDefault();
      Array.prototype.forEach.call(fl.elements, function (el) {
        if (!el.name || el.type === 'hidden') return;
        if (el.type === 'checkbox' || el.type === 'radio') el.checked = false;
        else el.value = '';
      });
      cargar(urlDeForm(fl), fl);
      return;
    }
    var a = e.target.closest('a[href]');
    if (!a || e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || a.target) return;
    if (!a.closest('[data-filtro-region], .pf-filtro-tipo, form')) return;
    var u = new URL(a.href, location.href);
    if (u.origin !== location.origin || u.pathname !== location.pathname || u.hash) return;
    e.preventDefault();
    cargar(u.toString(), null);
  });
})();
