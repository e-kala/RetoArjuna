// Kit de promotor: piezas generadas en el navegador con la info de la landing
// y un QR del ENLACE PERSONAL del promotor (panel/content/kit_promotor.php).
// Historia 1080×1920, post 1080×1080 y QR solo. Requiere qrcode-generator.
(function () {
  var nodo = document.getElementById('kitDatos');
  if (!nodo || !document.getElementById('kitGeneradas')) return;
  var datos = JSON.parse(nodo.textContent), p = datos.pieza || {};
  var AMARILLO = '#f6c500', NEGRO = '#171717';
  var TAM = { historia: [1080, 1920], post: [1080, 1080], qr: [1080, 1080] };
  var FUENTE = 'system-ui, -apple-system, "Segoe UI", Roboto, sans-serif';

  function avisar(msg) {
    if (window.jQuery && jQuery.notify) jQuery.notify(msg, { className: 'error', position: 'top center', autoHideDelay: 4000 });
  }

  // Matriz del QR (null si la librería no cargó).
  var qr = null;
  try { qr = qrcode(0, 'M'); qr.addData(datos.enlace); qr.make(); } catch (e) { qr = null; }

  function dibujarQR(ctx, x, y, lado, fondo) {
    if (!qr) return;
    var n = qr.getModuleCount(), pad = Math.round(lado * 0.06), celda = (lado - pad * 2) / n;
    ctx.fillStyle = fondo || '#fff';
    redondeado(ctx, x, y, lado, lado, Math.round(lado * 0.05)); ctx.fill();
    ctx.fillStyle = '#000';
    for (var r = 0; r < n; r++) for (var c = 0; c < n; c++) {
      if (qr.isDark(r, c)) ctx.fillRect(Math.floor(x + pad + c * celda), Math.floor(y + pad + r * celda), Math.ceil(celda), Math.ceil(celda));
    }
  }

  function redondeado(ctx, x, y, w, h, r) {
    ctx.beginPath(); ctx.moveTo(x + r, y); ctx.arcTo(x + w, y, x + w, y + h, r); ctx.arcTo(x + w, y + h, x, y + h, r);
    ctx.arcTo(x, y + h, x, y, r); ctx.arcTo(x, y, x + w, y, r); ctx.closePath();
  }

  // Escribe texto con salto de línea; devuelve la y siguiente.
  function parrafo(ctx, texto, x, y, ancho, alto, maxLineas) {
    var palabras = String(texto || '').split(/\s+/), linea = '', lineas = [];
    for (var i = 0; i < palabras.length; i++) {
      var prueba = linea ? linea + ' ' + palabras[i] : palabras[i];
      if (ctx.measureText(prueba).width > ancho && linea) { lineas.push(linea); linea = palabras[i]; } else linea = prueba;
    }
    if (linea) lineas.push(linea);
    if (maxLineas && lineas.length > maxLineas) { lineas = lineas.slice(0, maxLineas); lineas[maxLineas - 1] = lineas[maxLineas - 1].replace(/\s*\S*$/, '') + '…'; }
    lineas.forEach(function (l, k) { ctx.fillText(l, x, y + k * alto); });
    return y + lineas.length * alto;
  }

  function cubrir(ctx, img, x, y, w, h) {
    var esc = Math.max(w / img.naturalWidth, h / img.naturalHeight), iw = img.naturalWidth * esc, ih = img.naturalHeight * esc;
    ctx.drawImage(img, x + (w - iw) / 2, y + (h - ih) / 2, iw, ih);
  }

  function chip(ctx, texto, x, y, tam) {
    ctx.font = '800 ' + tam + 'px ' + FUENTE;
    var w = ctx.measureText(texto).width + tam * 1.3, h = tam * 1.9;
    ctx.fillStyle = AMARILLO; redondeado(ctx, x, y, w, h, h / 2); ctx.fill();
    ctx.fillStyle = NEGRO; ctx.textBaseline = 'middle'; ctx.fillText(texto, x + tam * 0.65, y + h / 2); ctx.textBaseline = 'alphabetic';
    return y + h;
  }

  function dibujar(canvas, pieza, img) {
    var t = TAM[pieza], W = t[0], H = t[1], ctx = canvas.getContext('2d');
    canvas.width = W; canvas.height = H;
    ctx.fillStyle = NEGRO; ctx.fillRect(0, 0, W, H);
    var info = (p.fechas || '') + ' · ' + (p.modalidad || '');
    var invita = p.invita ? 'Te invita: ' + p.invita : '';

    if (pieza === 'qr') {
      ctx.fillStyle = '#fff'; ctx.fillRect(0, 0, W, H);
      dibujarQR(ctx, 140, 110, 800, '#fff');
      ctx.fillStyle = NEGRO; ctx.textAlign = 'center'; ctx.font = '700 44px ' + FUENTE;
      parrafo(ctx, p.titular, W / 2, 985, 960, 50, 1);
      ctx.textAlign = 'left';
      return;
    }

    if (pieza === 'historia') {
      // Arriba la imagen; abajo un bloque reservado para el QR (nunca se enciman).
      var lado = 380, qy = H - lado - 170, limite = qy - 110, altoImg = 820;
      if (img) cubrir(ctx, img, 0, 0, W, altoImg);
      var g = ctx.createLinearGradient(0, altoImg * 0.4, 0, altoImg);
      g.addColorStop(0, 'rgba(23,23,23,0)'); g.addColorStop(1, 'rgba(23,23,23,1)');
      ctx.fillStyle = g; ctx.fillRect(0, 0, W, altoImg);
      var y = chip(ctx, info, 80, 640, 34);
      ctx.fillStyle = '#fff'; ctx.font = '800 76px ' + FUENTE;
      y = parrafo(ctx, p.titular, 80, y + 100, 920, 86, 3);
      ctx.fillStyle = AMARILLO; ctx.font = '600 40px ' + FUENTE;
      y = parrafo(ctx, (p.dias || '') + ' · ' + (p.hora || '') + ' (centro de México)', 80, y + 40, 920, 50, 2);
      ctx.fillStyle = '#e8e8e8'; ctx.font = '400 36px ' + FUENTE;
      (p.puntos || []).slice(0, 3).forEach(function (pt) {
        if (y + 20 + 92 > limite) return; // solo si cabe completo (hasta 2 líneas)
        y = parrafo(ctx, '✦ ' + pt, 80, y + 26, 920, 46, 2);
      });
      dibujarQR(ctx, (W - lado) / 2, qy, lado);
      ctx.textAlign = 'center'; ctx.fillStyle = AMARILLO; ctx.font = '800 46px ' + FUENTE;
      ctx.fillText('Escanea e inscríbete', W / 2, qy - 36);
      ctx.fillStyle = '#fff'; ctx.font = '500 34px ' + FUENTE;
      if (invita) ctx.fillText(invita, W / 2, qy + lado + 70);
      ctx.textAlign = 'left';
      return;
    }

    // post 1080×1080: imagen de fondo oscurecida, texto arriba, QR abajo a la derecha.
    if (img) { cubrir(ctx, img, 0, 0, W, H); ctx.fillStyle = 'rgba(23,23,23,.68)'; ctx.fillRect(0, 0, W, H); }
    var y2 = chip(ctx, info, 70, 70, 30) + 40;
    ctx.fillStyle = '#fff'; ctx.font = '800 70px ' + FUENTE;
    y2 = parrafo(ctx, p.titular, 70, y2 + 50, 940, 80, 3);
    ctx.fillStyle = AMARILLO; ctx.font = '600 36px ' + FUENTE;
    y2 = parrafo(ctx, (p.dias || '') + ' · ' + (p.hora || ''), 70, y2 + 40, 940, 44, 1);
    ctx.fillStyle = '#e8e8e8'; ctx.font = '400 32px ' + FUENTE;
    (p.puntos || []).slice(0, 2).forEach(function (pt) { y2 = parrafo(ctx, '✦ ' + pt, 70, y2 + 18, 560, 40, 2); });
    var lado2 = 300;
    dibujarQR(ctx, W - lado2 - 70, H - lado2 - 70, lado2);
    ctx.fillStyle = AMARILLO; ctx.font = '800 40px ' + FUENTE;
    ctx.fillText('Escanea e', 70, H - 150); ctx.fillText('inscríbete →', 70, H - 100);
    if (invita) { ctx.fillStyle = '#fff'; ctx.font = '500 28px ' + FUENTE; ctx.fillText(invita, 70, H - 50); }
  }

  function pintarTodo(img) {
    document.querySelectorAll('#kitGeneradas canvas[data-pieza]').forEach(function (c) { dibujar(c, c.dataset.pieza, img); });
  }

  // La imagen solo se usa si es del mismo sitio (si no, el canvas no se puede descargar).
  var img = null;
  if (p.imagen) {
    var u = new URL(p.imagen, location.href);
    if (u.origin === location.origin) {
      img = new Image();
      img.onload = function () { pintarTodo(img); };
      img.onerror = function () { img = null; pintarTodo(null); };
      img.src = u.href;
    }
  }
  pintarTodo(null);
  if (!qr) avisar('No se pudo generar el QR. Usa «Copiar mi enlace».');

  function blobDe(pieza, cb) {
    var c = document.querySelector('#kitGeneradas canvas[data-pieza="' + pieza + '"]');
    c.toBlob(function (b) { cb(b); }, 'image/png');
  }
  function nombre(pieza) { return 'arjuna-' + (p.slug || 'evento') + '-' + pieza + '.png'; }

  document.querySelectorAll('.pf-kit-gen-descargar').forEach(function (b) {
    b.addEventListener('click', function () {
      blobDe(b.dataset.pieza, function (blob) {
        if (!blob) { avisar('No se pudo generar la imagen.'); return; }
        var a = document.createElement('a'); a.href = URL.createObjectURL(blob); a.download = nombre(b.dataset.pieza);
        document.body.appendChild(a); a.click(); setTimeout(function () { URL.revokeObjectURL(a.href); a.remove(); }, 1500);
      });
    });
  });

  if (navigator.canShare) {
    document.querySelectorAll('.pf-kit-gen-compartir').forEach(function (b) {
      b.classList.remove('d-none');
      b.addEventListener('click', function () {
        blobDe(b.dataset.pieza, function (blob) {
          if (!blob) return;
          var archivo = new File([blob], nombre(b.dataset.pieza), { type: 'image/png' });
          var sel = document.getElementById('kitTipoMensaje'), saludo = document.getElementById('kitSaludo');
          var m = (datos.mensajes[sel ? +sel.value : 0] || {}).texto || datos.enlace;
          var texto = (saludo && saludo.value.trim() ? saludo.value.trim() + '\n\n' : '') + m;
          var d = { files: [archivo], text: texto };
          if (!navigator.canShare(d)) { avisar('Tu dispositivo no permite compartir la imagen directo; descárgala.'); return; }
          navigator.share(d).catch(function (e) { if (!e || e.name !== 'AbortError') avisar('No se pudo compartir.'); });
        });
      });
    });
  }
})();
