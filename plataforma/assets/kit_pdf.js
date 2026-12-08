/*
 * «⬇ Descargar PDF» de las páginas imprimibles del Kit de promotor
 * (panel/kit_volante.php y panel/kit_documento.php). «🖨 Imprimir» sigue
 * siendo window.print(); este botón arma el archivo en el navegador
 * (html2canvas + jsPDF, sin librerías en el servidor) y lo guarda directo
 * con nombre automático (data-nombre), sin pasar por el diálogo de impresión.
 *
 * <button data-kit-pdf="volante|documento" data-nombre="Volante Reto Arjuna - X.pdf">
 *   volante:   .hoja completa en UNA hoja carta (se reduce si no cabe).
 *   documento: .portada (si hay) a página completa; .cuerpo paginado con
 *              márgenes, cortando entre párrafos/elementos, y .pie (QR)
 *              repetido al final de cada página, como el tfoot al imprimir.
 *
 * Se captura con windowWidth 1000 para que en celular salga el diseño de
 * escritorio, y la clase .pdf-captura (solo en el clon) fija el ancho carta.
 */
(function () {
  'use strict';
  var LIBS = [
    'https://cdn.jsdelivr.net/npm/html2canvas@1.4.1/dist/html2canvas.min.js',
    'https://cdn.jsdelivr.net/npm/jspdf@2.5.2/dist/jspdf.umd.min.js'
  ];
  var ANCHO = 816, ALTO = 1056, PX = 96; // carta a 96 px por pulgada
  var carga = null;

  function cargarScript(src) {
    return new Promise(function (ok, mal) {
      var s = document.createElement('script');
      s.src = src; s.async = true;
      s.onload = ok;
      s.onerror = function () { mal(new Error('No se pudo cargar ' + src)); };
      document.head.appendChild(s);
    });
  }
  function cargarLibs() {
    if (!carga) carga = Promise.all(LIBS.map(cargarScript)).catch(function (e) { carga = null; throw e; });
    return carga;
  }

  // Captura un elemento; medir(clon) corre sobre el clon ya maquetado
  // (imágenes cargadas) y su resultado vuelve junto al canvas.
  function capturar(el, medir) {
    var medidas = null, anchoClon = ANCHO;
    // Tope de área: Safari en iPhone deja el canvas en blanco pasado ~16 Mpx.
    var escala = Math.max(1, Math.min(2, Math.sqrt(15e6 / (ANCHO * Math.max(el.scrollHeight, ALTO)))));
    return window.html2canvas(el, {
      scale: escala, useCORS: true, backgroundColor: '#ffffff', logging: false, windowWidth: 1000,
      onclone: function (doc, clon) {
        doc.body.classList.add('pdf-captura');
        // html2canvas no pinta un <svg> dentro de un inline-block que va en
        // medio de un renglón ({qr} en el texto del documento). Se cambia el
        // contenedor entero por un <img> con la misma clase (mismo tamaño,
        // fondo y relleno por CSS); el SVG lleva tamaño explícito porque sin
        // él la imagen se recorta.
        doc.querySelectorAll('.kit-qr, .qr, .qr-inline').forEach(function (caja) {
          var svg = caja.querySelector('svg');
          if (!svg) return;
          svg.setAttribute('width', '656'); svg.setAttribute('height', '656');
          var img = doc.createElement('img');
          img.className = caja.className;
          img.alt = caja.getAttribute('aria-label') || 'QR';
          img.style.objectFit = 'contain';
          if (caja.id) img.id = caja.id;
          // PNG que deja listo la página (window.KIT_QR_PNG): Safari en iPhone pinta en
          // blanco un SVG como <img>. El SVG queda solo de respaldo.
          img.src = window.KIT_QR_PNG || ('data:image/svg+xml;charset=utf-8,' + encodeURIComponent(new XMLSerializer().serializeToString(svg)));
          caja.parentNode.replaceChild(img, caja);
        });
        anchoClon = clon.getBoundingClientRect().width || ANCHO;
        if (medir) medidas = medir(clon);
      }
    }).then(function (canvas) {
      return { canvas: canvas, ratio: canvas.width / anchoClon, ancho: anchoClon, medidas: medidas };
    });
  }

  function aJpeg(canvas) { return canvas.toDataURL('image/jpeg', 0.92); }

  // Imagen a página completa, reducida y centrada si es más alta que la hoja.
  function paginaCompleta(pdf, cap) {
    var w = 8.5, h = cap.canvas.height / cap.canvas.width * w;
    if (h > 11) { w = w * 11 / h; h = 11; }
    pdf.addImage(aJpeg(cap.canvas), 'JPEG', (8.5 - w) / 2, 0, w, h);
  }

  // Bloques que no deben partirse entre dos páginas (relativos al clon).
  function bloques(clon) {
    var base = clon.getBoundingClientRect().top, lista = [];
    clon.querySelectorAll('p,li,h1,h2,h3,h4,h5,img,blockquote,tr,pre,figure,details,iframe,video,.kit-qr').forEach(function (n) {
      var r = n.getBoundingClientRect();
      // Un título no se queda solo al pie de la página: viaja con ~3 renglones de lo que sigue.
      var extra = /^H[1-5]$/.test(n.tagName) ? 72 : 0;
      if (r.height > 0) lista.push([r.top - base, r.bottom - base + extra]);
    });
    return { alto: clon.getBoundingClientRect().height, bloques: lista };
  }

  // Puntos de corte: lo más abajo posible sin partir un bloque que sí cabe en una página.
  function cortes(alto, porPagina, lista) {
    var res = [], y = 0;
    while (alto - y > porPagina) {
      var c = y + porPagina, cambio = true;
      while (cambio) {
        cambio = false;
        for (var i = 0; i < lista.length; i++) {
          var b = lista[i];
          if (b[0] > y && b[0] < c && b[1] > c && b[1] - b[0] <= porPagina) { c = b[0]; cambio = true; }
        }
      }
      res.push(c); y = c;
    }
    res.push(alto);
    return res;
  }

  function recorte(canvas, sy, sh) {
    var c = document.createElement('canvas');
    c.width = canvas.width; c.height = Math.max(1, Math.round(sh));
    var ctx = c.getContext('2d');
    ctx.fillStyle = '#ffffff'; ctx.fillRect(0, 0, c.width, c.height);
    ctx.drawImage(canvas, 0, Math.round(sy), canvas.width, c.height, 0, 0, c.width, c.height);
    return c;
  }

  function volante(pdf) {
    var hoja = document.querySelector('.hoja');
    return capturar(hoja).then(function (cap) { paginaCompleta(pdf, cap); });
  }

  function documento(pdf) {
    var portada = document.querySelector('.portada'), cuerpo = document.querySelector('.cuerpo'), pie = document.querySelector('.pie');
    var primera = true, capPie = null;
    function nuevaPagina() { if (!primera) pdf.addPage('letter', 'portrait'); primera = false; }
    var cadena = Promise.resolve();
    if (portada) cadena = cadena.then(function () { return capturar(portada); }).then(function (cap) { nuevaPagina(); paginaCompleta(pdf, cap); });
    if (pie) cadena = cadena.then(function () { return capturar(pie); }).then(function (cap) { capPie = cap; });
    return cadena.then(function () { return capturar(cuerpo, bloques); }).then(function (cap) {
      var sup = 0.6 * PX;
      var altoPie = capPie ? capPie.canvas.height / capPie.ratio : 0;
      var inf = capPie ? altoPie + 0.3 * PX : 0.5 * PX;
      var porPagina = ALTO - sup - inf;
      var anchoIn = cap.ancho / PX;
      var lista = cortes(cap.medidas.alto, porPagina, cap.medidas.bloques), y = 0;
      var pieJpeg = capPie ? aJpeg(capPie.canvas) : null;
      lista.forEach(function (c) {
        if (c - y < 1) return;
        nuevaPagina();
        pdf.addImage(aJpeg(recorte(cap.canvas, y * cap.ratio, (c - y) * cap.ratio)), 'JPEG', 0, sup / PX, anchoIn, (c - y) / PX);
        if (pieJpeg) pdf.addImage(pieJpeg, 'JPEG', 0, 11 - 0.2 - altoPie / PX, capPie.ancho / PX, altoPie / PX);
        y = c;
      });
    });
  }

  function iniciar(boton) {
    var tipo = boton.getAttribute('data-kit-pdf');
    var nombre = boton.getAttribute('data-nombre') || 'Reto Arjuna.pdf';
    var aviso = document.getElementById('pdfAviso');
    var original = boton.innerHTML;
    boton.addEventListener('click', function () {
      if (boton.disabled) return;
      boton.disabled = true; boton.textContent = 'Generando PDF…';
      if (aviso) aviso.textContent = '';
      cargarLibs().then(function () {
        var pdf = new window.jspdf.jsPDF({ unit: 'in', format: 'letter', orientation: 'portrait', compress: true });
        return (tipo === 'documento' ? documento(pdf) : volante(pdf)).then(function () { pdf.save(nombre); });
      }).catch(function (e) {
        if (window.console) console.error(e);
        if (aviso) aviso.textContent = 'No se pudo generar el PDF aquí. Usa «Imprimir» y elige «Guardar como PDF».';
      }).then(function () { boton.disabled = false; boton.innerHTML = original; });
    });
  }

  document.querySelectorAll('[data-kit-pdf]').forEach(iniciar);
  // Precarga en segundo plano para que el clic responda rápido.
  if (document.querySelector('[data-kit-pdf]')) cargarLibs().catch(function () {});
})();
