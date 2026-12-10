<?php
// «Mi red» (pedido 2026-12-10): modal «Detalles» de cada afiliado(a) y modal
// «Árbol ampliado» (árbol completo con métricas, búsqueda, filtros, tabla y
// CSV). Datos de backend/red_equipo_api.php (solo personas de la propia red).
// Lo incluye _comisiones_red.php cuando hay equipo.
$redApi = rtrim(BASE_URL, '/') . '/backend/red_equipo_api.php';
?>
<div class="modal fade" id="redDetalleModal" tabindex="-1" aria-labelledby="redDetalleTitulo" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-scrollable modal-fullscreen-sm-down"><div class="modal-content">
    <div class="modal-header">
      <div><h2 class="modal-title h5 mb-0" id="redDetalleTitulo">Detalles</h2><div class="small text-muted" id="redDetalleSub"></div></div>
      <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
    </div>
    <div class="modal-body" id="redDetalleCuerpo"><div class="text-center text-muted py-5"><div class="spinner-border spinner-border-sm"></div> Cargando…</div></div>
  </div></div>
</div>

<div class="modal fade" id="redAmpliadoModal" tabindex="-1" aria-labelledby="redAmpliadoTitulo" aria-hidden="true">
  <div class="modal-dialog modal-fullscreen"><div class="modal-content">
    <div class="modal-header">
      <h2 class="modal-title h5 mb-0" id="redAmpliadoTitulo"><i class="bi bi-diagram-3"></i> Tu red ampliada</h2>
      <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
    </div>
    <div class="modal-body bg-light">
      <div class="row g-2 mb-3" id="redAmpResumen"></div>
      <div class="d-flex flex-wrap gap-2 align-items-center mb-3">
        <input type="search" class="form-control form-control-sm" style="max-width:240px" id="redAmpBuscar" placeholder="Buscar por nombre…" aria-label="Buscar por nombre">
        <select class="form-select form-select-sm" style="max-width:150px" id="redAmpNivel" aria-label="Nivel"><option value="">Todos los niveles</option><option value="1">Nivel 1</option><option value="2">Nivel 2</option><option value="3">Nivel 3</option></select>
        <select class="form-select form-select-sm" style="max-width:230px" id="redAmpFiltro" aria-label="Filtrar">
          <option value="">Todas las personas</option>
          <option value="activo">Promotores activos</option>
          <option value="sin_activar">Sin activar</option>
          <option value="sin">No son promotores</option>
          <option value="pendiente">Con un pago sin terminar</option>
          <option value="vendio">Vendieron este mes</option>
          <option value="sinventas">Sin ventas este mes</option>
          <option value="nota">Con nota de seguimiento</option>
        </select>
        <div class="btn-group btn-group-sm" role="group" aria-label="Vista">
          <button type="button" class="btn btn-dark" data-red-vista="arbol"><i class="bi bi-diagram-3"></i> Árbol</button>
          <button type="button" class="btn btn-outline-dark" data-red-vista="tabla"><i class="bi bi-table"></i> Tabla</button>
        </div>
        <span data-red-solo-arbol>
          <button type="button" class="btn btn-sm btn-outline-secondary" data-red-plegar="1">Expandir todo</button>
          <button type="button" class="btn btn-sm btn-outline-secondary" data-red-plegar="0">Contraer todo</button>
        </span>
        <button type="button" class="btn btn-sm btn-outline-dark ms-auto" id="redAmpCsv"><i class="bi bi-download"></i> Descargar (CSV)</button>
      </div>
      <div id="redAmpContenido"><div class="text-center text-muted py-5"><div class="spinner-border spinner-border-sm"></div> Cargando…</div></div>
    </div>
  </div></div>
</div>

<style>
  #redAmpContenido .red-nodo { border-left: 3px solid #dee2e6; }
  #redAmpContenido .red-nodo[data-estado="activo"] { border-left-color: #198754; }
  #redAmpContenido .red-nodo[data-estado="sin_activar"] { border-left-color: #ffc107; }
  #redAmpContenido .red-hijos { margin-left: 1.25rem; padding-left: .75rem; border-left: 1px dashed #ced4da; }
  #redAmpContenido mark { padding: 0 .1em; }
  /* El detalle se abre encima del árbol ampliado. */
  #redDetalleModal { z-index: 1070; }
  .modal-backdrop ~ .modal-backdrop { z-index: 1065; }
</style>
<script>
(function () {
  if (window.__redDetalle) return; window.__redDetalle = true;
  var API = <?= json_encode($redApi) ?>, CSRF = <?= json_encode(csrf_token()) ?>;
  var esc = function (v) { var d = document.createElement('div'); d.textContent = v == null ? '' : String(v); return d.innerHTML; };
  var dinero = function (v) { return '$' + Number(v || 0).toLocaleString('es-MX', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); };
  var fecha = function (f) { if (!f) return '—'; var p = f.split('-'); return p.length === 3 ? p[2] + '/' + p[1] + '/' + p[0] : f; };
  var estCls = { activo: 'bg-success', sin_activar: 'bg-warning text-dark', sin: 'bg-light text-dark border' };
  function badgeEstado(e, t) { return '<span class="badge ' + (estCls[e] || 'bg-danger') + '">' + esc(t) + '</span>'; }
  function modal(id) { return bootstrap.Modal.getOrCreateInstance(document.getElementById(id)); }
  function getJSON(url) {
    return fetch(url, { credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } })
      .then(function (r) { return r.json(); })
      .then(function (d) { if (!d.success) throw new Error(d.message || 'No se pudo cargar.'); return d; });
  }

  /* ───── Detalles de una persona ───── */
  function abrirDetalle(id) {
    var cuerpo = document.getElementById('redDetalleCuerpo');
    document.getElementById('redDetalleTitulo').textContent = 'Detalles';
    document.getElementById('redDetalleSub').textContent = '';
    cuerpo.innerHTML = '<div class="text-center text-muted py-5"><div class="spinner-border spinner-border-sm"></div> Cargando…</div>';
    modal('redDetalleModal').show();
    getJSON(API + '?accion=persona&id=' + encodeURIComponent(id)).then(function (d) { pintarDetalle(d.persona); })
      .catch(function (e) { cuerpo.innerHTML = '<div class="alert alert-danger">' + esc(e.message || 'No se pudo cargar.') + '</div>'; });
  }
  function seccion(titulo, html) { return '<h3 class="h6 fw-bold mt-4 mb-2">' + titulo + '</h3>' + html; }
  function pintarDetalle(p) {
    document.getElementById('redDetalleTitulo').textContent = p.nombre;
    document.getElementById('redDetalleSub').textContent = (p.correo ? p.correo + ' · ' : '') + 'Nivel ' + p.nivel + ' · patrocinador(a): ' + p.patrocinador;
    var pagado = p.compras.filter(function (c) { return c.ok; }).reduce(function (s, c) { return s + c.monto; }, 0);
    var pend = p.compras.filter(function (c) { return !c.ok && !c.resuelto; }).length;
    var h = '<div class="d-flex flex-wrap gap-2 mb-3">' + badgeEstado(p.estado, p.estado_txt)
      + (p.alta_tipo ? '<span class="badge bg-light text-dark border">' + esc(p.alta_tipo) + '</span>' : '')
      + (p.membresia && (p.membresia.estado === 'activa' || p.membresia.estado === 'gracia') ? '<span class="badge bg-info text-dark">Membresía activa</span>' : '')
      + (pend ? '<span class="badge bg-warning text-dark">' + pend + ' pago' + (pend === 1 ? '' : 's') + ' sin terminar</span>' : '') + '</div>';
    // Tarjetas de resumen
    var tiles = [['Compró', dinero(pagado)], ['Vendió este mes', dinero(p.ventas_mes)], ['Te ha generado', dinero(p.para_mi)], ['Su equipo / clientes', p.equipo.length + ' / ' + p.clientes]];
    h += '<div class="row g-2">' + tiles.map(function (t) { return '<div class="col-6 col-md-3"><div class="border rounded-3 p-2 bg-white h-100"><div class="small text-muted">' + t[0] + '</div><div class="fw-bold">' + t[1] + '</div></div></div>'; }).join('') + '</div>';
    // Herramientas de contacto
    var tools = '';
    if (p.whatsapp) {
      var msg = 'Hola ' + p.nombre + ', soy de tu equipo en Academia Arjuna. ¿Cómo vas? ¿Te puedo ayudar en algo?';
      tools += '<a class="btn btn-sm btn-success" target="_blank" rel="noopener" href="https://wa.me/' + (p.whatsapp.length === 10 ? '52' + p.whatsapp : p.whatsapp) + '?text=' + encodeURIComponent(msg) + '"><i class="bi bi-whatsapp"></i> Escribirle por WhatsApp</a>';
    }
    if (pend && p.whatsapp) {
      var msg2 = 'Hola ' + p.nombre + ', vi que tu compra quedó pendiente. ¿Te ayudo a terminarla?';
      tools += ' <a class="btn btn-sm btn-outline-success" target="_blank" rel="noopener" href="https://wa.me/' + (p.whatsapp.length === 10 ? '52' + p.whatsapp : p.whatsapp) + '?text=' + encodeURIComponent(msg2) + '"><i class="bi bi-chat-dots"></i> Ayudarle a terminar su pago</a>';
    }
    h += tools ? '<div class="d-flex flex-wrap gap-2 mt-3">' + tools + '</div>' : '<div class="small text-muted mt-3"><i class="bi bi-info-circle"></i> No compartió su WhatsApp con su equipo.</div>';
    // Cómo llegó
    h += seccion('<i class="bi bi-signpost-split"></i> Cómo llegó', '<ul class="small mb-1">' + p.como.map(function (c) { return '<li>' + esc(c) + '</li>'; }).join('') + '</ul>'
      + '<div class="small text-muted">Cuenta creada: ' + fecha(p.registro) + ' · en tu red desde: ' + fecha(p.alta) + ' · último ingreso: ' + fecha(p.ultimo_login) + (p.ciudad ? ' · ' + esc(p.ciudad) : '') + (p.terminos ? ' · aceptó términos: ' + fecha(p.terminos) : '') + '</div>');
    // Compras
    var compras = p.compras.length ? '<div class="table-responsive"><table class="table table-sm align-middle small mb-0"><thead><tr><th>Producto</th><th class="text-end">Monto</th><th>Estado</th><th>Fecha</th></tr></thead><tbody>'
      + p.compras.map(function (c) { return '<tr><td>' + esc(c.item) + (c.prueba ? ' <span class="badge bg-secondary">prueba</span>' : '') + '</td><td class="text-end">' + dinero(c.monto) + '</td><td><span class="badge ' + (c.ok ? 'bg-success' : (c.resuelto ? 'bg-light text-muted border' : 'bg-warning text-dark')) + '">' + esc(c.estado) + '</span> <span class="text-muted">' + esc(c.metodo) + '</span></td><td>' + fecha(c.fecha) + '</td></tr>'; }).join('')
      + '</tbody></table></div>' : '<p class="small text-muted mb-0">Todavía no ha comprado nada.</p>';
    if (p.membresia) compras += '<div class="small mt-2">Membresía: <strong>' + esc(p.membresia.nombre) + '</strong> · ' + esc(p.membresia.estado) + (p.membresia.hasta ? ' hasta ' + fecha(p.membresia.hasta) : '') + '</div>';
    h += seccion('<i class="bi bi-bag"></i> Sus compras', compras);
    // Ventas
    if (p.estado !== 'sin') {
      h += seccion('<i class="bi bi-graph-up"></i> Sus ventas como promotor(a)', p.ventas.length ? '<div class="table-responsive"><table class="table table-sm align-middle small mb-0"><thead><tr><th>Producto</th><th class="text-end">Monto</th><th>Estado</th><th>Fecha</th></tr></thead><tbody>'
        + p.ventas.map(function (v) { return '<tr><td>' + esc(v.item) + '</td><td class="text-end">' + dinero(v.monto) + '</td><td>' + esc(v.estado) + '</td><td>' + fecha(v.fecha) + '</td></tr>'; }).join('')
        + '</tbody></table></div><div class="small text-muted mt-1">No se muestran los nombres de sus clientes.</div>' : '<p class="small text-muted mb-0">Aún no tiene ventas. Puedes compartirle el tutorial «Formas de referir» desde Mi formación.</p>');
    }
    // Equipo
    if (p.equipo.length) {
      h += seccion('<i class="bi bi-people"></i> Su equipo directo (' + p.equipo.length + ')', '<div class="d-flex flex-wrap gap-2">' + p.equipo.map(function (e) {
        return e.en_red ? '<button type="button" class="btn btn-sm btn-outline-dark" data-red-detalle="' + e.id + '">' + esc(e.nombre) + '</button>' : '<span class="badge bg-light text-dark border">' + esc(e.nombre) + '</span>';
      }).join('') + '</div>');
    }
    // Nota privada
    h += seccion('<i class="bi bi-journal-text"></i> Tu nota de seguimiento', '<form id="redNotaForm"><textarea class="form-control form-control-sm" rows="3" maxlength="2000" name="nota" placeholder="Ej.: Le llamé el lunes; quiere pagar en enero.">' + esc(p.nota) + '</textarea>'
      + '<div class="d-flex justify-content-between align-items-center mt-2"><span class="small text-muted" id="redNotaEstado">' + (p.nota_fecha ? 'Actualizada el ' + fecha(p.nota_fecha) : 'Solo tú la ves.') + '</span><button class="btn btn-sm btn-dark">Guardar nota</button></div></form>');
    var cuerpo = document.getElementById('redDetalleCuerpo');
    cuerpo.innerHTML = h;
    cuerpo.scrollTop = 0;
    document.getElementById('redNotaForm').addEventListener('submit', function (e) {
      e.preventDefault();
      var fd = new FormData(this); fd.append('accion', 'nota'); fd.append('id', p.id); fd.append('csrf_token', CSRF);
      var st = document.getElementById('redNotaEstado'); st.textContent = 'Guardando…';
      fetch(API, { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) { return r.json(); })
        .then(function (d) { st.textContent = d.message || (d.success ? 'Guardada.' : 'No se pudo guardar.'); if (d.success && lista) { lista.forEach(function (x) { if (x.id === p.id) x.nota = fd.get('nota').trim() !== ''; }); } })
        .catch(function () { st.textContent = 'No se pudo guardar. Revisa tu conexión.'; });
    });
  }

  /* ───── Árbol ampliado ───── */
  var lista = null, vista = 'arbol';
  function abrirAmpliado() {
    modal('redAmpliadoModal').show();
    if (lista) return pintarAmpliado();
    getJSON(API + '?accion=lista').then(function (d) { lista = d.personas; pintarResumen(); pintarAmpliado(); })
      .catch(function (e) { document.getElementById('redAmpContenido').innerHTML = '<div class="alert alert-danger">' + esc(e.message || 'No se pudo cargar.') + '</div>'; });
  }
  function pintarResumen() {
    var n = [0, 0, 0, 0], act = 0, ventas = 0, paraMi = 0, pend = 0;
    lista.forEach(function (p) { n[p.nivel]++; if (p.estado === 'activo') act++; ventas += p.ventas_mes; paraMi += p.para_mi; if (p.compras_pend) pend++; });
    var t = [['Personas', lista.length + '<span class="small text-muted fw-normal"> (N1 ' + n[1] + ' · N2 ' + n[2] + ' · N3 ' + n[3] + ')</span>'], ['Promotores activos', act], ['Ventas del equipo este mes', dinero(ventas)], ['Te ha generado tu red', dinero(paraMi)], ['Con pago sin terminar', pend]];
    document.getElementById('redAmpResumen').innerHTML = t.map(function (x) { return '<div class="col-6 col-md"><div class="border rounded-3 p-2 bg-white h-100"><div class="small text-muted">' + x[0] + '</div><div class="fw-bold">' + x[1] + '</div></div></div>'; }).join('');
  }
  function pasaFiltro(p) {
    var q = document.getElementById('redAmpBuscar').value.trim().toLowerCase(), niv = document.getElementById('redAmpNivel').value, f = document.getElementById('redAmpFiltro').value;
    if (q && p.nombre.toLowerCase().indexOf(q) < 0) return false;
    if (niv && String(p.nivel) !== niv) return false;
    if (f === 'activo' || f === 'sin_activar' || f === 'sin') return p.estado === f;
    if (f === 'pendiente') return p.compras_pend > 0;
    if (f === 'vendio') return p.ventas_mes > 0;
    if (f === 'sinventas') return p.ventas_mes <= 0;
    if (f === 'nota') return p.nota;
    return true;
  }
  function marcar(nombre) {
    var q = document.getElementById('redAmpBuscar').value.trim();
    if (!q) return esc(nombre);
    var i = nombre.toLowerCase().indexOf(q.toLowerCase());
    return i < 0 ? esc(nombre) : esc(nombre.slice(0, i)) + '<mark>' + esc(nombre.slice(i, i + q.length)) + '</mark>' + esc(nombre.slice(i + q.length));
  }
  function nodo(p, hijosHtml, nHijos) {
    return '<div class="red-nodo bg-white rounded-3 shadow-sm p-2 my-2" data-estado="' + p.estado + '">'
      + '<div class="d-flex flex-wrap align-items-center gap-2">'
      + (nHijos ? '<button type="button" class="btn btn-sm btn-light py-0 px-1" data-red-toggle aria-expanded="true" aria-label="Mostrar u ocultar su equipo"><i class="bi bi-chevron-down"></i></button>' : '<span style="width:26px"></span>')
      + '<strong>' + marcar(p.nombre) + '</strong>'
      + '<span class="badge bg-light text-dark border">N' + p.nivel + '</span>' + badgeEstado(p.estado, p.estado_txt)
      + (p.membresia ? '<span class="badge bg-info text-dark">Membresía</span>' : '')
      + (p.compras_pend ? '<span class="badge bg-warning text-dark">Pago sin terminar</span>' : '')
      + (p.nota ? '<i class="bi bi-journal-text text-muted" title="Tiene nota de seguimiento"></i>' : '')
      + (p.prueba ? '<span class="badge bg-secondary">prueba</span>' : '')
      + '<button type="button" class="btn btn-sm btn-outline-dark py-0 px-2 ms-auto" data-red-detalle="' + p.id + '"><i class="bi bi-person-lines-fill"></i> Detalles</button></div>'
      + '<div class="small text-muted mt-1 ms-4">Ventas mes ' + dinero(p.ventas_mes) + ' · total ' + dinero(p.ventas_total) + ' · compró ' + dinero(p.compras_total) + ' · equipo ' + p.equipo + ' · clientes ' + p.clientes + (p.para_mi ? ' · te generó ' + dinero(p.para_mi) : '') + ' · ' + esc(p.origen) + ' · desde ' + fecha(p.alta) + (p.ultimo_login ? ' · último ingreso ' + fecha(p.ultimo_login) : '') + '</div>'
      + (hijosHtml ? '<div class="red-hijos" data-red-hijos>' + hijosHtml + '</div>' : '')
      + '</div>';
  }
  function pintarAmpliado() {
    var cont = document.getElementById('redAmpContenido');
    document.querySelector('[data-red-solo-arbol]').hidden = vista !== 'arbol';
    if (!lista.length) { cont.innerHTML = '<p class="text-muted">Aún no tienes personas en tu red.</p>'; return; }
    var visibles = {};
    lista.forEach(function (p) { if (pasaFiltro(p)) visibles[p.id] = true; });
    if (vista === 'tabla') {
      var filas = lista.filter(function (p) { return visibles[p.id]; });
      filas.sort(function (a, b) { var k = orden.k, x = a[k], y = b[k]; return (typeof x === 'string' ? x.localeCompare(y) : x - y) * orden.dir; });
      var cols = [['nombre', 'Persona'], ['nivel', 'Nivel'], ['estado_txt', 'Estado'], ['ventas_mes', 'Ventas mes'], ['ventas_total', 'Ventas total'], ['compras_total', 'Compró'], ['para_mi', 'Te generó'], ['equipo', 'Equipo'], ['clientes', 'Clientes'], ['alta', 'Desde'], ['ultimo_login', 'Último ingreso']];
      cont.innerHTML = '<div class="table-responsive bg-white rounded-3 shadow-sm"><table class="table table-sm table-hover align-middle small mb-0"><thead><tr>' + cols.map(function (c) { return '<th><button type="button" class="btn btn-link btn-sm p-0 text-dark text-decoration-none fw-semibold" data-red-orden="' + c[0] + '">' + c[1] + (orden.k === c[0] ? (orden.dir > 0 ? ' ▲' : ' ▼') : '') + '</button></th>'; }).join('') + '<th></th></tr></thead><tbody>'
        + (filas.length ? filas.map(function (p) {
          return '<tr><td>' + marcar(p.nombre) + (p.compras_pend ? ' <span class="badge bg-warning text-dark">pago sin terminar</span>' : '') + (p.nota ? ' <i class="bi bi-journal-text text-muted"></i>' : '') + '<div class="text-muted">' + esc(p.correo) + '</div></td><td>' + p.nivel + '</td><td>' + badgeEstado(p.estado, p.estado_txt) + '</td><td>' + dinero(p.ventas_mes) + '</td><td>' + dinero(p.ventas_total) + '</td><td>' + dinero(p.compras_total) + '</td><td>' + dinero(p.para_mi) + '</td><td>' + p.equipo + '</td><td>' + p.clientes + '</td><td>' + fecha(p.alta) + '</td><td>' + fecha(p.ultimo_login) + '</td><td><button type="button" class="btn btn-sm btn-outline-dark py-0" data-red-detalle="' + p.id + '">Detalles</button></td></tr>';
        }).join('') : '<tr><td colspan="12" class="text-muted text-center py-4">Nadie coincide con el filtro.</td></tr>') + '</tbody></table></div>';
      return;
    }
    // Árbol: se muestran las personas que pasan el filtro y sus ancestros (para no perder el contexto).
    var porPadre = {}, porId = {};
    lista.forEach(function (p) { porId[p.id] = p; (porPadre[p.padre] = porPadre[p.padre] || []).push(p); });
    var mostrar = {};
    Object.keys(visibles).forEach(function (id) { var p = porId[id]; while (p) { mostrar[p.id] = true; p = porId[p.padre]; } });
    var armar = function (padre) {
      return (porPadre[padre] || []).filter(function (p) { return mostrar[p.id]; }).map(function (p) {
        var hijos = armar(p.id);
        return nodo(p, hijos, (porPadre[p.id] || []).length);
      }).join('');
    };
    var html = armar(0);
    cont.innerHTML = html || '<p class="text-muted text-center py-4">Nadie coincide con el filtro.</p>';
  }
  var orden = { k: 'nivel', dir: 1 };
  function csv() {
    if (!lista) return;
    var cols = ['nombre', 'nivel', 'estado_txt', 'origen', 'alta', 'ultimo_login', 'ventas_mes', 'ventas_total', 'compras_total', 'compras_pend', 'para_mi', 'equipo', 'clientes'];
    var titulos = ['Persona', 'Nivel', 'Estado', 'Cómo llegó', 'En tu red desde', 'Último ingreso', 'Ventas del mes', 'Ventas totales', 'Compró', 'Pagos sin terminar', 'Te generó', 'Equipo', 'Clientes'];
    var q = function (v) { v = v == null ? '' : String(v); return /[",\n;]/.test(v) ? '"' + v.replace(/"/g, '""') + '"' : v; };
    var txt = '﻿' + titulos.join(',') + '\n' + lista.filter(pasaFiltro).map(function (p) { return cols.map(function (c) { return q(p[c]); }).join(','); }).join('\n');
    var a = document.createElement('a');
    a.href = URL.createObjectURL(new Blob([txt], { type: 'text/csv;charset=utf-8' }));
    a.download = 'mi-red-' + new Date().toISOString().slice(0, 10) + '.csv';
    document.body.appendChild(a); a.click(); setTimeout(function () { URL.revokeObjectURL(a.href); a.remove(); }, 500);
  }

  /* ───── Eventos ───── */
  document.addEventListener('click', function (e) {
    var b = e.target.closest('[data-red-detalle]');
    if (b) { e.preventDefault(); e.stopPropagation(); abrirDetalle(b.dataset.redDetalle); return; }
    if (e.target.closest('[data-red-ampliado]')) { abrirAmpliado(); return; }
    var t = e.target.closest('[data-red-toggle]');
    if (t) { var h = t.closest('.red-nodo').querySelector('[data-red-hijos]'); if (h) { h.hidden = !h.hidden; t.setAttribute('aria-expanded', String(!h.hidden)); t.querySelector('i').className = 'bi ' + (h.hidden ? 'bi-chevron-right' : 'bi-chevron-down'); } return; }
    var pl = e.target.closest('[data-red-plegar]');
    if (pl) { var abrir = pl.dataset.redPlegar === '1'; document.querySelectorAll('#redAmpContenido [data-red-hijos]').forEach(function (h) { h.hidden = !abrir; }); document.querySelectorAll('#redAmpContenido [data-red-toggle]').forEach(function (x) { x.setAttribute('aria-expanded', String(abrir)); x.querySelector('i').className = 'bi ' + (abrir ? 'bi-chevron-down' : 'bi-chevron-right'); }); return; }
    var v = e.target.closest('[data-red-vista]');
    if (v) { vista = v.dataset.redVista; document.querySelectorAll('[data-red-vista]').forEach(function (x) { x.classList.toggle('btn-dark', x === v); x.classList.toggle('btn-outline-dark', x !== v); }); if (lista) pintarAmpliado(); return; }
    var o = e.target.closest('[data-red-orden]');
    if (o) { var k = o.dataset.redOrden; orden = { k: k, dir: orden.k === k ? -orden.dir : (/^(ventas|compras|para_mi|equipo|clientes)/.test(k) ? -1 : 1) }; pintarAmpliado(); return; }
    if (e.target.closest('#redAmpCsv')) csv();
  });
  document.addEventListener('input', function (e) { if (lista && e.target.closest('#redAmpBuscar,#redAmpNivel,#redAmpFiltro')) pintarAmpliado(); });
  // Al cerrar el detalle encima del árbol ampliado, refresca el ícono de nota.
  document.addEventListener('hidden.bs.modal', function (e) {
    if (e.target.id !== 'redDetalleModal' || !document.querySelector('#redAmpliadoModal.show')) return;
    document.body.classList.add('modal-open'); // Bootstrap lo quita al cerrar el de encima
    if (lista) pintarAmpliado();
  });
})();
</script>
