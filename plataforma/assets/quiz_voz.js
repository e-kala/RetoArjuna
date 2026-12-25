// Conversación de voz para responder una pregunta de texto de un Wizard.
// El micrófono solo se pide tras una acción explícita del estudiante, y se
// cierra al confirmar la respuesta. El guardado lo hace la página llamando al
// endpoint de respuestas con el resumen confirmado; aquí no se guarda nada.
(function () {
  'use strict';

  function crearPanel(contenedor, opciones) {
    var panel = document.createElement('div');
    panel.className = 'pf-quiz-voz border rounded-3 p-3 mb-3';
    panel.innerHTML =
      '<div class="d-flex align-items-center justify-content-between gap-2 mb-2">' +
        '<span class="badge bg-secondary pf-quiz-voz-estado">Desconectado</span>' +
        '<button type="button" class="btn btn-sm btn-outline-danger d-none pf-quiz-voz-colgar"><i class="bi bi-telephone-x"></i> Colgar</button>' +
      '</div>' +
      '<div class="small pf-quiz-voz-transcripcion mb-2" style="max-height:200px;overflow-y:auto"></div>' +
      '<div class="small text-danger pf-quiz-voz-error"></div>' +
      '<audio class="pf-quiz-voz-audio" autoplay></audio>';
    contenedor.appendChild(panel);
    return panel;
  }

  function iniciar(opciones) {
    var contenedor = opciones.contenedor;
    var panel = crearPanel(contenedor, opciones);
    var estado = panel.querySelector('.pf-quiz-voz-estado');
    var transcripcion = panel.querySelector('.pf-quiz-voz-transcripcion');
    var errorEl = panel.querySelector('.pf-quiz-voz-error');
    var audio = panel.querySelector('.pf-quiz-voz-audio');
    var btnColgar = panel.querySelector('.pf-quiz-voz-colgar');
    var pc = null, dc = null, stream = null, confirmado = false;

    function setEstado(texto, clase) {
      estado.textContent = texto;
      estado.className = 'badge pf-quiz-voz-estado ' + clase;
    }
    function agregar(quien, texto) {
      var linea = document.createElement('div');
      linea.className = 'mb-1';
      var nombre = document.createElement('strong');
      nombre.textContent = quien + ': ';
      linea.appendChild(nombre);
      linea.appendChild(document.createTextNode(texto));
      transcripcion.appendChild(linea);
      transcripcion.scrollTop = transcripcion.scrollHeight;
    }
    function cerrar() {
      if (dc) { try { dc.close(); } catch (e) {} dc = null; }
      if (pc) { try { pc.close(); } catch (e) {} pc = null; }
      if (stream) { stream.getTracks().forEach(function (t) { t.stop(); }); stream = null; }
      btnColgar.classList.add('d-none');
      setEstado('Desconectado', 'bg-secondary');
      if (opciones.alCerrar) opciones.alCerrar();
    }

    function manejarEvento(ev) {
      switch (ev.type) {
        case 'input_audio_buffer.speech_started': setEstado('Escuchando', 'bg-success'); break;
        case 'response.created': setEstado('Arjuna habla', 'bg-primary'); break;
        case 'response.done': if (!confirmado) setEstado('Escuchando', 'bg-success'); break;
        case 'conversation.item.input_audio_transcription.completed': agregar('Tú', ev.transcript || ''); break;
        case 'response.output_audio_transcript.done': agregar('Arjuna', ev.transcript || ''); break;
        case 'response.function_call_arguments.done':
          if (ev.name === 'confirmar_respuesta' && !confirmado) {
            var args = {};
            try { args = JSON.parse(ev.arguments || '{}'); } catch (e) {}
            var resumen = String(args.resumen || '').trim();
            if (resumen === '') break;
            confirmado = true;
            agregar('Respuesta confirmada', resumen);
            cerrar();
            opciones.alConfirmar(resumen);
          }
          break;
        case 'error':
          errorEl.textContent = (ev.error && ev.error.message) || 'Error en la conversación de voz.';
          break;
      }
    }

    async function conectar() {
      errorEl.textContent = '';
      setEstado('Conectando…', 'bg-info text-dark');
      try {
        var resToken = await fetch(opciones.urlToken, {
          method: 'POST',
          headers: { 'Content-Type': 'application/x-www-form-urlencoded', 'X-Requested-With': 'XMLHttpRequest' },
          body: new URLSearchParams({ sesion_id: opciones.sesionId, pregunta_id: opciones.preguntaId, csrf_token: opciones.csrf, ya_narrada: opciones.yaNarrada ? '1' : '0' }),
        });
        var datos = await resToken.json();
        if (!datos.success) throw new Error(datos.message || 'No se pudo iniciar la voz.');

        stream = await navigator.mediaDevices.getUserMedia({ audio: true });
        pc = new RTCPeerConnection();
        stream.getTracks().forEach(function (t) { pc.addTrack(t, stream); });
        pc.ontrack = function (e) { audio.srcObject = e.streams[0]; };
        dc = pc.createDataChannel('oai-events');
        dc.onopen = function () {
          setEstado('Escuchando', 'bg-success');
          if (datos.narrar && !opciones.yaNarrada) dc.send(JSON.stringify({ type: 'response.create' }));
        };
        dc.onmessage = function (m) { try { manejarEvento(JSON.parse(m.data)); } catch (e) {} };

        var oferta = await pc.createOffer();
        await pc.setLocalDescription(oferta);
        var resSdp = await fetch('https://api.openai.com/v1/realtime/calls?model=gpt-realtime-2.1', {
          method: 'POST',
          body: oferta.sdp,
          headers: { Authorization: 'Bearer ' + datos.token, 'Content-Type': 'application/sdp' },
        });
        if (!resSdp.ok) throw new Error('No se pudo establecer la conexión de voz.');
        await pc.setRemoteDescription({ type: 'answer', sdp: await resSdp.text() });
        btnColgar.classList.remove('d-none');
      } catch (err) {
        errorEl.textContent = (err && err.message) || 'No se pudo iniciar la voz. Puedes responder por escrito.';
        cerrar();
      }
    }

    btnColgar.addEventListener('click', cerrar);
    conectar();
    return { cerrar: cerrar };
  }

  window.QuizVoz = { iniciar: iniciar };
})();
