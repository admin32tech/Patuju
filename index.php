<?php
require_once __DIR__ . '/config/auth.php';
verificarSesion('caja');

if (!asegurarSucursalAdmin()) {
    if ($_SESSION['usuario_rol'] === 'admin') {
        http_response_code(503);
        echo '<!DOCTYPE html><meta charset="UTF-8"><title>Caja no disponible</title>'
           . '<body style="font-family:sans-serif;max-width:32rem;margin:4rem auto;line-height:1.5">'
           . '<h1>Caja no disponible</h1>'
           . '<p>No existe la sucursal interna de administración. Ejecuta <code>actualizar_bd.php</code> y vuelve a intentar.</p>'
           . '<p><a href="admin.php">Volver a Admin</a></p>';
        exit;
    }
    header('Location: logout.php?error=sin_sucursal');
    exit;
}

$sucursal = obtenerSucursalActual();
$sucursalNombre = $sucursal ? $sucursal['nombre'] : ($_SESSION['sucursal_nombre'] ?? 'Admin');
$sucursalId = $_SESSION['sucursal_id'] ?? 0;

// Cache-busting: versión por filemtime para evitar caché de assets antiguos
$cssStyles = 'assets/css/styles.css?v=' . (filemtime(__DIR__ . '/assets/css/styles.css') ?: 1);
$cssZoom   = 'assets/css/zoom.css?v=' . (filemtime(__DIR__ . '/assets/css/zoom.css') ?: 1);
$jsApp     = 'assets/js/app.js?v=' . (filemtime(__DIR__ . '/assets/js/app.js') ?: 1);
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="Patuju POS — Sistema de Caja para Salteñería">
    <title>Patuju POS — Caja</title>
    <link rel="stylesheet" href="<?= $cssStyles ?>">
    <link rel="stylesheet" href="<?= $cssZoom ?>">
    <link rel="icon" href="assets/img/favicon.svg" type="image/svg+xml">
</head>
<body data-sucursal-id="<?= $sucursalId ?>" data-sucursal-nombre="<?= htmlspecialchars($sucursalNombre) ?>" data-usuario-rol="<?= htmlspecialchars($_SESSION['usuario_rol']) ?>">

<div class="app">

    <!-- ── Topbar ────────────────────────────── -->
    <header class="topbar" id="topbar">
        <div class="topbar__brand">
            <div>
                <div class="topbar__title">PATUJU POS</div>
                <div class="topbar__subtitle"><?= htmlspecialchars($sucursalNombre) ?></div>
            </div>
        </div>
        <div class="topbar__actions">
            <div class="topbar__total-dia" id="total-dia-wrap">
                <span id="total-dia">Bs. 0.00 (0 ventas)</span>
            </div>
            <span class="topbar__clock" id="clock">00:00:00</span>
            <button class="btn btn--primary" onclick="App.abrirModalGestionTurno()" id="btn-turno" style="background:var(--color-primary);"><svg class="icon" aria-hidden="true" focusable="false"><use href="assets/img/icons.svg#clock"></use></svg> Turno</button>
            <button class="btn" onclick="App.verHistorial()" id="btn-historial"><svg class="icon" aria-hidden="true" focusable="false"><use href="assets/img/icons.svg#history"></use></svg> Historial</button>
            <?php if ($_SESSION['usuario_rol'] === 'admin' || $_SESSION['usuario_rol'] === 'encargado'): ?>
            <a href="encargado.php" class="btn" id="btn-encargado" title="Panel de Sucursal"><svg class="icon" aria-hidden="true" focusable="false"><use href="assets/img/icons.svg#store"></use></svg> Sucursal</a>
            <?php endif; ?>
            <?php if ($_SESSION['usuario_rol'] === 'admin'): ?>
            <a href="admin.php" class="btn" id="btn-admin">Admin</a>
            <?php endif; ?>
            <a href="logout.php" class="btn" style="color:var(--color-danger)"><svg class="icon" aria-hidden="true" focusable="false"><use href="assets/img/icons.svg#logout"></use></svg> Salir</a>
        </div>
    </header>

    <!-- ── Catálogo (Izquierda) ──────────────── -->
    <main class="catalogo" id="catalogo">
        <div class="cat-filter" id="cat-filters"></div>
        <div id="catalogo-productos">
            <p style="color:var(--color-text-muted);text-align:center;padding:3rem;">
                Cargando productos...
            </p>
        </div>
    </main>

    <!-- ── Caja / Carrito (Derecha) ──────────── -->
    <div class="caja__backdrop" id="caja-backdrop"></div>
    <aside class="caja" id="caja" aria-label="Carrito de venta">
        <button type="button" class="caja__handle" id="btn-toggle-carrito" aria-expanded="false" aria-controls="caja-items">
            <span class="caja__handle-info">
                <span class="caja__handle-label">Carrito <span class="caja__badge" id="caja-badge-mobile">0</span></span>
                <span class="caja__handle-total" id="caja-total-mobile">Bs. 0.00</span>
            </span>
            <span class="caja__handle-action" aria-hidden="true"></span>
        </button>
        <div class="caja__header" style="display:flex;justify-content:space-between;align-items:center;">
            <h2 class="caja__title">
                Caja
                <span class="caja__badge" id="caja-badge">0</span>
            </h2>
            <button type="button" class="btn" id="btn-vaciar-carrito" onclick="App.vaciarCarrito()" style="display:none;padding:0.3rem 0.65rem;font-size:0.8rem;color:var(--color-danger);border-color:var(--color-border);" title="Vaciar carrito">
                Vaciar
            </button>
        </div>

        <div class="caja__items" id="caja-items">
            <div class="caja__empty">
                <span class="caja__empty-icon"><svg class="icon" aria-hidden="true" focusable="false"><use href="assets/img/icons.svg#cart"></use></svg></span>
                <span>Toca un producto para agregarlo</span>
            </div>
        </div>

        <div class="caja__footer">
            <div class="caja__total-row">
                <span class="caja__total-label">Total a cobrar</span>
                <span class="caja__total-amount" id="caja-total">0.00</span>
            </div>
            <div class="caja__actions">
                <button class="btn-cobrar" id="btn-cobrar" onclick="App.registrarVenta(false)" disabled>
                    <span class="btn-cobrar__icon"><svg class="icon" aria-hidden="true" focusable="false"><use href="assets/img/icons.svg#cash"></use></svg></span> COBRAR
                </button>
                <button class="btn-cobrar btn-cobrar--print" id="btn-cobrar-imprimir" onclick="App.registrarVenta(true)" disabled>
                    <span class="btn-cobrar__icon"><svg class="icon" aria-hidden="true" focusable="false"><use href="assets/img/icons.svg#printer"></use></svg></span> COBRAR E IMPRIMIR
                </button>
            </div>
        </div>
    </aside>

</div>

<!-- ── Ticket imprimible para miniprinter (Oculto en pantalla) ── -->
<div id="ticket-print" class="ticket-print"></div>

<!-- ── Modal (Historial) ─────────────────────── -->
<div class="modal-overlay" id="modal-overlay" role="dialog" aria-modal="true" aria-labelledby="modal-title">
    <div class="modal">
        <div class="modal__header">
            <h3 class="modal__title" id="modal-title">Historial</h3>
            <button class="modal__close" onclick="App.cerrarModal()" aria-label="Cerrar historial"><svg class="icon" aria-hidden="true" focusable="false"><use href="assets/img/icons.svg#x"></use></svg></button>
        </div>
        <div class="modal__body" id="modal-body"></div>
    </div>
</div>

<!-- ── Toasts ────────────────────────────────── -->
<div class="toast-container" id="toast-container" role="status" aria-live="polite" aria-atomic="false"></div>


<!-- ── Modal Apertura Turno ────────────────────── -->
<div class="modal-overlay" id="modal-abrir-turno" role="dialog" aria-modal="true" aria-labelledby="titulo-abrir-turno">
    <div class="modal modal--turno-open">
        <div class="modal__header">
            <h3 class="modal__title" id="titulo-abrir-turno">Apertura de Caja</h3>
        </div>
        <div class="modal__body modal__body--lg-pad">
            <p class="turno-open__lead">Debes abrir un turno para empezar a vender.</p>
            <label for="turno-monto-apertura" class="turno-field-label">Fondo Inicial (Bs.)</label>
            <input type="number" id="turno-monto-apertura" class="turno-input turno-input--open" step="0.50" min="0" value="0.00">
            <button onclick="App.abrirTurno()" class="turno-submit-btn turno-submit-btn--open">
                Abrir Turno
            </button>
        </div>
    </div>
</div>

<!-- ── Modal Cobro ──────────────────────────────── -->
<div class="modal-overlay" id="modal-cobro" role="dialog" aria-modal="true" aria-labelledby="titulo-cobro">
    <div class="modal modal--cobro">
        <div class="modal__header">
            <h3 class="modal__title" id="titulo-cobro">Confirmar Cobro</h3>
            <button class="modal__close" onclick="App.cerrarModalCobro()" aria-label="Cerrar cobro"><svg class="icon" aria-hidden="true" focusable="false"><use href="assets/img/icons.svg#x"></use></svg></button>
        </div>
        <div class="modal__body modal__body--pad">
            <div class="cobro-total">
                Total: Bs. <span id="cobro-total-label">0.00</span>
            </div>

            <div class="cobro-metodos">
                <label id="label-metodo-efectivo" class="btn cobro-metodo-btn cobro-metodo-btn--active">
                    <input type="radio" name="metodo_pago" value="efectivo" checked onclick="App.seleccionarMetodoPago('efectivo')"> Efectivo
                </label>
                <label id="label-metodo-qr" class="btn cobro-metodo-btn">
                    <input type="radio" name="metodo_pago" value="qr" onclick="App.seleccionarMetodoPago('qr')"> QR
                </label>
            </div>

            <div id="cobro-efectivo-details">
                <label for="cobro-recibido" class="cobro-field-label">Efectivo Recibido (Bs.)</label>
                <div class="cobro-rapidos">
                    <button type="button" class="btn cobro-rapido-btn" onclick="App.aplicarMontoRapido('exacto')">Exacto</button>
                    <button type="button" class="btn cobro-rapido-btn" onclick="App.aplicarMontoRapido(10)">10</button>
                    <button type="button" class="btn cobro-rapido-btn" onclick="App.aplicarMontoRapido(20)">20</button>
                    <button type="button" class="btn cobro-rapido-btn" onclick="App.aplicarMontoRapido(50)">50</button>
                    <button type="button" class="btn cobro-rapido-btn" onclick="App.aplicarMontoRapido(100)">100</button>
                </div>
                <input type="number" id="cobro-recibido" class="cobro-input" step="0.50" min="0" placeholder="0.00" oninput="App.calcularVuelto()">

                <div class="cobro-cambio-box">
                    <span>Cambio:</span>
                    <strong id="cobro-cambio" class="cobro-cambio-valor">Bs. 0.00</strong>
                </div>
            </div>

            <div id="cobro-qr-details" class="cobro-qr-box">
                <div id="cobro-qr-canvas" class="cobro-qr-canvas"></div>
                <div class="cobro-qr-monto-text">Escanea el QR para pagar <span id="cobro-qr-monto">Bs. 0.00</span></div>
                <div id="cobro-qr-ref" class="cobro-qr-ref"></div>
            </div>

            <button id="btn-confirmar-cobro" class="cobro-submit-btn" onclick="App.procesarVentaConfirmada()">
                Confirmar y Registrar Venta
            </button>
        </div>
    </div>
</div>

<!-- ── Modal Gestión de Turno (Corte X/Z) ────────── -->
<div class="modal-overlay" id="modal-gestion-turno" role="dialog" aria-modal="true" aria-labelledby="titulo-gestion-turno">
    <div class="modal modal--turno">
        <div class="modal__header">
            <h3 class="modal__title" id="titulo-gestion-turno">Gestión de Turno</h3>
            <button class="modal__close" onclick="App.cerrarModalGestionTurno()" aria-label="Cerrar gestión de turno"><svg class="icon" aria-hidden="true" focusable="false"><use href="assets/img/icons.svg#x"></use></svg></button>
        </div>
        <div class="modal__body modal__body--pad">
            <div id="turno-info" class="turno-resumen">
                <!-- Info llenada por JS -->
            </div>

            <div class="turno-section">
                <h4 class="turno-section__title turno-section__title--warning">Registrar Egreso (Gastos Menores)</h4>
                <div class="turno-egreso-row">
                    <input type="number" id="egreso-monto" class="turno-egreso-monto" placeholder="Monto (Bs.)" step="0.50" min="0.50">
                    <input type="text" id="egreso-motivo" class="turno-egreso-motivo" placeholder="Motivo (ej. pasajes)">
                    <button onclick="App.registrarEgreso()" class="btn btn--primary turno-egreso-btn">Ok</button>
                </div>
            </div>

            <div class="turno-section turno-section--cierre">
                <h4 class="turno-section__title turno-section__title--danger">Cierre de Caja (Corte Z)</h4>
                <label for="cierre-monto" class="turno-field-label turno-field-label--dim">Efectivo contado en caja (Bs.)</label>
                <input type="number" id="cierre-monto" class="turno-input turno-input--cierre" step="0.50" min="0" placeholder="0.00">

                <button onclick="App.cerrarTurno()" class="turno-submit-btn turno-submit-btn--cierre">
                    Realizar Cierre Definitivo
                </button>
            </div>
        </div>
    </div>
</div>

<script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
<script src="<?= $jsApp ?>"></script>
</body>
</html>
