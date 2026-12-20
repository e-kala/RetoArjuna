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
  var revisionCambio = raiz.dataset.revisionCambio;
  var base = raiz.dataset.base || '';

  var estado = null;      // última respuesta del servidor
  var valores = {};       // valores locales de la página actual
  var errores = {};       // errores de la última validación
  var temporizador = null;
  var enCurso = false;

  // Modo presentación (páginas sincronizadas con un audio o video de la lección).
  var sinc = null;        // { fuente, id, linea: [{ key, inicio|null }] }
  var medio = null;       // adaptador del reproductor (audio protegido o YouTube)
  var pedido = null;      // última página pedida por el tiempo del medio
  var detenido = false;   // el medio se pausó por obligatorias sin responder
  var ultimoTecleo = 0;
  var barraSinc = null;

  function enviar(datos) {
    var cuerpo = new URLSearchParams();
    cuerpo.append('csrf_token', csrf);
    cuerpo.append('leccion_id', leccionId);
    if (revisionCambio !== undefined) cuerpo.append('revision_cambio', revisionCambio);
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
      else if (k === 'hidden') n.hidden = !!attrs[k];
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
    return cumpleCon(condicion, valores);
  }
  function cumpleCon(condicion, vals) {
    if (!condicion) return true;
    var v = vals[condicion.campo];
    var vacio = v === undefined || v === null || (Array.isArray(v) ? v.filter(function (x) { return String(x).trim() !== ''; }).length === 0 : String(v).trim() === '');
    if (condicion.operador === 'no_vacio') return !vacio;
    var igual = Array.isArray(v) ? v.indexOf(condicion.valor) !== -1 : String(v === undefined || v === null ? '' : v) === condicion.valor;
    return condicion.operador === 'distinto' ? !igual : igual;
  }

  function pintarCampo(campo) {
    var clave = campo.key;
    var claseEtiqueta = campo.ocultar_etiqueta ? 'visually-hidden' : 'form-label pf-instr-etiqueta mb-2';
    var etiqueta = el('label', { className: claseEtiqueta, 'for': 'f_' + clave, text: campo.etiqueta + (campo.requerido && !campo.ocultar_etiqueta ? ' *' : '') });
    var bloque = [];
    var valor = valores[clave];

    if (campo.tipo === 'opcion_unica') {
      var grupo = el('fieldset', { className: 'mb-3' });
      grupo.appendChild(el('legend', { className: campo.ocultar_etiqueta ? 'visually-hidden' : 'form-label pf-instr-etiqueta mb-2 fs-6', text: campo.etiqueta }));
      campo.opciones.forEach(function (op, i) {
        var id = 'f_' + clave + '_' + i;
        grupo.appendChild(el('div', { className: 'form-check pf-instr-opcion' }, [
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
          contenedor.appendChild(el('div', { className: 'd-flex align-items-center gap-2 mb-2 pf-instr-item' }, [
            el('span', { className: 'pf-instr-num', 'aria-hidden': 'true', text: String((campo.inicio || 1) + indice) }),
            el('input', { type: 'text', className: 'form-control pf-instr-caja', maxlength: '300', value: lista[indice] || '', 'aria-label': campo.etiqueta + ' ' + ((campo.inicio || 1) + indice), id: indice === 0 ? 'f_' + clave : null, dataset: { campo: clave, lista: String(indice) } }),
            el('button', { type: 'button', className: 'btn btn-sm btn-link text-muted', text: '✕', 'aria-label': 'Quitar', dataset: { quitar: clave, idx: String(indice) } })
          ]));
        })(i);
      }
      if (cantidad < campo.max) {
        contenedor.appendChild(el('button', { type: 'button', className: 'btn btn-sm btn-outline-primary', text: '+ Añadir otra', dataset: { anadir: clave } }));
      }
      bloque.push(contenedor);
    } else if (campo.tipo === 'texto_largo') {
      bloque.push(etiqueta);
      bloque.push(el('textarea', { className: 'form-control pf-instr-caja mb-3', id: 'f_' + clave, rows: '6', maxlength: '3000', dataset: { campo: clave, tipo: 'texto' } }));
      bloque[bloque.length - 1].value = valor || '';
    } else {
      bloque.push(etiqueta);
      bloque.push(el('input', { type: 'text', className: 'form-control pf-instr-caja mb-3', id: 'f_' + clave, maxlength: '300', value: valor || '', dataset: { campo: clave, tipo: 'texto' } }));
    }

    if (campo.mi_proceso_destino === 'para_que') {
      // En la revisión desde un cambio (revision_cambio) el cambio ya viene fijado.
      var sinCambio = !estado.revision_cambio && !(estado.cambio_activo && estado.cambio_activo.activo);
      bloque.forEach(function (n) {
        if (n.matches && n.matches('textarea, input')) { n.disabled = sinCambio; if (sinCambio) n.placeholder = 'Primero elige o registra tu cambio.'; }
      });
      bloque.push(el('div', { className: 'form-text mb-3', text: sinCambio ? 'Esta respuesta se guarda en el cambio que elijas en Mi Proceso.' : 'Se guarda como el «para qué» de este cambio en tu Mi Proceso.' }));
    }
    var contenido = [];
    if (campo.ayuda) contenido.push(el('div', { className: 'form-text mb-1', text: campo.ayuda }));
    contenido = contenido.concat(bloque);
    if (errores[clave]) {
      contenido.push(el('div', { className: 'text-danger small mb-2', text: errores[clave] }));
    }
    return el('div', { className: 'pf-instr-campo' + (errores[clave] ? ' border border-danger rounded p-2' : ''), dataset: { bloque: clave } }, contenido);
  }

  // Bloques de contenido de la página (todo con textContent).
  function pintarBloque(b) {
    if (b.tipo === 'titulo') return el('h3', { className: 'pf-instr-titulo', text: b.texto });
    if (b.tipo === 'subtitulo') return el('h4', { className: 'pf-instr-subtitulo', text: b.texto });
    if (b.tipo === 'llamado') return el('p', { className: 'pf-instr-llamado', text: b.texto });
    if (b.tipo === 'parrafo') return el('p', { className: b.enfasis ? 'pf-instr-enfasis' : 'pf-instr-parrafo', text: b.texto });
    if (b.tipo === 'cita') {
      return el('figure', { className: 'pf-instr-cita' }, [
        b.etiqueta ? el('span', { className: 'pf-instr-cita-etiqueta', text: b.etiqueta }) : null,
        el('blockquote', { className: 'mb-0', text: b.texto })
      ]);
    }
    if (b.tipo === 'nota') {
      return el('aside', { className: 'pf-instr-nota pf-instr-nota-' + (b.color || 'amarillo') }, [
        b.titulo ? el('strong', { className: 'd-block mb-1', text: b.titulo }) : null,
        b.texto ? el('div', { style: 'white-space:pre-line', text: b.texto }) : null
      ]);
    }
    if (b.tipo === 'lista') {
      var lista = el(b.numerada ? 'ol' : 'ul', { className: 'pf-instr-lista ' + (b.numerada ? 'pf-instr-lista-num' : 'pf-instr-lista-vin') });
      b.items.forEach(function (item, i) {
        lista.appendChild(el('li', null, [
          el('span', { className: 'pf-instr-marca', 'aria-hidden': 'true', text: b.numerada ? String(i + 1) : '' }),
          el('span', { text: item })
        ]));
      });
      return lista;
    }
    return null;
  }

  // Qué preguntas se ven en la página (según las condiciones). Si no cambia,
  // el autoguardado no necesita volver a dibujar la página.
  var paginaPintada = null, estructuraPintada = null;
  function estructuraDe(st) {
    if (!st || st.completado || !st.pagina) return 'completado';
    var vals = st.valores || {};
    return st.pagina.key + '|' + st.pagina.campos.filter(function (c) { return cumpleCon(c.condicion, vals); }).map(function (c) { return c.key; }).join(',');
  }

  // Volver a dibujar sin sacar al estudiante del cuadro donde escribe:
  // se recuerda el campo con foco y la posición del cursor, y se restauran.
  function pintarPagina() {
    var activo = document.activeElement;
    var foco = null;
    if (activo && cont.contains(activo) && activo.dataset && activo.dataset.campo && estado.pagina && paginaPintada === estado.pagina.key) {
      foco = { campo: activo.dataset.campo, lista: activo.dataset.lista, inicio: activo.selectionStart, fin: activo.selectionEnd };
    }
    pintarPaginaContenido();
    paginaPintada = estado.pagina.key;
    estructuraPintada = estructuraDe(estado);
    if (!foco) return;
    var selector = '[data-campo="' + foco.campo + '"]' + (foco.lista !== undefined ? '[data-lista="' + foco.lista + '"]' : ':not([data-lista])');
    var nuevo = cont.querySelector(selector);
    if (!nuevo || nuevo.type === 'radio') return;
    nuevo.focus({ preventScroll: true });
    try { if (foco.inicio !== null && foco.inicio !== undefined) nuevo.setSelectionRange(foco.inicio, foco.fin); } catch (e) { /* algunos tipos no admiten selección */ }
  }

  /* -----------------------------------------------------------------------
   * Cambio activo de Mi Proceso: tarjeta con el cambio con el que trabaja el
   * estudiante (el último que editó, o el que eligió aquí) y, opcionalmente,
   * un desplegable para consultar sus otros cambios o registrar uno nuevo.
   * --------------------------------------------------------------------- */
  var otrosCambiosAbierto = false;
  function pintarCambioActivo(config) {
    var ca = estado.cambio_activo;
    var activo = ca.activo;
    var caja = el('div', { className: 'pf-instr-cambio' + (config.fija && activo ? ' pf-instr-cambio-fija' : '') });
    if (config.fija && activo) caja.style.top = offsetSuperior() + 'px';
    caja.appendChild(el('p', { className: 'fw-bold mb-2', text: activo ? 'Este es el cambio con el que estás trabajando:' : 'Todavía no hay un cambio en tu Mi Proceso.' }));
    if (activo) {
      caja.appendChild(el('div', { className: 'pf-instr-cambio-tarjeta' }, [
        el('span', { className: 'pf-instr-cambio-check', 'aria-hidden': 'true', text: '✓' }),
        el('div', null, [
          el('div', { className: 'pf-instr-cambio-texto', text: activo.cambio }),
          el('div', { className: 'small text-muted', text: activo.area + ' · ' + activo.origen })
        ])
      ]));
    }
    // Solo la tarjeta se queda fija al bajar; el desplegable y las acciones van debajo, sin fijar.
    var frag = document.createDocumentFragment();
    var resto = el('div', { className: 'pf-instr-cambio-resto mb-3' });
    frag.appendChild(caja);
    frag.appendChild(resto);
    if (!config.selector && activo) { agregarAcciones(resto, config); return frag; }

    var abierto = otrosCambiosAbierto || !activo;
    var cuerpo = el('div', { className: 'pf-instr-otros-cuerpo', hidden: !abierto });
    var otros = ca.opciones.filter(function (o) { return !activo || o.id !== activo.id; });
    // Componente «Áreas»: filtra la lista de cambios por área (solo en pantalla).
    var areasConCambios = ca.opciones.map(function (o) { return o.area; }).filter(function (a, i, l) { return l.indexOf(a) === i; });
    if (config.areas && areasConCambios.length > 1) {
      var filtro = el('select', { className: 'form-select form-select-sm mb-2', 'aria-label': 'Filtrar mis cambios por área', dataset: { mpFiltroArea: '1' } }, [el('option', { value: '', text: 'Todas las áreas' })]);
      areasConCambios.forEach(function (a) { filtro.appendChild(el('option', { value: a, text: a })); });
      cuerpo.appendChild(el('label', { className: 'small fw-semibold mb-1 d-block', text: 'Área' }));
      cuerpo.appendChild(filtro);
    }
    if (activo && config.selector) {
      ca.opciones.forEach(function (o) {
        var id = 'mpc_' + o.id;
        cuerpo.appendChild(el('label', { className: 'pf-instr-otro' + (activo && o.id === activo.id ? ' activo' : ''), 'for': id, dataset: { area: o.area } }, [
          el('input', { type: 'radio', className: 'form-check-input mt-1', name: 'pf_mp_cambio', id: id, value: String(o.id), checked: activo && o.id === activo.id, dataset: { mpElegir: '1' } }),
          el('span', null, [el('strong', { className: 'd-block', text: o.cambio }), el('span', { className: 'small text-muted', text: o.area + ' · ' + o.origen })])
        ]));
      });
    } else if (!activo && otros.length) {
      otros.forEach(function (o) {
        cuerpo.appendChild(el('label', { className: 'pf-instr-otro', 'for': 'mpc_' + o.id, dataset: { area: o.area } }, [
          el('input', { type: 'radio', className: 'form-check-input mt-1', name: 'pf_mp_cambio', id: 'mpc_' + o.id, value: String(o.id), dataset: { mpElegir: '1' } }),
          el('span', null, [el('strong', { className: 'd-block', text: o.cambio }), el('span', { className: 'small text-muted', text: o.area + ' · ' + o.origen })])
        ]));
      });
    }
    // Registrar otro cambio sin salir del instrumento.
    var area = el('select', { className: 'form-select form-select-sm', 'aria-label': 'Área del cambio', dataset: { mpArea: '1' } }, [el('option', { value: '', text: 'Área de mi vida…' })]);
    ca.areas.forEach(function (a) { area.appendChild(el('option', { value: a, text: a })); });
    area.appendChild(el('option', { value: '__otra', text: 'Otra…' }));
    cuerpo.appendChild(el('div', { className: 'pf-instr-nuevo-cambio mt-2' }, [
      el('div', { className: 'small fw-semibold mb-1', text: activo || otros.length ? '¿Es otro cambio? Regístralo aquí:' : 'Registra el cambio con el que vas a trabajar:' }),
      el('div', { className: 'row g-2' }, [
        el('div', { className: 'col-sm-5' }, [area, el('input', { type: 'text', className: 'form-control form-control-sm mt-2', maxlength: '180', placeholder: 'Nombre del área', hidden: true, 'aria-label': 'Nombre del área', dataset: { mpAreaOtra: '1' } })]),
        el('div', { className: 'col-sm-7' }, [el('input', { type: 'text', className: 'form-control form-control-sm', maxlength: '500', placeholder: 'El cambio que quieres poner en marcha', 'aria-label': 'Cambio', dataset: { mpCambioNuevo: '1' } })])
      ]),
      el('button', { type: 'button', className: 'btn btn-sm btn-outline-primary mt-2', text: '+ Registrar cambio', dataset: { cambioAccion: 'crear' } })
    ]));
    if (!activo) { resto.appendChild(cuerpo); return frag; }
    resto.appendChild(el('div', { className: 'pf-instr-otros' }, [
      el('button', { type: 'button', className: 'pf-instr-otros-boton', 'aria-expanded': abierto ? 'true' : 'false', dataset: { cambioAccion: 'desplegar' } }, [
        el('span', { text: 'Consultar mis otros cambios' }), el('span', { 'aria-hidden': 'true', text: abierto ? '▴' : '▾' })
      ]),
      cuerpo
    ]));
    agregarAcciones(resto, config);
    return frag;
  }

  // Componente «Acciones»: elegir una acción del cambio activo (no cambia el cambio).
  function agregarAcciones(caja, config) {
    var ca = estado.cambio_activo;
    if (!config.acciones || !ca.activo) return;
    if (!ca.acciones.length) {
      caja.appendChild(el('p', { className: 'small text-muted mt-2 mb-0', text: 'Este cambio todavía no tiene acciones en tu Mi Proceso.' }));
      return;
    }
    var sel = el('select', { className: 'form-select', id: 'pfMpAccion', dataset: { mpAccion: '1' } }, [el('option', { value: '', text: 'Elige una acción…' })]);
    ca.acciones.forEach(function (a) {
      sel.appendChild(el('option', { value: String(a.id), text: a.descripcion + (a.fecha ? ' · ' + a.fecha : '') }));
    });
    sel.value = ca.accion_elegida ? String(ca.accion_elegida) : '';
    caja.appendChild(el('div', { className: 'mt-3' }, [
      el('label', { className: 'form-label fw-semibold mb-1', 'for': 'pfMpAccion', text: 'Acciones de este cambio' }),
      sel
    ]));
  }

  // La tarjeta fija se ubica bajo lo que esté arriba en ese momento (el menú puede ocultarse al bajar).
  var ajustePendiente = false, ajusteFinal = null;
  function ajustarFija() {
    var fija = cont.querySelector('.pf-instr-cambio-fija');
    if (!fija) return;
    var tope = offsetSuperior();
    fija.style.top = tope + 'px';
    // «pegada»: está fija arriba (no en su lugar); en celular se compacta.
    fija.classList.toggle('pegada', fija.getBoundingClientRect().top <= tope + 1 && window.scrollY > 0);
  }
  window.addEventListener('scroll', function () {
    // El menú del sitio se oculta/reaparece con animación: se recalcula también al terminar.
    clearTimeout(ajusteFinal);
    ajusteFinal = setTimeout(ajustarFija, 400);
    if (ajustePendiente) return;
    ajustePendiente = true;
    requestAnimationFrame(function () { ajustePendiente = false; ajustarFija(); });
  }, { passive: true });

  function enviarCambio(datos, mensaje) {
    avisarEstado('Actualizando…', false);
    // Primero se guarda lo escrito: el «para qué» queda en el cambio anterior.
    clearTimeout(temporizador);
    return guardar('guardar').then(function () {
      datos.pagina_key = estado.pagina ? estado.pagina.key : '';
      return enviar(datos);
    }).then(function (r) {
      if (aplicarEstado(r)) avisarEstado(mensaje, false);
      else { avisarEstado((r.cuerpo && r.cuerpo.message) || 'No se pudo actualizar.', true); pintar(); }
    }).catch(function () { avisarEstado('No se pudo actualizar. Revisa tu conexión.', true); pintar(); });
  }

  function pintarPaginaContenido() {
    var p = estado.pagina;
    var cuaderno = estado.estilo === 'cuaderno';
    var portada = p.variante === 'portada';
    cont.textContent = '';
    valores = Object.assign({}, estado.valores || {});

    if (estado.revision_cambio) {
      cont.appendChild(el('p', { className: 'fw-semibold mb-3', text: 'Cambio: ' + estado.revision_cambio.cambio }));
    } else cont.appendChild(el('div', { className: 'mb-3' }, [
      el('div', { className: 'small text-muted mb-1', text: 'Paso ' + estado.paso.actual + ' de ' + estado.paso.total }),
      el('div', { className: 'progress', style: 'height:6px' }, [
        el('div', { className: 'progress-bar', role: 'progressbar', style: 'width:' + Math.round(100 * estado.paso.actual / estado.paso.total) + '%' })
      ])
    ]));
    if (detenido) {
      cont.appendChild(el('div', { className: 'alert alert-warning py-2', role: 'alert', text: 'Pausamos ' + nombreMedio() + ' para que respondas las preguntas obligatorias. Cuando termines, pulsa «Continuar».' }));
    } else if (Object.keys(errores).length) {
      cont.appendChild(el('div', { className: 'alert alert-danger py-2', role: 'alert', text: 'Revisa los campos marcados para continuar.' }));
    }

    // Preguntas (con panel sobre imagen si la página la tiene y no es portada).
    var campos = el('div', { className: 'pf-instr-campos' });
    if (p.cambio_activo && estado.cambio_activo) campos.appendChild(pintarCambioActivo(p.cambio_activo));
    p.campos.forEach(function (campo) {
      if (cumple(campo.condicion)) campos.appendChild(pintarCampo(campo));
    });
    var bloquePreguntas = campos;
    if (p.imagen && !portada) {
      bloquePreguntas = el('div', { className: 'pf-instr-escenario' + (p.campos.length ? ' tiene-imagen' : '') + ' mb-3' }, [
        el('img', { className: 'pf-instr-imagen', src: base + '/' + p.imagen, alt: '' }),
        p.campos.length ? el('div', { className: 'pf-instr-panel', dataset: { ancla: p.overlay || 'centro' } }, [campos]) : null
      ]);
    }

    var hoja = el('div', { className: (cuaderno ? 'pf-cuaderno' : 'pf-instr-simple') + (portada ? ' pf-cuaderno-portada' : '') });
    if (cuaderno && !portada) {
      hoja.appendChild(el('div', { className: 'pf-cuaderno-cabecera' }, [
        el('span', { text: estado.encabezado || '' }),
        raiz.dataset.logo ? el('img', { src: raiz.dataset.logo, alt: 'Arjuna', className: 'pf-cuaderno-logo' }) : null
      ]));
    }
    var cuerpo = el('div', { className: cuaderno ? 'pf-cuaderno-cuerpo' : '' });
    if (portada && p.imagen) cuerpo.appendChild(el('img', { className: 'pf-cuaderno-portada-img', src: base + '/' + p.imagen, alt: '' }));
    cuerpo.appendChild(el('h3', { className: portada ? 'pf-cuaderno-portada-titulo' : 'pf-instr-titulo', text: p.titulo }));
    if (p.texto) cuerpo.appendChild(el('p', { className: 'pf-instr-parrafo', style: 'white-space:pre-line', text: p.texto }));

    var colocadas = false;
    if (typeof p.html_antes === 'string') {
      // Contenido enriquecido: el servidor lo limpió al guardarse y escapó las respuestas.
      var antes = el('div', { className: 'pf-instr-html' });
      antes.innerHTML = p.html_antes;
      cuerpo.appendChild(antes);
      cuerpo.appendChild(bloquePreguntas);
      if (p.html_despues) {
        var despues = el('div', { className: 'pf-instr-html' });
        despues.innerHTML = p.html_despues;
        cuerpo.appendChild(despues);
      }
      colocadas = true;
    }
    (p.bloques || []).forEach(function (b) {
      if (b.tipo === 'preguntas') { cuerpo.appendChild(bloquePreguntas); colocadas = true; return; }
      var n = pintarBloque(b);
      if (n) cuerpo.appendChild(n);
    });
    if (!colocadas) cuerpo.appendChild(bloquePreguntas);
    hoja.appendChild(cuerpo);

    if (cuaderno) {
      hoja.appendChild(el('div', { className: 'pf-cuaderno-pie' }, [
        el('span', { text: portada ? '' : (estado.pie || '') }),
        el('span', { text: portada ? '' : String(p.numero || estado.paso.actual) })
      ]));
    }
    cont.appendChild(hoja);

    if (estado.revision_cambio) {
      cont.appendChild(el('button', {
        type: 'button', className: 'btn btn-warning fw-semibold mt-3', text: 'Guardar para qué', dataset: { nav: 'guardar' }
      }));
      return;
    }
    cont.appendChild(el('div', { className: 'd-flex justify-content-between gap-2 flex-wrap mt-3' }, [
      el('button', { type: 'button', className: 'btn btn-outline-secondary', text: '← Anterior', disabled: p.primera, dataset: { nav: 'anterior' } }),
      el('button', { type: 'button', className: 'btn btn-warning fw-semibold', text: p.ultima ? 'Terminar' : (detenido ? 'Continuar ▶' : 'Siguiente →'), dataset: { nav: 'avanzar' } })
    ]));
  }

  function pintarCompletado() {
    cont.textContent = '';
    var r = estado.resumen || {};
    cont.appendChild(el('div', { className: 'alert alert-success' }, [
      el('strong', { text: 'Instrumento completado.' }),
      el('div', { className: 'small', text: 'Puedes revisar tus respuestas o editarlas cuando quieras.' }),
      el('a', { className: 'small d-inline-block mt-1', href: base + '/panel/dashboard.php?action=mis_quizzes#mpAprendizajes', text: 'Tu resultado quedó registrado en «Experiencias y aprendizajes» →' })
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
    var urlPdf = base + '/backend/leccion_instrumento_pdf.php?leccion_id=' + encodeURIComponent(leccionId);
    var botones = el('div', { className: 'd-flex flex-wrap gap-2' }, [
      el('button', { type: 'button', className: 'btn btn-outline-primary', text: 'Editar mis respuestas', dataset: { mp: 'editar' } })
    ]);
    if (mp && mp.configurado && mp.ya_agregado) {
      botones.appendChild(el('a', {
        className: 'btn btn-primary', text: 'Ir a Mi proceso', target: '_blank', rel: 'noopener',
        href: base + '/panel/dashboard.php?action=mis_quizzes' + (mp.proceso_id ? '&cambio=' + mp.proceso_id : '')
      }));
    }
    botones.appendChild(el('a', { className: 'btn btn-outline-dark', text: 'Descargar PDF', href: urlPdf, target: '_blank', rel: 'noopener' }));
    botones.appendChild(el('button', { type: 'button', className: 'btn btn-warning fw-semibold', text: 'Llenar uno nuevo', dataset: { mp: 'nuevo' } }));
    cont.appendChild(botones);
  }

  // Confirmación dentro de la página antes de borrar las respuestas.
  function pedirConfirmacionNuevo() {
    var previa = cont.querySelector('[data-confirmar-nuevo]');
    if (previa) { previa.scrollIntoView({ block: 'nearest' }); return; }
    var mp = estado.mi_proceso;
    var aviso = mp && mp.configurado && mp.ya_agregado
      ? 'Se borrarán las respuestas de este instrumento para empezar de cero. Lo que ya agregaste a Mi proceso se queda ahí.'
      : 'Se borrarán las respuestas de este instrumento para empezar de cero. Si quieres conservarlas, descarga antes el PDF' + (mp && mp.configurado ? ' o agrégalas a Mi proceso.' : '.');
    cont.appendChild(el('div', { className: 'alert alert-warning mt-3 mb-0', role: 'alert', dataset: { confirmarNuevo: '1' } }, [
      el('p', { className: 'mb-2', text: aviso }),
      el('div', { className: 'd-flex gap-2 flex-wrap' }, [
        el('button', { type: 'button', className: 'btn btn-warning btn-sm fw-semibold', text: 'Sí, empezar uno nuevo', dataset: { mp: 'nuevo-confirmar' } }),
        el('button', { type: 'button', className: 'btn btn-outline-secondary btn-sm', text: 'Cancelar', dataset: { mp: 'nuevo-cancelar' } })
      ])
    ]));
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

  // Respuesta del autoguardado: si sigue la misma página con las mismas
  // preguntas visibles, solo se actualiza el estado (no se redibuja, así el
  // estudiante sigue escribiendo). Si cambió algo, se redibuja conservando
  // lo que escribió mientras se guardaba.
  function aplicarEstadoAutoguardado(respuesta, enviado) {
    var nuevo = respuesta.cuerpo;
    if (!nuevo || !nuevo.success) return false;
    var mismaPagina = estado && estado.pagina && nuevo.pagina && !nuevo.completado && estado.pagina.key === nuevo.pagina.key;
    var actuales = mismaPagina ? recogerValores() : {};
    if (mismaPagina) nuevo.valores = Object.assign({}, nuevo.valores, enviado, actuales);
    var habiaErrores = Object.keys(errores).length > 0;
    if (mismaPagina && !habiaErrores && estructuraDe(nuevo) === estructuraPintada) {
      estado = nuevo;
      return true;
    }
    estado = nuevo;
    errores = {};
    pintar();
    return true;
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
      if (!location.hash && new URLSearchParams(location.search).get('instrumento') === '1') {
        raiz.scrollIntoView({ block: 'start' });
      }
      if (estado.sincronia && !sinc) iniciarSincronia(estado.sincronia);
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
  function guardar(direccion, paraQueConfirmado) {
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
      valores: JSON.stringify(valoresEnviar),
      proceso_en_edicion: estado.cambio_activo?.activo?.id || '',
      para_que_confirmado: paraQueConfirmado || ''
    }).then(function (r) {
      ocupado = false;
      var siguiente = pendiente;
      pendiente = null;
      if (typeof r.cuerpo?.confirmar_para_que === 'string') {
        ofrecerConfirmacion(r.cuerpo.confirmar_para_que, direccion);
        return;
      }
      if (siguiente && (!r.cuerpo || !r.cuerpo.errores) && !(r.cuerpo && r.cuerpo.recargar)) {
        // Conserva lo que se escribió mientras se guardaba (no se redibuja con valores viejos).
        if (direccion === 'guardar') aplicarEstadoAutoguardado(r, valoresEnviar); else aplicarEstado(r);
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
      if (direccion === 'guardar' ? aplicarEstadoAutoguardado(r, valoresEnviar) : aplicarEstado(r)) {
        avisarEstado(direccion === 'guardar' ? 'Guardado ✓' : '', false);
        // Modo presentación: Siguiente/Anterior/Continuar también mueven el audio.
        if (medio && direccion !== 'guardar') {
          var reanudar = detenido;
          detenido = false;
          pedido = null;
          if (!estado.completado) {
            alinearMedioConPagina();
            if (reanudar) medio.play();
            pintar();
            llevarALaVista();
          }
        }
      } else {
        avisarEstado((r.cuerpo && r.cuerpo.message) || 'No se pudo guardar.', true);
      }
    }).catch(function () {
      ocupado = false;
      avisarEstado('No se pudo guardar. Revisa tu conexión; tus respuestas siguen en pantalla.', true);
    });
  }

  function ofrecerConfirmacion(paraQue, direccion) {
    clearTimeout(temporizador);
    temporizador = null;
    cont.querySelector('[data-confirmar-para-que]')?.remove();
    var confirmar = el('button', { type: 'button', className: 'btn btn-primary', text: 'Confirmar para qué' });
    var cancelar = el('button', { type: 'button', className: 'btn btn-outline-secondary', text: 'Cancelar' });
    var card = el('div', { className: 'card border-primary-subtle p-3 mt-3', dataset: { confirmarParaQue: '1' } }, [
      el('h3', { className: 'h5', text: '¿Confirmas este para qué como vigente?' }),
      el('p', { style: 'white-space:pre-wrap;overflow-wrap:anywhere', text: paraQue }),
      el('div', { className: 'd-flex flex-wrap gap-2' }, [confirmar, cancelar])
    ]);
    var botones = Array.from(cont.querySelectorAll('button:not(:disabled)'));
    botones.forEach(function (boton) { boton.disabled = true; });
    function cerrar() {
      botones.forEach(function (boton) { boton.disabled = false; });
      card.remove();
      avisarEstado('', false);
    }
    confirmar.onclick = function () { cerrar(); guardar(direccion, paraQue); };
    cancelar.onclick = cerrar;
    cont.appendChild(card);
    avisarEstado('', false);
    confirmar.focus();
  }

  function guardarDespues() {
    if (revisionCambio !== undefined) return;
    clearTimeout(temporizador);
    temporizador = setTimeout(function () { guardar('guardar'); }, 800);
  }

  raiz.addEventListener('input', function (e) {
    var t = e.target;
    if (!t.dataset || !t.dataset.campo) return;
    ultimoTecleo = Date.now();
    if (t.dataset.lista !== undefined) {
      // Entradas de lista: el valor real se recoge al guardar.
      guardarDespues();
      return;
    }
    if (t.dataset.tipo === 'texto') guardarDespues();
  });

  raiz.addEventListener('change', function (e) {
    var t = e.target;
    if (t.dataset && t.dataset.mpElegir) {
      var elegido = (estado.cambio_activo.opciones || []).filter(function (o) { return String(o.id) === t.value; })[0];
      otrosCambiosAbierto = false;
      enviarCambio({ accion: 'elegir_cambio', proceso_id: t.value }, 'Ahora trabajas con «' + (elegido ? elegido.cambio : 'otro cambio') + '». Cada cambio conserva su propia respuesta.');
      return;
    }
    if (t.dataset && t.dataset.mpFiltroArea !== undefined) {
      t.closest('.pf-instr-otros-cuerpo').querySelectorAll('.pf-instr-otro').forEach(function (l) { l.hidden = !!t.value && l.dataset.area !== t.value; });
      return;
    }
    if (t.dataset && t.dataset.mpAccion !== undefined) {
      enviarCambio({ accion: 'elegir_accion', accion_id: t.value || '0' }, t.value ? 'Acción elegida.' : 'Sin acción elegida.');
      return;
    }
    if (t.dataset && t.dataset.mpArea) {
      var otra = t.parentNode.querySelector('[data-mp-area-otra]');
      otra.hidden = t.value !== '__otra';
      if (!otra.hidden) otra.focus();
      return;
    }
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
    if (b.dataset.cambioAccion === 'desplegar') {
      otrosCambiosAbierto = !otrosCambiosAbierto;
      b.setAttribute('aria-expanded', otrosCambiosAbierto ? 'true' : 'false');
      b.lastChild.textContent = otrosCambiosAbierto ? '▴' : '▾';
      b.nextSibling.hidden = !otrosCambiosAbierto;
      return;
    }
    if (b.dataset.cambioAccion === 'crear') {
      var form = b.closest('.pf-instr-nuevo-cambio');
      var area = form.querySelector('[data-mp-area]').value;
      var otraArea = form.querySelector('[data-mp-area-otra]').value.trim();
      var nuevo = form.querySelector('[data-mp-cambio-nuevo]').value.trim();
      if (!area || (area === '__otra' && !otraArea) || !nuevo) { avisarEstado('Escribe el área y el cambio.', true); return; }
      b.disabled = true;
      otrosCambiosAbierto = false;
      enviarCambio({ accion: 'crear_cambio', area_opcion: area, area_otra: otraArea, cambio: nuevo }, 'Cambio registrado en tu Mi Proceso.');
      return;
    }
    if (b.dataset.sinc === 'play') {
      if (!medio) return;
      if (medio.sonando()) { medio.pause(); return; }
      if (estado.pagina && !estado.completado) alinearMedioConPagina();
      medio.play();
    } else if (b.dataset.nav) {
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
      } else if (b.dataset.mp === 'nuevo') {
        pedirConfirmacionNuevo();
      } else if (b.dataset.mp === 'nuevo-cancelar') {
        b.closest('[data-confirmar-nuevo]').remove();
      } else if (b.dataset.mp === 'nuevo-confirmar') {
        b.disabled = true;
        enviar({ accion: 'nuevo', confirmar: '1' }).then(function (r) {
          if (aplicarEstado(r)) { avisarEstado('Listo: empieza de nuevo desde la primera página.', false); raiz.scrollIntoView({ block: 'start', behavior: 'smooth' }); }
          else { b.disabled = false; avisarEstado((r.cuerpo && r.cuerpo.message) || 'No se pudo empezar uno nuevo.', true); }
        }).catch(function () { b.disabled = false; avisarEstado('No se pudo empezar uno nuevo. Intenta de nuevo.', true); });
      } else if (b.dataset.mp === 'editar') {
        enviar({ accion: 'editar' }).then(function (r) {
          aplicarEstado(r) || avisarEstado((r.cuerpo && r.cuerpo.message) || 'No se pudo abrir.', true);
        }).catch(function () { avisarEstado('No se pudo abrir. Intenta de nuevo.', true); });
      }
    }
  });

  /* -----------------------------------------------------------------------
   * Modo presentación: la página del instrumento sigue el tiempo del audio
   * protegido o del video de YouTube de la lección. El servidor sigue siendo
   * quien decide (acción guardar/ir): si faltan obligatorias, el medio se
   * pausa al final del tramo de la página y aparece «Continuar».
   * --------------------------------------------------------------------- */

  function nombreMedio() {
    if (sinc && sinc.fuente === 'narrador') return 'el narrador';
    return sinc && sinc.fuente === 'youtube' ? 'el video' : 'el audio';
  }

  function formatoTiempo(s) {
    s = Math.max(0, Math.floor(s || 0));
    var h = Math.floor(s / 3600), m = Math.floor((s % 3600) / 60), seg = s % 60;
    return (h ? h + ':' + String(m).padStart(2, '0') : m) + ':' + String(seg).padStart(2, '0');
  }

  // Página con momento propio que manda en el segundo t (null antes de la primera).
  function paginaEnTiempo(t) {
    var clave = null;
    sinc.linea.forEach(function (x) { if (x.inicio !== null && x.inicio <= t + 0.3) clave = x.key; });
    return clave;
  }
  // Tramo al que pertenece una página: ella misma si tiene momento, o la anterior que lo tenga.
  function tramoDe(clave) {
    var tramo = null;
    for (var i = 0; i < sinc.linea.length; i++) {
      if (sinc.linea[i].inicio !== null) tramo = sinc.linea[i].key;
      if (sinc.linea[i].key === clave) return tramo;
    }
    return null;
  }
  function inicioDe(clave) {
    for (var i = 0; i < sinc.linea.length; i++) if (sinc.linea[i].key === clave) return sinc.linea[i].inicio;
    return null;
  }

  // Si el medio está fuera del tramo de la página actual, lo lleva a su inicio.
  function alinearMedioConPagina() {
    if (!medio || !estado || !estado.pagina) return;
    var tramo = tramoDe(estado.pagina.key);
    if (tramo === null) return;
    if (paginaEnTiempo(medio.tiempo()) !== tramo) medio.ir(inicioDe(tramo) + 0.05);
  }

  function offsetSuperior() {
    var extra = 12;
    var navbar = document.getElementById('navbar');
    if (navbar) {
      var r = navbar.getBoundingClientRect();
      if (r.bottom > 0) extra += r.bottom;
    }
    var anclado = document.querySelector('.pf-audio-player-anclado');
    if (anclado) extra = Math.max(extra, anclado.getBoundingClientRect().bottom + 12);
    return extra;
  }

  // Lleva el instrumento a la vista cuando cambia la página por el medio.
  function llevarALaVista() {
    if (!medio || !(medio.sonando() || detenido)) return;
    var r = raiz.getBoundingClientRect();
    var off = offsetSuperior();
    if (r.top < off - 4 || r.top > window.innerHeight * 0.45) {
      window.scrollTo({ top: window.scrollY + r.top - off, behavior: 'smooth' });
    }
  }

  function actualizarBarra() {
    if (!barraSinc || !medio) return;
    var sonando = medio.sonando();
    var boton = barraSinc.querySelector('[data-sinc="play"]');
    boton.textContent = sonando ? '❚❚ Pausar' : (sinc.fuente === 'narrador' ? '▶ Escuchar narrador' : '▶ Reproducir');
    boton.setAttribute('aria-label', (sonando ? 'Pausar ' : 'Reproducir ') + nombreMedio());
    barraSinc.querySelector('.pf-instr-sinc-tiempo').textContent = medio.etiqueta ? medio.etiqueta() : formatoTiempo(medio.tiempo());
  }

  // El medio llegó a otra página: se guarda lo escrito y el servidor decide.
  function irA(destino) {
    clearTimeout(temporizador);
    ocupado = true;
    var valoresEnviar = recogerValores();
    enviar({
      accion: 'guardar',
      direccion: 'ir',
      pagina_key: estado.pagina.key,
      destino_key: destino,
      valores: JSON.stringify(valoresEnviar)
    }).then(function (r) {
      ocupado = false;
      var c = r.cuerpo || {};
      if (c.recargar) { pedido = null; cargar(); return; }
      if (c.detenido) {
        // Faltan obligatorias: se pausa al final del tramo de esta página.
        medio.pause();
        var inicio = inicioDe(destino);
        if (inicio !== null) medio.ir(Math.max(0, inicio - 0.6));
        detenido = true;
        errores = c.errores || {};
        estado.valores = Object.assign({}, estado.valores, valoresEnviar);
        pintar();
        avisarEstado('', false);
        llevarALaVista();
        return;
      }
      if (c.errores) {
        errores = c.errores;
        estado.valores = Object.assign({}, estado.valores, valoresEnviar);
        pintar();
        avisarEstado('Revisa los campos marcados.', true);
        return;
      }
      var antes = estado.pagina ? estado.pagina.key : null;
      if (!aplicarEstado(r)) { pedido = null; if (medio.pause) medio.pause(); return; }
      detenido = false;
      if (c.detenido_en) {
        // Se saltó una página con obligatorias: se vuelve a ella y a su momento.
        var tramo = tramoDe(c.detenido_en);
        if (tramo !== null) medio.ir(inicioDe(tramo) + 0.05);
        avisarEstado('Volvimos a esta página porque tiene preguntas obligatorias sin responder.', true);
      } else if (medio.continuar) {
        // Narrador: sigue leyendo. Si la página pedida está oculta para este
        // estudiante (condición), se salta lo que el guion dice de ella.
        medio.continuar(!estado.pagina || tramoDe(estado.pagina.key) !== destino);
      }
      if (estado.pagina && estado.pagina.key !== antes) llevarALaVista();
    }).catch(function () {
      ocupado = false;
      pedido = null;
    });
  }

  function alAvanzarElTiempo() {
    actualizarBarra();
    if (!estado || estado.completado || !estado.pagina || ocupado) return;
    var objetivo = paginaEnTiempo(medio.tiempo());
    if (objetivo === null || objetivo === tramoDe(estado.pagina.key)) { pedido = null; return; }
    if (objetivo === pedido) return;
    // Si está escribiendo en este momento, se espera a que termine la frase.
    if (cont.contains(document.activeElement) && Date.now() - ultimoTecleo < 2500) return;
    pedido = objetivo;
    irA(objetivo);
  }

  function medioAudio(id) {
    var jugador = document.querySelector('.pf-audio-player[data-audio-id="' + id + '"]');
    var audio = jugador && jugador.querySelector('audio');
    if (!audio) return null;
    var cargado = function () { return jugador.classList.contains('pf-audio-player-cargado') && !!audio.getAttribute('src'); };
    ['timeupdate', 'seeked', 'play', 'pause'].forEach(function (ev) { audio.addEventListener(ev, alAvanzarElTiempo); });
    return {
      tiempo: function () {
        if (cargado()) return audio.currentTime || 0;
        var salto = Number(jugador.dataset.saltoPendiente);
        return isFinite(salto) && jugador.dataset.saltoPendiente !== undefined ? salto : (Number(jugador.dataset.posicionInicial) || 0);
      },
      sonando: function () { return cargado() && !audio.paused; },
      // Antes de la primera reproducción, el reproductor carga el audio
      // protegido al pulsar su botón (y respeta data-salto-pendiente).
      play: function () {
        if (cargado()) { audio.play().catch(function () {}); return; }
        var boton = jugador.querySelector('.pf-audio-player-boton');
        if (boton && !boton.disabled) boton.click();
      },
      pause: function () { if (cargado()) audio.pause(); },
      ir: function (s) {
        if (cargado() && audio.duration) audio.currentTime = Math.min(s, audio.duration);
        else jugador.dataset.saltoPendiente = String(s);
      }
    };
  }

  function cargarApiYoutube(listo) {
    if (window.YT && window.YT.Player) { listo(); return; }
    var previo = window.onYouTubeIframeAPIReady;
    window.onYouTubeIframeAPIReady = function () { if (previo) previo(); listo(); };
    if (!document.querySelector('script[src*="youtube.com/iframe_api"]')) {
      var s = document.createElement('script');
      s.src = 'https://www.youtube.com/iframe_api';
      s.onerror = function () { avisarEstado('No se pudo conectar con YouTube; usa «Siguiente» para avanzar.', true); };
      document.head.appendChild(s);
    }
  }

  function medioYoutube(id) {
    var iframe = Array.prototype.filter.call(document.querySelectorAll('iframe.ql-video'), function (f) {
      return (f.getAttribute('src') || '').indexOf('/embed/' + id) !== -1;
    })[0];
    if (!iframe) return null;
    var src = iframe.getAttribute('src');
    if (!/[?&]enablejsapi=1/.test(src)) {
      iframe.setAttribute('src', src + (src.indexOf('?') === -1 ? '?' : '&') + 'enablejsapi=1&origin=' + encodeURIComponent(location.origin));
    }
    var player = null, listo = false, sonando = false, ultimo = -1;
    var saltoPendiente = null, quierePlay = false, hueco = null;

    // Video flotante en una esquina cuando su lugar original sale de la vista.
    function flotar() {
      var ref = hueco || iframe;
      var r = ref.getBoundingClientRect();
      var fuera = r.bottom < 80 || r.top > window.innerHeight;
      if (fuera && sonando && !hueco) {
        hueco = document.createElement('div');
        hueco.style.height = r.height + 'px';
        iframe.before(hueco);
        iframe.classList.add('pf-instr-video-flotante');
      } else if (!fuera && hueco) {
        hueco.remove();
        hueco = null;
        iframe.classList.remove('pf-instr-video-flotante');
      }
    }
    window.addEventListener('scroll', flotar, { passive: true });

    cargarApiYoutube(function () {
      player = new window.YT.Player(iframe, {
        events: {
          onReady: function () {
            listo = true;
            if (saltoPendiente !== null) { player.seekTo(saltoPendiente, true); saltoPendiente = null; }
            if (quierePlay) player.playVideo();
            setInterval(function () {
              var t = player.getCurrentTime ? player.getCurrentTime() : 0;
              if (Math.abs(t - ultimo) > 0.2) { ultimo = t; alAvanzarElTiempo(); }
            }, 400);
          },
          onStateChange: function (e) {
            sonando = e.data === window.YT.PlayerState.PLAYING;
            flotar();
            alAvanzarElTiempo();
          }
        }
      });
    });

    return {
      tiempo: function () { return listo && player.getCurrentTime ? player.getCurrentTime() : (saltoPendiente || 0); },
      sonando: function () { return sonando; },
      play: function () { if (listo) player.playVideo(); else quierePlay = true; },
      pause: function () { if (listo) player.pauseVideo(); },
      ir: function (s) { if (listo) player.seekTo(s, true); else saltoPendiente = s; }
    };
  }

  // Narrador: recorre los pasos del guion (página / voz / pausa). Su «tiempo»
  // es la posición en esa lista, así reutiliza la misma lógica de sincronía.
  // Al llegar a una etiqueta de página espera a que el servidor mueva el
  // instrumento (o lo detenga por obligatorias) antes de seguir leyendo.
  function medioNarrador(datos) {
    var items = Array.isArray(datos.items) ? datos.items : [];
    var pos = 0, actual = -1, sonando = false, esperandoPagina = -1;
    var espera = null, restante = 0, finEspera = 0;
    var urls = {}, pedidas = {}, avisoPendiente = false;
    var audio = new Audio();
    audio.preload = 'auto';
    // iPhone/iPad (Safari) solo deja sonar un <audio> si su primer play()
    // ocurre dentro del toque del usuario. Como cada tramo se pide antes de
    // sonar, se «desbloquea» el reproductor con un silencio de 0,15 s en el
    // mismo toque de «Escuchar narrador»; después ya puede cambiar de tramo.
    var SILENCIO = 'data:audio/mpeg;base64,SUQzBAAAAAAAIlRTU0UAAAAOAAADTGF2ZjYzLjEuMTAyAAAAAAAAAAAAAAD/83DAAAAAAAAAAAAASW5mbwAAAA8AAAAIAAAD+gBHR0dHR0dHR0dHR0diYmJiYmJiYmJiYmJ8fHx8fHx8fHx8fHx8lpaWlpaWlpaWlpaWsbGxsbGxsbGxsbGxscvLy8vLy8vLy8vLy+Xl5eXl5eXl5eXl5eX///////////////8AAAAATGF2YzYzLjEuAAAAAAAAAAAAAAAAJALUAAAAAAAAA/pQa94hAAAAAAAAAAAAAAAAAP/zQMQAAAADSAAAAABMQU1FNC4wVVVVVVVVVVVVVVVVTEFNRTQuMFVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVV//NCxFsAAANIAAAAAFVVVVVVVVVVVVVVVVVVVVVVVVVVTEFNRTQuMFVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVV//NAxKQAAANIAAAAAFVVVVVVVVVVVVVVVVVVVVVVVVVMQU1FNC4wVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVX/80LEowAAA0gAAAAAVVVVVVVVVVVVVVVVVVVVVVVVVVVMQU1FNC4wVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVX/80DEpAAAA0gAAAAAVVVVVVVVVVVVVVVVVVVVVVVVVUxBTUU0LjBVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVf/zQsSjAAADSAAAAABVVVVVVVVVVVVVVVVVVVVVVVVVVUxBTUU0LjBVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVf/zQMSkAAADSAAAAABVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVV//NCxKMAAANIAAAAAFVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVV';
    var desbloqueado = false;
    function desbloquear() {
      if (desbloqueado) return;
      desbloqueado = true;
      try {
        audio.src = SILENCIO;
        var intento = audio.play();
        if (intento && intento.catch) intento.catch(function () {});
      } catch (e) { /* sin audio: el siguiente play lo reintenta */ }
    }

    function url(n) {
      if (urls[n]) return Promise.resolve(urls[n]);
      if (!pedidas[n]) {
        pedidas[n] = enviar({ accion: 'narracion', n: String(n) }).then(function (r) {
          if (r.cuerpo && r.cuerpo.success) { urls[n] = base + '/' + r.cuerpo.url; return urls[n]; }
          delete pedidas[n];
          var error = new Error((r.cuerpo && r.cuerpo.message) || 'No se pudo preparar la narración.');
          error.pendiente = !!(r.cuerpo && r.cuerpo.pendiente);
          throw error;
        }, function (e) { delete pedidas[n]; throw e; });
      }
      return pedidas[n];
    }
    // Pide por adelantado el siguiente tramo de voz para que no haya silencios.
    function precargar(desde) {
      for (var i = desde; i < items.length; i++) {
        if (items[i].t === 'voz') { url(items[i].n).catch(function () {}); return; }
      }
    }
    function cancelar() {
      clearTimeout(espera); espera = null; restante = 0;
      audio.pause();
      actual = -1; esperandoPagina = -1;
    }
    function esperar(i) {
      finEspera = Date.now() + restante;
      espera = setTimeout(function () { espera = null; restante = 0; if (sonando && actual === i) correr(i + 1); }, restante);
    }
    function correr(i) {
      if (!sonando) return;
      if (i >= items.length) { sonando = false; actual = -1; pos = items.length; actualizarBarra(); return; }
      pos = i; actual = i; esperandoPagina = -1;
      var paso = items[i];
      alAvanzarElTiempo();
      if (!sonando || actual !== i) return; // la sincronía lo pausó o lo movió
      if (paso.t === 'pagina') {
        var yaEsta = !estado || estado.completado || !estado.pagina || tramoDe(estado.pagina.key) === paso.key;
        if (yaEsta) correr(i + 1); else esperandoPagina = i;
        return;
      }
      if (paso.t === 'pausa') { restante = paso.s * 1000; esperar(i); return; }
      precargar(i + 1);
      url(paso.n).then(function (u) {
        if (!sonando || actual !== i) return;
        audio.src = u;
        return audio.play();
      }).catch(function (e) {
        if (actual !== i) return;
        if (e && e.pendiente) {
          // El admin aún no generó este tramo: se sigue con el resto sin detenerse.
          if (!avisoPendiente) { avisoPendiente = true; avisarEstado('Algunas partes de la narración todavía no están listas; el recorrido sigue sin ellas.', false); }
          correr(i + 1);
          return;
        }
        sonando = false;
        avisarEstado((e && e.message) || 'No se pudo reproducir la narración.', true);
        actualizarBarra();
      });
    }
    audio.addEventListener('ended', function () {
      if (audio.src === SILENCIO) return; // fin del desbloqueo, no de un tramo
      if (sonando && actual >= 0) correr(actual + 1);
    });
    setInterval(function () {
      if (!sonando) return;
      alAvanzarElTiempo();
      // Respaldo si el narrador quedó esperando una página: el estudiante ya
      // llegó por su cuenta (Siguiente), o el servidor no la mostró (oculta).
      if (esperandoPagina >= 0 && esperandoPagina === actual && !ocupado && !detenido && estado && estado.pagina) {
        var clave = items[esperandoPagina].key;
        if (tramoDe(estado.pagina.key) === clave) { esperandoPagina = -1; correr(actual + 1); }
        else if (pedido === clave) {
          var d = actual + 1;
          while (d < items.length && items[d].t !== 'pagina') d++;
          esperandoPagina = -1;
          correr(d);
        }
      }
    }, 500);

    return {
      tiempo: function () { return pos; },
      sonando: function () { return sonando; },
      etiqueta: function () {
        if (!sonando) return pos >= items.length ? 'Narración terminada' : 'Narrador en pausa';
        var paso = items[actual];
        if (paso && paso.t === 'pausa') return 'Pausa · ' + Math.ceil(Math.max(0, finEspera - Date.now()) / 1000) + ' s';
        if (esperandoPagina >= 0) return 'Cambiando de página…';
        return 'Narrando…';
      },
      play: function () {
        if (sonando) return;
        desbloquear();
        sonando = true;
        var paso = items[actual];
        if (paso && paso.t === 'voz' && audio.getAttribute('src') && audio.currentTime > 0 && !audio.ended) { audio.play().catch(function () {}); actualizarBarra(); return; }
        if (paso && paso.t === 'pausa' && restante > 0) { esperar(actual); actualizarBarra(); return; }
        var i = Math.ceil(pos - 1e-6);
        if (i >= items.length) { sonando = false; actualizarBarra(); return; }
        correr(i);
        actualizarBarra();
      },
      pause: function () {
        if (!sonando) return;
        sonando = false;
        if (espera) { clearTimeout(espera); espera = null; restante = Math.max(0, finEspera - Date.now()); }
        audio.pause();
        actualizarBarra();
      },
      ir: function (s) {
        var seguia = sonando;
        cancelar();
        pos = s;
        if (seguia) correr(Math.ceil(pos - 1e-6));
        else actualizarBarra();
      },
      // El servidor ya movió la página: sigue leyendo (o salta la sección de una página oculta).
      continuar: function (saltarSeccion) {
        if (!sonando || esperandoPagina < 0 || esperandoPagina !== actual) return;
        var desde = actual + 1;
        if (saltarSeccion) {
          while (desde < items.length && items[desde].t !== 'pagina') desde++;
        }
        esperandoPagina = -1;
        correr(desde);
      }
    };
  }

  function iniciarSincronia(datos) {
    if (!datos || !Array.isArray(datos.linea)) return;
    sinc = datos;
    medio = datos.fuente === 'narrador' ? medioNarrador(datos)
      : datos.fuente === 'youtube' ? medioYoutube(datos.id) : medioAudio(datos.id);
    if (!medio) { sinc = null; return; } // el reproductor ya no está en la lección
    barraSinc = el('div', { className: 'pf-instr-sinc d-flex align-items-center gap-2 flex-wrap mb-3' }, [
      el('button', { type: 'button', className: 'btn btn-sm btn-dark', text: datos.fuente === 'narrador' ? '▶ Escuchar narrador' : '▶ Reproducir', dataset: { sinc: 'play' } }),
      el('span', { className: 'small text-muted' }, [
        document.createTextNode('Las páginas avanzan solas con ' + nombreMedio() + ' · '),
        el('span', { className: 'pf-instr-sinc-tiempo', text: '0:00' })
      ])
    ]);
    cont.parentNode.insertBefore(barraSinc, cont);
    actualizarBarra();
  }

  cargar();
})();
