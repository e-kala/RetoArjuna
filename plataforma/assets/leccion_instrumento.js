/*
 * Recorrido del instrumento interactivo para el estudiante.
 * El servidor decide la página, las condiciones y el resumen; este script
 * solo dibuja el estado que recibe y envía lo que el estudiante escribe.
 * Todo el texto del servidor se pinta con textContent (nunca innerHTML).
 */
(function () {
  'use strict';

  var raiz = document.getElementById('pfInstrumento');
  var cont = document.getElementById('pfInstrContenido');
  if (!raiz || !cont) return;

  var endpoint = raiz.dataset.endpoint;
  var csrf = raiz.dataset.csrf;
  var leccionId = raiz.dataset.leccionId;
  var base = raiz.dataset.base || '';

  var estado = null;      // última respuesta del servidor
  var valores = {};       // valores locales de la página actual
  var errores = {};       // errores de la última validación
  var temporizador = null;
  var enCurso = false;

  function enviar(datos) {
    var cuerpo = new URLSearchParams();
    cuerpo.append('csrf_token', csrf);
    cuerpo.append('leccion_id', leccionId);
    Object.keys(datos).forEach(function (k) { cuerpo.append(k, datos[k]); });
    return fetch(endpoint, {
      method: 'POST',
      body: cuerpo,
      credentials: 'same-origin',
      headers: { 'X-Requested-With': 'XMLHttpRequest' }
    }).then(function (r) {
      return r.json().then(function (j) { return { status: r.status, cuerpo: j }; });
    });
  }

  function el(tag, attrs, hijos) {
    var n = document.createElement(tag);
    if (attrs) Object.keys(attrs).forEach(function (k) {
      if (k === 'text') n.textContent = attrs[k];
      else if (k === 'className') n.className = attrs[k];
      else if (k === 'dataset') Object.keys(attrs[k]).forEach(function (d) { n.dataset[d] = attrs[k][d]; });
      else if (k === 'checked') n.checked = !!attrs[k];
      else if (k === 'disabled') n.disabled = !!attrs[k];
      else n.setAttribute(k, attrs[k]);
    });
    (hijos || []).forEach(function (h) { if (h) n.appendChild(h); });
    return n;
  }

  function avisarEstado(texto, esError) {
    var e = document.getElementById('pfInstrEstado');
    if (!e) {
      e = el('p', { id: 'pfInstrEstado', className: 'small mb-2' });
      cont.parentNode.insertBefore(e, cont);
    }
    e.textContent = texto || '';
    e.className = 'small mb-2 ' + (esError ? 'text-danger' : 'text-muted');
  }

  // Misma regla que el servidor (backend/leccion_instrumento.php: leccion_instrumento_cumple).
  function cumple(condicion) {
    if (!condicion) return true;
    var v = valores[condicion.campo];
    var vacio = v === undefined || v === null || (Array.isArray(v) ? v.filter(function (x) { return String(x).trim() !== ''; }).length === 0 : String(v).trim() === '');
    if (condicion.operador === 'no_vacio') return !vacio;
    var igual = Array.isArray(v) ? v.indexOf(condicion.valor) !== -1 : String(v === undefined || v === null ? '' : v) === condicion.valor;
    return condicion.operador === 'distinto' ? !igual : igual;
  }

  function pintarCampo(campo) {
    var clave = campo.key;
    var etiqueta = el('label', { className: 'form-label fw-semibold mb-1', 'for': 'f_' + clave, text: campo.etiqueta + (campo.requerido ? ' *' : '') });
    var bloque = [];
    var valor = valores[clave];

    if (campo.tipo === 'opcion_unica') {
      var grupo = el('fieldset', { className: 'mb-3' });
      grupo.appendChild(el('legend', { className: 'form-label fw-semibold mb-1 fs-6', text: campo.etiqueta + (campo.requerido ? ' *' : '') }));
      campo.opciones.forEach(function (op, i) {
        var id = 'f_' + clave + '_' + i;
        grupo.appendChild(el('div', { className: 'form-check' }, [
          el('input', { type: 'radio', className: 'form-check-input', name: 'f_' + clave, id: id, value: op.value, checked: valor === op.value, dataset: { campo: clave, tipo: 'opcion_unica' } }),
          el('label', { className: 'form-check-label', 'for': id, text: op.label })
        ]));
      });
      bloque.push(grupo);
    } else if (campo.tipo === 'lista_textos') {
      var lista = Array.isArray(valor) ? valor.slice() : [];
      valores[clave] = lista;
      var minimo = Math.max(campo.min, campo.requerido ? 1 : 0);
      var cantidad = Math.max(lista.length, Math.min(campo.max, Math.max(minimo, 1)));
      var contenedor = el('div', { className: 'mb-3' });
      contenedor.appendChild(etiqueta);
      for (var i = 0; i < cantidad; i++) {
        (function (indice) {
          contenedor.appendChild(el('div', { className: 'input-group mb-2' }, [
            el('span', { className: 'input-group-text', text: String(indice + 1) }),
            el('input', { type: 'text', className: 'form-control', maxlength: '300', value: lista[indice] || '', id: indice === 0 ? 'f_' + clave : null, dataset: { campo: clave, lista: String(indice) } }),
            el('button', { type: 'button', className: 'btn btn-outline-secondary', text: '✕', 'aria-label': 'Quitar', dataset: { quitar: clave, idx: String(indice) } })
          ]));
        })(i);
      }
      if (cantidad < campo.max) {
        contenedor.appendChild(el('button', { type: 'button', className: 'btn btn-sm btn-outline-primary', text: '+ Añadir otra', dataset: { anadir: clave } }));
      }
      bloque.push(contenedor);
    } else if (campo.tipo === 'texto_largo') {
      bloque.push(etiqueta);
      bloque.push(el('textarea', { className: 'form-control mb-3', id: 'f_' + clave, rows: '4', maxlength: '3000', dataset: { campo: clave, tipo: 'texto' } }));
      bloque[bloque.length - 1].value = valor || '';
    } else {
      bloque.push(etiqueta);
      bloque.push(el('input', { type: 'text', className: 'form-control mb-3', id: 'f_' + clave, maxlength: '300', value: valor || '', dataset: { campo: clave, tipo: 'texto' } }));
    }

    var contenido = [];
    if (campo.ayuda) contenido.push(el('div', { className: 'form-text mb-1', text: campo.ayuda }));
    contenido = contenido.concat(bloque);
    if (errores[clave]) {
      contenido.push(el('div', { className: 'text-danger small mb-2', text: errores[clave] }));
    }
    return el('div', { className: 'pf-instr-campo' + (errores[clave] ? ' border border-danger rounded p-2' : ''), dataset: { bloque: clave } }, contenido);
  }

  function pintarPagina() {
    var p = estado.pagina;
    cont.textContent = '';
    valores = Object.assign({}, estado.valores || {});
    // Se guarda el valor real de cada campo visible para no perder lo escrito al re-pintar.

    var progreso = el('div', { className: 'mb-3' }, [
      el('div', { className: 'small text-muted mb-1', text: 'Paso ' + estado.paso.actual + ' de ' + estado.paso.total }),
      el('div', { className: 'progress', style: 'height:6px' }, [
        el('div', { className: 'progress-bar', role: 'progressbar', style: 'width:' + Math.round(100 * estado.paso.actual / estado.paso.total) + '%' })
      ])
    ]);
    cont.appendChild(progreso);
    cont.appendChild(el('h3', { className: 'h5 mb-2', text: p.titulo }));
    if (p.texto) cont.appendChild(el('p', { className: 'mb-3', style: 'white-space:pre-line', text: p.texto }));

    var campos = el('div', { className: 'pf-instr-campos' });
    p.campos.forEach(function (campo) {
      if (cumple(campo.condicion)) campos.appendChild(pintarCampo(campo));
    });

    if (p.imagen) {
      var escenario = el('div', { className: 'pf-instr-escenario tiene-imagen mb-3' });
      escenario.appendChild(el('img', { className: 'pf-instr-imagen', src: base + '/' + p.imagen, alt: '', loading: 'lazy' }));
      escenario.appendChild(el('div', { className: 'pf-instr-panel', dataset: { ancla: p.overlay || 'centro' } }, [campos]));
      cont.appendChild(escenario);
    } else {
      cont.appendChild(el('div', { className: 'mb-3' }, [campos]));
    }

    if (Object.keys(errores).length) {
      cont.insertBefore(el('div', { className: 'alert alert-danger py-2', role: 'alert', text: 'Revisa los campos marcados para continuar.' }), cont.firstChild);
    }

    var nav = el('div', { className: 'd-flex justify-content-between gap-2 flex-wrap mt-3' }, [
      el('button', { type: 'button', className: 'btn btn-outline-secondary', text: '← Anterior', disabled: p.primera, dataset: { nav: 'anterior' } }),
      el('button', { type: 'button', className: 'btn btn-warning', text: p.ultima ? 'Terminar' : 'Siguiente →', dataset: { nav: 'avanzar' } })
    ]);
    cont.appendChild(nav);
  }

  function pintarCompletado() {
    cont.textContent = '';
    var r = estado.resumen || {};
    cont.appendChild(el('div', { className: 'alert alert-success' }, [
      el('strong', { text: 'Instrumento completado.' }),
      el('div', { className: 'small', text: 'Puedes revisar tus respuestas o editarlas cuando quieras.' })
    ]));
    if (r.area || r.cambio || (r.acciones && r.acciones.length)) {
      var lista = el('dl', { className: 'mb-3' });
      if (r.area) { lista.appendChild(el('dt', { text: 'Área' })); lista.appendChild(el('dd', { text: r.area })); }
      if (r.cambio) { lista.appendChild(el('dt', { text: 'Cambio' })); lista.appendChild(el('dd', { text: r.cambio })); }
      if (r.acciones && r.acciones.length) {
        lista.appendChild(el('dt', { text: 'Acciones' }));
        var ul = el('ul', { className: 'mb-0' });
        r.acciones.forEach(function (a) { ul.appendChild(el('li', { text: a })); });
        lista.appendChild(el('dd', null, [ul]));
      }
      cont.appendChild(lista);
    }

    var mp = estado.mi_proceso;
    if (mp && mp.configurado) {
      if (mp.ya_agregado) {
        cont.appendChild(el('p', { className: 'small text-success mb-3', text: 'Ya está en tu «Mi proceso».' }));
      } else {
        cont.appendChild(el('div', { className: 'border rounded p-3 mb-3' }, [
          el('p', { className: 'fw-semibold mb-1', text: '¿Agregar este resultado a «Mi proceso»?' }),
          el('p', { className: 'small text-muted mb-2', text: 'Se agregará el área, el cambio y las acciones que elegiste. Podrás editarlo después desde Mi proceso.' }),
          el('div', { className: 'd-flex gap-2 flex-wrap' }, [
            el('button', { type: 'button', className: 'btn btn-warning', text: 'Sí, agregarlo', dataset: { mp: 'confirmar' } }),
            el('button', { type: 'button', className: 'btn btn-outline-secondary', text: 'No por ahora', dataset: { mp: 'ahora-no' } })
          ])
        ]));
      }
    }
    cont.appendChild(el('button', { type: 'button', className: 'btn btn-outline-primary', text: 'Editar mis respuestas', dataset: { mp: 'editar' } }));
  }

  function pintar() {
    if (!estado) return;
    if (estado.completado) pintarCompletado(); else pintarPagina();
  }

  function aplicarEstado(respuesta) {
    if (respuesta.cuerpo && respuesta.cuerpo.success) {
      estado = respuesta.cuerpo;
      errores = {};
      pintar();
      return true;
    }
    return false;
  }

  function cargar() {
    avisarEstado('Cargando tu avance…', false);
    enviar({ accion: 'estado' }).then(function (r) {
      if (!aplicarEstado(r)) {
        cont.textContent = (r.cuerpo && r.cuerpo.message) || 'No se pudo cargar el instrumento.';
        cont.className = 'text-danger';
        avisarEstado('', false);
        return;
      }
      avisarEstado('', false);
    }).catch(function () {
      avisarEstado('No se pudo cargar. Revisa tu conexión e intenta de nuevo.', true);
    });
  }

  // Recoge los valores visibles de la página actual del DOM.
  function recogerValores() {
    var salida = {};
    var p = estado && estado.pagina;
    if (!p) return salida;
    p.campos.forEach(function (campo) {
      if (!cumple(campo.condicion)) return;
      var clave = campo.key;
      if (campo.tipo === 'opcion_unica') {
        var marcado = raiz.querySelector('input[name="f_' + clave + '"]:checked');
        salida[clave] = marcado ? marcado.value : '';
      } else if (campo.tipo === 'lista_textos') {
        var inputs = raiz.querySelectorAll('input[data-campo="' + clave + '"][data-lista]');
        salida[clave] = Array.prototype.map.call(inputs, function (i) { return i.value; });
      } else {
        var t = raiz.querySelector('[data-campo="' + clave + '"][data-tipo="texto"]');
        salida[clave] = t ? t.value : '';
      }
    });
    return salida;
  }

  // Un solo guardado a la vez. Si llega otra acción mientras corre, se encola
  // y se ejecuta al terminar (así un "Siguiente" no se pierde por un autoguardado).
  var ocupado = false;
  var pendiente = null;
  function guardar(direccion) {
    if (!estado || estado.completado) return Promise.resolve();
    if (ocupado) { pendiente = direccion; return Promise.resolve(); }
    ocupado = true;
    var valoresEnviar = recogerValores();
    var pagina = estado.pagina.key;
    avisarEstado('Guardando…', false);
    return enviar({
      accion: 'guardar',
      direccion: direccion,
      pagina_key: pagina,
      valores: JSON.stringify(valoresEnviar)
    }).then(function (r) {
      ocupado = false;
      var siguiente = pendiente;
      pendiente = null;
      if (siguiente && (!r.cuerpo || !r.cuerpo.errores) && !(r.cuerpo && r.cuerpo.recargar)) {
        aplicarEstado(r);
        return guardar(siguiente);
      }
      if (r.cuerpo && r.cuerpo.recargar) { cargar(); return; }
      if (r.cuerpo && r.cuerpo.errores) {
        errores = r.cuerpo.errores;
        // Re-pinta con los valores que el estudiante escribió, para no perderlos.
        estado.valores = Object.assign({}, estado.valores, valoresEnviar);
        pintar();
        avisarEstado('Revisa los campos marcados.', true);
        return;
      }
      if (aplicarEstado(r)) {
        avisarEstado(direccion === 'guardar' ? 'Guardado ✓' : '', false);
      } else {
        avisarEstado((r.cuerpo && r.cuerpo.message) || 'No se pudo guardar.', true);
      }
    }).catch(function () {
      ocupado = false;
      avisarEstado('No se pudo guardar. Revisa tu conexión; tus respuestas siguen en pantalla.', true);
    });
  }

  function guardarDespues() {
    clearTimeout(temporizador);
    temporizador = setTimeout(function () { guardar('guardar'); }, 800);
  }

  raiz.addEventListener('input', function (e) {
    var t = e.target;
    if (!t.dataset || !t.dataset.campo) return;
    if (t.dataset.lista !== undefined) {
      // Entradas de lista: el valor real se recoge al guardar.
      guardarDespues();
      return;
    }
    if (t.dataset.tipo === 'texto') guardarDespues();
  });

  raiz.addEventListener('change', function (e) {
    var t = e.target;
    if (t.dataset && t.dataset.tipo === 'opcion_unica') {
      // Al cambiar una opción puede aparecer o desaparecer una pregunta: se guarda y se re-pinta.
      var clave = t.dataset.campo;
      estado.valores[clave] = t.value;
      guardar('guardar').then(function () { /* el servidor ya devolvió el estado nuevo */ });
    }
  });

  raiz.addEventListener('click', function (e) {
    var b = e.target.closest('button');
    if (!b || !estado) return;
    if (b.dataset.nav) {
      clearTimeout(temporizador);
      guardar(b.dataset.nav);
    } else if (b.dataset.anadir) {
      var clave = b.dataset.anadir;
      var actual = recogerValores();
      estado.valores = Object.assign({}, estado.valores, actual);
      estado.valores[clave] = (actual[clave] || []).concat(['']);
      pintar();
      var inputs = raiz.querySelectorAll('input[data-campo="' + clave + '"][data-lista]');
      if (inputs.length) inputs[inputs.length - 1].focus();
    } else if (b.dataset.quitar) {
      var clave2 = b.dataset.quitar;
      var actual2 = recogerValores();
      var lista2 = (actual2[clave2] || []).filter(function (_, i) { return i !== +b.dataset.idx; });
      actual2[clave2] = lista2;
      estado.valores = Object.assign({}, estado.valores, actual2);
      pintar();
      guardarDespues();
    } else if (b.dataset.mp) {
      if (b.dataset.mp === 'confirmar') {
        avisarEstado('Agregando a Mi proceso…', false);
        enviar({ accion: 'mi_proceso', confirmar: '1' }).then(function (r) {
          if (!aplicarEstado(r)) avisarEstado((r.cuerpo && r.cuerpo.message) || 'No se pudo agregar.', true);
          else avisarEstado('Agregado a Mi proceso.', false);
        }).catch(function () { avisarEstado('No se pudo agregar. Intenta de nuevo.', true); });
      } else if (b.dataset.mp === 'ahora-no') {
        avisarEstado('De acuerdo. Si cambias de opinión, vuelve a abrir esta página.', false);
        b.closest('.border').remove();
      } else if (b.dataset.mp === 'editar') {
        enviar({ accion: 'editar' }).then(function (r) {
          aplicarEstado(r) || avisarEstado((r.cuerpo && r.cuerpo.message) || 'No se pudo abrir.', true);
        }).catch(function () { avisarEstado('No se pudo abrir. Intenta de nuevo.', true); });
      }
    }
  });

  cargar();
})();
