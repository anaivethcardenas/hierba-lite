/* ==========================================================================
   HERBALIFE - Lógica de la página
   * Buscador y filtros por propiedad entre las 6 hierbas
   * Temporizador de infusión con cuenta regresiva y aviso sonoro
   * Mezclador: hasta 3 hierbas -> receta combinada con su tiempo
   * Diario de infusiones en localStorage (sin base de datos)
   * Comentarios y recomendaciones en localStorage (agregar/actualizar/eliminar)
   * Service Worker en segundo plano (caché de recursos esenciales)
   ========================================================================== */

const CLAVE_DIARIO = 'hierba_diario';

/* Datos de cada hierba: emoji, tiempo de infusión y propiedades para los filtros */
const HIERBAS = {
  manzanilla: { nombre: 'Manzanilla', emoji: '🌼', minutos: 5,  propiedades: ['calma'] },
  menta:      { nombre: 'Menta',      emoji: '🌿', minutos: 5,  propiedades: ['digestion'] },
  jengibre:   { nombre: 'Jengibre',   emoji: '🫚', minutos: 10, propiedades: ['energia'] },
  lavanda:    { nombre: 'Lavanda',    emoji: '💜', minutos: 3,  propiedades: ['calma'] },
  calendula:  { nombre: 'Caléndula',  emoji: '🌻', minutos: 10, propiedades: ['defensas'] },
  romero:     { nombre: 'Romero',     emoji: '🌲', minutos: 5,  propiedades: ['energia', 'digestion'] }
};

const NOMBRE_RECETA = 'Receta del día: manzanilla con jengibre';
const MAXIMO_MEZCLA = 3;

/* ==========================================================================
   TUS TÉS - Agregar, editar y eliminar tés guardados en localStorage
   Se pintan ANTES de capturar el array "fichas" para que el buscador, los
   filtros, el temporizador, la mezcla y el diario funcionen con ellos igual
   que con las 6 hierbas originales.
   ========================================================================== */

const CLAVE_TES = 'hierba_lite_tes';

function leerTusTees() {
  try {
    const crudo = localStorage.getItem(CLAVE_TES);
    const lista = crudo ? JSON.parse(crudo) : [];
    return Array.isArray(lista) ? lista : [];
  } catch {
    return [];
  }
}

function guardarTusTees(lista) {
  try {
    localStorage.setItem(CLAVE_TES, JSON.stringify(lista));
    return true;
  } catch (error) {
    console.warn('[Herbalife] No se pudo guardar el té:', error);
    return false;
  }
}

function escaparHTML(texto) {
  return String(texto == null ? '' : texto)
    .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;');
}

function idDeTe(nombre) {
  const base = String(nombre)
    .normalize('NFD').replace(/[\u0300-\u036f]/g, '')
    .toLowerCase().replace(/[^a-z0-9]+/g, '-')
    .replace(/^-+|-+$/g, '') || 'te';
  return 'mi-' + base + '-' + Date.now().toString(36);
}

function emojiDeTe(nombre, guardado) {
  if (guardado && guardado.trim()) return guardado.trim();
  const n = String(nombre).toLowerCase();
  const tabla = [
    ['canela', '🪵'], ['manzanilla', '🌼'], ['menta', '🌿'], ['jengibre', '🫚'],
    ['lavanda', '💜'], ['calendula', '🌻'], ['romero', '🌲'], ['hibisco', '🌺'],
    ['eucalipto', '🌳'], ['limon', '🍋'], ['tila', '🌼'], ['rosa', '🌹'],
    ['te verde', '🍃'], ['verde', '🍃'], ['negro', '☕'], ['te ', '🍵']
  ];
  for (const [clave, emoji] of tabla) {
    if (n.includes(clave)) return emoji;
  }
  return '🍵';
}

/* Registra el té propio en el mapa HIERBAS: con eso el buscador, los chips,
   el temporizador, la mezcla y el diario lo tratan como una hierba más. */
function registrarHierbaPropia(te) {
  HIERBAS[te.id] = {
    nombre: te.nombre,
    emoji: te.emoji || '🍵',
    minutos: te.minutos || 5,
    propiedades: te.propiedad ? [te.propiedad] : []
  };
}

function crearFichaTe(te) {
  const ficha = document.createElement('article');
  ficha.className = 'ficha ficha--propia';
  ficha.dataset.id = te.id;

  const alias = te.alias
    ? `<p class="ficha__alias">“${escaparHTML(te.alias)}”</p>`
    : '<p class="ficha__alias" hidden></p>';

  const preparacion = te.preparacion
    ? `<p><strong>Preparación:</strong> ${escaparHTML(te.preparacion)}</p>`
    : '<p><strong>Preparación:</strong> todavía no tienes una escrita; pulsa “✏️ Editar” para agregarla.</p>';

  /* Solo se acepta una imagen en línea generada por la propia cámara */
  const foto = typeof te.foto === 'string' && te.foto.indexOf('data:image/') === 0
    ? `<img class="ficha__foto" src="${te.foto}" alt="Foto del té ${escaparHTML(te.nombre)}" loading="lazy">`
    : '';

  ficha.innerHTML = `
    <span class="ficha__sello">Tu té</span>
    ${foto}
    <div class="ficha__emoji" aria-hidden="true">${escaparHTML(te.emoji || '🍵')}</div>
    <h3>${escaparHTML(te.nombre)}</h3>
    ${alias}
    <p class="ficha__texto">${escaparHTML(te.beneficios || 'Té agregado por ti. Pulsa “✏️ Editar” para escribir sus beneficios.')}</p>
    <div class="ficha__extra oculto" hidden>${preparacion}</div>
    <div class="ficha__acciones">
      <button class="boton boton--mini" type="button" data-ver>Ver preparación</button>
      <button class="boton boton--mini" type="button" data-temporizar>⏱ Temporizar ${te.minutos || 5} min</button>
      <button class="boton boton--mini boton--mezcla" type="button" data-mezclar>🫖 Añadir a mezcla</button>
      <button class="boton boton--mini boton--preparada" type="button" data-preparada>☕ Preparé esta</button>
      <button class="boton boton--mini boton--editar" type="button" data-editar>✏️ Editar</button>
      <button class="boton boton--mini boton--borrar" type="button" data-eliminar>🗑️ Eliminar</button>
    </div>`;
  return ficha;
}

/* Conecta los botones de una ficha propia creada en caliente (las pintadas
   al inicio ya los reciben con el bucle general de las fichas). */
function conectarFichaPropia(ficha, id) {
  const botonVer = ficha.querySelector('[data-ver]');
  if (botonVer) {
    const extra = ficha.querySelector('.ficha__extra');
    botonVer.addEventListener('click', () => {
      const abierto = !extra.hidden;
      extra.hidden = abierto;
      botonVer.textContent = abierto ? 'Ver preparación' : 'Ocultar preparación';
    });
  }

  const botonTemporizar = ficha.querySelector('[data-temporizar]');
  if (botonTemporizar) {
    botonTemporizar.addEventListener('click', () => {
      cargarTemporizador(id);
      document.getElementById('temporizador').scrollIntoView({ behavior: 'smooth' });
    });
  }

  const botonMezclar = ficha.querySelector('[data-mezclar]');
  if (botonMezclar) botonMezclar.addEventListener('click', () => alternarMezcla(id));

  const botonPreparada = ficha.querySelector('[data-preparada]');
  if (botonPreparada) botonPreparada.addEventListener('click', () => registrarInfusion(id));
}

/* Actualiza la ficha en sitio (conserva sus escuchas de siempre) */
function actualizarFichaDOM(te) {
  const ficha = fichas.find((f) => f.dataset.id === te.id);
  if (!ficha) return;

  /* Foto tomada con la cámara: se agrega, se cambia o se quita */
  const urlFoto = typeof te.foto === 'string' && te.foto.indexOf('data:image/') === 0
    ? te.foto : '';
  const fotoActual = ficha.querySelector('.ficha__foto');
  if (fotoActual && urlFoto) {
    fotoActual.src = urlFoto;
    fotoActual.alt = 'Foto del té ' + te.nombre;
  } else if (fotoActual && !urlFoto) {
    fotoActual.remove();
  } else if (!fotoActual && urlFoto) {
    const imagen = document.createElement('img');
    imagen.className = 'ficha__foto';
    imagen.src = urlFoto;
    imagen.alt = 'Foto del té ' + te.nombre;
    imagen.loading = 'lazy';
    ficha.insertBefore(imagen, ficha.querySelector('.ficha__emoji'));
  }

  ficha.querySelector('.ficha__emoji').textContent = te.emoji || '🍵';
  ficha.querySelector('h3').textContent = te.nombre;

  const alias = ficha.querySelector('.ficha__alias');
  alias.textContent = te.alias ? `“${te.alias}”` : '';
  alias.hidden = !te.alias;

  ficha.querySelector('.ficha__texto').textContent =
    te.beneficios || 'Té agregado por ti. Pulsa “✏️ Editar” para escribir sus beneficios.';

  ficha.querySelector('.ficha__extra').innerHTML = te.preparacion
    ? `<p><strong>Preparación:</strong> ${escaparHTML(te.preparacion)}</p>`
    : '<p><strong>Preparación:</strong> todavía no tienes una escrita; pulsa “✏️ Editar” para agregarla.</p>';

  const botonTemporizar = ficha.querySelector('[data-temporizar]');
  if (botonTemporizar) botonTemporizar.textContent = `⏱ Temporizar ${te.minutos || 5} min`;
}

/* Rejilla de las hierbas propias. La sección de datos del servidor tiene su
   propia rejilla (rejilla--remota) y no debe mezclarse con estas fichas. */
const rejilla = document.getElementById('rejillaHierbas') || document.querySelector('.rejilla');

function pintarTusTees() {
  if (!rejilla) return;
  leerTusTees().forEach((te) => {
    registrarHierbaPropia(te);
    rejilla.appendChild(crearFichaTe(te));
  });
}

pintarTusTees();

/* Solo las fichas de hierbas: excluye las pintadas por el servidor y la
   tarjeta de receta remota (que se pinta con datos de PHP).              */
const fichas = Array.from(rejilla ? rejilla.querySelectorAll('.ficha') : []);

function nombreDeHierba(id) {
  return (HIERBAS[id] && HIERBAS[id].nombre) || id;
}

/* ====================== BUSCADOR Y FILTROS ============================= */

const campoBusqueda = document.getElementById('buscador');
const cajaResultados = document.getElementById('resultados');
let propiedadActiva = 'todas';

function normalizar(texto) {
  return String(texto).normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();
}

function filtrarHierbas() {
  const texto = normalizar(campoBusqueda.value.trim());
  let visibles = 0;

  fichas.forEach((ficha) => {
    const datos = HIERBAS[ficha.dataset.id] || { propiedades: [] };
    const coincideTexto = !texto || normalizar(ficha.textContent).includes(texto);
    const coincidePropiedad = propiedadActiva === 'todas'
      || datos.propiedades.includes(propiedadActiva);
    const visible = coincideTexto && coincidePropiedad;
    ficha.hidden = !visible;
    if (visible) visibles++;
  });

  cajaResultados.textContent = visibles === fichas.length
    ? 'Las ' + fichas.length + ' hierbas a la vista'
    : visibles + ' de ' + fichas.length + ' hierbas a la vista';
}

campoBusqueda.addEventListener('input', filtrarHierbas);

document.getElementById('chips').addEventListener('click', (evento) => {
  const chip = evento.target.closest('.chip');
  if (!chip) return;
  document.querySelectorAll('.chip').forEach((c) => c.classList.remove('activa'));
  chip.classList.add('activa');
  propiedadActiva = chip.dataset.prop;
  filtrarHierbas();
});

/* ========================== TEMPORIZADOR =============================== */

const nombreTemporizador = document.getElementById('temporizadorHierba');
const relojTemporizador = document.getElementById('temporizadorReloj');
const rellenoTemporizador = document.getElementById('temporizadorRelleno');
const estadoTemporizador = document.getElementById('temporizadorEstado');
const botonEmpezar = document.getElementById('btnTemporizadorEmpezar');
const tarjetaTemporizador = document.getElementById('temporizadorTarjeta');
const pastillaTemporizador = document.getElementById('temporizadorPastilla');
const horaTemporizador = document.getElementById('temporizadorTermina');

const temporizador = {
  hierbaId: null,
  minutos: 5,
  total: 0,
  restante: 0,
  corriendo: false,
  intervalo: null
};

/* Cambia el texto y el color de la pastilla de estado */
function pintarPastilla(texto, clase) {
  pastillaTemporizador.textContent = texto;
  pastillaTemporizador.className = 'temporizador__pastilla' + (clase ? ' ' + clase : '');
}

/* Hora a la que estará lista, p. ej. "7:45 p. m." */
function horaLista(segundosRestantes) {
  const lista = new Date(Date.now() + segundosRestantes * 1000);
  let horas = lista.getHours();
  const minutos = String(lista.getMinutes()).padStart(2, '0');
  const ampm = horas >= 12 ? 'p. m.' : 'a. m.';
  horas = horas % 12 || 12;
  return horas + ':' + minutos + ' ' + ampm;
}

/* Frase bajo el reloj: a qué hora queda lista la infusión */
function pintarHoraLista() {
  if (temporizador.restante <= 0) {
    horaTemporizador.textContent = '¡Tiempo cumplido! Ya puedes colar.';
    return;
  }
  let frase = 'Si empiezas ahora, estará lista a las ';
  if (temporizador.corriendo) frase = 'Si no la paras, estará lista a las ';
  else if (temporizador.restante < temporizador.total) frase = 'Si continúas, estará lista a las ';
  horaTemporizador.textContent = frase + horaLista(temporizador.restante);
}

function pintarReloj() {
  const minutos = Math.floor(temporizador.restante / 60);
  const segundos = temporizador.restante % 60;
  relojTemporizador.textContent =
    String(minutos).padStart(2, '0') + ':' + String(segundos).padStart(2, '0');
  const avance = temporizador.total
    ? ((temporizador.total - temporizador.restante) / temporizador.total) * 100
    : 0;
  rellenoTemporizador.style.width = avance.toFixed(1) + '%';
  pintarBotonEmpezar();
}

/* El botón principal siempre dice lo que va a pasar al pulsarlo */
function pintarBotonEmpezar() {
  if (temporizador.corriendo) {
    botonEmpezar.textContent = '⏸ Pausar';
  } else if (temporizador.restante > 0 && temporizador.restante < temporizador.total) {
    botonEmpezar.textContent = '▶ Continuar infusionando';
  } else {
    botonEmpezar.textContent = '▶ Empezar a infusionar';
  }
}

/* Carga el temporizador con la hierba elegida (o la mezcla/receta) */
function cargarTemporizador(id, minutosForzados, nombreForzado, emojiForzado) {
  detenerTemporizador();
  const datos = HIERBAS[id];
  temporizador.hierbaId = id;
  temporizador.minutos = minutosForzados || (datos ? datos.minutos : 5);
  temporizador.total = temporizador.minutos * 60;
  temporizador.restante = temporizador.total;

  const emoji = emojiForzado || (datos ? datos.emoji : '🫖');
  const nombre = nombreForzado || nombreDeHierba(id);
  temporizador.nombre = nombre;      /* se guarda para poder reiniciar igual */
  temporizador.emoji = emoji;
  nombreTemporizador.textContent = emoji + ' ' + nombre + ' · ' + temporizador.minutos + ' min';

  pintarReloj();
  pintarHoraLista();
  pintarPastilla('En espera', 'temporizador__pastilla--espera');
  estadoTemporizador.textContent = 'Échala al agua y pulsa “Empezar a infusionar”.';

  /* Destaca la tarjeta para que se vea dónde cayó la hierba elegida */
  tarjetaTemporizador.classList.remove('destacando');
  void tarjetaTemporizador.offsetWidth;   /* reinicia la animación */
  tarjetaTemporizador.classList.add('destacando');
}

function detenerTemporizador() {
  if (temporizador.intervalo) clearInterval(temporizador.intervalo);
  temporizador.intervalo = null;
  temporizador.corriendo = false;
}

function tickTemporizador() {
  temporizador.restante--;
  pintarReloj();
  pintarHoraLista();

  if (temporizador.restante <= 0) {
    detenerTemporizador();
    tarjetaTemporizador.classList.add('temporizador__tarjeta--lista');
    pintarPastilla('¡Lista! ☕', 'temporizador__pastilla--lista');
    estadoTemporizador.textContent =
      'Tu infusión de ' + temporizador.nombre + ' ya está lista. Cuela y disfrútala.';

    avisarConSonido();

    /* Elemento físico: vibra el dispositivo (si el usuario lo activó) */
    if (window.HierbaDispositivo && window.HierbaDispositivo.vibrarAlTerminar()) {
      window.HierbaDispositivo.vibrar([220, 110, 220, 110, 450]);
    }

    /* Notificación del navegador: se ve aunque la pestaña esté en segundo plano */
    mostrarNotificacion('☕ Infusión lista',
      'Tu ' + temporizador.nombre + ' ya infusionó: cuela y disfrútala.', 'ok');
  } else if (temporizador.restante <= 30) {
    /* Los últimos 30 segundos: aviso para que no se pase */
    pintarPastilla('Ya casi', 'temporizador__pastilla--pronto');
  }
}

botonEmpezar.addEventListener('click', () => {
  if (temporizador.corriendo) {
    detenerTemporizador();
    pintarPastilla('En pausa', 'temporizador__pastilla--pausa');
    estadoTemporizador.textContent = 'En pausa. Pulsa “Continuar infusionando” para seguir.';
    pintarHoraLista();
    pintarReloj();
    return;
  }
  if (temporizador.restante <= 0) {
    /* Terminó: empieza de nuevo con el mismo tiempo */
    temporizador.restante = temporizador.total;
    tarjetaTemporizador.classList.remove('temporizador__tarjeta--lista');
  }
  temporizador.corriendo = true;
  pintarPastilla('Infusionando…', 'temporizador__pastilla--corriendo');
  estadoTemporizador.textContent =
    'Se está infusionando: ' + temporizador.nombre + '. Espera la campanada para colar.';
  pintarReloj();
  pintarHoraLista();
  temporizador.intervalo = setInterval(tickTemporizador, 1000);
});

document.getElementById('btnTemporizadorDetener').addEventListener('click', () => {
  cargarTemporizador(temporizador.hierbaId, temporizador.minutos,
                     temporizador.nombre, temporizador.emoji);
});

/* Tres campanadas suaves al terminar el tiempo (sin archivos externos) */
function avisarConSonido() {
  try {
    const ContextoAudio = window.AudioContext || window.webkitAudioContext;
    if (!ContextoAudio) return;
    const contexto = new ContextoAudio();
    [0, 0.35, 0.7].forEach((retraso, indice) => {
      const oscilador = contexto.createOscillator();
      const volumen = contexto.createGain();
      oscilador.type = 'sine';
      oscilador.frequency.value = 820 + indice * 120;
      volumen.gain.setValueAtTime(0.0001, contexto.currentTime + retraso);
      volumen.gain.exponentialRampToValueAtTime(0.15, contexto.currentTime + retraso + 0.02);
      volumen.gain.exponentialRampToValueAtTime(0.0001, contexto.currentTime + retraso + 0.25);
      oscilador.connect(volumen);
      volumen.connect(contexto.destination);
      oscilador.start(contexto.currentTime + retraso);
      oscilador.stop(contexto.currentTime + retraso + 0.3);
    });
    setTimeout(() => contexto.close(), 1600);
  } catch {
    /* si el navegador no permite sonido, el aviso visual basta */
  }
}

/* ============================= MEZCLA ================================== */

let mezcla = [];

const cajaChipsMezcla = document.getElementById('mezclaChips');
const mensajeMezclaVacia = document.getElementById('mezclaVacio');
const recetaMezcla = document.getElementById('mezclaReceta');
const botonTemporizarMezcla = document.getElementById('btnMezclaTemporizar');
const botonVaciarMezcla = document.getElementById('btnMezclaVaciar');
const contadorMezcla = document.getElementById('contadorMezcla');

function minutosDeMezcla() {
  return Math.max.apply(null, mezcla.map((id) => (HIERBAS[id] ? HIERBAS[id].minutos : 5)));
}

function alternarMezcla(id) {
  const posicion = mezcla.indexOf(id);
  if (posicion >= 0) {
    mezcla.splice(posicion, 1);
  } else if (mezcla.length < MAXIMO_MEZCLA) {
    mezcla.push(id);
  } else {
    mensajeMezclaVacia.hidden = false;
    mensajeMezclaVacia.textContent =
      'Tu mezcla ya lleva 3 hierbas: quita alguna antes de añadir otra.';
    return;
  }
  pintarMezcla();
}

function pintarMezcla() {
  /* Botones y resaltado de las fichas */
  fichas.forEach((ficha) => {
    const enMezcla = mezcla.includes(ficha.dataset.id);
    ficha.classList.toggle('en-mezcla', enMezcla);
    const boton = ficha.querySelector('[data-mezclar]');
    if (boton) {
      boton.classList.toggle('activa', enMezcla);
      boton.textContent = enMezcla ? '🫖 Quitar de mezcla' : '🫖 Añadir a mezcla';
    }
  });

  contadorMezcla.textContent = String(mezcla.length);

  /* Lista de hierbas elegidas */
  cajaChipsMezcla.replaceChildren(...mezcla.map((id) => {
    const item = document.createElement('li');

    const nombre = document.createElement('span');
    nombre.textContent = nombreDeHierba(id);

    const quitar = document.createElement('button');
    quitar.type = 'button';
    quitar.className = 'mezcla__quitar';
    quitar.setAttribute('aria-label', 'Quitar ' + nombreDeHierba(id) + ' de la mezcla');
    quitar.textContent = '✕';
    quitar.addEventListener('click', () => alternarMezcla(id));

    item.append(nombre, quitar);
    return item;
  }));

  const vacia = mezcla.length === 0;
  if (vacia) {
    mensajeMezclaVacia.textContent =
      'Tu mezcla está vacía. Combina, por ejemplo, manzanilla con menta para una infusión de calma y digestión.';
  }
  mensajeMezclaVacia.hidden = !vacia;
  recetaMezcla.hidden = vacia;
  botonTemporizarMezcla.hidden = vacia;
  botonVaciarMezcla.hidden = vacia;

  if (!vacia) pintarRecetaMezcla();
}

function traducirPropiedad(propiedad) {
  const nombres = {
    calma: 'Calma',
    digestion: 'Digestión',
    energia: 'Energía',
    defensas: 'Defensas'
  };
  return nombres[propiedad] || propiedad;
}

function pintarRecetaMezcla() {
  const nombres = mezcla.map(nombreDeHierba);
  const enMinusculas = nombres.map((n) => n.toLowerCase());
  const listaLegible = enMinusculas.length > 1
    ? enMinusculas.join(', ').replace(/, ([^,]*)$/, ' y $1')
    : enMinusculas[0];

  const propiedades = [];
  mezcla.forEach((id) => {
    (HIERBAS[id] ? HIERBAS[id].propiedades : []).forEach((propiedad) => {
      if (!propiedades.includes(propiedad)) propiedades.push(propiedad);
    });
  });

  const h3 = document.createElement('h3');
  h3.textContent = 'Mezcla de ' + nombres.join(' y ') + ' · ' + minutosDeMezcla() + ' min';

  const pasos = document.createElement('ol');
  [
    'Hierve 500 ml de agua y déjala reposar un minuto.',
    'Añade ' + listaLegible + ' (una cucharada de cada hierba).',
    'Tapa la tetera y espera ' + minutosDeMezcla() +
      ' minutos: es el tiempo de la hierba que más se infusiona.',
    'Cuela, endulza al gusto y sirve.'
  ].forEach((texto) => {
    const li = document.createElement('li');
    li.textContent = texto;
    pasos.appendChild(li);
  });

  const nota = document.createElement('p');
  nota.textContent = propiedades.length
    ? 'Une propiedades de: ' + propiedades.map(traducirPropiedad).join(' · ') + '.'
    : '';

  recetaMezcla.replaceChildren(h3, pasos, nota);
}

botonTemporizarMezcla.addEventListener('click', () => {
  if (!mezcla.length) return;
  cargarTemporizador(null, minutosDeMezcla(), 'Mezcla de ' + mezcla.map(nombreDeHierba).join(' y '));
  document.getElementById('temporizador').scrollIntoView({ behavior: 'smooth' });
});

botonVaciarMezcla.addEventListener('click', () => {
  mezcla = [];
  pintarMezcla();
});

/* ===================== BOTONES DE LAS FICHAS =========================== */

fichas.forEach((ficha) => {
  const id = ficha.dataset.id;

  const botonVer = ficha.querySelector('[data-ver]');
  if (botonVer) {
    const extra = ficha.querySelector('.ficha__extra');
    botonVer.addEventListener('click', () => {
      const abierto = !extra.hidden;
      extra.hidden = abierto;
      botonVer.textContent = abierto ? 'Ver preparación' : 'Ocultar preparación';
    });
  }

  const botonTemporizar = ficha.querySelector('[data-temporizar]');
  if (botonTemporizar) {
    const datos = HIERBAS[id];
    if (datos) botonTemporizar.textContent = '⏱ Temporizar ' + datos.minutos + ' min';
    botonTemporizar.addEventListener('click', () => {
      cargarTemporizador(id);
      document.getElementById('temporizador').scrollIntoView({ behavior: 'smooth' });
    });
  }

  const botonMezclar = ficha.querySelector('[data-mezclar]');
  if (botonMezclar) botonMezclar.addEventListener('click', () => alternarMezcla(id));

  const botonPreparada = ficha.querySelector('[data-preparada]');
  if (botonPreparada) botonPreparada.addEventListener('click', () => registrarInfusion(id));
});

/* ===================== RECETA DEL DÍA (atajos) ========================= */

document.getElementById('btnTemporizarReceta').addEventListener('click', () => {
  cargarTemporizador('receta', 5, NOMBRE_RECETA);
  document.getElementById('temporizador').scrollIntoView({ behavior: 'smooth' });
});

document.getElementById('btnMezclarReceta').addEventListener('click', () => {
  ['manzanilla', 'jengibre'].forEach((id) => {
    if (!mezcla.includes(id) && mezcla.length < MAXIMO_MEZCLA) mezcla.push(id);
  });
  pintarMezcla();
  document.getElementById('mezcla').scrollIntoView({ behavior: 'smooth' });
});

/* ==================== DIARIO DE INFUSIONES ============================= */

const listaDiario = document.getElementById('listaDiario');
const vacioDiario = document.getElementById('vacioDiario');
const resumenDiario = document.getElementById('diarioResumen');
const contador = document.getElementById('contador');
const contadorPie = document.getElementById('contadorPie');

function leerDiario() {
  try {
    const lista = JSON.parse(localStorage.getItem(CLAVE_DIARIO));
    return Array.isArray(lista) ? lista : [];
  } catch {
    return [];
  }
}

function escribirDiario(lista) {
  localStorage.setItem(CLAVE_DIARIO, JSON.stringify(lista));
  pintarDiario();
}

function registrarInfusion(id) {
  const diario = leerDiario();
  diario.push({
    id: 'i' + Date.now().toString(36) + Math.random().toString(36).slice(2, 6),
    hierba: id,
    fecha: new Date().toISOString()
  });
  escribirDiario(diario);
}

function quitarEntrada(idEntrada) {
  escribirDiario(leerDiario().filter((entrada) => entrada.id !== idEntrada));
}

function fechaLegible(iso) {
  const fecha = new Date(iso);
  if (Number.isNaN(fecha.getTime())) return '';
  try {
    return fecha.toLocaleString('es-MX', {
      day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit'
    });
  } catch {
    return fecha.toLocaleString();
  }
}

function infusionesUltimosDias(diario, dias) {
  const limite = Date.now() - dias * 86400000;
  return diario.filter((entrada) => new Date(entrada.fecha).getTime() >= limite).length;
}

function hierbaMasPreparada(diario) {
  if (!diario.length) return null;
  const cuenta = {};
  diario.forEach((entrada) => {
    cuenta[entrada.hierba] = (cuenta[entrada.hierba] || 0) + 1;
  });
  return Object.keys(cuenta).sort((a, b) => cuenta[b] - cuenta[a])[0];
}

function pintarDiario() {
  const diario = leerDiario();
  const recientes = diario.slice().reverse().slice(0, 10);

  listaDiario.replaceChildren(...recientes.map((entrada) => {
    const item = document.createElement('li');

    const nombre = document.createElement('span');
    nombre.className = 'nombre';
    nombre.textContent = nombreDeHierba(entrada.hierba);

    const cuando = document.createElement('span');
    cuando.className = 'cuando';
    cuando.textContent = fechaLegible(entrada.fecha);

    const quitar = document.createElement('button');
    quitar.type = 'button';
    quitar.className = 'boton boton--mini';
    quitar.textContent = 'Quitar';
    quitar.addEventListener('click', () => quitarEntrada(entrada.id));

    item.append(nombre, cuando, quitar);
    return item;
  }));

  vacioDiario.style.display = diario.length ? 'none' : 'block';

  /* Resumen del diario */
  if (!diario.length) {
    resumenDiario.textContent = 'Todavía no has preparado ninguna infusión.';
  } else {
    const favorita = hierbaMasPreparada(diario);
    resumenDiario.textContent =
      'Total: ' + diario.length + (diario.length === 1 ? ' infusión' : ' infusiones')
      + ' · Últimos 7 días: ' + infusionesUltimosDias(diario, 7)
      + ' · La más preparada: ' + nombreDeHierba(favorita);
  }

  /* Contadores y marcas en las fichas */
  contador.textContent = String(diario.length);
  contadorPie.textContent = String(diario.length);

  const cuentaPorHierba = {};
  diario.forEach((entrada) => {
    cuentaPorHierba[entrada.hierba] = (cuentaPorHierba[entrada.hierba] || 0) + 1;
  });
  fichas.forEach((ficha) => {
    const boton = ficha.querySelector('[data-preparada]');
    if (!boton) return;
    const total = cuentaPorHierba[ficha.dataset.id] || 0;
    boton.textContent = total ? '☕ Preparé esta · ' + total : '☕ Preparé esta';
  });
}

document.getElementById('btnReiniciarDiario').addEventListener('click', () => {
  if (!leerDiario().length) return;
  if (confirm('¿Reiniciar tu diario de infusiones? Se borrarán todas las entradas.')) {
    escribirDiario([]);
  }
});

/* ================= COMENTARIOS Y RECOMENDACIONES ======================== */
/* Apartado donde el usuario deja su mensaje: recomienda un té, dice si está
   muy bueno y de qué le ayudó personalmente. Se guarda en localStorage y
   permite actualizar ( modificar ), eliminar y cancelar la edición.         */

const CLAVE_COMENTARIOS = 'hierba_lite_comentarios';

const formComentario = document.getElementById('formComentario');
const campoComentarioId = document.getElementById('comentarioId');
const campoComNombre = document.getElementById('comNombre');
const campoComTe = document.getElementById('comTe');
const campoComTexto = document.getElementById('comTexto');
const botonGuardarComentario = document.getElementById('btnGuardarComentario');
const botonCancelarComentario = document.getElementById('btnCancelarComentario');
const mensajeComentario = document.getElementById('msgComentario');
const listaComentarios = document.getElementById('listaComentarios');
const vacioComentarios = document.getElementById('vacioComentarios');

let editandoComentarioId = null;

function leerComentarios() {
  try {
    const lista = JSON.parse(localStorage.getItem(CLAVE_COMENTARIOS));
    return Array.isArray(lista) ? lista : [];
  } catch {
    return [];
  }
}

function guardarComentarios(lista) {
  try {
    localStorage.setItem(CLAVE_COMENTARIOS, JSON.stringify(lista));
    return true;
  } catch (error) {
    console.warn('[Herbalife] No se pudo guardar el comentario:', error);
    return false;
  }
}

function mensajeFormularioComentario(texto, tipo) {
  mensajeComentario.className = 'formulario-te__mensaje'
    + (tipo ? ' formulario-te__mensaje--' + tipo : '');
  mensajeComentario.textContent = texto;
}

function resetFormComentario(texto, tipo) {
  formComentario.reset();
  campoComentarioId.value = '';
  editandoComentarioId = null;
  botonGuardarComentario.textContent = '➕ Publicar comentario';
  botonCancelarComentario.hidden = true;
  mensajeFormularioComentario(texto || '', tipo || '');
  document.querySelectorAll('.comentario--editando')
    .forEach((tarjeta) => tarjeta.classList.remove('comentario--editando'));
}

function crearTarjetaComentario(comentario) {
  const tarjeta = document.createElement('article');
  tarjeta.className = 'comentario';
  tarjeta.dataset.id = comentario.id;

  const cabecera = document.createElement('header');
  cabecera.className = 'comentario__cabecera';

  const nombre = document.createElement('span');
  nombre.className = 'comentario__nombre';
  nombre.textContent = comentario.nombre;
  cabecera.appendChild(nombre);

  if (comentario.te) {
    const te = document.createElement('span');
    te.className = 'comentario__te';
    te.textContent = 'Recomienda: ' + comentario.te;
    cabecera.appendChild(te);
  }

  const fecha = document.createElement('time');
  fecha.className = 'comentario__fecha';
  fecha.dateTime = comentario.fecha || '';
  fecha.textContent = fechaLegible(comentario.fecha);
  cabecera.appendChild(fecha);

  const texto = document.createElement('p');
  texto.className = 'comentario__texto';
  texto.textContent = comentario.texto;

  const acciones = document.createElement('div');
  acciones.className = 'comentario__acciones';

  const editar = document.createElement('button');
  editar.type = 'button';
  editar.className = 'boton boton--mini boton--editar';
  editar.textContent = '✏️ Actualizar';
  editar.addEventListener('click', () => iniciarEdicionComentario(comentario.id));

  const eliminar = document.createElement('button');
  eliminar.type = 'button';
  eliminar.className = 'boton boton--mini boton--borrar';
  eliminar.textContent = '🗑️ Eliminar';
  eliminar.addEventListener('click', () => eliminarComentario(comentario.id));

  acciones.append(editar, eliminar);

  tarjeta.append(cabecera, texto, acciones);
  return tarjeta;
}

function pintarComentarios() {
  const comentarios = leerComentarios();
  listaComentarios.replaceChildren(
    ...comentarios.slice().reverse().map(crearTarjetaComentario)
  );
  vacioComentarios.style.display = comentarios.length ? 'none' : 'block';
}

function iniciarEdicionComentario(id) {
  const comentario = leerComentarios().find((item) => item.id === id);
  if (!comentario) {
    avisoFlotante('Ese comentario ya no existe.', 'err');
    return;
  }

  resetFormComentario();
  editandoComentarioId = id;
  campoComentarioId.value = id;
  campoComNombre.value = comentario.nombre;
  campoComTe.value = comentario.te || '';
  campoComTexto.value = comentario.texto;

  botonGuardarComentario.textContent = '💾 Guardar cambios';
  botonCancelarComentario.hidden = false;
  mensajeFormularioComentario(
    `Editando tu comentario: cambia lo que quieras y pulsa "Guardar cambios".`, 'info');

  const tarjeta = listaComentarios.querySelector(`.comentario[data-id="${id}"]`);
  if (tarjeta) tarjeta.classList.add('comentario--editando');

  document.getElementById('comentarios').scrollIntoView({ behavior: 'smooth', block: 'start' });
  setTimeout(() => campoComNombre.focus({ preventScroll: true }), 450);
  avisoFlotante('Modo edición: tu comentario.', 'info');
}

function eliminarComentario(id) {
  const lista = leerComentarios();
  const comentario = lista.find((item) => item.id === id);
  if (!comentario) return;

  if (!confirm('¿Eliminar este comentario? Se borrará definitivamente.')) return;

  guardarComentarios(lista.filter((item) => item.id !== id));
  pintarComentarios();

  if (editandoComentarioId === id) {
    resetFormComentario();
    mensajeFormularioComentario('Edición cancelada: el comentario ya no existe.', 'info');
  }

  avisar('Comentario eliminado', `${comentario.nombre} quitó su comentario.`, 'info');
}

formComentario.addEventListener('submit', (evento) => {
  evento.preventDefault();

  const nombre = campoComNombre.value.trim();
  const texto = campoComTexto.value.trim();

  if (!nombre) {
    mensajeFormularioComentario('Escribe tu nombre para publicar el comentario.', 'error');
    campoComNombre.focus();
    avisoFlotante('Falta tu nombre.', 'err');
    return;
  }
  if (!texto) {
    mensajeFormularioComentario(
      'Escribe tu comentario: recomienda un té o cuéntanos de qué te ayudó.', 'error');
    campoComTexto.focus();
    avisoFlotante('Falta el texto del comentario.', 'err');
    return;
  }

  const datos = {
    nombre,
    te: campoComTe.value.trim(),
    texto
  };

  const lista = leerComentarios();
  const esEdicion = Boolean(editandoComentarioId);

  if (esEdicion) {
    const posicion = lista.findIndex((item) => item.id === editandoComentarioId);
    if (posicion === -1) {
      mensajeFormularioComentario('No se encontró el comentario a actualizar.', 'error');
      avisoFlotante('No se pudo actualizar el comentario.', 'err');
      return;
    }
    lista[posicion] = Object.assign({}, lista[posicion], datos, {
      editado: new Date().toISOString()
    });
    if (!guardarComentarios(lista)) {
      mensajeFormularioComentario(
        'El navegador no permitió guardar (localStorage bloqueado o lleno).', 'error');
      avisoFlotante('No se pudieron guardar los cambios.', 'err');
      return;
    }
    pintarComentarios();
    resetFormComentario('✅ Comentario actualizado correctamente.', 'ok');
    avisar('Comentario actualizado', `El comentario de «${nombre}» quedó guardado en tu navegador.`);
    return;
  }

  const nuevo = Object.assign({
    id: 'c' + Date.now().toString(36) + Math.random().toString(36).slice(2, 6)
  }, datos, {
    fecha: new Date().toISOString()
  });
  lista.push(nuevo);
  if (!guardarComentarios(lista)) {
    mensajeFormularioComentario(
      'El navegador no permitió guardar (localStorage bloqueado o lleno).', 'error');
    avisoFlotante('No se pudo publicar el comentario.', 'err');
    return;
  }

  pintarComentarios();
  resetFormComentario('✅ Comentario publicado. ¡Gracias por tu recomendación!', 'ok');
  avisar('Comentario publicado',
    `«${nombre}» recomendó ${nuevo.te ? '«' + nuevo.te + '»' : 'un té'}.`);
});

botonCancelarComentario.addEventListener('click', () => {
  resetFormComentario('Edición cancelada: no se hicieron cambios.', 'info');
  avisoFlotante('Edición cancelada.', 'info');
});

document.getElementById('btnLimpiarComentarios').addEventListener('click', () => {
  if (!leerComentarios().length) return;
  if (confirm('¿Borrar todos los comentarios? No se pueden recuperar después.')) {
    guardarComentarios([]);
    pintarComentarios();
    resetFormComentario();
    avisoFlotante('Todos los comentarios se borraron.', 'info');
  }
});

/* ========================= INSTALAR APP (PWA) =========================== */

let eventoInstalacion = null;

const botonInstalar = document.getElementById('btnInstalar');
const avisoInstalar = document.getElementById('avisoInstalar');

/* El navegador lanza 'beforeinstallprompt' cuando la PWA ya es instalable:
   se guarda el evento y aparece el botón "Instalar app" para lanzarlo
   cuando el usuario quiera. */
window.addEventListener('beforeinstallprompt', (evento) => {
  evento.preventDefault();        // evita el cuadro automático del navegador
  eventoInstalacion = evento;     // se guarda para usarlo después
  botonInstalar.hidden = false;   // aparece el botón "Instalar app"
  console.log('[Herbalife] PWA instalable: botón "Instalar app" listo');
});

botonInstalar.addEventListener('click', async () => {
  if (!eventoInstalacion) return;
  eventoInstalacion.prompt();                      // muestra el diálogo de instalación
  const { outcome } = await eventoInstalacion.userChoice;
  console.log('[Herbalife] Instalación:', outcome);
  eventoInstalacion = null;
  botonInstalar.hidden = true;
});

/* Una vez instalada, se oculta el botón y se agradece */
window.addEventListener('appinstalled', () => {
  eventoInstalacion = null;
  botonInstalar.hidden = true;
  avisoInstalar.hidden = false;
  console.log('[Herbalife] App instalada correctamente');
});

/* ========================= SERVICE WORKER ============================== */

if ('serviceWorker' in navigator) {
  window.addEventListener('load', () => {
    navigator.serviceWorker.register('./sw.js')
      .then(() => {
        console.log('[Herbalife] Service Worker listo (guía en caché)');
        navigator.serviceWorker.getRegistration()
          .then((registro) => registro && registro.update())
          .catch(() => {});
      })
      .catch((error) => console.warn('[Herbalife] Service Worker no disponible:', error));
  });
}

/* ================ TUS TÉS: FORMULARIO, EDICIÓN Y AVISOS ================ */

const formTe = document.getElementById('formTe');
const campoTeId = document.getElementById('teId');
const campoTeNombre = document.getElementById('teNombre');
const campoTeAlias = document.getElementById('teAlias');
const campoTeMinutos = document.getElementById('teMinutos');
const campoTePropiedad = document.getElementById('tePropiedad');
const campoTeEmoji = document.getElementById('teEmoji');
const campoTeBeneficios = document.getElementById('teBeneficios');
const campoTePreparacion = document.getElementById('tePreparacion');
const botonGuardarTe = document.getElementById('btnGuardarTe');
const botonCancelarTe = document.getElementById('btnCancelarTe');
const mensajeTe = document.getElementById('msgTe');

let editandoTeId = null;

/* ---------- FOTO DEL TÉ: elemento físico (cámara del dispositivo) ------- */

const campoFoto = document.getElementById('teFoto');
const fotoVista = document.getElementById('fotoTeVista');
const botonTomarFoto = document.getElementById('btnTomarFoto');
const botonQuitarFoto = document.getElementById('btnQuitarFoto');

function pintarFotoTe(url) {
  const hay = Boolean(url);
  if (campoFoto) campoFoto.value = hay ? url : '';
  if (fotoVista) {
    fotoVista.hidden = !hay;
    if (hay) fotoVista.src = url;
    else fotoVista.removeAttribute('src');
  }
  if (botonQuitarFoto) botonQuitarFoto.hidden = !hay;
  if (botonTomarFoto) botonTomarFoto.textContent = hay ? '📷 Cambiar la foto' : '📷 Tomar foto con la cámara';
}

function recibirFoto(url) {
  if (!url) return;
  pintarFotoTe(url);
  mensajeFormulario('📷 Foto lista: pulsa “Guardar té” para conservarla en la ficha.', 'info');
  const panel = document.getElementById('nuevo-te');
  if (panel) panel.scrollIntoView({ behavior: 'smooth', block: 'start' });
  avisoFlotante('Foto tomada con la cámara.', 'ok');
}

/* Si no existe la cámara (escritorio sin webcam o permiso), se usa el
   selector de archivos del propio dispositivo y se comprime la imagen.   */
function comprimirImagen(dataUrl, alTerminar) {
  const imagen = new Image();
  imagen.onload = function () {
    const maxAncho = 720;
    let ancho = imagen.width;
    let alto = imagen.height;
    if (ancho > maxAncho) {
      alto = Math.round(alto * (maxAncho / ancho));
      ancho = maxAncho;
    }
    const lienzo = document.createElement('canvas');
    lienzo.width = ancho;
    lienzo.height = alto;
    lienzo.getContext('2d').drawImage(imagen, 0, 0, ancho, alto);
    try { alTerminar(lienzo.toDataURL('image/jpeg', 0.62)); }
    catch (error) { alTerminar(null); }
  };
  imagen.onerror = function () { alTerminar(null); };
  imagen.src = dataUrl;
}

function abrirSelectorFoto() {
  const input = document.createElement('input');
  input.type = 'file';
  input.accept = 'image/*';
  input.setAttribute('capture', 'environment');
  input.addEventListener('change', function () {
    const archivo = input.files && input.files[0];
    if (!archivo) return;
    const lector = new FileReader();
    lector.onload = function () { comprimirImagen(String(lector.result), recibirFoto); };
    lector.readAsDataURL(archivo);
    input.remove();
  });
  document.body.appendChild(input);
  input.click();
}

if (botonTomarFoto) {
  botonTomarFoto.addEventListener('click', function () {
    if (window.HierbaCamara && navigator.mediaDevices) {
      window.HierbaCamara.abrir(function (url) { if (url) recibirFoto(url); });
    } else {
      abrirSelectorFoto();
    }
  });
}

if (botonQuitarFoto) {
  botonQuitarFoto.addEventListener('click', function () {
    pintarFotoTe('');
    avisoFlotante('Foto quitada del té.', 'info');
  });
}

/* La tarjeta "📷 Mi dispositivo" entrega aquí la foto que se tomó */
window.addEventListener('hierba:foto', function (evento) {
  if (evento.detail && evento.detail.url) recibirFoto(evento.detail.url);
});

/* Control del temporizador inclinando el dispositivo (acelerómetro) */
window.addEventListener('hierba:temporizador', function (evento) {
  const accion = evento.detail && evento.detail.accion;
  if (!accion || !botonEmpezar) return;
  if (accion === 'empezar' && !temporizador.corriendo && temporizador.restante > 0) {
    botonEmpezar.click();
  } else if (accion === 'pausar' && temporizador.corriendo) {
    botonEmpezar.click();
  }
});

function mensajeFormulario(texto, tipo) {
  mensajeTe.className = 'formulario-te__mensaje'
    + (tipo ? ' formulario-te__mensaje--' + tipo : '');
  mensajeTe.textContent = texto;
}

function resetFormTe() {
  formTe.reset();
  campoTeId.value = '';
  editandoTeId = null;
  botonGuardarTe.textContent = '➕ Guardar té';
  botonCancelarTe.hidden = true;
  pintarFotoTe('');
}

/* ---------- Avisos: flotantes en pantalla + notificación del navegador ---------- */

function avisoFlotante(texto, tipo) {
  const contenedor = document.getElementById('contenedorAvisos');
  if (!contenedor) return;
  const caja = document.createElement('div');
  caja.className = 'aviso aviso--' + (tipo || 'ok');
  const ico = tipo === 'err' ? '⚠️' : tipo === 'info' ? 'ℹ️' : '✅';
  caja.innerHTML = '<span class="aviso__ico">' + ico + '</span> ' + escaparHTML(texto);
  contenedor.appendChild(caja);
  setTimeout(() => caja.classList.add('aviso--sale'), 3200);
  setTimeout(() => caja.remove(), 3700);
}

function avisar(titulo, cuerpo, tipo) {
  avisoFlotante(titulo + ': ' + cuerpo, tipo || 'ok');
  mostrarNotificacion(titulo, cuerpo, tipo);
}

/* Notificación del NAVEGADOR: se pide al service worker para que también
   aparezca con la app abierta en segundo plano o instalada.              */
function mostrarNotificacion(titulo, cuerpo, tipo) {
  if (!('Notification' in window)) return;
  if (Notification.permission !== 'granted') return;

  const opciones = {
    body: cuerpo,
    icon: './icons/icon-192.png',
    badge: './icons/favicon.png',
    lang: 'es-MX',
    tag: 'hierba-lite-' + (tipo || 'aviso'),
    renotify: true,
    timestamp: Date.now(),
    data: { url: './index.html' }
  };

  const disparar = (registro) => {
    if (registro && typeof registro.showNotification === 'function') {
      return registro.showNotification(titulo, opciones);
    }
    try { new Notification(titulo, opciones); } catch (error) {
      console.warn('[Herbalife] No se pudo mostrar la notificación:', error);
    }
  };

  if ('serviceWorker' in navigator) {
    navigator.serviceWorker.getRegistration()
      .then(disparar)
      .catch(() => disparar(null));
  } else {
    disparar(null);
  }
}

async function pedirAvisos() {
  if (!('Notification' in window)) {
    avisoFlotante('Este navegador no admite notificaciones.', 'err');
    return;
  }
  if (Notification.permission === 'granted') {
    mostrarNotificacion('Avisos de Herbalife', '¡Ya están activados! Verás un aviso al terminar cada infusión.');
    avisoFlotante('Los avisos ya están activados.', 'ok');
    return;
  }
  const permiso = await Notification.requestPermission();
  if (permiso === 'granted') {
    mostrarNotificacion('Avisos activados', 'Recibirás un aviso al guardar un té y cuando la infusión esté lista.');
    avisoFlotante('¡Avisos activados! Recibirás un aviso al guardar cada té y al terminar el temporizador.', 'ok');
  } else {
    avisoFlotante('No se concedió el permiso: verás los avisos solo dentro de la página.', 'err');
  }
}

/* ---------- Contador de hierbas (portada) ---------- */

function actualizarContadorHierbas() {
  const total = rejilla ? rejilla.querySelectorAll('.ficha').length : 0;
  const enPortada = document.getElementById('contadorHierbas');
  const enPromo = document.getElementById('contadorHierbasPromo');
  if (enPortada) enPortada.textContent = String(total);
  if (enPromo) enPromo.textContent = String(total);
}

/* ---------- Guardar (agregar o editar) ---------- */

formTe.addEventListener('submit', (evento) => {
  evento.preventDefault();

  const nombre = campoTeNombre.value.trim();
  if (!nombre) {
    mensajeFormulario('Escribe el nombre del té para poder guardarlo.', 'error');
    campoTeNombre.focus();
    avisoFlotante('Falta el nombre del té.', 'err');
    return;
  }

  const minutos = Math.min(30, Math.max(1, Number(campoTeMinutos.value) || 5));
  const datos = {
    nombre,
    alias: campoTeAlias.value.trim(),
    minutos,
    propiedad: campoTePropiedad.value,
    emoji: emojiDeTe(nombre, campoTeEmoji.value),
    beneficios: campoTeBeneficios.value.trim(),
    preparacion: campoTePreparacion.value.trim(),
    foto: campoFoto ? campoFoto.value : ''
  };

  const lista = leerTusTees();
  const esEdicion = Boolean(editandoTeId);

  if (esEdicion) {
    const posicion = lista.findIndex((te) => te.id === editandoTeId);
    if (posicion === -1) {
      mensajeFormulario('No se encontró el té a editar.', 'error');
      avisoFlotante('No se pudo editar el té.', 'err');
      return;
    }
    lista[posicion] = Object.assign({}, lista[posicion], datos, {
      editado: new Date().toISOString()
    });
    if (!guardarTusTees(lista)) {
      mensajeFormulario('El navegador no permitió guardar (localStorage bloqueado o lleno).', 'error');
      avisoFlotante('No se pudieron guardar los cambios.', 'err');
      return;
    }
    registrarHierbaPropia(lista[posicion]);
    actualizarFichaDOM(lista[posicion]);
    filtrarHierbas();
    actualizarContadorHierbas();
    resetFormTe();
    mensajeFormulario('✅ Cambios guardados correctamente.', 'ok');
    avisar('Té actualizado', `«${nombre}» se editó y quedó guardado en tu navegador.`);
    return;
  }

  const nuevo = Object.assign({ id: idDeTe(nombre) }, datos, {
    creado: new Date().toISOString()
  });
  lista.push(nuevo);
  if (!guardarTusTees(lista)) {
    mensajeFormulario('El navegador no permitió guardar (localStorage bloqueado o lleno).', 'error');
    avisoFlotante('No se pudo guardar el té.', 'err');
    return;
  }

  registrarHierbaPropia(nuevo);
  const ficha = crearFichaTe(nuevo);
  rejilla.appendChild(ficha);
  fichas.push(ficha);
  conectarFichaPropia(ficha, nuevo.id);
  filtrarHierbas();
  actualizarContadorHierbas();
  resetFormTe();
  mensajeFormulario('✅ Té guardado en tu navegador. Ya aparece en “Hierbas del mes”.', 'ok');
  avisar('Té agregado', `«${nombre}» se agregó a tu lista y quedó guardado.`);
});

/* ---------- Editar y eliminar desde las fichas (delegación de eventos) ---------- */

function iniciarEdicionTe(id) {
  const te = leerTusTees().find((item) => item.id === id);
  if (!te) {
    avisoFlotante('Ese té ya no está en tu lista.', 'err');
    return;
  }

  editandoTeId = id;
  campoTeId.value = id;
  campoTeNombre.value = te.nombre;
  campoTeAlias.value = te.alias || '';
  campoTeMinutos.value = te.minutos || 5;
  campoTePropiedad.value = te.propiedad || '';
  campoTeEmoji.value = te.emoji || '';
  campoTeBeneficios.value = te.beneficios || '';
  campoTePreparacion.value = te.preparacion || '';
  pintarFotoTe(te.foto || '');

  botonGuardarTe.textContent = '💾 Guardar cambios';
  botonCancelarTe.hidden = false;
  mensajeFormulario(`Editando «${te.nombre}»: cambia lo que quieras y pulsa “Guardar cambios”.`, 'info');

  document.getElementById('nuevo-te').scrollIntoView({ behavior: 'smooth', block: 'start' });
  setTimeout(() => campoTeNombre.focus({ preventScroll: true }), 450);
  avisoFlotante(`Modo edición: «${te.nombre}».`, 'info');
}

function eliminarTe(id) {
  const lista = leerTusTees();
  const te = lista.find((item) => item.id === id);
  if (!te) return;

  if (!confirm(`¿Eliminar «${te.nombre}» de tus tés?`)) return;

  guardarTusTees(lista.filter((item) => item.id !== id));

  /* Limpieza en las funciones que ya existían */
  if (mezcla.includes(id)) alternarMezcla(id);
  const diario = leerDiario();
  if (diario.some((entrada) => entrada.hierba === id)) {
    escribirDiario(diario.filter((entrada) => entrada.hierba !== id));
  }

  const ficha = fichas.find((item) => item.dataset.id === id);
  if (ficha) {
    fichas.splice(fichas.indexOf(ficha), 1);
    ficha.remove();
  }
  delete HIERBAS[id];

  filtrarHierbas();
  pintarMezcla();
  pintarDiario();
  actualizarContadorHierbas();

  if (editandoTeId === id) {
    resetFormTe();
    mensajeFormulario('', '');
  }

  avisar('Té eliminado', `«${te.nombre}» se quitó de tu lista.`, 'info');
}

rejilla.addEventListener('click', (evento) => {
  const boton = evento.target.closest('button');
  if (!boton) return;
  const ficha = boton.closest('.ficha');
  if (!ficha) return;

  if (boton.hasAttribute('data-editar')) iniciarEdicionTe(ficha.dataset.id);
  if (boton.hasAttribute('data-eliminar')) eliminarTe(ficha.dataset.id);
});

botonCancelarTe.addEventListener('click', () => {
  resetFormTe();
  mensajeFormulario('Edición cancelada: no se hicieron cambios.', 'info');
  avisoFlotante('Edición cancelada.', 'info');
});

document.getElementById('btnAvisos').addEventListener('click', pedirAvisos);

/* ============================== INICIO ================================= */

filtrarHierbas();
pintarMezcla();
pintarDiario();
pintarComentarios();
cargarTemporizador('manzanilla');
actualizarContadorHierbas();
