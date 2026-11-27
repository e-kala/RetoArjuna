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

  var doc = { titulo: '', estilo: 'simple', encabezado: '', pie: '', sincronia: null, paginas: [], mi_proceso: null };
  var activo = false;
  var temporizadorGuion = null;
  var guionGuardado = '';
  // Páginas abiertas en el acordeón (por objeto: sobrevive a mover/quitar y a cada render).
  var paginasAbiertas = [];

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
    return { key: clave('p'), inicio_seg: null, titulo: 'Nueva página', texto: '', html: '', imagen: '', overlay: 'centro', variante: 'normal', bloques: [], condicion: null, campos: [], cambio_activo: null };
  }
  function nuevoCampo(tipo) {
    var c = { key: clave('c'), tipo: tipo, etiqueta: 'Nueva pregunta', ayuda: '', requerido: false, ocultar_etiqueta: false, variable: '', opciones: [], min: 0, max: 5, inicio: 1, condicion: null, mi_proceso_destino: '' };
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

  // Modo presentación: audios y videos de YouTube que hay ahora en el editor de la lección.
  function mediosDeLaLeccion() {
    var editor = document.getElementById('editorContenidoTexto');
    var lista = [];
    if (!editor) return lista;
    editor.querySelectorAll('.pf-audio-embed[data-audio-id]').forEach(function (a) {
      // El bloque del editor trae íconos (🔊, asa de arrastre) antes del nombre del archivo.
      var nombre = (a.textContent || '').replace(/^[^\p{L}\p{N}]+/u, '').trim();
      lista.push({ fuente: 'audio', id: String(a.dataset.audioId), nombre: 'Audio: ' + (nombre || 'audio ' + a.dataset.audioId) });
    });
    editor.querySelectorAll('iframe.ql-video').forEach(function (f) {
      var m = (f.getAttribute('src') || '').match(/\/embed\/([A-Za-z0-9_-]{6,20})/);
      if (m) lista.push({ fuente: 'youtube', id: m[1], nombre: 'Video de YouTube: ' + m[1] });
    });
    return lista;
  }
  function llenarSelectorMedio(sel) {
    var actual = doc.sincronia ? (doc.sincronia.fuente === 'narrador' ? 'narrador:' : doc.sincronia.fuente + ':' + doc.sincronia.id) : '';
    sel.textContent = '';
    sel.appendChild(el('option', { value: '', text: 'No (el estudiante pasa las páginas)', selected: !actual }));
    sel.appendChild(el('option', { value: 'narrador:', text: 'Narrador con guion (voz de Asistente Arjuna)', selected: actual === 'narrador:' }));
    var hay = actual === 'narrador:';
    mediosDeLaLeccion().forEach(function (m) {
      var v = m.fuente + ':' + m.id;
      if (v === actual) hay = true;
      sel.appendChild(el('option', { value: v, text: m.nombre, selected: v === actual }));
    });
    if (actual && !hay) sel.appendChild(el('option', { value: actual, text: (doc.sincronia.fuente === 'audio' ? 'Audio ' : 'Video ') + doc.sincronia.id + ' (ya no está en el contenido)', selected: true }));
  }
  /* ---------- Narrador: guion con etiquetas [página N] y [pausa N] ---------- */
  var PATRON_ETIQUETA = /(\[\s*(?:p[aá]gina|pausa)\s*:?\s*\d+\s*\])/iu;

  // Misma lectura que el servidor (leccion_instrumento_guion_parsear) para avisar antes de guardar.
  function leerGuion(guion) {
    var pasos = [], errores = [], ultima = 0, total = doc.paginas.length;
    String(guion || '').split(PATRON_ETIQUETA).forEach(function (trozo) {
      if (!trozo) return;
      var m = trozo.match(/^\[\s*(p[aá]gina|pausa)\s*:?\s*(\d+)\s*\]$/iu);
      if (m) {
        var n = parseInt(m[2], 10);
        if (/^pausa$/i.test(m[1])) {
          if (!ultima) errores.push('El guion debe empezar con [página N].');
          else if (n < 1 || n > 600) errores.push('Las pausas van de 1 a 600 segundos ([pausa ' + n + ']).');
          else pasos.push({ t: 'pausa', s: n, pagina: ultima });
        } else if (n < 1 || n > total) errores.push('[página ' + n + '] no existe: el instrumento tiene ' + total + ' páginas.');
        else if (n <= ultima) errores.push('[página ' + n + '] debe ir después de [página ' + ultima + ']: las páginas van en orden.');
        else { ultima = n; pasos.push({ t: 'pagina', pagina: n }); }
        return;
      }
      var texto = trozo.replace(/\s+/g, ' ').trim();
      if (!texto) return;
      if (!ultima) { errores.push('El guion debe empezar con [página N].'); return; }
      if (texto.length > 4000) errores.push('Un texto de la página ' + ultima + ' pasa de 4000 caracteres.');
      pasos.push({ t: 'voz', texto: texto, pagina: ultima });
    });
    if (/\{\{/.test(guion || '')) errores.push('El guion no puede usar variables {{…}}.');
    if (!pasos.some(function (p) { return p.t === 'voz'; })) errores.push('El guion no tiene texto para narrar.');
    return { pasos: pasos, errores: errores.filter(function (e, i, a) { return a.indexOf(e) === i; }) };
  }

  // Primer borrador del guion con el texto de cada página (para editarlo después).
  function armarGuion() {
    var sinVariables = function (t) { return String(t || '').replace(/\{\{[a-z0-9_]+\}\}/g, 'lo que escribiste').trim(); };
    return doc.paginas.map(function (p, i) {
      var lineas = ['[página ' + (i + 1) + ']', p.titulo];
      if (p.texto) lineas.push(p.texto);
      if (p.html) {
        var tpl = document.createElement('template');
        tpl.innerHTML = p.html;
        tpl.content.querySelectorAll('p,h1,h2,h3,h4,h5,h6,li,blockquote,div').forEach(function (n) {
          if (n.querySelector('p,li,blockquote,div')) return;
          // Cada salto de línea es una frase aparte (p. ej. título y texto de una nota).
          var copia = n.cloneNode(true);
          copia.querySelectorAll('br').forEach(function (br) { br.replaceWith('\n'); });
          var partes = copia.textContent.split('\n').map(function (x) { return x.replace(/\s+/g, ' ').trim(); }).filter(Boolean);
          partes.forEach(function (t, k) {
            if (t === '[preguntas]') return;
            lineas.push(k < partes.length - 1 && !/[.!?…:;»”"]$/.test(t) ? t + '.' : t);
          });
        });
      }
      (p.bloques || []).forEach(function (b) {
        if (b.tipo === 'lista') lineas.push((b.items || []).join('. ') + '.');
        else if (b.tipo === 'nota') { if (b.titulo) lineas.push(b.titulo + '.'); if (b.texto) lineas.push(b.texto); }
        else if (b.tipo !== 'preguntas' && b.texto) lineas.push(b.texto);
      });
      p.campos.forEach(function (c) { if (!c.ocultar_etiqueta) lineas.push(c.etiqueta); });
      lineas.push(p.campos.length ? '[pausa 15]' : '[pausa 2]');
      return lineas.map(sinVariables).filter(Boolean).join('\n');
    }).join('\n\n');
  }

  function construirNarrador() {
    var caja = el('div', { className: 'mt-2' });
    var ta = el('textarea', { className: 'form-control form-control-sm font-monospace', rows: 14, dataset: { prop: 'guion' }, 'aria-label': 'Guion del narrador' });
    ta.value = doc.sincronia.guion || '';
    caja.appendChild(el('div', { className: 'd-flex justify-content-between align-items-end gap-2 flex-wrap mb-1' }, [
      el('label', { className: 'form-label small mb-0 fw-semibold', text: 'Guion del narrador' }),
      botonMini('Armar guion con el texto de las páginas', { accion: 'armar-guion' }, 'btn-outline-primary')
    ]));
    caja.appendChild(ta);
    caja.appendChild(el('div', { className: 'form-text', text: 'Escribe lo que dirá la voz. [página N] cambia el instrumento a esa página (en orden). [pausa N] deja N segundos de silencio (por ejemplo, para escribir). Si una página tiene preguntas obligatorias sin responder, el narrador espera a que el estudiante pulse «Continuar» antes de pasar a la siguiente. La voz, velocidad y estilo son los de Asistente Arjuna.' }));
    caja.appendChild(el('div', { id: 'instrGuionRevision', className: 'mt-2' }));
    return caja;
  }

  // Revisión del guion: errores, tramos y si su audio ya está guardado.
  // Los audios se generan una vez (solo aquí, por el admin) y quedan
  // guardados en la plataforma; los estudiantes solo los reproducen.
  var estadoTramos = {};      // texto → { listo, url }
  var generando = false;
  var temporizadorEstado = null;

  function pedirNarracion(datos) {
    datos.csrf_token = csrf;
    return fetch(raiz.dataset.endpointNarracion, { method: 'POST', body: new URLSearchParams(datos), credentials: 'same-origin' })
      .then(function (r) { return r.json(); });
  }

  function textosDelGuion() {
    return leerGuion(doc.sincronia.guion).pasos.filter(function (p) { return p.t === 'voz'; }).map(function (p) { return p.texto; });
  }

  // Consulta qué tramos ya tienen audio (no genera nada ni gasta).
  function actualizarEstadoTramos() {
    if (!doc.sincronia || doc.sincronia.fuente !== 'narrador') return;
    var textos = textosDelGuion();
    if (!textos.length) return;
    pedirNarracion({ accion: 'estado', textos: JSON.stringify(textos) })
      .then(function (j) {
        if (!j.success) return;
        textos.forEach(function (t, k) { estadoTramos[t] = j.tramos[k]; });
        pintarRevisionGuion(true);
      })
      .catch(function () { marcarEstado('No se pudo consultar qué partes de la narración están listas.', true); });
  }

  function pintarRevisionGuion(sinConsultar) {
    var cont = document.getElementById('instrGuionRevision');
    if (!cont || !doc.sincronia || doc.sincronia.fuente !== 'narrador') return;
    var r = leerGuion(doc.sincronia.guion);
    cont.textContent = '';
    if (r.errores.length) {
      var ul = el('ul', { className: 'mb-0 ps-3' });
      r.errores.forEach(function (e) { ul.appendChild(el('li', { text: e })); });
      cont.appendChild(el('div', { className: 'alert alert-warning py-2 small mb-2' }, [ul]));
    }
    var lista = el('div', { className: 'small' });
    var segundos = 0, tramos = 0, listos = 0, conocidos = 0;
    r.pasos.forEach(function (p, i) {
      if (p.t === 'pagina') {
        var pg = doc.paginas[p.pagina - 1];
        lista.appendChild(el('div', { className: 'fw-semibold mt-2', text: 'Página ' + p.pagina + ' · ' + (pg ? pg.titulo : '') }));
      } else if (p.t === 'pausa') {
        segundos += p.s;
        lista.appendChild(el('div', { className: 'text-muted ms-3', text: '⏸ pausa de ' + p.s + ' s' }));
      } else {
        tramos++;
        var est = estadoTramos[p.texto];
        if (est) { conocidos++; if (est.listo) listos++; }
        var etiqueta = !est ? el('span', { className: 'badge text-bg-light border', text: '…' })
          : est.listo ? el('span', { className: 'badge text-bg-success', text: 'Guardado' })
          : el('span', { className: 'badge text-bg-warning', text: 'Pendiente' });
        lista.appendChild(el('div', { className: 'd-flex gap-2 align-items-start ms-3 mb-1 flex-wrap' }, [
          el('button', { type: 'button', className: 'btn btn-sm btn-outline-dark py-0', text: '▶', title: est && est.listo ? 'Escuchar este tramo' : 'Generar y escuchar este tramo', 'aria-label': est && est.listo ? 'Escuchar este tramo' : 'Generar y escuchar este tramo', disabled: generando, dataset: { accion: 'escuchar-tramo', i: String(i) } }),
          etiqueta,
          el('span', { className: 'flex-grow-1', style: 'min-width:12rem', text: p.texto.length > 160 ? p.texto.slice(0, 160) + '…' : p.texto }),
          est && est.listo ? el('button', { type: 'button', className: 'btn btn-sm btn-link py-0', text: 'Regenerar', title: 'Volver a generar este tramo con la voz actual', disabled: generando, dataset: { accion: 'regenerar-tramo', i: String(i) } }) : null
        ]));
      }
    });
    var pendientes = conocidos === tramos ? tramos - listos : null;
    var resumen = tramos + ' tramos de voz · ' + segundos + ' s de pausas · ' +
      (pendientes === null ? 'revisando cuáles están guardados…' : pendientes === 0 ? 'todos guardados: los estudiantes ya pueden escucharlo.' : pendientes + ' pendientes de generar (los estudiantes no los escucharán hasta generarlos).');
    cont.appendChild(el('div', { className: 'd-flex gap-2 align-items-center flex-wrap mb-1' }, [
      el('div', { className: 'small text-muted flex-grow-1', text: resumen }),
      pendientes ? el('button', { type: 'button', className: 'btn btn-sm btn-primary', text: generando ? 'Generando…' : 'Generar ' + pendientes + ' pendientes', disabled: generando, dataset: { accion: 'generar-pendientes' } }) : null
    ]));
    cont.appendChild(lista);
    if (!sinConsultar) {
      clearTimeout(temporizadorEstado);
      temporizadorEstado = setTimeout(actualizarEstadoTramos, 300);
    }
  }

  var audioPrueba = null;
  function reproducir(url) {
    if (audioPrueba) audioPrueba.pause();
    audioPrueba = new Audio(imagenBase + url);
    audioPrueba.play().catch(function () { marcarEstado('El navegador no pudo reproducir el audio.', true); });
  }

  // Genera (si hace falta, o si se pide regenerar) y guarda un tramo. Devuelve una promesa.
  function generarTramo(texto, regenerar) {
    return pedirNarracion({ accion: 'generar', texto: texto, regenerar: regenerar ? '1' : '0' }).then(function (j) {
      if (!j.success) throw new Error(j.message || 'No se pudo generar la voz.');
      estadoTramos[texto] = { listo: true, url: j.url };
      return j.url;
    });
  }

  function escucharTramo(boton, texto, regenerar) {
    var est = estadoTramos[texto];
    if (est && est.listo && !regenerar) { reproducir(est.url); return; }
    var original = boton.textContent;
    boton.disabled = true;
    boton.textContent = '…';
    marcarEstado(regenerar ? 'Regenerando la voz de este tramo…' : 'Generando la voz de este tramo…', false);
    generarTramo(texto, regenerar)
      .then(function (url) { marcarEstado('Audio guardado. Ya no se vuelve a generar.', false); pintarRevisionGuion(true); reproducir(url); })
      .catch(function (e) { boton.disabled = false; boton.textContent = original; marcarEstado(e.message || 'No se pudo generar la voz. Revisa tu conexión.', true); });
  }

  // Genera uno por uno los tramos pendientes; se detiene en el primer error (p. ej. clave vencida).
  function generarPendientes() {
    var faltan = textosDelGuion().filter(function (t, k, a) { return a.indexOf(t) === k && !(estadoTramos[t] && estadoTramos[t].listo); });
    if (!faltan.length || generando) return;
    generando = true;
    var hechos = 0;
    pintarRevisionGuion(true);
    (function siguiente() {
      if (!faltan.length) {
        generando = false;
        marcarEstado('Listo: ' + hechos + ' tramos generados y guardados.', false);
        pintarRevisionGuion(true);
        return;
      }
      marcarEstado('Generando narración: ' + (hechos + 1) + ' de ' + (hechos + faltan.length) + '…', false);
      generarTramo(faltan.shift(), false)
        .then(function () { hechos++; pintarRevisionGuion(true); siguiente(); })
        .catch(function (e) {
          generando = false;
          marcarEstado('Se generaron ' + hechos + ' tramos y se detuvo: ' + (e.message || 'error al generar la voz.'), true);
          pintarRevisionGuion(true);
        });
    })();
  }

  // "1:30", "01:02:03" o "90" → segundos; '' → null; inválido → NaN.
  function leerMomento(texto) {
    texto = String(texto || '').trim();
    if (texto === '') return null;
    if (!/^\d+(:\d{1,2}){0,2}$/.test(texto)) return NaN;
    return texto.split(':').reduce(function (acc, parte) { return acc * 60 + parseInt(parte, 10); }, 0);
  }
  function escribirMomento(seg) {
    if (seg === null || seg === undefined) return '';
    var h = Math.floor(seg / 3600), m = Math.floor((seg % 3600) / 60), s = seg % 60;
    return (h ? h + ':' + String(m).padStart(2, '0') : m) + ':' + String(s).padStart(2, '0');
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
      ['area', 'area_detalle', 'cambio'].forEach(function (rol) {
        if (doc.mi_proceso[rol] && !vars[doc.mi_proceso[rol]]) doc.mi_proceso[rol] = '';
      });
      doc.mi_proceso.acciones = (doc.mi_proceso.acciones || []).filter(function (v) { return vars[v] && vars[v].tipo === 'lista_textos'; });
    }
  }

  function sincronizar() {
    limpiar();
    var salida = '';
    // El documento se envía aunque esté desactivado (así no se pierde);
    // el interruptor va aparte en instrumento_activo.
    if (doc.paginas.length) {
      salida = JSON.stringify({
        version: 1,
        titulo: doc.titulo,
        estilo: doc.estilo,
        encabezado: doc.encabezado,
        pie: doc.pie,
        sincronia: doc.sincronia,
        paginas: doc.paginas,
        mi_proceso: doc.mi_proceso && (doc.mi_proceso.area || doc.mi_proceso.cambio || doc.mi_proceso.acciones.length) ? doc.mi_proceso : null
      });
    }
    salidaJson.value = salida;
    var campoActivo = document.getElementById('instrumentoActivo');
    if (campoActivo) campoActivo.value = activo ? '1' : '0';
    if (estadoEl) estadoEl.textContent = activo ? 'Se guardará con la lección.' : (doc.paginas.length ? 'Desactivado: los estudiantes no lo ven, pero lo que construiste se conserva.' : 'El instrumento está desactivado en esta lección.');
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
        ])]),
        el('div', { className: 'col-md-5 pb-2' }, [el('div', { className: 'form-check' }, [
          el('input', { type: 'checkbox', className: 'form-check-input', id: 'ocu_' + c.key, checked: c.ocultar_etiqueta, dataset: Object.assign({ prop: 'ocultar_etiqueta' }, d) }),
          el('label', { className: 'form-check-label small', 'for': 'ocu_' + c.key, text: 'No mostrar el enunciado (el texto de la página ya lo pregunta)' })
        ])])
      ])
    ];
    if (c.tipo === 'texto_corto' || c.tipo === 'texto_largo') {
      cuerpo.push(el('div', { className: 'form-check mb-2' }, [
        el('input', { type: 'checkbox', className: 'form-check-input', id: 'mpd_' + c.key, checked: c.mi_proceso_destino === 'para_que', dataset: Object.assign({ prop: 'mi_proceso_destino' }, d) }),
        el('label', { className: 'form-check-label small', 'for': 'mpd_' + c.key, text: 'Guardar la respuesta como el «para qué» del cambio activo en Mi Proceso (cada cambio conserva el suyo)' })
      ]));
    }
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
        el('div', { className: 'col-4' }, [campoForm('Mínimo', input(c.min, Object.assign({ prop: 'min' }, d), 'number'))]),
        el('div', { className: 'col-4' }, [campoForm('Máximo (1–10)', input(c.max, Object.assign({ prop: 'max' }, d), 'number'))]),
        el('div', { className: 'col-4' }, [campoForm('Numerar desde', input(c.inicio || 1, Object.assign({ prop: 'inicio' }, d), 'number'), 'Para continuar una lista de otra página (3, 4, 5…).')])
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

  // === Contenido de cada página: el mismo editor de las lecciones ===
  // (formato, tamaño, alineación, color, listas, enlaces e imágenes). El HTML
  // se guarda en p.html y el servidor lo limpia con una lista blanca. Los
  // botones de estilo reproducen el formato de los instrumentos en PDF.
  var ESTILOS_PARRAFO = [
    ['normal', 'Normal'], ['titulo', 'Título'], ['subtitulo', 'Subtítulo'], ['enfasis', 'Destacado'],
    ['llamado', 'Llamado amarillo'], ['etiqueta', 'Etiqueta (píldora)'], ['cita', 'Cita'],
    ['nota', 'Nota amarilla'], ['nota-verde', 'Nota verde']
  ];
  var CLASE_ESTILO = {
    titulo: 'pf-instr-titulo', subtitulo: 'pf-instr-subtitulo', enfasis: 'pf-instr-enfasis', llamado: 'pf-instr-llamado',
    nota: 'pf-instr-nota', 'nota-verde': 'pf-instr-nota pf-instr-nota-verde'
  };
  var TAG_ESTILO = { titulo: 'h3', subtitulo: 'h4', cita: 'blockquote' };
  var MARCA_PREGUNTAS = '<p class="pf-instr-marca-preguntas">[preguntas]</p>';
  var editores = new WeakMap();   // página → { nodo, inst, sup }
  var listaEditores = [];

  function escHtml(t) {
    return String(t || '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/\n/g, '<br>');
  }

  // Convierte una página del formato anterior (bloques + texto) a HTML con el mismo aspecto.
  function bloquesAHtml(p) {
    var h = [];
    if (p.texto) h.push('<p>' + escHtml(p.texto) + '</p>');
    (p.bloques || []).forEach(function (b) {
      if (b.tipo === 'titulo') h.push('<h3 class="pf-instr-titulo">' + escHtml(b.texto) + '</h3>');
      else if (b.tipo === 'subtitulo') h.push('<h4 class="pf-instr-subtitulo">' + escHtml(b.texto) + '</h4>');
      else if (b.tipo === 'llamado') h.push('<p class="pf-instr-llamado">' + escHtml(b.texto) + '</p>');
      else if (b.tipo === 'parrafo') h.push('<p' + (b.enfasis ? ' class="pf-instr-enfasis"' : '') + '>' + escHtml(b.texto) + '</p>');
      else if (b.tipo === 'cita') {
        if (b.etiqueta) h.push('<p><span class="pf-instr-cita-etiqueta">' + escHtml(b.etiqueta) + '</span></p>');
        h.push('<blockquote>' + escHtml(b.texto) + '</blockquote>');
      } else if (b.tipo === 'nota') {
        h.push('<p class="pf-instr-nota' + (b.color === 'verde' ? ' pf-instr-nota-verde' : '') + '">' +
          (b.titulo ? '<strong>' + escHtml(b.titulo) + '</strong>' + (b.texto ? '<br>' : '') : '') + escHtml(b.texto) + '</p>');
      } else if (b.tipo === 'lista') {
        var tag = b.numerada ? 'ol' : 'ul';
        h.push('<' + tag + '>' + (b.items || []).map(function (i) { return '<li>' + escHtml(i) + '</li>'; }).join('') + '</' + tag + '>');
      } else if (b.tipo === 'preguntas') h.push(MARCA_PREGUNTAS);
    });
    return h.join('');
  }

  // Variables que cualquier instrumento puede invocar: leen el cambio activo
  // del estudiante en Mi Proceso (el último que editó o el que eligió).
  var VARIABLES_MP = [
    ['mp_cambio', 'Cambio'], ['mp_area', 'Área'], ['mp_para_que', 'Para qué'],
    ['mp_acciones', 'Acciones (lista)'], ['mp_avance', 'Avance del cambio'], ['mp_conveniencia', 'Conveniencia percibida']
  ];
  var VARIABLES_MP_MAS = [
    ['mp_estado', 'Estado del proceso'], ['mp_satisfaccion_area', 'Satisfacción con el área'],
    ['mp_proxima_accion', 'Próxima acción programada'], ['mp_fecha_proxima_accion', 'Fecha y hora de la próxima acción'],
    ['mp_accion_elegida', 'Acción elegida en el componente «Acciones»']
  ];
  // Componentes interactivos de la tarjeta del cambio activo.
  var COMPONENTES_MP = [
    ['selector', 'Cambios · lista de selección', 'Consultar y elegir otro cambio; {{mp_cambio}} y el «para qué» se actualizan al instante.'],
    ['acciones', 'Acciones · lista de selección', 'Elegir una acción del cambio activo (queda en {{mp_accion_elegida}}); no cambia el cambio.'],
    ['areas', 'Áreas · filtro', 'Filtrar la lista de cambios según el área.']
  ];

  function menuVariables(pIdx) {
    var items = [el('li', null, [el('h6', { className: 'dropdown-header', text: 'Mi Proceso · cambio activo' })])];
    VARIABLES_MP.forEach(function (v) {
      items.push(el('li', null, [el('button', { type: 'button', className: 'dropdown-item small', dataset: { accion: 'insertar-variable', variable: v[0], p: pIdx } }, [
        el('span', { text: v[1] + ' ' }), el('code', { className: 'small', text: '{{' + v[0] + '}}' })
      ])]));
    });
    items.push(el('li', null, [el('h6', { className: 'dropdown-header', text: 'Más datos de Mi Proceso' })]));
    VARIABLES_MP_MAS.forEach(function (v) {
      items.push(el('li', null, [el('button', { type: 'button', className: 'dropdown-item small', dataset: { accion: 'insertar-variable', variable: v[0], p: pIdx } }, [
        el('span', { text: v[1] + ' ' }), el('code', { className: 'small', text: '{{' + v[0] + '}}' })
      ])]));
    });
    var propias = [];
    doc.paginas.forEach(function (pg, i) {
      if (i >= pIdx) return;
      pg.campos.forEach(function (c) { if (c.variable) propias.push([c.variable, 'Pág. ' + (i + 1) + ' · ' + (c.etiqueta || 'Pregunta').slice(0, 40)]); });
    });
    items.push(el('li', null, [el('hr', { className: 'dropdown-divider' })]));
    items.push(el('li', null, [el('h6', { className: 'dropdown-header', text: 'Respuestas de este instrumento' })]));
    if (!propias.length) items.push(el('li', null, [el('span', { className: 'dropdown-item-text small text-muted', text: 'Las preguntas de páginas anteriores con variable aparecen aquí.' })]));
    propias.forEach(function (v) {
      items.push(el('li', null, [el('button', { type: 'button', className: 'dropdown-item small', dataset: { accion: 'insertar-variable', variable: v[0], p: pIdx } }, [
        el('span', { text: v[1] + ' ' }), el('code', { className: 'small', text: '{{' + v[0] + '}}' })
      ])]));
    });
    return el('div', { className: 'dropdown d-inline-block' }, [
      el('button', { type: 'button', className: 'btn btn-sm btn-outline-success dropdown-toggle', 'data-bs-toggle': 'dropdown', 'aria-expanded': 'false', dataset: { menuVariables: '1' }, text: '{ } Insertar variable' }),
      el('ul', { className: 'dropdown-menu', style: 'max-height:22rem;overflow:auto' }, items)
    ]);
  }

  // «Variable» muestra un dato; «componente» es algo con lo que el estudiante interactúa.
  function menuComponentes(pIdx) {
    var items = [el('li', null, [el('h6', { className: 'dropdown-header', text: 'Se muestran bajo la tarjeta del cambio activo' })])];
    COMPONENTES_MP.forEach(function (c) {
      items.push(el('li', null, [el('button', { type: 'button', className: 'dropdown-item', style: 'white-space:normal;max-width:24rem', dataset: { accion: 'insertar-componente', componente: c[0], p: pIdx } }, [
        el('strong', { className: 'd-block small', text: c[1] }), el('span', { className: 'small text-muted', text: c[2] })
      ])]));
    });
    return el('div', { className: 'dropdown d-inline-block' }, [
      el('button', { type: 'button', className: 'btn btn-sm btn-outline-warning text-dark dropdown-toggle', 'data-bs-toggle': 'dropdown', 'aria-expanded': 'false', dataset: { menuVariables: '1' }, text: '▦ Insertar componente de Mi Proceso' }),
      el('ul', { className: 'dropdown-menu' }, items)
    ]);
  }

  function insertarVariable(sup, variable) {
    var texto = '{{' + variable + '}}';
    var sel = window.getSelection();
    var dentro = sel && sel.rangeCount && sup.contains(sel.getRangeAt(0).startContainer);
    if (!dentro) {
      // Sin cursor en el editor: se agrega en un párrafo nuevo al final.
      var parrafo = document.createElement('p');
      parrafo.textContent = texto;
      sup.appendChild(parrafo);
      avisarCambioEditor(sup);
      return;
    }
    sup.focus();
    if (!document.execCommand('insertText', false, texto)) {
      var rango = sel.getRangeAt(0);
      rango.deleteContents();
      rango.insertNode(document.createTextNode(texto));
      rango.collapse(false);
      avisarCambioEditor(sup);
    }
  }

  function construirEditorPagina(p, pIdx) {
    var barra = el('div', { className: 'd-flex gap-1 flex-wrap align-items-center mb-1' }, [
      el('span', { className: 'small text-muted me-1', text: 'Estilo del párrafo:' })
    ]);
    ESTILOS_PARRAFO.forEach(function (e) { barra.appendChild(botonMini(e[1], { accion: 'estilo-parrafo', estilo: e[0], p: pIdx })); });
    barra.appendChild(botonMini('↳ Aquí van las preguntas', { accion: 'marca-preguntas', p: pIdx }, 'btn-outline-primary'));
    barra.appendChild(menuVariables(pIdx));
    barra.appendChild(menuComponentes(pIdx));
    return el('div', { className: 'mb-3' }, [
      el('div', { className: 'form-label small mb-1 fw-semibold', text: 'Contenido de la página' }),
      barra,
      el('div', { className: 'form-text mt-0 mb-1', text: 'Coloca el cursor en un párrafo y elige su estilo. Con «Insertar variable» muestras lo que el estudiante respondió antes o datos de su Mi Proceso. Si no marcas dónde van las preguntas, aparecen al final.' }),
      el('div', { dataset: { editorPagina: String(pIdx) } })
    ]);
  }

  // El editor se crea la primera vez que se abre la página y luego se reutiliza
  // (render() solo lo vuelve a colocar), así no se pierde el cursor ni el deshacer.
  function montarEditor(p, hueco) {
    if (!hueco || !window.PfEditor) return;
    var reg = editores.get(p);
    if (reg) { if (reg.nodo.parentNode !== hueco) hueco.appendChild(reg.nodo); return; }
    var nodo = document.createElement('div');
    hueco.appendChild(nodo);
    var inst = window.PfEditor.crear({
      contenedor: nodo, contexto: 'admin', csrfToken: csrf,
      placeholder: 'Escribe el contenido de esta página…',
      contenidoInicialHtml: p.html || '',
      capacidades: { tamanoAlineacion: true, colorTexto: true, undoRedo: true }
    });
    var sup = nodo.querySelector('.pf-editor-superficie');
    if (sup) sup.classList.add('pf-instr-html');
    inst.quill.on('text-change', function () { p.html = inst.sincronizar(); sincronizar(); });
    reg = { nodo: nodo, inst: inst, sup: sup };
    editores.set(p, reg);
    listaEditores.push(reg);
  }

  function montarEditoresAbiertos() {
    doc.paginas.forEach(function (p, i) {
      if (paginasAbiertas.indexOf(p) !== -1) montarEditor(p, raiz.querySelector('[data-editor-pagina="' + i + '"]'));
    });
  }

  // Bloque de primer nivel del editor donde está el cursor.
  function bloqueDelCursor(sup) {
    var sel = window.getSelection();
    if (!sel || !sel.rangeCount) return null;
    var n = sel.getRangeAt(0).startContainer;
    if (n.nodeType === 3) n = n.parentNode;
    if (!n || n === sup || !sup.contains(n)) return null;
    while (n.parentNode && n.parentNode !== sup) n = n.parentNode;
    return n.parentNode === sup ? n : null;
  }

  function avisarCambioEditor(sup) { sup.dispatchEvent(new Event('input', { bubbles: true })); }

  function aplicarEstiloParrafo(sup, estilo) {
    var bloque = bloqueDelCursor(sup);
    if (!bloque) { marcarEstado('Coloca el cursor en el párrafo al que quieres dar estilo.', true); return; }
    if (/^(UL|OL)$/.test(bloque.tagName)) { marcarEstado('Las listas se arman con los botones de lista del editor.', true); return; }
    if (bloque.classList.contains('pf-instr-marca-preguntas')) return;
    var nuevo = document.createElement(TAG_ESTILO[estilo] || 'p');
    if (CLASE_ESTILO[estilo]) nuevo.className = CLASE_ESTILO[estilo];
    while (bloque.firstChild) nuevo.appendChild(bloque.firstChild);
    // Quitar una píldora anterior antes de aplicar otro estilo (o una nueva).
    nuevo.querySelectorAll('.pf-instr-cita-etiqueta').forEach(function (s) {
      while (s.firstChild) s.parentNode.insertBefore(s.firstChild, s);
      s.remove();
    });
    if (estilo === 'etiqueta') {
      var pildora = document.createElement('span');
      pildora.className = 'pf-instr-cita-etiqueta';
      Array.prototype.slice.call(nuevo.childNodes).forEach(function (h) {
        if (!(h.classList && h.classList.contains('pf-editor-drag-handle'))) pildora.appendChild(h);
      });
      nuevo.appendChild(pildora);
    }
    bloque.replaceWith(nuevo);
    var rango = document.createRange();
    rango.selectNodeContents(estilo === 'etiqueta' ? nuevo.lastChild : nuevo);
    rango.collapse(false);
    var sel = window.getSelection();
    sel.removeAllRanges(); sel.addRange(rango);
    avisarCambioEditor(sup);
  }

  function insertarMarcaPreguntas(sup) {
    var bloque = bloqueDelCursor(sup);
    sup.querySelectorAll('p').forEach(function (n) {
      if (n.classList.contains('pf-instr-marca-preguntas') || n.textContent.trim() === '[preguntas]') { if (n === bloque) bloque = n.previousElementSibling; n.remove(); }
    });
    var tmp = document.createElement('template');
    tmp.innerHTML = MARCA_PREGUNTAS;
    var marca = tmp.content.firstChild;
    if (bloque && bloque.parentNode === sup) bloque.after(marca); else sup.appendChild(marca);
    avisarCambioEditor(sup);
    marcarEstado('Las preguntas aparecerán donde está la marca azul.', false);
  }

  function construirPagina(p, pIdx) {
    var d = { p: pIdx };
    var cuerpo = [];
    var selVariante = el('select', { className: 'form-select form-select-sm', dataset: Object.assign({ prop: 'variante' }, d) });
    [['normal', 'Página normal'], ['portada', 'Portada (fondo oscuro, imagen arriba)']].forEach(function (v) {
      selVariante.appendChild(el('option', { value: v[0], text: v[1], selected: (p.variante || 'normal') === v[0] }));
    });
    cuerpo.push(campoForm('Tipo de página', selVariante));
    cuerpo.push(construirEditorPagina(p, pIdx));

    // Imagen de fondo con panel superpuesto (9 anclas).
    var bloqueImagen = el('div', { className: 'mb-2' });
    bloqueImagen.appendChild(el('label', { className: 'form-label small mb-1', text: 'Imagen de fondo de la página (opcional; las imágenes dentro del texto se insertan con 🖼 en el editor)' }));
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

    var ca = p.cambio_activo;
    var bloqueCambio = el('div', { className: 'border rounded p-2 mb-3 bg-light' }, [
      el('div', { className: 'form-check' }, [
        el('input', { type: 'checkbox', className: 'form-check-input', id: 'ca_' + p.key, checked: !!ca, dataset: Object.assign({ prop: 'cambio_activo' }, d) }),
        el('label', { className: 'form-check-label small fw-semibold', 'for': 'ca_' + p.key, text: 'Mostrar el cambio activo de Mi Proceso (antes de las preguntas)' })
      ]),
      el('div', { className: 'form-text mt-0', text: 'El estudiante ve el último cambio que editó en Mi Proceso. Si no tiene ninguno, puede registrarlo ahí mismo.' })
    ]);
    if (ca) {
      [['selector', 'Componente: cambios (consultar y elegir otro, desplegable)'], ['areas', 'Componente: áreas (filtro de la lista de cambios)'], ['acciones', 'Componente: acciones del cambio (lista de selección)'], ['fija', 'Mantener la tarjeta visible al bajar por la página']].forEach(function (o) {
        bloqueCambio.appendChild(el('div', { className: 'form-check ms-3' }, [
          el('input', { type: 'checkbox', className: 'form-check-input', id: 'ca' + o[0] + '_' + p.key, checked: !!ca[o[0]], dataset: Object.assign({ prop: 'cambio_activo_op', op: o[0] }, d) }),
          el('label', { className: 'form-check-label small', 'for': 'ca' + o[0] + '_' + p.key, text: o[1] })
        ]));
      });
    }
    cuerpo.push(bloqueCambio);

    cuerpo.push(el('div', { className: 'small text-muted mb-1', text: 'Mostrar esta página solo si…' }));
    cuerpo.push(selectorCondicion(p.condicion, candidatosCondicion(pIdx), { p: pIdx, condicionDe: 'pagina' }));

    p.campos.forEach(function (c, fIdx) { cuerpo.push(construirCampo(p, pIdx, c, fIdx)); });

    cuerpo.push(el('div', { className: 'd-flex gap-1 flex-wrap mt-2' }, [
      botonMini('+ Texto corto', Object.assign({ accion: 'nuevo-campo', tipo: 'texto_corto' }, d), 'btn-outline-primary'),
      botonMini('+ Texto largo', Object.assign({ accion: 'nuevo-campo', tipo: 'texto_largo' }, d), 'btn-outline-primary'),
      botonMini('+ Opción única', Object.assign({ accion: 'nuevo-campo', tipo: 'opcion_unica' }, d), 'btn-outline-primary'),
      botonMini('+ Lista de respuestas', Object.assign({ accion: 'nuevo-campo', tipo: 'lista_textos' }, d), 'btn-outline-primary')
    ]));

    // Título (y minuto, en modo audio/video) dentro del cuerpo del acordeón.
    var filaTitulo = el('div', { className: 'd-flex gap-2 align-items-center mb-3 flex-wrap' }, [
      el('label', { className: 'small text-muted text-nowrap', text: 'Título de la página' }),
      input(p.titulo, Object.assign({ prop: 'titulo' }, d))
    ]);
    filaTitulo.querySelector('input').classList.add('flex-grow-1');
    filaTitulo.querySelector('input').style.minWidth = '12rem';
    if (doc.sincronia && doc.sincronia.fuente !== 'narrador') {
      filaTitulo.appendChild(el('span', { className: 'small text-muted text-nowrap', text: '⏱ aparece en' }));
      filaTitulo.appendChild(el('input', { type: 'text', className: 'form-control form-control-sm', style: 'max-width:6.5rem', placeholder: 'mm:ss', value: escribirMomento(p.inicio_seg), 'aria-label': 'Minuto en que aparece la página ' + (pIdx + 1), title: 'Minuto del audio/video en que aparece esta página', dataset: Object.assign({ prop: 'inicio_seg' }, d) }));
    }
    cuerpo.unshift(filaTitulo);

    var abierta = paginasAbiertas.indexOf(p) !== -1;
    var idCuerpo = 'instrPagina' + pIdx;
    var boton = el('button', {
      type: 'button', className: 'accordion-button py-2 flex-wrap row-gap-1' + (abierta ? '' : ' collapsed'), style: 'flex:1 1 18rem; min-width:0',
      'aria-expanded': abierta ? 'true' : 'false', 'aria-controls': idCuerpo,
      dataset: Object.assign({ accion: 'toggle-pagina' }, d)
    }, [
      el('span', { className: 'badge bg-secondary me-2', text: 'Página ' + (pIdx + 1) }),
      el('span', { className: 'fw-semibold text-truncate me-3', style: 'max-width:100%', dataset: { resumenTitulo: String(pIdx) }, text: p.titulo || '(sin título)' }),
      el('span', { className: 'small text-muted me-2', text: resumenPagina(p) })
    ]);
    var cabecera = el('h3', { className: 'accordion-header d-flex flex-wrap align-items-stretch m-0' }, [
      boton,
      el('div', { className: 'd-flex gap-1 align-items-center justify-content-end px-2 py-1 ms-auto' }, [
        botonMini('↑', Object.assign({ accion: 'subir-pagina' }, d)),
        botonMini('↓', Object.assign({ accion: 'bajar-pagina' }, d)),
        botonMini('Quitar', Object.assign({ accion: 'quitar-pagina' }, d), 'btn-outline-danger')
      ])
    ]);
    return el('div', { className: 'accordion-item' }, [
      cabecera,
      el('div', { id: idCuerpo, className: 'accordion-collapse collapse' + (abierta ? ' show' : '') }, [
        el('div', { className: 'accordion-body' }, cuerpo)
      ])
    ]);
  }

  // Resumen visible con la página cerrada: preguntas, bloques, condición, minuto.
  function resumenPagina(p) {
    var partes = [];
    var n = p.campos.length;
    partes.push(n + (n === 1 ? ' pregunta' : ' preguntas'));
    if (!p.html) partes.push('sin contenido');
    else if (/<img\b/i.test(p.html)) partes.push('con imágenes');
    if (p.variante === 'portada') partes.push('portada');
    if (p.condicion) partes.push('condicional');
    if (doc.sincronia && doc.sincronia.fuente !== 'narrador' && p.inicio_seg !== null && p.inicio_seg !== '' && !isNaN(p.inicio_seg)) partes.push('⏱ ' + escribirMomento(p.inicio_seg));
    return partes.join(' · ');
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
      var listas = el('div');
      todosLosCampos().forEach(function (c) {
        if (!c.variable || c.tipo !== 'lista_textos') return;
        var id = 'mpacc_' + c.variable;
        listas.appendChild(el('div', { className: 'form-check' }, [
          el('input', { type: 'checkbox', className: 'form-check-input', id: id, value: c.variable, checked: (doc.mi_proceso.acciones || []).indexOf(c.variable) !== -1, dataset: { miAccion: '1' } }),
          el('label', { className: 'form-check-label small', 'for': id, text: c.variable + ' — ' + (c.etiqueta || '').slice(0, 40) })
        ]));
      });
      if (!listas.childNodes.length) listas.appendChild(el('div', { className: 'small text-muted', text: 'No hay listas con variable.' }));
      bloque.appendChild(el('div', { className: 'row g-2' }, [
        el('div', { className: 'col-md-3' }, [selectorVariable('area', 'Área', false)]),
        el('div', { className: 'col-md-3' }, [selectorVariable('area_detalle', 'Área escrita aparte (opcional)', false)]),
        el('div', { className: 'col-md-3' }, [selectorVariable('cambio', 'Cambio', false)]),
        el('div', { className: 'col-md-3' }, [campoForm('Acciones (una o varias listas)', listas)])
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
    var selEstilo = el('select', { className: 'form-select form-select-sm', dataset: { prop: 'estilo' } });
    [['simple', 'Simple'], ['cuaderno', 'Cuaderno (como los instrumentos en PDF)']].forEach(function (v) {
      selEstilo.appendChild(el('option', { value: v[0], text: v[1], selected: doc.estilo === v[0] }));
    });
    raiz.appendChild(el('div', { className: 'row g-2 mb-3' }, [
      el('div', { className: 'col-md-4' }, [campoForm('Estilo', selEstilo)]),
      el('div', { className: 'col-md-4' }, [campoForm('Cabecera (estilo cuaderno)', input(doc.encabezado, { prop: 'encabezado' }))]),
      el('div', { className: 'col-md-4' }, [campoForm('Pie de página (estilo cuaderno)', input(doc.pie, { prop: 'pie' }))])
    ]));
    var selMedio = el('select', { className: 'form-select form-select-sm', dataset: { prop: 'sincronia' } });
    llenarSelectorMedio(selMedio);
    var esNarrador = !!doc.sincronia && doc.sincronia.fuente === 'narrador';
    raiz.appendChild(el('div', { className: 'border rounded p-3 mb-3', style: 'background:#fbfaf7' }, [
      campoForm('Modo presentación: cambiar de página con un narrador o con el audio/video de la lección', selMedio,
        esNarrador ? ''
          : doc.sincronia
            ? 'Indica en cada página en qué minuto aparece (mm:ss). Una página sin minuto comparte el tramo de la anterior. Si una página tiene preguntas obligatorias sin responder, el audio se pausa al terminar su tramo.'
            : 'Narrador: escribes un guion y la voz de Asistente Arjuna lo lee. Audio/video grabado: primero insértalo (🔊/🎬) en el contenido de la lección y aquí aparecerá.'),
      esNarrador ? construirNarrador() : null
    ]));
    paginasAbiertas = paginasAbiertas.filter(function (p) { return doc.paginas.indexOf(p) !== -1; });
    if (doc.paginas.length) {
      raiz.appendChild(el('div', { className: 'd-flex align-items-center gap-2 mb-2 flex-wrap' }, [
        el('span', { className: 'fw-semibold', text: 'Páginas (' + doc.paginas.length + ')' }),
        el('span', { className: 'small text-muted', text: 'Haz clic en una página para abrirla o cerrarla.' }),
        el('span', { className: 'ms-auto d-flex gap-1' }, [
          botonMini('Abrir todas', { accion: 'abrir-todas' }),
          botonMini('Cerrar todas', { accion: 'cerrar-todas' })
        ])
      ]));
      var acordeon = el('div', { className: 'accordion mb-3' });
      doc.paginas.forEach(function (p, pIdx) { acordeon.appendChild(construirPagina(p, pIdx)); });
      raiz.appendChild(acordeon);
      montarEditoresAbiertos();
    }
    raiz.appendChild(el('div', { className: 'mb-3' }, [botonMini('+ Añadir página', { accion: 'nueva-pagina' }, 'btn-primary')]));
    raiz.appendChild(construirMiProceso());
    sincronizar();
    pintarRevisionGuion();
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
    if (!d || (!d.prop && !d.cond && !d.bprop)) return;
    if (d.bprop === 'texto' || d.bprop === 'titulo' || d.bprop === 'etiqueta') { doc.paginas[+d.p].bloques[+d.b][d.bprop] = t.value; sincronizar(); return; }
    if (d.bprop === 'items') { doc.paginas[+d.p].bloques[+d.b].items = t.value.split('\n').map(function (x) { return x.trim(); }).filter(Boolean); sincronizar(); return; }
    if (d.bprop) return;
    if (d.prop === 'guion') {
      doc.sincronia.guion = t.value;
      sincronizar();
      clearTimeout(temporizadorGuion);
      temporizadorGuion = setTimeout(pintarRevisionGuion, 400);
      return;
    }
    if (d.prop === 'titulo_doc') doc.titulo = t.value;
    else if (d.prop === 'encabezado') doc.encabezado = t.value;
    else if (d.prop === 'pie') doc.pie = t.value;
    else if (d.prop === 'inicio_seg') {
      // Inválido se guarda tal cual para que el servidor lo rechace con mensaje claro.
      var seg = leerMomento(t.value);
      t.classList.toggle('is-invalid', seg !== null && isNaN(seg));
      doc.paginas[+d.p].inicio_seg = (seg !== null && isNaN(seg)) ? t.value : seg;
    }
    else if (d.prop === 'inicio') doc.paginas[+d.p].campos[+d.f].inicio = Math.min(20, Math.max(1, parseInt(t.value, 10) || 1));
    else if (d.prop === 'titulo') {
      doc.paginas[+d.p].titulo = t.value;
      var resumen = raiz.querySelector('[data-resumen-titulo="' + (+d.p) + '"]');
      if (resumen) resumen.textContent = t.value || '(sin título)';
    }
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
      doc.mi_proceso = t.checked ? { area: '', area_detalle: '', cambio: '', acciones: [] } : null;
      render();
      return;
    }
    if (d.accion === 'subir-imagen') { subirImagen(t, +d.p); return; }
    if (d.mi) { doc.mi_proceso[d.mi] = t.value; sincronizar(); return; }
    if (d.miAccion) {
      var acc = (doc.mi_proceso.acciones || []).filter(function (v) { return v !== t.value; });
      if (t.checked) acc.push(t.value);
      doc.mi_proceso.acciones = acc; sincronizar(); return;
    }
    if (d.prop === 'cambio_activo') { doc.paginas[+d.p].cambio_activo = t.checked ? { selector: true, fija: true, areas: false, acciones: false } : null; render(); return; }
    if (d.prop === 'cambio_activo_op') {
      doc.paginas[+d.p].cambio_activo[d.op] = t.checked;
      // Filtrar por área solo tiene sentido con la lista de cambios.
      if (d.op === 'areas' && t.checked) doc.paginas[+d.p].cambio_activo.selector = true;
      render(); return;
    }
    if (d.prop === 'mi_proceso_destino') { doc.paginas[+d.p].campos[+d.f].mi_proceso_destino = t.checked ? 'para_que' : ''; sincronizar(); return; }
    if (d.prop === 'ocultar_etiqueta') { doc.paginas[+d.p].campos[+d.f].ocultar_etiqueta = t.checked; sincronizar(); return; }
    if (d.prop === 'variante') { doc.paginas[+d.p].variante = t.value; sincronizar(); return; }
    if (d.prop === 'estilo') { doc.estilo = t.value; sincronizar(); return; }
    if (d.prop === 'sincronia') {
      var partes = t.value.split(':');
      // Al cambiar de modo se conserva el guion escrito (por si se vuelve al narrador).
      if (doc.sincronia && doc.sincronia.guion) guionGuardado = doc.sincronia.guion;
      if (partes[0] === 'narrador') doc.sincronia = { fuente: 'narrador', guion: guionGuardado || armarGuion() };
      else doc.sincronia = t.value ? { fuente: partes[0], id: partes[1] } : null;
      render();
      return;
    }
    if (d.bprop === 'numerada' || d.bprop === 'enfasis') { doc.paginas[+d.p].bloques[+d.b][d.bprop] = t.checked; sincronizar(); return; }
    if (d.bprop === 'color') { doc.paginas[+d.p].bloques[+d.b].color = t.value; sincronizar(); return; }
    if (d.prop === 'requerido') { doc.paginas[+d.p].campos[+d.f].requerido = t.checked; sincronizar(); return; }
    if (d.prop === 'tipo') {
      var c = doc.paginas[+d.p].campos[+d.f];
      var nuevo = nuevoCampo(t.value);
      nuevo.key = c.key; nuevo.etiqueta = c.etiqueta; nuevo.ayuda = c.ayuda; nuevo.variable = c.variable; nuevo.requerido = c.requerido; nuevo.condicion = c.condicion;
      if (t.value === 'texto_corto' || t.value === 'texto_largo') nuevo.mi_proceso_destino = c.mi_proceso_destino || '';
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

  // La lista de audios/videos se relee al abrir el selector (el contenido pudo cambiar).
  raiz.addEventListener('focusin', function (e) {
    if (e.target.dataset && e.target.dataset.prop === 'sincronia') llenarSelectorMedio(e.target);
  });

  raiz.addEventListener('click', function (e) {
    var b = e.target.closest('[data-accion]');
    if (!b || b.tagName === 'INPUT' || b.tagName === 'SELECT') return;
    var a = b.dataset.accion;
    if (a === 'armar-guion') {
      if ((doc.sincronia.guion || '').trim() && !confirm('¿Reemplazar el guion actual por uno nuevo armado con el texto de las páginas?')) return;
      doc.sincronia.guion = armarGuion();
      render();
      return;
    }
    if (a === 'escuchar-tramo' || a === 'regenerar-tramo') {
      var paso = leerGuion(doc.sincronia.guion).pasos[+b.dataset.i];
      if (a === 'regenerar-tramo' && !confirm('¿Volver a generar este tramo con la voz actual? Reemplaza el audio guardado.')) return;
      if (paso && paso.t === 'voz') escucharTramo(b, paso.texto, a === 'regenerar-tramo');
      return;
    }
    if (a === 'generar-pendientes') { generarPendientes(); return; }
    if (a === 'insertar-componente') {
      var pagComp = doc.paginas[+b.dataset.p];
      pagComp.cambio_activo = pagComp.cambio_activo || { selector: false, fija: true, areas: false, acciones: false };
      pagComp.cambio_activo[b.dataset.componente] = true;
      if (b.dataset.componente === 'areas') pagComp.cambio_activo.selector = true;
      marcarEstado('Componente agregado: se muestra bajo la tarjeta del cambio activo de esta página.', false);
      render();
      return;
    }
    if (a === 'insertar-variable') {
      var pagVar = doc.paginas[+b.dataset.p];
      var regVar = editores.get(pagVar);
      if (!regVar || !regVar.sup) return;
      insertarVariable(regVar.sup, b.dataset.variable);
      return;
    }
    if (a === 'estilo-parrafo' || a === 'marca-preguntas') {
      var regEd = editores.get(doc.paginas[+b.dataset.p]);
      if (!regEd || !regEd.sup) return;
      if (a === 'estilo-parrafo') aplicarEstiloParrafo(regEd.sup, b.dataset.estilo); else insertarMarcaPreguntas(regEd.sup);
      return;
    }
    if (a === 'toggle-pagina') {
      // Sin re-render: solo se muestra/oculta el cuerpo de esa página.
      var pag = doc.paginas[+b.dataset.p];
      var cuerpoPag = b.closest('.accordion-item').querySelector('.accordion-collapse');
      var abrir = !cuerpoPag.classList.contains('show');
      cuerpoPag.classList.toggle('show', abrir);
      b.classList.toggle('collapsed', !abrir);
      b.setAttribute('aria-expanded', abrir ? 'true' : 'false');
      paginasAbiertas = paginasAbiertas.filter(function (x) { return x !== pag; });
      if (abrir) { paginasAbiertas.push(pag); montarEditor(pag, cuerpoPag.querySelector('[data-editor-pagina]')); }
      return;
    }
    if (a === 'abrir-todas') { paginasAbiertas = doc.paginas.slice(); render(); return; }
    if (a === 'cerrar-todas') { paginasAbiertas = []; render(); return; }
    var p = b.dataset.p !== undefined ? +b.dataset.p : null;
    var f = b.dataset.f !== undefined ? +b.dataset.f : null;
    var o = b.dataset.o !== undefined ? +b.dataset.o : null;
    if (a === 'nueva-pagina') { var nueva = nuevaPagina(); doc.paginas.push(nueva); paginasAbiertas.push(nueva); }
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

  // Los botones de estilo no deben quitarle la selección al editor.
  raiz.addEventListener('mousedown', function (e) {
    if (e.target.closest('[data-accion="estilo-parrafo"], [data-accion="marca-preguntas"], [data-accion="insertar-variable"], [data-accion="insertar-componente"], [data-menu-variables]')) e.preventDefault();
  });
  // No guardar mientras una imagen del contenido de alguna página se está subiendo.
  var formularioLeccion = raiz.closest('form');
  if (formularioLeccion) {
    formularioLeccion.addEventListener('submit', function (e) {
      var pendiente = listaEditores.some(function (r) { return r.inst.hayCargasPendientes(); });
      if (pendiente) {
        e.preventDefault();
        e.stopImmediatePropagation();
        marcarEstado('Espera un momento: todavía se está subiendo una imagen del instrumento.', true);
      }
    }, true);
  }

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
    var mp = inicial.mi_proceso || null;
    if (mp) {
      // Compatibilidad: documentos anteriores guardaban «acciones» como una sola variable.
      mp.acciones = Array.isArray(mp.acciones) ? mp.acciones : (mp.acciones ? [mp.acciones] : []);
      mp.area_detalle = mp.area_detalle || '';
    }
    inicial.paginas.forEach(function (pg) { pg.bloques = pg.bloques || []; pg.variante = pg.variante || 'normal'; });
    // Formato anterior (bloques + texto plano) → contenido del editor, con el mismo aspecto.
    inicial.paginas.forEach(function (pg) {
      if (!pg.html && (pg.bloques.length || pg.texto)) { pg.html = bloquesAHtml(pg); pg.bloques = []; pg.texto = ''; }
      pg.html = pg.html || '';
    });
    inicial.paginas.forEach(function (pg) {
      if (pg.inicio_seg === undefined) pg.inicio_seg = null;
      pg.cambio_activo = pg.cambio_activo || null;
      pg.campos.forEach(function (c) { c.mi_proceso_destino = c.mi_proceso_destino || ''; });
    });
    doc = { titulo: inicial.titulo || '', estilo: inicial.estilo || 'simple', encabezado: inicial.encabezado || '', pie: inicial.pie || '', sincronia: inicial.sincronia || null, paginas: inicial.paginas, mi_proceso: mp };
    // El interruptor refleja lo guardado (un instrumento puede estar construido y desactivado).
    activo = raiz.dataset.activo !== undefined ? raiz.dataset.activo === '1' : true;
  }
  render();
  // El editor de contenido se crea después de este script: al terminar la
  // carga se relee la lista de audios/videos con su nombre real.
  window.addEventListener('load', function () {
    var sel = raiz.querySelector('[data-prop="sincronia"]');
    if (sel) llenarSelectorMedio(sel);
  });
})();
