/*
 * Constructor del instrumento interactivo dentro del editor de lecciones.
 * Mantiene un documento en memoria y lo vuelca como JSON en el input oculto
 * "instrumento_json" del formulario, que el servidor valida al guardar.
 * Las claves (páginas, preguntas, opciones) se generan una sola vez y no
 * cambian al editar textos, para que las respuestas guardadas no se pierdan.
 * Sin HTML en el contenido: todo se escribe con value/textContent.
 */
(function () {
  'use strict';

  var TIPOS = {
    texto_corto: 'Texto corto',
    texto_largo: 'Texto largo',
    opcion_unica: 'Opción única',
    lista_textos: 'Lista de respuestas'
  };
  var ANCLAS = [
    ['arriba-izquierda', 'Arriba izq.'], ['arriba-centro', 'Arriba centro'], ['arriba-derecha', 'Arriba der.'],
    ['centro-izquierda', 'Centro izq.'], ['centro', 'Centro'], ['centro-derecha', 'Centro der.'],
    ['abajo-izquierda', 'Abajo izq.'], ['abajo-centro', 'Abajo centro'], ['abajo-derecha', 'Abajo der.']
  ];
  var OPERADORES = { igual: 'es igual a', distinto: 'es distinto de', no_vacio: 'tiene respuesta' };

  var raiz = document.getElementById('instrumentoBuilder');
  if (!raiz) return;
  var salidaJson = document.getElementById('instrumentoJson');
  var endpointImagen = raiz.dataset.endpointImagen;
  var csrf = raiz.dataset.csrf;
  var imagenBase = raiz.dataset.imagenBase || '';
  var estadoEl = document.getElementById('instrumentoEstado');

  var doc = { titulo: '', paginas: [], mi_proceso: null };
  var activo = false;

  function clave(prefijo) {
    var usadas = {};
    (function recoger(d) {
      d.paginas.forEach(function (p) {
        usadas[p.key] = true;
        p.campos.forEach(function (c) { usadas[c.key] = true; c.opciones.forEach(function (o) { usadas[o.value] = true; }); });
      });
    })(doc);
    var k;
    do { k = prefijo + Math.random().toString(36).slice(2, 8).replace(/[^a-z0-9]/g, 'x'); } while (usadas[k]);
    return k;
  }

  function nuevaPagina() {
    return { key: clave('p'), titulo: 'Nueva página', texto: '', imagen: '', overlay: 'centro', condicion: null, campos: [] };
  }
  function nuevoCampo(tipo) {
    var c = { key: clave('c'), tipo: tipo, etiqueta: 'Nueva pregunta', ayuda: '', requerido: false, variable: '', opciones: [], min: 0, max: 5, condicion: null };
    if (tipo === 'opcion_unica') {
      c.opciones = [{ value: clave('o'), label: 'Opción 1' }, { value: clave('o'), label: 'Opción 2' }];
    }
    if (tipo === 'lista_textos') { c.min = 1; c.max = 5; }
    return c;
  }

  // Campos que una condición puede usar: los de páginas anteriores y, si se pide, los previos en la misma página.
  function candidatosCondicion(pIdx, fIdx) {
    var lista = [];
    doc.paginas.forEach(function (p, i) {
      if (i < pIdx) p.campos.forEach(function (c) { lista.push(c); });
    });
    if (fIdx !== undefined && doc.paginas[pIdx]) {
      doc.paginas[pIdx].campos.forEach(function (c, j) { if (j < fIdx) lista.push(c); });
    }
    return lista;
  }

  function todosLosCampos() {
    var lista = [];
    doc.paginas.forEach(function (p) { p.campos.forEach(function (c) { lista.push(c); }); });
    return lista;
  }

  function sanearVariable(v) {
    return String(v || '').toLowerCase().replace(/[^a-z0-9_]/g, '_').replace(/^[^a-z]+/, '').slice(0, 31);
  }

  // Quita condiciones y vínculos de Mi proceso que ya no apuntan a algo válido.
  function limpiar() {
    doc.paginas.forEach(function (p, pIdx) {
      if (p.condicion && !candidatosCondicion(pIdx).some(function (c) { return c.key === p.condicion.campo; })) p.condicion = null;
      p.campos.forEach(function (c, fIdx) {
        if (c.condicion) {
          var cand = candidatosCondicion(pIdx, fIdx).filter(function (x) { return x.key === c.condicion.campo; })[0];
          if (!cand) c.condicion = null;
          else if (cand.tipo === 'opcion_unica' && c.condicion.operador !== 'no_vacio' &&
                   !cand.opciones.some(function (o) { return o.value === c.condicion.valor; })) c.condicion.valor = '';
        }
      });
    });
    if (doc.mi_proceso) {
      var vars = {};
      todosLosCampos().forEach(function (c) { if (c.variable) vars[c.variable] = c; });
      ['area', 'cambio', 'acciones'].forEach(function (rol) {
        if (doc.mi_proceso[rol] && !vars[doc.mi_proceso[rol]]) doc.mi_proceso[rol] = '';
      });
    }
  }

  function sincronizar() {
    limpiar();
    var salida = '';
    if (activo) {
      salida = JSON.stringify({
        version: 1,
        titulo: doc.titulo,
        paginas: doc.paginas,
        mi_proceso: doc.mi_proceso && (doc.mi_proceso.area || doc.mi_proceso.cambio || doc.mi_proceso.acciones) ? doc.mi_proceso : null
      });
    }
    salidaJson.value = salida;
    if (estadoEl) estadoEl.textContent = activo ? 'Se guardará con la lección.' : 'El instrumento está desactivado en esta lección.';
  }

  function el(tag, attrs, hijos) {
    var n = document.createElement(tag);
    if (attrs) Object.keys(attrs).forEach(function (k) {
      if (k === 'text') n.textContent = attrs[k];
      else if (k === 'className') n.className = attrs[k];
      else if (k === 'dataset') Object.keys(attrs[k]).forEach(function (d) { n.dataset[d] = attrs[k][d]; });
      else if (k === 'checked') n.checked = !!attrs[k];
      else if (k === 'selected') n.selected = !!attrs[k];
      else if (k === 'disabled') n.disabled = !!attrs[k];
      else n.setAttribute(k, attrs[k]);
    });
    (hijos || []).forEach(function (h) { if (h) n.appendChild(h); });
    return n;
  }
  function campoForm(etiqueta, control, ayuda) {
    return el('div', { className: 'mb-2' }, [
      el('label', { className: 'form-label small mb-1', text: etiqueta }),
      control,
      ayuda ? el('div', { className: 'form-text', text: ayuda }) : null
    ]);
  }
  function input(valor, dataset, tipo) {
    return el('input', { type: tipo || 'text', className: 'form-control form-control-sm', value: valor || '', dataset: dataset });
  }
  function botonMini(texto, dataset, clase) {
    return el('button', { type: 'button', className: 'btn btn-sm ' + (clase || 'btn-outline-secondary'), text: texto, dataset: dataset });
  }

  function selectorCondicion(condicion, candidatos, dataset) {
    var wrap = el('div', { className: 'row g-2' });
    var selCampo = el('select', { className: 'form-select form-select-sm', dataset: Object.assign({ cond: 'campo' }, dataset) });
    selCampo.appendChild(el('option', { value: '', text: 'Siempre (sin condición)', selected: !condicion }));
    candidatos.forEach(function (c) {
      var etiqueta = (c.etiqueta || 'Pregunta').slice(0, 60) + (c.variable ? ' · {{' + c.variable + '}}' : '');
      selCampo.appendChild(el('option', { value: c.key, text: etiqueta, selected: !!condicion && condicion.campo === c.key }));
    });
    wrap.appendChild(el('div', { className: 'col-md-5' }, [selCampo]));
    if (condicion) {
      var ref = candidatos.filter(function (c) { return c.key === condicion.campo; })[0];
      var selOp = el('select', { className: 'form-select form-select-sm', dataset: Object.assign({ cond: 'operador' }, dataset) });
      Object.keys(OPERADORES).forEach(function (op) {
        selOp.appendChild(el('option', { value: op, text: OPERADORES[op], selected: condicion.operador === op }));
      });
      wrap.appendChild(el('div', { className: 'col-md-3' }, [selOp]));
      if (condicion.operador !== 'no_vacio' && ref) {
        var valor;
        if (ref.tipo === 'opcion_unica') {
          valor = el('select', { className: 'form-select form-select-sm', dataset: Object.assign({ cond: 'valor' }, dataset) });
          ref.opciones.forEach(function (o) { valor.appendChild(el('option', { value: o.value, text: o.label, selected: condicion.valor === o.value })); });
        } else {
          valor = input(condicion.valor, Object.assign({ cond: 'valor' }, dataset));
        }
        wrap.appendChild(el('div', { className: 'col-md-4' }, [valor]));
      }
    }
    return wrap;
  }

  function construirCampo(p, pIdx, c, fIdx) {
    var d = { p: pIdx, f: fIdx };
    var tipoSel = el('select', { className: 'form-select form-select-sm', dataset: Object.assign({ prop: 'tipo' }, d) });
    Object.keys(TIPOS).forEach(function (t) { tipoSel.appendChild(el('option', { value: t, text: TIPOS[t], selected: c.tipo === t })); });
    var cuerpo = [
      el('div', { className: 'row g-2' }, [
        el('div', { className: 'col-md-4' }, [campoForm('Tipo', tipoSel)]),
        el('div', { className: 'col-md-8' }, [campoForm('Enunciado (lo que ve el estudiante)', input(c.etiqueta, Object.assign({ prop: 'etiqueta' }, d)))])
      ]),
      campoForm('Ayuda (opcional)', input(c.ayuda, Object.assign({ prop: 'ayuda' }, d))),
      el('div', { className: 'row g-2 align-items-end' }, [
        el('div', { className: 'col-md-4' }, [campoForm('Variable (opcional)', input(c.variable, Object.assign({ prop: 'variable' }, d)), 'Úsala en páginas siguientes como {{nombre}}.')]),
        el('div', { className: 'col-md-3 pb-2' }, [el('div', { className: 'form-check' }, [
          el('input', { type: 'checkbox', className: 'form-check-input', id: 'req_' + c.key, checked: c.requerido, dataset: Object.assign({ prop: 'requerido' }, d) }),
          el('label', { className: 'form-check-label small', 'for': 'req_' + c.key, text: 'Obligatoria' })
        ])])
      ])
    ];
    if (c.tipo === 'opcion_unica') {
      var lista = el('div', { className: 'mb-2' });
      c.opciones.forEach(function (o, oIdx) {
        lista.appendChild(el('div', { className: 'input-group input-group-sm mb-1' }, [
          input(o.label, Object.assign({ prop: 'opcion', o: oIdx }, d)),
          botonMini('✕', Object.assign({ accion: 'quitar-opcion', o: oIdx }, d))
        ]));
      });
      lista.appendChild(botonMini('+ Añadir opción', Object.assign({ accion: 'agregar-opcion' }, d)));
      cuerpo.push(campoForm('Opciones', lista));
    }
    if (c.tipo === 'lista_textos') {
      cuerpo.push(el('div', { className: 'row g-2' }, [
        el('div', { className: 'col-6' }, [campoForm('Mínimo', input(c.min, Object.assign({ prop: 'min' }, d), 'number'))]),
        el('div', { className: 'col-6' }, [campoForm('Máximo (1–10)', input(c.max, Object.assign({ prop: 'max' }, d), 'number'))])
      ]));
    }
    cuerpo.push(el('div', { className: 'small text-muted mb-1', text: 'Mostrar esta pregunta solo si…' }));
    cuerpo.push(selectorCondicion(c.condicion, candidatosCondicion(pIdx, fIdx), { p: pIdx, f: fIdx, condicionDe: 'campo' }));
    cuerpo.push(el('div', { className: 'd-flex gap-1 flex-wrap mt-2' }, [
      botonMini('↑', Object.assign({ accion: 'subir-campo' }, d)),
      botonMini('↓', Object.assign({ accion: 'bajar-campo' }, d)),
      botonMini('Quitar pregunta', Object.assign({ accion: 'quitar-campo' }, d), 'btn-outline-danger')
    ]));
    return el('div', { className: 'border rounded p-2 mb-2 bg-white' }, [
      el('div', { className: 'small text-muted mb-1', text: 'Pregunta ' + (fIdx + 1) + ' · ' + (TIPOS[c.tipo] || c.tipo) }),
      el('div', null, cuerpo)
    ]);
  }

  function construirPagina(p, pIdx) {
    var d = { p: pIdx };
    var cuerpo = [];
    cuerpo.push(campoForm('Texto de la página (opcional)', el('textarea', { className: 'form-control form-control-sm', rows: 3, dataset: Object.assign({ prop: 'texto' }, d) }, [])));
    cuerpo[cuerpo.length - 1].querySelector('textarea').value = p.texto || '';

    // Imagen de fondo con panel superpuesto (9 anclas).
    var bloqueImagen = el('div', { className: 'mb-2' });
    bloqueImagen.appendChild(el('label', { className: 'form-label small mb-1', text: 'Imagen de la página (opcional)' }));
    bloqueImagen.appendChild(el('input', { type: 'file', accept: 'image/jpeg,image/png,image/webp,image/gif', className: 'form-control form-control-sm', dataset: Object.assign({ accion: 'subir-imagen' }, d) }));
    if (p.imagen) {
      bloqueImagen.appendChild(el('img', { src: imagenBase + p.imagen, alt: '', className: 'img-fluid rounded border mt-2', style: 'max-height:180px', loading: 'lazy' }));
      bloqueImagen.appendChild(botonMini('Quitar imagen', Object.assign({ accion: 'quitar-imagen' }, d), 'btn-outline-danger btn-sm mt-1'));
      var grid = el('div', { className: 'd-grid gap-1 mt-2', style: 'grid-template-columns:repeat(3,1fr)' });
      ANCLAS.forEach(function (a) {
        var activo = p.overlay === a[0];
        grid.appendChild(el('button', {
          type: 'button', className: 'btn btn-sm ' + (activo ? 'btn-primary' : 'btn-outline-secondary'),
          text: a[1], dataset: Object.assign({ accion: 'ancla', ancla: a[0] }, d)
        }));
      });
      bloqueImagen.appendChild(el('div', { className: 'small text-muted mt-2', text: 'Posición del panel de preguntas sobre la imagen (en móvil se muestra debajo):' }));
      bloqueImagen.appendChild(grid);
    }
    cuerpo.push(bloqueImagen);

    cuerpo.push(el('div', { className: 'small text-muted mb-1', text: 'Mostrar esta página solo si…' }));
    cuerpo.push(selectorCondicion(p.condicion, candidatosCondicion(pIdx), { p: pIdx, condicionDe: 'pagina' }));

    p.campos.forEach(function (c, fIdx) { cuerpo.push(construirCampo(p, pIdx, c, fIdx)); });

    cuerpo.push(el('div', { className: 'd-flex gap-1 flex-wrap mt-2' }, [
      botonMini('+ Texto corto', Object.assign({ accion: 'nuevo-campo', tipo: 'texto_corto' }, d), 'btn-outline-primary'),
      botonMini('+ Texto largo', Object.assign({ accion: 'nuevo-campo', tipo: 'texto_largo' }, d), 'btn-outline-primary'),
      botonMini('+ Opción única', Object.assign({ accion: 'nuevo-campo', tipo: 'opcion_unica' }, d), 'btn-outline-primary'),
      botonMini('+ Lista de respuestas', Object.assign({ accion: 'nuevo-campo', tipo: 'lista_textos' }, d), 'btn-outline-primary')
    ]));

    var cabecera = el('div', { className: 'd-flex gap-2 align-items-center mb-2' }, [
      el('span', { className: 'badge bg-secondary', text: 'Página ' + (pIdx + 1) }),
      input(p.titulo, Object.assign({ prop: 'titulo' }, d)),
      botonMini('↑', Object.assign({ accion: 'subir-pagina' }, d)),
      botonMini('↓', Object.assign({ accion: 'bajar-pagina' }, d)),
      botonMini('Quitar', Object.assign({ accion: 'quitar-pagina' }, d), 'btn-outline-danger')
    ]);
    cabecera.querySelector('input').classList.add('flex-grow-1');
    return el('div', { className: 'card mb-3' }, [
      el('div', { className: 'card-body' }, [cabecera, el('div', null, cuerpo)])
    ]);
  }

  function selectorVariable(rol, etiqueta, soloListas) {
    var sel = el('select', { className: 'form-select form-select-sm', dataset: { mi: rol } });
    sel.appendChild(el('option', { value: '', text: '— Elegir —' }));
    todosLosCampos().forEach(function (c) {
      if (!c.variable) return;
      if (soloListas !== undefined && (c.tipo === 'lista_textos') !== soloListas) return;
      var seleccionado = !!doc.mi_proceso && doc.mi_proceso[rol] === c.variable;
      sel.appendChild(el('option', { value: c.variable, text: c.variable + ' — ' + (c.etiqueta || '').slice(0, 50), selected: seleccionado }));
    });
    return campoForm(etiqueta, sel);
  }

  function construirMiProceso() {
    var conectado = !!doc.mi_proceso;
    var check = el('input', { type: 'checkbox', className: 'form-check-input', id: 'instrMiProceso', checked: conectado, dataset: { accion: 'mi-proceso-toggle' } });
    var bloque = el('div', { className: 'border rounded p-3 bg-light mb-3' }, [
      el('div', { className: 'form-check form-switch mb-2' }, [check,
        el('label', { className: 'form-check-label', 'for': 'instrMiProceso', text: 'Ofrecer agregar el resultado a «Mi proceso» al terminar' })]),
      el('div', { className: 'form-text mb-2', text: 'El estudiante confirma antes de que se guarde. Elige qué variables son el área, el cambio y la lista de acciones.' })
    ]);
    if (conectado) {
      bloque.appendChild(el('div', { className: 'row g-2' }, [
        el('div', { className: 'col-md-4' }, [selectorVariable('area', 'Área', false)]),
        el('div', { className: 'col-md-4' }, [selectorVariable('cambio', 'Cambio', false)]),
        el('div', { className: 'col-md-4' }, [selectorVariable('acciones', 'Acciones (lista)', true)])
      ]));
    }
    return bloque;
  }

  function render() {
    raiz.textContent = '';
    raiz.appendChild(el('div', { className: 'row g-2 align-items-end mb-3' }, [
      el('div', { className: 'col-md-4' }, [el('div', { className: 'form-check form-switch' }, [
        el('input', { type: 'checkbox', className: 'form-check-input', id: 'instrActivo', checked: activo, dataset: { accion: 'activo' } }),
        el('label', { className: 'form-check-label', 'for': 'instrActivo', text: 'Activo en esta lección' })
      ])]),
      el('div', { className: 'col-md-8' }, [campoForm('Título del instrumento', input(doc.titulo, { prop: 'titulo_doc' }))])
    ]));
    doc.paginas.forEach(function (p, pIdx) { raiz.appendChild(construirPagina(p, pIdx)); });
    raiz.appendChild(el('div', { className: 'mb-3' }, [botonMini('+ Añadir página', { accion: 'nueva-pagina' }, 'btn-primary')]));
    raiz.appendChild(construirMiProceso());
    sincronizar();
  }

  function marcarEstado(texto, esError) {
    if (!estadoEl) return;
    estadoEl.textContent = texto;
    estadoEl.className = 'small ' + (esError ? 'text-danger' : 'text-muted');
  }

  function mover(arr, desde, hasta) {
    if (hasta < 0 || hasta >= arr.length) return;
    var t = arr[desde]; arr[desde] = arr[hasta]; arr[hasta] = t;
  }

  // Inputs de texto: solo actualizan el estado (sin re-render, para no perder el foco).
  raiz.addEventListener('input', function (e) {
    var t = e.target;
    var d = t.dataset;
    if (!d || (!d.prop && !d.cond)) return;
    if (d.prop === 'titulo_doc') doc.titulo = t.value;
    else if (d.prop === 'titulo') doc.paginas[+d.p].titulo = t.value;
    else if (d.prop === 'texto') doc.paginas[+d.p].texto = t.value;
    else if (d.prop === 'etiqueta') doc.paginas[+d.p].campos[+d.f].etiqueta = t.value;
    else if (d.prop === 'ayuda') doc.paginas[+d.p].campos[+d.f].ayuda = t.value;
    else if (d.prop === 'variable') { t.value = sanearVariable(t.value); doc.paginas[+d.p].campos[+d.f].variable = t.value; }
    else if (d.prop === 'min') doc.paginas[+d.p].campos[+d.f].min = parseInt(t.value, 10) || 0;
    else if (d.prop === 'max') doc.paginas[+d.p].campos[+d.f].max = Math.min(10, Math.max(1, parseInt(t.value, 10) || 1));
    else if (d.prop === 'opcion') doc.paginas[+d.p].campos[+d.f].opciones[+d.o].label = t.value;
    else if (d.cond === 'valor') {
      var pCond = d.condicionDe === 'pagina' ? doc.paginas[+d.p] : doc.paginas[+d.p].campos[+d.f];
      if (pCond && pCond.condicion) pCond.condicion.valor = t.value;
    }
    else return;
    sincronizar();
  });

  raiz.addEventListener('change', function (e) {
    var t = e.target;
    var d = t.dataset;
    if (t.dataset.accion === 'activo') { activo = t.checked; sincronizar(); return; }
    if (t.dataset.accion === 'mi-proceso-toggle') {
      doc.mi_proceso = t.checked ? { area: '', cambio: '', acciones: '' } : null;
      render();
      return;
    }
    if (d.accion === 'subir-imagen') { subirImagen(t, +d.p); return; }
    if (d.mi) { doc.mi_proceso = doc.mi_proceso || { area: '', cambio: '', acciones: '' }; doc.mi_proceso[d.mi] = t.value; sincronizar(); return; }
    if (d.prop === 'requerido') { doc.paginas[+d.p].campos[+d.f].requerido = t.checked; sincronizar(); return; }
    if (d.prop === 'tipo') {
      var c = doc.paginas[+d.p].campos[+d.f];
      var nuevo = nuevoCampo(t.value);
      nuevo.key = c.key; nuevo.etiqueta = c.etiqueta; nuevo.ayuda = c.ayuda; nuevo.variable = c.variable; nuevo.requerido = c.requerido; nuevo.condicion = c.condicion;
      if (t.value === 'opcion_unica') nuevo.opciones = c.tipo === 'opcion_unica' ? c.opciones : nuevo.opciones;
      doc.paginas[+d.p].campos[+d.f] = nuevo;
      render();
      return;
    }
    if (d.cond === 'campo' || d.cond === 'operador' || d.cond === 'valor') {
      var destino = d.condicionDe === 'pagina' ? doc.paginas[+d.p] : doc.paginas[+d.p].campos[+d.f];
      if (d.cond === 'campo') {
        destino.condicion = t.value ? { campo: t.value, operador: 'igual', valor: '' } : null;
        if (destino.condicion) {
          var ref = candidatosCondicion(+d.p, d.condicionDe === 'pagina' ? undefined : +d.f).filter(function (x) { return x.key === t.value; })[0];
          if (ref && ref.tipo === 'opcion_unica' && ref.opciones.length) destino.condicion.valor = ref.opciones[0].value;
        }
      } else if (destino.condicion) {
        if (d.cond === 'operador') destino.condicion.operador = t.value;
        else destino.condicion.valor = t.value;
      }
      render();
      return;
    }
    if (d.prop === 'opcion') { doc.paginas[+d.p].campos[+d.f].opciones[+d.o].label = t.value; sincronizar(); return; }
    if (d.prop === 'variable' || d.prop === 'etiqueta' || d.prop === 'ayuda' || d.prop === 'titulo' || d.prop === 'min' || d.prop === 'max' || d.prop === 'texto') {
      // ya se trató en input; forzar re-render si cambió un valor que afecta opciones de condición
      if (d.prop === 'variable' || d.prop === 'etiqueta') render();
      else sincronizar();
    }
  });

  raiz.addEventListener('click', function (e) {
    var b = e.target.closest('[data-accion]');
    if (!b || b.tagName === 'INPUT' || b.tagName === 'SELECT') return;
    var a = b.dataset.accion;
    var p = b.dataset.p !== undefined ? +b.dataset.p : null;
    var f = b.dataset.f !== undefined ? +b.dataset.f : null;
    var o = b.dataset.o !== undefined ? +b.dataset.o : null;
    if (a === 'nueva-pagina') { doc.paginas.push(nuevaPagina()); }
    else if (a === 'subir-pagina') mover(doc.paginas, p, p - 1);
    else if (a === 'bajar-pagina') mover(doc.paginas, p, p + 1);
    else if (a === 'quitar-pagina') { if (confirm('¿Quitar esta página y sus preguntas?')) doc.paginas.splice(p, 1); else return; }
    else if (a === 'nuevo-campo') doc.paginas[p].campos.push(nuevoCampo(b.dataset.tipo));
    else if (a === 'subir-campo') mover(doc.paginas[p].campos, f, f - 1);
    else if (a === 'bajar-campo') mover(doc.paginas[p].campos, f, f + 1);
    else if (a === 'quitar-campo') { if (confirm('¿Quitar esta pregunta?')) doc.paginas[p].campos.splice(f, 1); else return; }
    else if (a === 'agregar-opcion') doc.paginas[p].campos[f].opciones.push({ value: clave('o'), label: 'Nueva opción' });
    else if (a === 'quitar-opcion') doc.paginas[p].campos[f].opciones.splice(o, 1);
    else if (a === 'quitar-imagen') doc.paginas[p].imagen = '';
    else if (a === 'ancla') doc.paginas[p].overlay = b.dataset.ancla;
    else return;
    render();
  });

  function subirImagen(input, pIdx) {
    var archivo = input.files && input.files[0];
    if (!archivo) return;
    var datos = new FormData();
    datos.append('csrf_token', csrf);
    datos.append('imagen', archivo);
    marcarEstado('Subiendo imagen…', false);
    fetch(endpointImagen, { method: 'POST', body: datos, credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(function (j) {
        if (!j.success) { marcarEstado(j.message || 'No se pudo subir la imagen.', true); return; }
        doc.paginas[pIdx].imagen = j.ruta;
        marcarEstado('Imagen subida.', false);
        render();
      })
      .catch(function () { marcarEstado('No se pudo subir la imagen. Revisa tu conexión.', true); });
  }

  // Arranque con el documento guardado (o vacío).
  var inicialEl = document.getElementById('instrumentoInicial');
  var inicial = null;
  try { inicial = inicialEl ? JSON.parse(inicialEl.textContent || 'null') : null; } catch (err) { inicial = null; }
  if (inicial && inicial.paginas) {
    doc = { titulo: inicial.titulo || '', paginas: inicial.paginas, mi_proceso: inicial.mi_proceso || null };
    activo = true;
  }
  render();
})();
