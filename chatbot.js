// ============================================================
// Asistente de preguntas frecuentes de MegaPizza (SIN IA, 100 % gratis).
// - Botones de respuesta rápida + caja de texto con detección de palabras clave.
// - Los precios, tamaños, cascos y extras se leen de la base de datos
//   (backend/faq.php), así que siempre están actualizados.
// - Lo que no sabe, lo deriva al teléfono / WhatsApp del negocio.
// ============================================================
(function () {
    'use strict';

    const BASE = (typeof API_URL !== 'undefined' ? API_URL : 'backend/');
    const TEL = '927 919 921';
    const LINKS_CONTACTO = [
        { t: '💬 WhatsApp', u: 'https://wa.me/51927919921' },
        { t: 'Facebook', u: 'https://www.facebook.com/pizzeriamegapizz' },
        { t: 'Instagram', u: 'https://www.instagram.com/_megapizzeria_/' },
        { t: 'TikTok', u: 'https://www.tiktok.com/@megapizzeria' }
    ];
    const MENU_PRINCIPAL = [
        ['🍕 Ver menú y precios', 'menu'], ['🕒 Horarios', 'horarios'], ['💳 Formas de pago', 'pagos'],
        ['🧀 Personalizar mi pizza', 'personalizar'], ['🛒 ¿Cómo hago un pedido?', 'pedido'],
        ['📦 Seguir mi pedido', 'seguimiento'], ['🛵 Delivery', 'delivery'], ['📞 Contacto', 'contacto']
    ];

    // ---------- Datos (menú real desde la base de datos) ----------
    let datos = null, cargando = null;
    function cargarDatos() {
        if (datos) return Promise.resolve(datos);
        if (cargando) return cargando;
        cargando = fetch(BASE + 'faq.php', { credentials: 'include' })
            .then(r => { if (!r.ok) throw new Error('http'); return r.json(); })
            .then(d => { datos = d; return d; })
            .catch(() => { cargando = null; return null; });
        return cargando;
    }

    // ---------- Utilidades ----------
    const soles = n => 'S/ ' + Number(n).toFixed(2);
    function norm(s) {
        return String(s).toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '')
            .replace(/[^a-z0-9 ]/g, ' ').replace(/\s+/g, ' ').trim();
    }
    function precios(item) {
        if (!item.precios || !item.precios.length) return 'consultar precio';
        if (item.precios.length === 1 && !item.precios[0].opcion) return soles(item.precios[0].precio);
        return item.precios.map(p => (p.opcion ? p.opcion + ' ' : '') + soles(p.precio)).join(' · ');
    }
    const fmtTel = n => { const d = String(n).replace(/\D/g, ''); return d.length === 9 ? d.replace(/(\d{3})(\d{3})(\d{3})/, '$1 $2 $3') : n; };
    const sinMenu = () => 'En este momento no puedo leer el menú. Llámanos o escríbenos al ' + TEL + ' y te ayudamos.';

    // ---------- Respuestas ----------
    // Cada una devuelve { texto, chips?, links? }
    function chipsCat(excepto) {
        const c = (datos ? datos.menu : []).filter(m => m.categoria !== excepto).map(m => [m.titulo, 'cat:' + m.categoria]);
        return c.concat([['⬅ Menú principal', 'inicio']]);
    }
    const R = {
        inicio: () => ({ texto: '¿Qué te gustaría saber? Elige una opción o escríbeme tu pregunta 👇', chips: MENU_PRINCIPAL }),

        menu: () => datos
            ? { texto: 'Tenemos pizzas, pastas, promociones y bebidas. ¿Qué categoría quieres ver?', chips: chipsCat(null) }
            : { texto: sinMenu(), chips: MENU_PRINCIPAL },

        categoria: cat => {
            const c = datos && datos.menu.find(m => m.categoria === cat);
            if (!c) return { texto: sinMenu(), chips: MENU_PRINCIPAL };
            let t = c.titulo.toUpperCase() + '\n' + c.items.map(i => '• ' + i.nombre + ': ' + precios(i)).join('\n');
            if (c.items.some(i => i.tipo === 'pizza')) t += '\n\nTodas las pizzas se pueden personalizar con casco e ingredientes extra.';
            return { texto: t, chips: chipsCat(cat) };
        },

        producto: lista => {
            const t = lista.map(i => '• ' + i.nombre + ': ' + precios(i)).join('\n');
            const hayPizza = lista.some(i => i.tipo === 'pizza');
            return {
                texto: t + (hayPizza ? '\n\nPuedes añadirle casco relleno e ingredientes extra al pedirla.' : ''),
                chips: (hayPizza ? [['🧀 Personalizar mi pizza', 'personalizar']] : []).concat([['🍕 Ver menú', 'menu'], ['⬅ Menú principal', 'inicio']])
            };
        },

        horarios: () => {
            const h = datos ? datos.horarios : [
                { dias: 'Lunes a jueves', texto: '10:00 AM a 1:00 PM y 3:00 PM a 10:00 PM' }, { dias: 'Viernes', texto: '10:00 AM a 1:00 PM y 3:00 PM a 11:00 PM' },
                { dias: 'Sábado', texto: '12:00 PM a 2:00 PM y 4:00 PM a 11:00 PM' }, { dias: 'Domingo', texto: 'Cerrado' }];
            return {
                texto: 'HORARIOS DE ATENCIÓN\n' + h.map(x => '• ' + x.dias + ': ' + x.texto).join('\n') + (datos ? '\n\n' + datos.estado.mensaje : ''),
                chips: [['🛒 ¿Cómo hago un pedido?', 'pedido'], ['⬅ Menú principal', 'inicio']]
            };
        },

        pagos: () => ({
            texto: 'FORMAS DE PAGO\n• Tarjeta y Yape: pagas en línea al finalizar tu pedido en la web.\n• Plin: envías el pago al ' +
                fmtTel(datos ? datos.plin : '927919921') + ' e ingresas el número de operación en la web; nosotros confirmamos tu pago.\n• Efectivo.',
            chips: [['🛒 ¿Cómo hago un pedido?', 'pedido'], ['⬅ Menú principal', 'inicio']]
        }),

        personalizar: () => {
            if (!datos) return { texto: sinMenu(), chips: MENU_PRINCIPAL };
            const ca = datos.cascos.map(c => '• ' + c.nombre + (c.extra > 0 ? ' (+' + soles(c.extra) + ')' : ' (sin costo)')).join('\n');
            const ex = datos.extras.map(e => e.nombre + ' (+' + soles(e.extra) + ')').join(', ');
            return {
                texto: 'ARMA TU PIZZA A TU GUSTO\nCascos (borde):\n' + ca + '\n\nIngredientes extra:\n' + ex +
                    '\n\nAl elegir una pizza en la web podrás escoger tamaño, casco e ingredientes extra antes de agregarla al carrito.',
                chips: chipsCat(null).slice(0, 2).concat([['🛒 ¿Cómo hago un pedido?', 'pedido'], ['⬅ Menú principal', 'inicio']])
            };
        },

        pedido: () => ({
            texto: 'CÓMO HACER TU PEDIDO\n1. Elige tu pizza, pasta, promoción o bebida en la web.\n2. Selecciona el tamaño y personalízala (casco y extras).\n' +
                '3. Agrégala al carrito y revisa tu pedido.\n4. Inicia sesión o crea tu cuenta (nombre, correo, dirección y celular).\n' +
                '5. Elige tu forma de pago y confirma. Te avisaremos por WhatsApp.',
            chips: [['💳 Formas de pago', 'pagos'], ['📦 Seguir mi pedido', 'seguimiento'], ['⬅ Menú principal', 'inicio']]
        }),

        seguimiento: () => ({
            texto: 'SIGUE TU PEDIDO\nInicia sesión y abre "Mis Pedidos" (el ícono del recibo en la barra superior). Ahí verás en qué etapa está:\n' +
                'Recibido → En preparación → En camino → Entregado.\nTambién te avisamos por WhatsApp cuando cambia de estado.\n\n' +
                'Si tienes un problema con tu pedido, llámanos al ' + TEL + '.',
            chips: [['🧾 Abrir Mis Pedidos', 'accion:pedidos'], ['⬅ Menú principal', 'inicio']]
        }),

        cuenta: () => ({
            texto: 'TU CUENTA\n• Para registrarte: toca "Ingresar" y elige la opción de registro. Pedimos nombre, correo, dirección de envío y celular.\n' +
                '• Si olvidaste tu contraseña: "Ingresar" → "¿Olvidaste tu contraseña?". Te enviamos un código de 6 dígitos por WhatsApp al celular registrado.',
            chips: [['🛒 ¿Cómo hago un pedido?', 'pedido'], ['⬅ Menú principal', 'inicio']]
        }),

        delivery: () => ({
            texto: 'Sí, llevamos tu pedido a domicilio: al registrarte indicas tu dirección de envío y puedes seguir el reparto en "Mis Pedidos".\n' +
                'Para consultar el costo de envío, las zonas de reparto y los tiempos de entrega, llámanos o escríbenos al ' + TEL + '.',
            links: [LINKS_CONTACTO[0]],
            chips: [['📦 Seguir mi pedido', 'seguimiento'], ['⬅ Menú principal', 'inicio']]
        }),

        contacto: (intro) => ({
            texto: (intro ? intro + '\n\n' : '') + '📞 Pedidos y consultas: ' + TEL + ' (llamadas y WhatsApp)\n☎ Fijo: ' + (datos ? datos.contacto.fijo : '(01) 505-1111') +
                '\n\nTambién estamos en redes sociales:',
            links: LINKS_CONTACTO,
            chips: [['🕒 Horarios', 'horarios'], ['⬅ Menú principal', 'inicio']]
        }),

        saludo: () => ({ texto: '¡Hola! Soy Mega, el asistente de MegaPizza 🍕 ¿En qué te puedo ayudar?', chips: MENU_PRINCIPAL }),
        gracias: () => ({ texto: '¡Con gusto! Si necesitas algo más, aquí estoy 🍕', chips: MENU_PRINCIPAL }),
        desconocido: () => ({
            texto: 'No estoy seguro de haber entendido 😅. Prueba con una de estas opciones, o llámanos al ' + TEL + ' para ayudarte personalmente.',
            chips: MENU_PRINCIPAL
        })
    };

    // ---------- Detección de intención por palabras clave ----------
    const INTENCIONES = [   // el orden es la prioridad en caso de empate
        ['delivery', ['delivery', 'envio', 'envios', 'domicilio', 'reparto', 'repartidor', 'zona', 'zonas']],
        ['seguimiento', ['seguir', 'sigo', 'ver mi pedido', 'revisar', 'estado', 'seguimiento', 'rastrear', 'rastreo', 'demora', 'demoran', 'tarda', 'tardan', 'llega', 'llegara', 'mis pedidos', 'donde esta mi pedido', 'en camino']],
        ['cuenta', ['cuenta', 'registrar', 'registro', 'registrarme', 'contrasena', 'clave', 'olvide', 'recuperar', 'iniciar sesion', 'usuario']],
        ['pedido', ['pedido', 'pedir', 'ordenar', 'comprar', 'como pido', 'carrito', 'compra']],
        ['pagos', ['pago', 'pagar', 'pagos', 'yape', 'plin', 'tarjeta', 'efectivo', 'visa', 'mastercard', 'transferencia']],
        ['horarios', ['horario', 'horarios', 'hora', 'horas', 'abierto', 'abiertos', 'abren', 'abre', 'cierran', 'cierra', 'atienden', 'atencion', 'domingo', 'sabado', 'feriado']],
        ['personalizar', ['personalizar', 'personalizada', 'extra', 'extras', 'casco', 'cascos', 'borde', 'relleno', 'ingrediente', 'ingredientes', 'armar', 'arma']],
        ['cat:clasicas', ['clasica', 'clasicas']],
        ['cat:especiales', ['especial', 'especiales']],
        ['cat:pastas', ['pasta', 'pastas', 'tallarines', 'fideos']],
        ['cat:promociones', ['promo', 'promos', 'promocion', 'promociones', 'oferta', 'ofertas', 'combo', 'combos', 'descuento']],
        ['cat:bebidas', ['bebida', 'bebidas', 'gaseosa', 'gaseosas', 'refresco', 'tomar', 'sed']],
        ['menu', ['menu', 'carta', 'precio', 'precios', 'cuesta', 'cuestan', 'cuanto', 'costo', 'vale', 'tamano', 'tamanos', 'pizza', 'pizzas', 'sabores', 'productos']],
        ['humano', ['queja', 'reclamo', 'reclamos', 'problema', 'asesor', 'persona', 'humano', 'hablar', 'atencion al cliente']],
        ['contacto', ['telefono', 'celular', 'llamar', 'llamada', 'whatsapp', 'contacto', 'numero', 'direccion', 'ubicacion', 'donde estan', 'local', 'tienda', 'facebook', 'instagram', 'tiktok', 'redes']],
        ['saludo', ['hola', 'holi', 'buenas', 'buenos dias', 'buenas tardes', 'buenas noches', 'hey', 'saludos']],
        ['gracias', ['gracias', 'ok', 'listo', 'perfecto', 'chau', 'adios', 'genial']]
    ];
    const PALABRAS_GENERICAS = ['pizza', 'pizzas', 'promo', 'promocion', 'personal', 'mediana', 'familiar', 'precio', 'precios', 'cuanto', 'cuesta', 'cuestan', 'extra', 'combo'];

    function buscarProductos(textoNorm) {
        if (!datos) return [];
        const T = ' ' + textoNorm + ' ', palabras = textoNorm.split(' ');
        const todos = [];
        datos.menu.forEach(c => c.items.forEach(i => todos.push({ i, n: norm(i.nombre) })));
        let exactos = todos.filter(x => x.n.length >= 4 && T.includes(' ' + x.n + ' '));
        exactos = exactos.filter(a => !exactos.some(b => b !== a && b.n.includes(a.n)));   // se queda con el nombre más largo
        if (exactos.length) {   // incluye variantes: "hawaiana" -> también "Hawaiana Chicken"
            const extra = todos.filter(x => !exactos.includes(x) && exactos.some(e => x.n.startsWith(e.n + ' ')));
            return exactos.concat(extra).map(x => x.i).slice(0, 4);
        }
        const parciales = todos.filter(x => x.n.split(' ').some(w => w.length >= 5 && !PALABRAS_GENERICAS.includes(w) && palabras.includes(w)));
        return parciales.map(x => x.i).slice(0, 4);
    }

    function responder(texto) {
        const t = norm(texto);
        if (!t) return R.desconocido();
        const prod = buscarProductos(t);
        if (prod.length) return R.producto(prod);
        const T = ' ' + t + ' ';
        let mejor = null, max = 0;
        INTENCIONES.forEach(([id, kws]) => {
            const puntos = kws.filter(k => T.includes(' ' + k + ' ')).length;
            if (puntos > max) { max = puntos; mejor = id; }
        });
        if (!mejor) return R.desconocido();
        if (mejor.startsWith('cat:')) return R.categoria(mejor.slice(4));
        if (mejor === 'humano') return R.contacto('Para reclamos o ayuda personalizada, comunícate directamente con nosotros:');
        return R[mejor]();
    }

    function ejecutar(id) {
        if (id.startsWith('cat:')) return R.categoria(id.slice(4));
        if (id === 'accion:pedidos') {
            if (typeof openOrdersModal === 'function') openOrdersModal();
            else window.location.href = 'index.html';   // en horarios.html: lleva a la tienda
            return null;
        }
        return (R[id] || R.inicio)();
    }

    // ---------- Interfaz ----------
    const btn = document.createElement('button');
    btn.id = 'mp-bot-btn'; btn.type = 'button';
    btn.setAttribute('aria-label', 'Abrir asistente de ayuda');
    btn.innerHTML = '<i class="fas fa-comment-dots"></i>';

    const tip = document.createElement('div');
    tip.id = 'mp-bot-tip'; tip.textContent = '¿Tienes dudas? Pregúntame 🍕';

    const panel = document.createElement('div');
    panel.id = 'mp-bot'; panel.setAttribute('role', 'dialog'); panel.setAttribute('aria-label', 'Asistente de MegaPizza');
    panel.innerHTML =
        '<div class="mp-bot-head"><div class="mp-avatar"><i class="fas fa-pizza-slice"></i></div>' +
        '<div class="mp-titulo"><strong>Mega</strong><small>Asistente de MegaPizza</small></div>' +
        '<button type="button" id="mp-bot-cerrar" aria-label="Cerrar">&times;</button></div>' +
        '<div class="mp-bot-msgs" id="mp-bot-msgs" aria-live="polite"></div>' +
        '<div class="mp-bot-chips" id="mp-bot-chips"></div>' +
        '<form class="mp-bot-form" id="mp-bot-form" autocomplete="off">' +
        '<input type="text" id="mp-bot-input" maxlength="200" placeholder="Escribe tu pregunta..." aria-label="Tu pregunta">' +
        '<button type="submit" aria-label="Enviar"><i class="fas fa-paper-plane"></i></button></form>' +
        '<div class="mp-bot-nota">Respuestas automáticas con el menú actual. Para otras consultas llama al ' + TEL + '.</div>';
    document.body.append(btn, tip, panel);

    const $msgs = panel.querySelector('#mp-bot-msgs'), $chips = panel.querySelector('#mp-bot-chips');
    const $form = panel.querySelector('#mp-bot-form'), $input = panel.querySelector('#mp-bot-input');
    let ocupado = false, iniciado = false;

    function burbuja(texto, clase, links) {
        const d = document.createElement('div');
        d.className = 'mp-msg ' + clase;
        d.textContent = texto;
        if (links && links.length) {
            const box = document.createElement('div'); box.className = 'mp-links';
            links.forEach(l => { const a = document.createElement('a'); a.href = l.u; a.target = '_blank'; a.rel = 'noopener noreferrer'; a.textContent = l.t; box.appendChild(a); });
            d.appendChild(box);
        }
        $msgs.appendChild(d); $msgs.scrollTop = $msgs.scrollHeight;
        return d;
    }
    function pintarChips(lista) {
        $chips.innerHTML = '';
        (lista || []).forEach(([label, id]) => {
            const b = document.createElement('button'); b.type = 'button'; b.textContent = label;
            b.addEventListener('click', () => enviar(label, id));
            $chips.appendChild(b);
        });
    }
    function escribiendo(on) {
        const prev = $msgs.querySelector('.mp-typing-wrap'); if (prev) prev.remove();
        if (!on) return;
        const w = document.createElement('div'); w.className = 'mp-msg bot mp-typing-wrap';
        w.innerHTML = '<span class="mp-typing"><span></span><span></span><span></span></span>';
        $msgs.appendChild(w); $msgs.scrollTop = $msgs.scrollHeight;
    }

    // id = acción de un botón; si no hay id, es texto libre y se interpreta
    async function enviar(texto, id) {
        texto = (texto || '').trim();
        if (!texto || ocupado) return;
        ocupado = true; $input.value = '';
        burbuja(texto, 'user'); pintarChips([]); escribiendo(true);
        await cargarDatos();
        await new Promise(r => setTimeout(r, 350));
        escribiendo(false);
        const r = id ? ejecutar(id) : responder(texto);
        if (r) { burbuja(r.texto, 'bot', r.links); pintarChips(r.chips); }
        else pintarChips(MENU_PRINCIPAL);
        ocupado = false;
    }

    async function iniciar() {
        if (iniciado) return; iniciado = true;
        escribiendo(true);
        await cargarDatos();
        escribiendo(false);
        burbuja('¡Hola! Soy Mega, el asistente de MegaPizza 🍕' + (datos ? '\n' + datos.estado.mensaje : '') + '\n\nPuedo ayudarte con el menú, precios, horarios, pagos y cómo hacer tu pedido.', 'bot');
        pintarChips(MENU_PRINCIPAL);
    }

    function abrir(si) {
        panel.classList.toggle('abierto', si);
        tip.classList.remove('visible');
        btn.setAttribute('aria-label', si ? 'Cerrar asistente de ayuda' : 'Abrir asistente de ayuda');
        btn.innerHTML = si ? '<i class="fas fa-times"></i>' : '<i class="fas fa-comment-dots"></i>';
        if (si) { iniciar(); setTimeout(() => $input.focus(), 50); }
    }
    btn.addEventListener('click', () => abrir(!panel.classList.contains('abierto')));
    tip.addEventListener('click', () => abrir(true));
    panel.querySelector('#mp-bot-cerrar').addEventListener('click', () => abrir(false));
    document.addEventListener('keydown', e => { if (e.key === 'Escape') abrir(false); });
    $form.addEventListener('submit', e => { e.preventDefault(); enviar($input.value); });

    // Globo "¿Tienes dudas?" una sola vez por sesión
    try {
        if (!sessionStorage.getItem('mp_bot_tip')) {
            sessionStorage.setItem('mp_bot_tip', '1');
            setTimeout(() => { if (!panel.classList.contains('abierto')) tip.classList.add('visible'); }, 3500);
            setTimeout(() => tip.classList.remove('visible'), 11000);
        }
    } catch (e) { /* sin sessionStorage: no se muestra el globo */ }
})();
