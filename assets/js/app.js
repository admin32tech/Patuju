/**
 * PATUJU POS — Motor Principal de Caja
 * Maneja: catálogo, carrito, ventas, historial
 */

// Sesión invalidada en el servidor (usuario desactivado, eliminado o expirado):
// cualquier 401 de los endpoints manda al login en vez de dejar la vista en un estado falso.
(() => {
    const fetchOriginal = window.fetch.bind(window);
    window.fetch = async (...args) => {
        const res = await fetchOriginal(...args);
        if (res.status === 401) window.location.href = 'login.php';
        return res;
    };
})();

const App = (() => {
    // ── Estado ────────────────────────────────
    let carrito = [];
    let productos = [];
    let categoriaActiva = 'todas';

    // ── DOM refs ──────────────────────────────
    const $ = (sel) => document.querySelector(sel);
    const $$ = (sel) => document.querySelectorAll(sel);

    // ── Seguridad: Escapar HTML para prevenir XSS ──
    function escapeHtml(str) {
        if (str == null) return '';
        return String(str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    // Iconos SVG del sprite local
    const svgIcon = (name) => `<svg class="icon" aria-hidden="true" focusable="false"><use href="assets/img/icons.svg#${name}"></use></svg>`;

    const IMAGENES_CATALOGO = {
        1: 'saltena_grande.png',
        2: 'saltena_grande_especial.png',
        3: 'saltena_pequena.png',
        4: 'saltena_pequena_especial.png',
        5: 'saltena_reventadita.png',
        6: 'soda_pequena.png',
        7: 'soda_cola_personal.png',
        8: 'soda_cola_1l.png',
        9: 'soda_cola_2l.png',
        10: 'soda_cola_3l.png',
        11: 'jugo_del_valle_2l.png',
        12: 'jugo_del_valle_3l.png',
        13: 'soda_la_cabana_2l.png',
        14: 'agua_mineral.png',
        15: 'jugo_guineo.png',
        16: 'refresco_papaya.png'
    };
    const IMG_VER = '20261212';

    function resolverImagen(p) {
        const raw = (p.imagen || '').trim();
        const file = (!raw || raw === 'default.png') ? (IMAGENES_CATALOGO[parseInt(p.id, 10)] || 'default.png') : raw;
        return `${escapeHtml(file)}?v=${IMG_VER}`;
    }

    // ── Init ──────────────────────────────────
    // Se ha movido más abajo en el archivo para consolidar lógicas de turno.

    // ── Reloj en tiempo real ──────────────────
    function actualizarReloj() {
        const el = $('#clock');
        if (el) {
            const now = new Date();
            el.textContent = now.toLocaleTimeString('es-BO', {
                hour: '2-digit', minute: '2-digit', second: '2-digit'
            });
        }
    }

    // ── Cargar productos desde API ────────────
    async function cargarProductos() {
        try {
            const res = await fetch('ajax/productos.php');
            const data = await res.json();
            if (data.success) {
                productos = data.data;
                renderCatalogo();
                renderFiltros();
            }
        } catch (err) {
            toast('Error al cargar productos', 'error');
        }
    }

    // ── Render: Filtros de categoría ──────────
    function renderFiltros() {
        const container = $('#cat-filters');
        if (!container) return;

        let html = `<button class="cat-filter__btn active" data-cat="todas">Todas</button>`;
        productos.forEach(cat => {
            html += `<button class="cat-filter__btn" data-cat="${escapeHtml(cat.id)}">${escapeHtml(cat.nombre)}</button>`;
        });
        container.innerHTML = html;

        container.addEventListener('click', (e) => {
            const btn = e.target.closest('.cat-filter__btn');
            if (!btn) return;
            $$('.cat-filter__btn').forEach(b => b.classList.remove('active'));
            btn.classList.add('active');
            categoriaActiva = btn.dataset.cat;
            renderCatalogo();
        });
    }

    // ── Render: Catálogo de productos ─────────
    function renderCatalogo() {
        const container = $('#catalogo-productos');
        if (!container) return;

        const filtered = categoriaActiva === 'todas'
            ? productos
            : productos.filter(c => c.id == categoriaActiva);

        let html = '';
        filtered.forEach(cat => {
            html += `
                <div class="categoria-section">
                    <h3 class="categoria-section__title">${escapeHtml(cat.nombre)}</h3>
                    <div class="productos-grid">
                        ${cat.productos.map(p => {
                            const stock = parseInt(p.cantidad_disponible);
                            const alerta = parseInt(p.alerta_minima);
                            const stockAgotado = stock <= 0;
                            const stockBajo = !stockAgotado && stock <= alerta;

                            let stockHtml = '';
                            if (stockAgotado) {
                                stockHtml = `<div style="position:absolute;top:5px;right:5px;background:var(--color-danger);color:#fff;padding:0.2rem 0.5rem;border-radius:4px;font-size:0.75rem;font-weight:bold;">Agotado</div>`;
                            } else if (stockBajo) {
                                stockHtml = `<div style="position:absolute;top:5px;right:5px;background:var(--color-warning);color:#fff;padding:0.2rem 0.5rem;border-radius:4px;font-size:0.75rem;font-weight:bold;">Stock: ${stock}</div>`;
                            } else {
                                stockHtml = `<div style="position:absolute;top:5px;right:5px;background:rgba(0,0,0,0.6);color:#fff;padding:0.2rem 0.5rem;border-radius:4px;font-size:0.75rem;">Stock: ${stock}</div>`;
                            }

                            return `
                            <div class="producto-card ${stockAgotado ? 'agotado' : ''}" data-id="${p.id}" data-nombre="${escapeHtml(p.nombre)}" data-precio="${p.precio}" data-stock="${stock}">
                                ${stockHtml}
                                <img class="producto-card__img"
                                     src="assets/img/${resolverImagen(p)}"
                                     alt="${escapeHtml(p.nombre)}"
                                     loading="lazy"
                                     onerror="this.onerror=null;this.src='assets/img/default.png'"
                                     ${stockAgotado ? 'style="opacity:0.4;filter:grayscale(1);"' : ''}>
                                <div class="producto-card__body">
                                    <div class="producto-card__nombre">${escapeHtml(p.nombre)}</div>
                                    <div class="producto-card__precio">${parseFloat(p.precio).toFixed(2)}</div>
                                    <div class="producto-card__action">
                                        <input type="number" class="producto-card__qty" id="qty-${p.id}" value="1" min="1" max="${stock}" inputmode="numeric" ${stockAgotado ? 'disabled' : ''}>
                                        <button class="producto-card__btn-add" aria-label="Agregar ${escapeHtml(p.nombre)}" onclick="App.agregarMultiplesAlCarrito(${p.id})" ${stockAgotado ? 'disabled' : ''}><svg class="icon" aria-hidden="true" focusable="false"><use href="assets/img/icons.svg#plus"></use></svg></button>
                                    </div>
                                </div>
                            </div>
                            `;
                        }).join('')}
                    </div>
                </div>
            `;
        });
        container.innerHTML = html;
    }

    // ── Agregar al carrito ────────────────────
    function agregarAlCarrito(el) {
        const id = parseInt(el.dataset.id);
        const nombre = el.dataset.nombre;
        const precio = parseFloat(el.dataset.precio);

        // Animación visual
        el.classList.remove('added');
        void el.offsetWidth; // reflow
        el.classList.add('added');

        const existente = carrito.find(item => item.id === id);
        if (existente) {
            existente.cantidad++;
        } else {
            carrito.push({ id, nombre, precio, cantidad: 1 });
        }

        renderCarrito();
    }

    // ── Agregar múltiples al carrito ──────────
    function agregarMultiplesAlCarrito(id) {
        const qtyInput = $('#qty-' + id);
        const qty = parseInt(qtyInput.value) || 1;
        if (qty <= 0) return;

        let p = null;
        for (let cat of productos) {
            let found = cat.productos.find(prod => prod.id == id);
            if (found) { p = found; break; }
        }
        if (!p) return;

        qtyInput.value = 1; // reset visual

        const el = qtyInput.closest('.producto-card');
        el.classList.remove('added');
        void el.offsetWidth;
        el.classList.add('added');

        const existente = carrito.find(item => item.id === id);
        if (existente) {
            existente.cantidad += qty;
        } else {
            carrito.push({ id, nombre: p.nombre, precio: parseFloat(p.precio), cantidad: qty });
        }

        renderCarrito();
    }

    // ── Render: Carrito / Caja ────────────────
    function renderCarrito() {
        const container = $('#caja-items');
        const totalEl = $('#caja-total');
        const badgeEl = $('#caja-badge');
        const totalMobileEl = $('#caja-total-mobile');
        const badgeMobileEl = $('#caja-badge-mobile');
        const btnCobrar = $('#btn-cobrar');
        const btnCobrarPrint = $('#btn-cobrar-imprimir');
        const btnVaciar = $('#btn-vaciar-carrito');

        if (!container) return;

        if (carrito.length === 0) {
            container.innerHTML = `
                <div class="caja__empty">
                    <span class="caja__empty-icon"><svg class="icon" aria-hidden="true" focusable="false"><use href="assets/img/icons.svg#cart"></use></svg></span>
                    <span>Toca un producto para agregarlo</span>
                </div>
            `;
            totalEl.textContent = '0.00';
            badgeEl.textContent = '0';
            if (totalMobileEl) totalMobileEl.textContent = 'Bs. 0.00';
            if (badgeMobileEl) badgeMobileEl.textContent = '0';
            if (btnCobrar) btnCobrar.disabled = true;
            if (btnCobrarPrint) btnCobrarPrint.disabled = true;
            if (btnVaciar) btnVaciar.style.display = 'none';
            return;
        }
        if (btnVaciar) btnVaciar.style.display = 'inline-flex';

        let total = 0;
        let totalItems = 0;

        let html = '';
        carrito.forEach((item, index) => {
            const subtotal = item.precio * item.cantidad;
            total += subtotal;
            totalItems += item.cantidad;

            html += `
                <div class="cart-item">
                    <div class="cart-item__info">
                        <div class="cart-item__nombre">${escapeHtml(item.nombre)}</div>
                        <div class="cart-item__precio">Bs. ${item.precio.toFixed(2)} c/u</div>
                    </div>
                    <div class="cart-item__controls">
                        <button class="cart-item__btn" aria-label="Quitar una unidad" onclick="App.cambiarCantidad(${index}, -1)"><svg class="icon" aria-hidden="true" focusable="false"><use href="assets/img/icons.svg#minus"></use></svg></button>
                        <span class="cart-item__qty">${item.cantidad}</span>
                        <button class="cart-item__btn" onclick="App.cambiarCantidad(${index}, 1)">+</button>
                        <span class="cart-item__subtotal">Bs. ${subtotal.toFixed(2)}</span>
                        <button class="cart-item__btn cart-item__btn--remove" aria-label="Eliminar del carrito" onclick="App.eliminarItem(${index})"><svg class="icon" aria-hidden="true" focusable="false"><use href="assets/img/icons.svg#x"></use></svg></button>
                    </div>
                </div>
            `;
        });

        container.innerHTML = html;
        totalEl.textContent = total.toFixed(2);
        badgeEl.textContent = totalItems;
        if (totalMobileEl) totalMobileEl.textContent = 'Bs. ' + total.toFixed(2);
        if (badgeMobileEl) badgeMobileEl.textContent = totalItems;
        if (btnCobrar) btnCobrar.disabled = false;
        if (btnCobrarPrint) btnCobrarPrint.disabled = false;
    }

    // ── Modificar cantidad ────────────────────
    // BUG-03 FIX: Valida el límite de stock disponible antes de incrementar
    function cambiarCantidad(index, delta) {
        if (delta > 0) {
            const item = carrito[index];
            let stockDisponible = Infinity;
            for (const cat of productos) {
                const prod = cat.productos.find(p => p.id == item.id);
                if (prod) {
                    stockDisponible = parseInt(prod.cantidad_disponible, 10) || 0;
                    break;
                }
            }
            if (item.cantidad >= stockDisponible) {
                toast(`Stock máximo disponible: ${stockDisponible} u.`, 'error');
                return;
            }
        }
        carrito[index].cantidad += delta;
        if (carrito[index].cantidad <= 0) {
            carrito.splice(index, 1);
        }
        renderCarrito();
    }

    // ── Eliminar item ─────────────────────────
    function eliminarItem(index) {
        carrito.splice(index, 1);
        renderCarrito();
    }

    // ── Turnos de Caja (Fase 2) ───────────────────────────────
    let turnoActual = null;

    async function checkTurnoAbierto() {
        try {
            const res = await fetch('ajax/turno_caja.php');
            const data = await res.json();
            // Historial queda deshabilitado mientras no haya turno abierto
            // (su modal quedaría oculto detrás de Apertura de Caja)
            const btnHistorial = $('#btn-historial');
            if (data.success && data.turno) {
                turnoActual = data.turno;
                document.body.classList.remove('turno-bloqueado');
                if (btnHistorial) btnHistorial.disabled = false;
                const btn = $('#btn-turno');
                if(btn) btn.innerHTML = svgIcon('clock') + ' Turno (Abierto)';
            } else {
                turnoActual = null;
                const modal = $('#modal-abrir-turno');
                if(modal) {
                    modal.classList.add('active');
                    document.body.classList.add('turno-bloqueado');
                    if (btnHistorial) btnHistorial.disabled = true;
                }
            }
        } catch (e) {
            console.error(e);
        }
    }

    async function abrirTurno() {
        const input = $('#turno-monto-apertura');
        const res = await fetch('ajax/turno_caja.php', {
            method: 'POST', headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ accion: 'abrir', monto_apertura: input.value || 0 })
        });
        const data = await res.json();
        if (data.success) {
            toast('Turno abierto correctamente');
            $('#modal-abrir-turno').classList.remove('active');
            checkTurnoAbierto();
        } else {
            toast(data.error, 'error');
        }
    }

    async function abrirModalGestionTurno() {
        if (!turnoActual) return toast('Debes abrir un turno primero', 'error');

        // Obtenemos el Corte X para hacérselo fácil al cajero
        const res = await fetch('ajax/turno_caja.php', {
            method: 'POST', headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ accion: 'corte_x' })
        });
        const data = await res.json();
        if (data.success) {
            $('#turno-info').innerHTML = `
                <div style="background:var(--color-surface-2);padding:1rem;border-radius:6px;">
                    <strong>Resumen Rápido:</strong><br>
                    Fondo inicial: Bs. ${data.monto_apertura.toFixed(2)}<br>
                    Ventas del turno: Bs. ${data.ventas_sistema.toFixed(2)} (${data.num_ventas} ventas)<br>
                    Egresos: Bs. ${data.egresos.toFixed(2)}<br>
                    <strong style="color:var(--color-success);font-size:1.15rem;display:block;margin-top:0.5rem;">
                        Efectivo esperado: Bs. ${data.efectivo_esperado.toFixed(2)}
                    </strong>
                    <span style="color:var(--color-text-dim);font-size:0.8rem;">*Sugerencia: Usa este monto si tu caja cuadra perfecto.</span>
                </div>
            `;
            // PRE-LLENAR para que cerrar la caja sea solo darle a "Aceptar"
            $('#cierre-monto').value = data.efectivo_esperado.toFixed(2);
            $('#egreso-monto').value = '';
            $('#egreso-motivo').value = '';
            $('#modal-gestion-turno').classList.add('active');
        }
    }

    async function registrarEgreso() {
        const monto = $('#egreso-monto').value;
        const motivo = $('#egreso-motivo').value;
        if (!monto || !motivo) return toast('Ingresa monto y motivo', 'error');

        const res = await fetch('ajax/turno_caja.php', {
            method: 'POST', headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ accion: 'egreso', monto, motivo })
        });
        const data = await res.json();
        if (data.success) {
            toast(data.message);
            abrirModalGestionTurno(); // Recargar para actualizar el Corte X
        } else {
            toast(data.error, 'error');
        }
    }

    async function cerrarTurno() {
        const monto = $('#cierre-monto').value;
        if (monto === '') return toast('Ingresa el monto contado', 'error');

        if (!confirm('¿Estás seguro de cerrar el turno de caja definitivamente?')) return;

        const res = await fetch('ajax/turno_caja.php', {
            method: 'POST', headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ accion: 'cerrar', monto_cierre: monto })
        });
        const data = await res.json();
        if (data.success) {
            let msg = `Turno Cerrado. Diferencia: Bs. ${data.diferencia.toFixed(2)}`;
            if (data.diferencia === 0) msg = 'Turno Cuadrado Perfecto!';
            alert(msg);
            window.location.reload(); // Recargar para forzar apertura de nuevo turno
        } else {
            toast(data.error, 'error');
        }
    }

    function cerrarModalGestionTurno() {
        $('#modal-gestion-turno').classList.remove('active');
    }

    // ── Proceso de Cobro (Fase 2) ─────────────────────────────
    let imprimirPendiente = false;
    let montoRapidoIniciado = false;

    function vaciarCarrito() {
        if (carrito.length === 0) return;
        carrito = [];
        renderCarrito();
    }

    function registrarVenta(imprimir = false) {
        if (carrito.length === 0) return;
        if (!turnoActual) return toast('Debes abrir un turno primero', 'error');

        imprimirPendiente = imprimir;
        montoRapidoIniciado = false;
        const total = parseFloat($('#caja-total').textContent);
        $('#cobro-total-label').textContent = total.toFixed(2);

        // Reset modal a efectivo por defecto
        const radioEf = document.querySelector('input[name="metodo_pago"][value="efectivo"]');
        if (radioEf) radioEf.checked = true;
        seleccionarMetodoPago('efectivo');

        // Pre-llenar exacto para cobro rápido
        const recibidoInput = $('#cobro-recibido');
        if (recibidoInput) {
            recibidoInput.value = total.toFixed(2);
        }
        calcularVuelto();

        $('#modal-cobro').classList.add('active');
        setCarritoAbierto(false);
        if (recibidoInput) {
            setTimeout(() => recibidoInput.focus(), 100);
        }
    }

    function togglePagoEfectivo(show) {
        const details = $('#cobro-efectivo-details');
        if (details) {
            details.style.display = show ? 'block' : 'none';
        }
    }

    function seleccionarMetodoPago(metodo) {
        const esEfectivo = metodo === 'efectivo';
        togglePagoEfectivo(esEfectivo);

        const qrDetails = $('#cobro-qr-details');
        if (qrDetails) {
            qrDetails.style.display = metodo === 'qr' ? 'block' : 'none';
        }

        const lblEf = $('#label-metodo-efectivo');
        const lblQr = $('#label-metodo-qr');
        if (lblEf) {
            lblEf.style.borderColor = esEfectivo ? 'var(--color-primary)' : 'transparent';
            lblEf.style.fontWeight = esEfectivo ? '600' : 'normal';
        }
        if (lblQr) {
            lblQr.style.borderColor = metodo === 'qr' ? 'var(--color-primary)' : 'transparent';
            lblQr.style.fontWeight = metodo === 'qr' ? '600' : 'normal';
        }

        if (metodo === 'qr') {
            generarQR();
        }
    }

    function aplicarMontoRapido(valor) {
        const recibidoInput = $('#cobro-recibido');
        if (!recibidoInput) return;

        if (valor === 'exacto') {
            const total = parseFloat($('#caja-total').textContent) || 0;
            recibidoInput.value = total.toFixed(2);
            montoRapidoIniciado = false;
        } else {
            const actual = montoRapidoIniciado ? (parseFloat(recibidoInput.value) || 0) : 0;
            recibidoInput.value = (actual + valor).toFixed(2);
            montoRapidoIniciado = true;
        }
        calcularVuelto();
    }

    function generarQR() {
        const container = $('#cobro-qr-canvas');
        if (!container) return;

        const total = (parseFloat($('#caja-total').textContent) || 0).toFixed(2);
        const sucursal = document.body.dataset.sucursalNombre || 'Principal';
        const ref = 'PATUJU-' + Date.now().toString().slice(-6);
        const payload = `PATUJU|SUC:${sucursal}|MONTO:${total}|REF:${ref}`;

        const montoEl = $('#cobro-qr-monto');
        if (montoEl) montoEl.textContent = 'Bs. ' + total;

        const refEl = $('#cobro-qr-ref');
        if (refEl) refEl.textContent = 'Ref: ' + ref;

        container.innerHTML = '';
        if (typeof QRCode === 'undefined') {
            container.innerHTML = '<span style="color:#dc2626;font-size:0.85rem;">No se pudo cargar el generador QR.</span>';
            return;
        }

        new QRCode(container, {
            text: payload,
            width: 180,
            height: 180,
            colorDark: '#000000',
            colorLight: '#ffffff',
            correctLevel: QRCode.CorrectLevel.M
        });
    }

    function calcularVuelto() {
        const total = parseFloat($('#caja-total').textContent) || 0;
        const recibido = parseFloat($('#cobro-recibido').value) || 0;
        const cambioEl = $('#cobro-cambio');
        if (cambioEl) {
            const cambio = recibido - total;
            cambioEl.textContent = 'Bs. ' + (cambio >= 0 ? cambio.toFixed(2) : '0.00');
            cambioEl.style.color = cambio >= 0 ? 'var(--color-success)' : 'var(--color-danger)';
        }
    }

    function cerrarModalCobro() {
        $('#modal-cobro').classList.remove('active');
    }

    async function procesarVentaConfirmada() {
        const btn = $('#btn-confirmar-cobro');
        btn.disabled = true;
        btn.textContent = 'Procesando...';

        const total = parseFloat($('#caja-total').textContent) || 0;
        const metodo = document.querySelector('input[name="metodo_pago"]:checked').value;
        let recibido = null;
        let cambio = null;

        if (metodo === 'efectivo') {
            recibido = parseFloat($('#cobro-recibido').value) || 0;
            if (recibido < total) {
                toast('El monto recibido es menor al total', 'error');
                btn.disabled = false;
                btn.textContent = 'Confirmar y Registrar Venta';
                return;
            }
            cambio = recibido - total;
        }

        const sucursalId = parseInt(document.body.dataset.sucursalId) || 1;
        const sucursalNombre = document.body.dataset.sucursalNombre || 'Principal';

        try {
            const res = await fetch('ajax/registrar_venta.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    items: carrito,
                    sucursal_id: sucursalId,
                    metodo_pago: metodo,
                    monto_recibido: recibido,
                    cambio: cambio
                })
            });
            const data = await res.json();

            if (data.success) {
                toast(data.mensaje, 'success');

                if (imprimirPendiente) {
                    imprimirTicket(data.venta_id || '001', carrito, total, sucursalNombre, metodo, recibido, cambio);
                }

                carrito = [];
                renderCarrito();
                cargarTotalDia();
                cerrarModalCobro();
                setCarritoAbierto(false);
                cargarProductos(); // Recargar para actualizar stock en UI
            } else {
                toast((data.error || 'Error al registrar'), 'error');
            }
        } catch (err) {
            toast('Error de conexión', 'error');
        } finally {
            btn.disabled = false;
            btn.textContent = 'Confirmar y Registrar Venta';
        }
    }

    // ── Init ──────────────────────────────────
    function init() {
        checkTurnoAbierto();
        cargarProductos();
        actualizarReloj();
        setInterval(actualizarReloj, 1000);
        setInterval(cargarTotalDia, 60000);
        cargarTotalDia();

        // Event: cerrar modal
        document.addEventListener('click', (e) => {
            if (e.target.classList.contains('modal-overlay')) {
                // No permitir cerrar el modal de abrir turno haciendo clic fuera
                if (e.target.id === 'modal-abrir-turno') return;
                cerrarModal();
                cerrarModalCobro();
                cerrarModalGestionTurno();
            }
        });

        // Hoja inferior del carrito (móvil)
        const toggleCarritoBtn = $('#btn-toggle-carrito');
        if (toggleCarritoBtn) {
            toggleCarritoBtn.addEventListener('click', toggleCarrito);
        }
        const cajaBackdrop = $('#caja-backdrop');
        if (cajaBackdrop) {
            cajaBackdrop.addEventListener('click', () => setCarritoAbierto(false));
        }

        // Tecla ESC y Enter en modal cobro
        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape') {
                if ($('#modal-abrir-turno').classList.contains('active')) return;
                setCarritoAbierto(false);
                cerrarModal();
                cerrarModalCobro();
                cerrarModalGestionTurno();
            } else if (e.key === 'Enter' && $('#modal-cobro').classList.contains('active')) {
                const btn = $('#btn-confirmar-cobro');
                if (btn && !btn.disabled) {
                    e.preventDefault();
                    procesarVentaConfirmada();
                }
            }
        });
    }

    // ── Generar e Imprimir Ticket ─────────────
    function imprimirTicket(ventaId, items, total, sucursalNombre, metodo = 'efectivo', recibido = 0, cambio = 0) {
        const ticketEl = $('#ticket-print');
        if (!ticketEl) return;

        const fecha = new Date().toLocaleString('es-BO', {
            day: '2-digit', month: '2-digit', year: 'numeric',
            hour: '2-digit', minute: '2-digit'
        });

        let filasHtml = items.map(item => `
            <tr>
                <td style="text-align:center;">${item.cantidad}</td>
                <td>${escapeHtml(item.nombre)}</td>
                <td style="text-align:right;">${(item.precio * item.cantidad).toFixed(2)}</td>
            </tr>
        `).join('');

        let pagoHtml = `<span>PAGO (${metodo.toUpperCase()}):</span><span>Bs. ${total.toFixed(2)}</span>`;
        if (metodo === 'efectivo') {
            pagoHtml = `
                <span>RECIBIDO:</span><span>Bs. ${recibido.toFixed(2)}</span><br>
                <span>CAMBIO:</span><span>Bs. ${cambio.toFixed(2)}</span>
            `;
        }

        ticketEl.innerHTML = `
            <div class="ticket">
                <div class="ticket__header">
                    <h2 class="ticket__title">PATUJU POS</h2>
                    <p class="ticket__sub">Salteñería & Tradición</p>
                    <p class="ticket__info">Sucursal: <strong>${escapeHtml(sucursalNombre)}</strong></p>
                    <p class="ticket__info">Ticket #: <strong>${ventaId}</strong> | ${fecha}</p>
                </div>
                <div class="ticket__divider">--------------------------------</div>
                <table class="ticket__table">
                    <thead>
                        <tr>
                            <th style="width:15%;text-align:center;">CNT</th>
                            <th style="text-align:left;">CONCEPTO</th>
                            <th style="width:25%;text-align:right;">SUBT</th>
                        </tr>
                    </thead>
                    <tbody>
                        ${filasHtml}
                    </tbody>
                </table>
                <div class="ticket__divider">--------------------------------</div>
                <div class="ticket__total">
                    <span>TOTAL:</span>
                    <span>Bs. ${total.toFixed(2)}</span>
                </div>
                <div class="ticket__divider">--------------------------------</div>
                <div class="ticket__total" style="font-size:0.9rem; margin-top:5px;">
                    ${pagoHtml}
                </div>
                <div class="ticket__divider">--------------------------------</div>
                <div class="ticket__footer">
                    <p>¡Gracias por su preferencia!</p>
                    <p>*** Recibo sin valor fiscal ***</p>
                </div>
            </div>
        `;

        window.print();
    }

    // Sucursal de la caja activa. La caja no la envía: el backend usa la de su sesión,
    // que sigue vigente aunque el admin la reasigne con la página abierta.
    // Admin y encargado sí indican la caja en la que están.
    function paramSucursal() {
        if (document.body.dataset.usuarioRol === 'caja') return '';
        return '&sucursal_id=' + encodeURIComponent(document.body.dataset.sucursalId || '');
    }

    const LIMITE_HISTORIAL = 200;

    // ── Cargar total del día ──────────────────
    async function cargarTotalDia() {
        try {
            const res = await fetch('ajax/historial.php?hoy=1' + paramSucursal());
            const data = await res.json();
            if (data.success) {
                const el = $('#total-dia');
                if (el) el.textContent = `Bs. ${data.total_dia} (${data.ventas_dia} ventas)`;
            }
        } catch (err) {
            // silencioso
        }
    }

    // ── Ver Historial ─────────────────────────
    let historialVentas = [];

    function reimprimirVenta(ventaId) {
        const v = historialVentas.find(item => Number(item.id) === Number(ventaId));
        if (!v) return toast('Venta no encontrada', 'error');

        const items = (v.detalle || []).map(d => ({
            nombre: d.producto_nombre,
            cantidad: Number(d.cantidad),
            precio: d.precio_unitario ? parseFloat(d.precio_unitario) : (parseFloat(d.subtotal || 0) / Math.max(1, Number(d.cantidad)))
        }));

        imprimirTicket(
            v.id,
            items,
            parseFloat(v.total),
            v.sucursal_nombre || document.body.dataset.sucursalNombre || 'Principal',
            v.metodo_pago || 'efectivo',
            parseFloat(v.monto_recibido || v.total),
            parseFloat(v.cambio || 0)
        );
    }

    async function anularVenta(ventaId) {
        if (!confirm(`¿Anular la venta #${ventaId}? Se devolverá el stock al inventario.`)) return;

        try {
            const res = await fetch('ajax/anular_venta.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ venta_id: ventaId })
            });
            const data = await res.json();
            if (data.success) {
                toast(data.mensaje || 'Venta anulada', 'success');
                verHistorial();
                cargarTotalDia();
                cargarProductos();
            } else {
                toast(data.error || 'No se pudo anular la venta', 'error');
            }
        } catch (err) {
            toast('Error de conexión al anular', 'error');
        }
    }

    async function verHistorial() {
        // Con el turno bloqueado el modal quedaría oculto tras Apertura de Caja
        if (document.body.classList.contains('turno-bloqueado')) {
            toast('Debes abrir un turno primero', 'error');
            return;
        }

        const overlay = $('#modal-overlay');
        const body = $('#modal-body');
        const title = $('#modal-title');

        // Historial del día: el encargado ve todas las cajas que tiene a cargo;
        // caja y admin, solo la caja activa. El backend limita a hoy a los no-admin.
        const esEncargado = document.body.dataset.usuarioRol === 'encargado';
        const filtroSucursal = esEncargado ? '' : paramSucursal();

        title.textContent = esEncargado ? 'Ventas de hoy — tus cajas' : 'Ventas de hoy';
        body.innerHTML = '<p style="color:var(--color-text-muted)">Cargando...</p>';
        overlay.classList.add('active');

        try {
            const res = await fetch(`ajax/historial.php?solo_hoy=1&limit=${LIMITE_HISTORIAL}` + filtroSucursal);
            const data = await res.json();

            if (!data.success) {
                body.innerHTML = `<p style="color:var(--color-danger);text-align:center;padding:2rem;">${escapeHtml(data.error || 'No se pudo cargar el historial')}</p>`;
            } else if (data.data.length > 0) {
                historialVentas = data.data;
                let html = data.data.length >= LIMITE_HISTORIAL
                    ? `<p style="color:var(--color-text-muted);font-size:0.85rem;margin-bottom:0.75rem;">Se muestran las últimas ${LIMITE_HISTORIAL} ventas de hoy.</p>`
                    : '';
                html += `
                    <table class="history-table">
                        <thead>
                            <tr>
                                <th>#</th>
                                <th>Fecha / Hora</th>
                                <th>Sucursal</th>
                                <th>Detalle</th>
                                <th>Total</th>
                                <th>Acciones</th>
                            </tr>
                        </thead>
                        <tbody>
                `;
                data.data.forEach(v => {
                    const detalle = v.detalle.map(d =>
                        `${d.cantidad}x ${escapeHtml(d.producto_nombre)}`
                    ).join(', ');

                    const fecha = new Date(v.fecha).toLocaleString('es-BO', {
                        day: '2-digit', month: '2-digit',
                        hour: '2-digit', minute: '2-digit'
                    });

                    html += `
                        <tr>
                            <td>${v.id}</td>
                            <td>${fecha}</td>
                            <td>${escapeHtml(v.sucursal_nombre || v.sucursal_id)}</td>
                            <td class="history-table__detalle">${detalle}</td>
                            <td class="history-table__total">Bs. ${v.total}</td>
                            <td style="white-space:nowrap;display:flex;gap:0.35rem;">
                                <button type="button" class="btn" onclick="App.reimprimirVenta(${v.id})" style="padding:0.25rem 0.5rem;font-size:0.78rem;" title="Reimprimir ticket">Reimprimir</button>
                                <button type="button" class="btn" onclick="App.anularVenta(${v.id})" style="padding:0.25rem 0.5rem;font-size:0.78rem;color:var(--color-danger);" title="Anular venta">Anular</button>
                            </td>
                        </tr>
                    `;
                });
                html += '</tbody></table>';
                body.innerHTML = html;
            } else {
                body.innerHTML = '<p style="color:var(--color-text-muted);text-align:center;padding:2rem;">Todavía no hay ventas hoy.</p>';
            }
        } catch (err) {
            body.innerHTML = '<p style="color:var(--color-danger)">Error al cargar historial</p>';
        }
    }

    // ── Hoja inferior del carrito ─────────────
    function setCarritoAbierto(abierto) {
        const caja = $('#caja');
        const btn = $('#btn-toggle-carrito');
        if (!caja) return;
        caja.classList.toggle('is-open', abierto);
        document.body.classList.toggle('caja-abierta', abierto);
        if (btn) btn.setAttribute('aria-expanded', abierto ? 'true' : 'false');
    }

    function toggleCarrito() {
        const caja = $('#caja');
        if (!caja) return;
        setCarritoAbierto(!caja.classList.contains('is-open'));
    }

    // ── Cerrar modal ──────────────────────────
    function cerrarModal() {
        const overlay = $('#modal-overlay');
        if (overlay) overlay.classList.remove('active');
    }

    // ── Toast / Notificaciones ────────────────
    function toast(message, type = 'success') {
        const container = document.getElementById('toast-container');
        if (!container) return;

        const iconMarkup = type === 'success' ? svgIcon('check') : svgIcon('x');
        const el = document.createElement('div');
        el.className = `toast toast--${type}`;

        const iconEl = document.createElement('span');
        iconEl.className = 'toast__icon';
        iconEl.setAttribute('aria-hidden', 'true');
        iconEl.innerHTML = iconMarkup;

        const msgEl = document.createElement('span');
        msgEl.className = 'toast__message';
        msgEl.textContent = message;

        el.append(iconEl, msgEl);
        container.appendChild(el);
        void el.offsetWidth;
        requestAnimationFrame(() => el.classList.add('is-visible'));

        setTimeout(() => {
            el.classList.remove('is-visible');
            el.classList.add('is-leaving');
            setTimeout(() => el.remove(), 220);
        }, 3200);
    }

    // ── API Pública ───────────────────────────
    return {
        init,
        agregarAlCarrito,
        agregarMultiplesAlCarrito,
        cambiarCantidad,
        eliminarItem,
        registrarVenta,
        procesarVentaConfirmada,
        togglePagoEfectivo,
        seleccionarMetodoPago,
        aplicarMontoRapido,
        vaciarCarrito,
        calcularVuelto,
        cerrarModalCobro,
        abrirTurno,
        abrirModalGestionTurno,
        cerrarModalGestionTurno,
        registrarEgreso,
        cerrarTurno,
        verHistorial,
        reimprimirVenta,
        anularVenta,
        cerrarModal,
        toggleCarrito,
        toast
    };
})();

// Iniciar cuando el DOM esté listo
document.addEventListener('DOMContentLoaded', App.init);
