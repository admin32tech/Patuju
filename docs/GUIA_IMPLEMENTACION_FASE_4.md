# Guía de implementación — Fase 4: caja sin conexión (PWA + offline)

**Fecha:** 2026-11-10
**Acompaña a:** [PLAN_FASE_4_PWA_OFFLINE.md](PLAN_FASE_4_PWA_OFFLINE.md). El plan dice **qué** se construye y por qué; esta guía dice **cómo**, archivo por archivo y función por función.
**Estado del código:** al escribir esta guía no hay nada de la Fase 4 implementado (no existen `sw.php`, `manifest.webmanifest` ni `assets/js/pwa/`). Todo lo que sigue es trabajo por hacer.
**Revisada:** 2026-12-13 (previa revisión 2026-11-15 contra `3ddfa39`). Cambios de la revisión 2026-12-13: se localiza `qrcode.min.js` (sin CDN), se alinea el cobro offline a Efectivo/QR y al nuevo historial con "Anular"/"Reimprimir", se versiona la precarga de imágenes con `?v=`, se renumeran las migraciones a pasos 11–13, se corrigen cookie persistente de 12 h en Android, protección contra portales cautivos (200 HTML), compatibilidad con Chrome Android antiguo (`AbortController` y fallback de UUID), autorización en `ventaPorUuid()`, prefijo de equipo en folios (`P-A3-0001`), teclado virtual Android y prevención de reintento inmediato tras 401/5xx.

Si esta guía y el plan se contradicen en una regla de negocio, manda el plan. Si se contradicen en un detalle técnico, manda esta guía.

---

## Índice

1. [Antes de empezar](#1-antes-de-empezar)
2. [Resumen de funciones](#2-resumen-de-funciones)
3. [Bloque 4.0 — Preparación](#3-bloque-40--preparación)
4. [Bloque 4.1 — Aplicación instalable](#4-bloque-41--aplicación-instalable)
5. [Bloque 4.2 — Datos en el equipo y conexión](#5-bloque-42--datos-en-el-equipo-y-conexión)
6. [Bloque 4.3 — Vender sin conexión](#6-bloque-43--vender-sin-conexión)
7. [Bloque 4.4 — Sincronización](#7-bloque-44--sincronización)
8. [Bloque 4.5 — Supervisión](#8-bloque-45--supervisión)
9. [Bloque 4.6 — Cierre](#9-bloque-46--cierre)
10. [Errores frecuentes](#10-errores-frecuentes)

---

## 1. Antes de empezar

### 1.1 Entorno

| Necesidad | Cómo |
|---|---|
| PHP y MySQL | Los de XAMPP: `C:\xampp\php\php.exe`. MySQL encendido para la suite. |
| Suite de servidor | `C:\xampp\php\php.exe vendor/bin/phpunit` (BD `patuju_pos_test`, se recrea sola). |
| Pruebas de lógica JS | `node --test tests/js/` (Node 20 o superior; no requiere `npm install`). |
| Chequeos estáticos | `php -l archivo.php` y `node --check archivo.js` por cada archivo tocado. |
| Service Worker en escritorio | `http://localhost/patuju/` es contexto seguro; funciona sin HTTPS. |
| Service Worker en Android | `adb reverse tcp:80 tcp:80` y abrir `http://localhost/patuju/` en el equipo. |
| Depurar | Chrome DevTools → Application: *Service Workers*, *Cache Storage*, *IndexedDB*. Para Android, `chrome://inspect`. |

### 1.2 Convenciones del proyecto que se mantienen

- JavaScript clásico (sin módulos ES ni empaquetador). Cada archivo expone **un** objeto global (`PatujuReglas`, `PatujuDB`, …), igual que `App` en `app.js`.
- Textos de interfaz en español, tuteo. Nunca "offline", "sync" ni "caché" a la vista del cajero.
- Todo texto dinámico que entra al DOM pasa por `escapeHtml()` o por `textContent`.
- En HTML nuevo, clases y tokens de `styles.css`; nada de `style=""` en línea.
- Los endpoints responden con `jsonResponse()` y validan la sesión con `verificarSesionAjax()`.
- Cambios de BD: en `database/schema.sql` **y** como paso idempotente en `actualizar_bd.php`.
- No se hace commit: el trabajo se entrega en el árbol y se audita con `git diff`.

### 1.3 Orden y dependencias

```text
4.0 ──▶ 4.1 ──▶ 4.2 ──▶ 4.3 ──┐
                               ├──▶ 4.5 ──▶ 4.6
                        4.4 ◀──┘   (4.3 y 4.4 salen juntos a producción)
```

`reglas.js` y `db.js` (bloque 4.2) no dependen del Service Worker; si conviene, se pueden escribir y probar en paralelo con 4.1.

### 1.4 Orden de carga de scripts en `index.php`

`index.php` ya versiona `styles.css`, `zoom.css` y `app.js` con `?v=<fecha de modificación>` (variables `$cssStyles`, `$cssZoom`, `$jsApp`). Los scripts nuevos siguen la misma regla. Para no sumar seis variables, reemplazar las tres actuales por una función al inicio de `index.php`:

```php
// Cache-busting: versión por filemtime para evitar caché de assets antiguos
$asset = fn(string $ruta): string => $ruta . '?v=' . (filemtime(__DIR__ . '/' . $ruta) ?: 1);
```

```php
<script src="<?= $asset('assets/js/vendor/qrcode.min.js') ?>"></script>
<?php foreach (['reglas', 'db', 'conexion', 'cola', 'sync', 'pwa'] as $modulo): ?>
<script src="<?= $asset("assets/js/pwa/$modulo.js") ?>"></script>
<?php endforeach; ?>
<script src="<?= $asset('assets/js/app.js') ?>"></script>
```

`app.js` va al final porque usa a todos los demás. En `login.php`, `pwa.js` se carga con la misma función.

**Por qué importa el `?v=`:** la página guardada para abrir sin conexión nombra la versión exacta de cada archivo que necesita. El Service Worker guarda cada archivo bajo esa URL completa, así que la página y sus archivos siempre son de la misma versión, con o sin red (ver 4.3).

---

## 2. Resumen de funciones

Catálogo completo de lo que hay que escribir o modificar. La columna **Bloque** indica cuándo entra cada función.

### 2.1 `assets/js/pwa/reglas.js` — global `PatujuReglas` (lógica pura, probada con Node)

| Función | Qué hace | Bloque |
|---|---|---|
| `aCentavos(valor)` | Convierte un importe (`"7.00"`, `7`) a centavos enteros. | 4.2 |
| `deCentavos(centavos)` | Devuelve el importe con dos decimales (`"7.00"`). | 4.2 |
| `totalCentavos(items)` | Suma `precio_centavos × cantidad` de un carrito. | 4.2 |
| `cambioCentavos(total, recibido)` | Vuelto; `null` si lo recibido no alcanza. | 4.3 |
| `esUuid(texto)` | Valida el formato UUID v4. | 4.2 |
| `generarUuid()` | Genera UUID v4 (`crypto.randomUUID()` con fallback `crypto.getRandomValues()` para Chrome Android < 92 o pruebas LAN). | 4.2 |
| `fetchConTimeout(url, opts, ms)` | `fetch()` con `AbortController` + `setTimeout` (compatible con Chrome Android < 103 donde `AbortSignal.timeout` no existe). | 4.2 |
| `prefijoEquipo(dispositivoId)` | Devuelve 2 caracteres hex en mayúsculas del `dispositivo_id` (p. ej. `"A3"`) para evitar folios repetidos entre dos equipos de una misma sucursal. | 4.3 |
| `siguienteFolio(secuencia, fecha, prefijo)` | Devuelve `{ folio: "P-A3-0007", secuencia }`; reinicia el contador cada día. | 4.3 |
| `intervaloLatido(fallosSeguidos, enLinea)` | Milisegundos hasta el próximo ping (30 s en línea; 5 → 10 → 20 → 30 s sin conexión). | 4.2 |
| `siguienteConexion(estado, evento)` | Máquina de estados de la conexión con histéresis. | 4.2 |
| `derivarIndicador(datos)` | Decide qué muestra el indicador (estado, texto, icono, tono) a partir de conexión y cola. | 4.2 |
| `catalogoAntiguo(actualizadoAt, ahora)` | `true` si el catálogo guardado tiene más de 12 horas. | 4.2 |
| `aplicarVentasAlStock(catalogo, ventas)` | Descuenta del catálogo guardado las unidades de las ventas por enviar. | 4.3 |
| `estimarCorteX(turno, ventas)` | Estimado local de ventas y efectivo esperado del turno. | 4.3 |
| `cuerpoVentaOffline(venta)` | Arma el JSON que se envía al servidor en modo offline. | 4.4 |
| `clasificarRespuesta(status, cuerpo)` | Traduce la respuesta del servidor a `ok`, `reintentar`, `sesion`, `otra_sesion` o `rechazada`. | 4.4 |

### 2.2 `assets/js/pwa/db.js` — global `PatujuDB` (IndexedDB)

| Función | Qué hace | Bloque |
|---|---|---|
| `abrir()` | Abre `patuju-pos` v1 y crea los almacenes `kv`, `catalogo` y `ventas`. | 4.2 |
| `leer(clave)` / `guardar(clave, valor)` / `borrar(clave)` | Acceso al almacén `kv`. | 4.2 |
| `guardarCatalogo(sucursalId, datos)` / `leerCatalogo(sucursalId)` | Catálogo por sucursal con su fecha. | 4.2 |
| `agregarVenta(venta)` | Inserta una venta; falla si el UUID ya existe. | 4.3 |
| `actualizarVenta(uuid, cambios)` | Modifica campos de una venta dentro de una transacción. | 4.3 |
| `ventasPorEstado(estado)` | Lista ordenada por `creado_at`. | 4.3 |
| `contarVentas()` | `{ pendientes, rechazadas, totalPendienteCentavos }`. | 4.3 |
| `recuperarEnviando()` | Devuelve a `pendiente` las ventas que quedaron en `enviando`. | 4.4 |
| `purgarSincronizadas(horas)` | Borra las sincronizadas con más de 48 h. | 4.4 |
| `pedirPersistencia()` | Llama a `navigator.storage.persist()`. | 4.2 |

### 2.3 `assets/js/pwa/conexion.js` — global `PatujuConexion`

| Función | Qué hace | Bloque |
|---|---|---|
| `iniciar()` | Arranca el latido y escucha `online`, `offline` y `visibilitychange`. | 4.2 |
| `estado()` | `iniciando`, `en_linea` o `sin_conexion`. | 4.2 |
| `reportar(evento)` | Recibe `ping_ok`, `ping_fallo`, `venta_fallo_red`, `respuesta_ok`. | 4.2 |
| `alCambiar(fn)` | Suscribe a los cambios de estado. | 4.2 |
| `pingAhora()` | Fuerza un ping inmediato y devuelve su resultado. | 4.2 |

### 2.4 `assets/js/pwa/cola.js` — global `PatujuCola`

| Función | Qué hace | Bloque |
|---|---|---|
| `construir(datos)` | Crea el registro de venta (UUID, importes en centavos, dueño, turno). | 4.3 |
| `agregar(venta)` | Asigna folio, guarda en el equipo y pide Background Sync. | 4.3 |
| `resumen()` | Contadores para el indicador y el total del día. | 4.3 |
| `pendientes()` / `rechazadas()` / `enviadasHoy()` | Listas para el centro de sincronización y el historial. | 4.3 |
| `alCambiar(fn)` | Avisa cuando la cola cambia. | 4.3 |
| `exportarRespaldo()` | Descarga un `.json` con las ventas no enviadas. | 4.4 |

### 2.5 `assets/js/pwa/sync.js` — global `PatujuSync` (sin DOM; corre en la página y en el Service Worker)

| Función | Qué hace | Bloque |
|---|---|---|
| `enviarCola(opciones)` | Envía las ventas pendientes en orden, con bloqueo entre pestañas; devuelve un resumen. | 4.4 |
| `enviarVenta(venta)` | Envía una venta y aplica el resultado a la cola. | 4.4 |
| `enCurso()` | `true` mientras hay un envío activo. | 4.4 |
| `alProgreso(fn)` | Informa "2 de 5" al indicador. | 4.4 |

### 2.6 `assets/js/pwa/pwa.js` — global `PatujuPWA`

| Función | Qué hace | Bloque |
|---|---|---|
| `registrar()` | Registra `sw.php`. | 4.1 |
| `puedeInstalar()` / `instalar()` | Guarda `beforeinstallprompt` y lo muestra cuando el usuario lo pide. | 4.1 |
| `estaInstalada()` | `true` si corre en modo `standalone`. | 4.1 |
| `cerrarSesion()` | Pide al SW borrar la copia de `index.php` y luego navega a `logout.php`. | 4.1 |

### 2.7 `sw.php` — Service Worker

| Función | Qué hace | Bloque |
|---|---|---|
| manejador `install` | Precarga el armazón. | 4.1 |
| manejador `activate` | Toma el control de la página abierta en la primera instalación. | 4.1 |
| manejador `fetch` | Decide la estrategia por tipo de petición. | 4.1 |
| `paginaCaja(req)` | Red primero (4 s) → copia guardada → `offline.html`. | 4.1 |
| `estatico(req)` | Sirve de la caché el archivo exacto (`?v=` incluido); si no está, lo trae y lo guarda; sin red, la versión que haya. | 4.1 |
| `imagenProducto(req)` | Caché primero para fotos de productos. | 4.2 |
| manejador `message` | `CERRAR_SESION`, `PRECARGAR_IMAGENES`. | 4.1 / 4.2 |
| manejador `sync` | Envía la cola con la app cerrada (`patuju-ventas`). | 4.4 |

### 2.8 `assets/js/app.js` — global `App` (existente)

| Función | Estado | Cambio | Bloque |
|---|---|---|---|
| envoltorio de `fetch` (líneas 8-15) | modificar | Emite `patuju:sesion-vencida` en vez de redirigir. | 4.0 |
| `registrarVenta(imprimir)` | modificar | Genera el UUID al abrir el cobro; aplica la variante sin conexión. | 4.0 / 4.3 |
| `procesarVentaConfirmada()` | modificar | Envía el UUID; si la red falla, guarda en el equipo. | 4.0 / 4.3 |
| `guardarEnEquipo(venta)` | **nueva** | Encola, imprime ticket provisional, limpia el carrito. | 4.3 |
| `cargarProductos()` | modificar | Guarda el catálogo en el equipo y lo lee de ahí si no hay red. | 4.2 |
| `renderFiltros()` | modificar | Registrar el `click` una sola vez (hoy se acumula un listener por cada recarga del catálogo). | 4.2 |
| `renderCatalogo()` | modificar | Etiquetas "Stock aprox." y "Verifica en vitrina" sin conexión. | 4.3 |
| `checkTurnoAbierto()` | modificar | Guarda el turno en el equipo; sin red usa el guardado. | 4.2 |
| `abrirModalGestionTurno()` | modificar | Sin red muestra el estimado local y deshabilita egreso y cierre. | 4.3 |
| `cerrarTurno()` | modificar | Bloquea si hay ventas por enviar. | 4.4 |
| `cargarTotalDia()` | modificar | Suma "+ N por enviar". | 4.3 |
| `verHistorial()` | modificar | Antepone las ventas por enviar. | 4.3 |
| `imprimirTicket(...)` | modificar | Acepta folio provisional y leyenda sin conexión. | 4.3 |
| `renderCarrito()` | modificar | Guarda el borrador del carrito. | 4.2 |
| `renderIndicador()` | **nueva** | Pinta el indicador y la franja. | 4.2 |
| `abrirCentroSync()` / `cerrarCentroSync()` | **nuevas** | Centro de sincronización. | 4.4 |
| `mostrarSesionVencida()` | **nueva** | Modal que conserva carrito y cola. | 4.0 |
| `salir()` | **nueva** | Confirma si hay ventas por enviar y delega en `PatujuPWA.cerrarSesion()`. | 4.4 |
| `init()` | modificar | Arranca conexión, restaura borrador, decide arranque sin red. | 4.2 |

### 2.9 Servidor (PHP)

| Archivo · función | Qué hace | Bloque |
|---|---|---|
| `config/venta_servicio.php` · `class VentaError` | Excepción con estado HTTP y código (`otra_sesion`, `venta_invalida`…). | 4.0 |
| `config/venta_servicio.php` · `registrarVenta(PDO, array $sesion, array $input): array` | Punto único de registro; elige modo en línea u offline. | 4.0 |
| `config/venta_servicio.php` · `ventaPorUuid(PDO, string): ?array` | Busca una venta ya registrada (idempotencia). | 4.0 |
| `config/venta_servicio.php` · `respuestaDeVenta(PDO, int, bool): array` | Reconstruye la respuesta de una venta existente. | 4.0 |
| `config/venta_servicio.php` · `registrarVentaEnLinea(...)` | La lógica actual de `registrar_venta.php`, sin cambios de comportamiento. | 4.0 |
| `config/venta_servicio.php` · `registrarVentaOffline(...)` | Modo tolerante con incidencias. | 4.4 |
| `config/venta_servicio.php` · `resolverDuenoVentaOffline(...)` | Decide a nombre de quién se registra o lanza `otra_sesion`. | 4.4 |
| `config/venta_servicio.php` · `registrarIncidencia(...)` | Inserta en `ventas_incidencias`. | 4.4 |
| `ajax/registrar_venta.php` | Queda como envoltorio: valida método, llama al servicio, responde. | 4.0 |
| `ajax/ping.php` | Latido autenticado; desde 4.4 guarda último contacto y pendientes. | 4.0 / 4.4 |
| `ajax/incidencias.php` | Lista incidencias y las marca revisadas. | 4.5 |
| `ajax/historial.php` | Añade `origen`, `folio_offline`, `incidencias` a cada venta. | 4.5 |
| `ajax/turno_caja.php` (`?abiertos=1`) | Añade `ultimo_contacto_at` y `pendientes_reportados`. | 4.5 |
| `config/auth.php` | `session.gc_maxlifetime` y cookie `lifetime` de 12 h (`43200`); usado también desde `login.php`. | 4.0 |
| `actualizar_bd.php` | Pasos **11** (uuid + verificación de `'anulacion'` en `stock_movimientos`), **12** (columnas offline y contacto), **13** (incidencias). El paso 10 ya corresponde a imágenes del catálogo base. | 4.0 / 4.4 |
| `ajax/anular_venta.php` | Bloquear anulación de ventas cuyo turno ya esté cerrado (en línea; sin conexión el botón queda deshabilitado). | 4.4 |
| `sw.php` | Sirve el Service Worker con versión calculada. | 4.1 |

### 2.10 Funciones existentes que se reutilizan tal cual

`verificarSesionAjax()`, `puede('cerrar_turno', $sucursalId)`, `obtenerSucursalesAsignadas()`, `sucursalSolicitadaPermitida()`, `jsonResponse()`, `getDB()` y, en el cliente, `escapeHtml()`, `svgIcon()`, `toast()` y `setCarritoAbierto()`.

---

## 3. Bloque 4.0 — Preparación

### 3.1 Fuente y generador QR locales (cero recursos externos en Caja)

1. Descargar Inter variable (licencia OFL) y guardarla como `assets/fonts/inter-var.woff2`.
2. En `assets/css/styles.css`, reemplazar la línea 6 (`@import url('https://fonts.googleapis.com/…')`) por:

```css
@font-face {
    font-family: 'Inter';
    font-style: normal;
    font-weight: 100 900;
    font-display: swap;
    src: url('../fonts/inter-var.woff2') format('woff2');
}
```

3. Descargar `qrcode.min.js` (qrcodejs 1.0.0, licencia MIT) en `assets/js/vendor/qrcode.min.js` y reemplazar en `index.php` (línea 243) el `<script src="https://cdnjs.cloudflare.com/...">` por `<script src="<?= $asset('assets/js/vendor/qrcode.min.js') ?>"></script>`.
4. No tocar `assets/css/landing.css`.

**Verificar:** DevTools → Network, filtrar "font" y "script": ninguna petición sale fuera del dominio propio. Bloquear `fonts.googleapis.com` y `cdnjs.cloudflare.com` y recargar: la caja y el QR funcionan igual.

### 3.2 Datos del usuario en `index.php`

En el `<body>` (línea 39), agregar:

```php
data-usuario-id="<?= (int) $_SESSION['usuario_id'] ?>"
data-usuario-nombre="<?= htmlspecialchars($_SESSION['usuario_nombre'] ?? '') ?>"
```

`refrescarSesionDesdeBD()` ya mantiene `$_SESSION['usuario_nombre']` al día.

### 3.3 Duración de la sesión y persistencia en Android

En `config/auth.php`, **antes** de `session_set_cookie_params()` (y actualizar `'lifetime'` de `0` a `43200`):

```php
// Un turno completo (12 h): evita expiración por inactividad (24 min por defecto)
// y mantiene la cookie si Android cierra la PWA por memoria baja o se reinicia el equipo.
$sessionTtl = 43200;
ini_set('session.gc_maxlifetime', (string) $sessionTtl);
session_set_cookie_params([
    'lifetime' => $sessionTtl,
    'path'     => '/',
    'domain'   => '',
    'secure'   => $secureFlag,
    'httponly' => true,
    'samesite' => 'Strict',
]);
```

Además, en `login.php` reemplazar `session_start();` (línea 2) por `require_once __DIR__ . '/config/auth.php';` para que la cookie de sesión creada al abrir `login.php` herede exactamente los mismos parámetros (`lifetime`, `httponly`, `samesite`).

En hosting compartido el recolector de otra aplicación puede borrar sesiones si comparten carpeta. Dejar anotado en `GUIA_DESPLIEGUE_Y_PRUEBAS.md` que producción use una carpeta de sesiones propia (`session.save_path`).

### 3.4 `ajax/ping.php`

Versión final. En 4.0 se omite el `UPDATE` (las columnas aún no existen); se agrega en 4.4.

```php
<?php
/**
 * PATUJU POS — Latido de la caja
 * POST {pendientes:int} → ¿hay red y sesión? Deja constancia del contacto en el turno abierto.
 */
require_once __DIR__ . '/../config/auth.php';
verificarSesionAjax();                       // sin sesión: 401 (el cliente lo distingue de "sin red")

$input      = json_decode(file_get_contents('php://input'), true) ?: [];
$pendientes = max(0, min(9999, (int) ($input['pendientes'] ?? 0)));
$usuarioId  = (int) $_SESSION['usuario_id'];
$sucursalId = (int) ($_SESSION['sucursal_id'] ?? 0);
$db         = getDB();

// ── Desde el bloque 4.4 ──
$db->prepare("
    UPDATE turnos_caja
    SET ultimo_contacto_at = NOW(), pendientes_reportados = ?
    WHERE usuario_id = ? AND sucursal_id = ? AND estado = 'abierto'
")->execute([$pendientes, $usuarioId, $sucursalId]);

$stmt = $db->prepare("
    SELECT id FROM turnos_caja
    WHERE usuario_id = ? AND sucursal_id = ? AND estado = 'abierto' LIMIT 1
");
$stmt->execute([$usuarioId, $sucursalId]);
$turnoId = $stmt->fetchColumn();

jsonResponse([
    'ok'            => true,
    'hora_servidor' => time(),
    'usuario_id'    => $usuarioId,
    'turno_id'      => $turnoId !== false ? (int) $turnoId : null,
]);
```

### 3.5 Extraer el registro de ventas a `config/venta_servicio.php`

Objetivo: mover la lógica sin cambiar comportamiento. `VentaTest` debe pasar **sin editar sus expectativas**.

```php
<?php
/**
 * PATUJU POS — Registro de ventas (compartido por el modo en línea y el modo offline)
 */

class VentaError extends RuntimeException
{
    public function __construct(string $mensaje, public int $http = 400, public string $codigo = 'venta_invalida')
    {
        parent::__construct($mensaje);
    }
}

/**
 * @param array{usuario_id:int,sucursal_id:int,rol:string} $sesion
 * @return array respuesta lista para jsonResponse()
 * @throws VentaError
 */
function registrarVenta(PDO $db, array $sesion, array $input): array
{
    $uuid    = isset($input['uuid']) ? strtolower(trim((string) $input['uuid'])) : null;
    $offline = ($input['origen'] ?? 'online') === 'offline';

    if ($uuid !== null && !preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', $uuid)) {
        throw new VentaError('Identificador de venta no válido', 422);
    }
    if ($offline && $uuid === null) {
        throw new VentaError('La venta sin conexión necesita identificador', 422);
    }

    // Idempotencia: la misma venta nunca se registra dos veces, pero solo se devuelve
    // si la sesión tiene permiso sobre esa venta (mismo cajero+sucursal, o admin/encargado de esa sucursal)
    if ($uuid !== null && ($existente = ventaPorUuid($db, $uuid))) {
        asegurarPermisoSobreVentaExistente($sesion, $existente);
        return respuestaDeVenta($db, (int) $existente['id'], true);
    }

    try {
        return $offline
            ? registrarVentaOffline($db, $sesion, $input, $uuid)   // bloque 4.4
            : registrarVentaEnLinea($db, $sesion, $input, $uuid);
    } catch (PDOException $e) {
        if ($db->inTransaction()) $db->rollBack();
        // 1062: otra petición con el mismo uuid ganó la carrera
        if ($uuid !== null && (int) ($e->errorInfo[1] ?? 0) === 1062 && ($existente = ventaPorUuid($db, $uuid))) {
            asegurarPermisoSobreVentaExistente($sesion, $existente);
            return respuestaDeVenta($db, (int) $existente['id'], true);
        }
        throw $e;
    }
}

function asegurarPermisoSobreVentaExistente(array $sesion, array $venta): void
{
    $mismoDueno = ((int) $venta['usuario_id'] === $sesion['usuario_id'])
               && ((int) $venta['sucursal_id'] === $sesion['sucursal_id']);
    $esSupervisor = $sesion['rol'] === 'admin'
                 || ($sesion['rol'] === 'encargado' && puede('cerrar_turno', (int) $venta['sucursal_id']));
    if (!$mismoDueno && !$esSupervisor) {
        throw new VentaError('Esta venta pertenece a otro cajero', 409, 'otra_sesion');
    }
}
```

- `registrarVentaEnLinea()` es el cuerpo actual de `registrar_venta.php` (pasos 1 a 6), con dos cambios: los `throw new Exception(...)` pasan a `throw new VentaError(...)` (estado 400, como hoy) y el `INSERT INTO ventas` añade `uuid_cliente`.
- `respuestaDeVenta()` lee la venta y devuelve las mismas claves que hoy (`success`, `venta_id`, `total`, `items`, `metodo_pago`, `monto_recibido`, `cambio`, `mensaje`) más `duplicada` e `incidencias` (lista vacía hasta 4.4). Los importes siguen saliendo con `number_format(..., 2)` porque `VentaTest` compara `'19.00'`.

`ajax/registrar_venta.php` queda así:

```php
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/venta_servicio.php';
verificarSesionAjax('caja');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(['success' => false, 'error' => 'Método no permitido'], 405);
}
$input = json_decode(file_get_contents('php://input'), true);
if (!$input || empty($input['items']) || !is_array($input['items'])) {
    jsonResponse(['success' => false, 'error' => 'No hay productos en la venta'], 400);
}
if (empty($_SESSION['sucursal_id'])) {
    jsonResponse(['success' => false, 'error' => 'Sin sucursal asociada'], 403);
}

try {
    jsonResponse(registrarVenta(getDB(), [
        'usuario_id'  => (int) $_SESSION['usuario_id'],
        'sucursal_id' => (int) $_SESSION['sucursal_id'],
        'rol'         => (string) $_SESSION['usuario_rol'],
    ], $input));
} catch (VentaError $e) {
    jsonResponse(['success' => false, 'error' => $e->getMessage(), 'codigo' => $e->codigo], $e->http);
} catch (Throwable $e) {
    jsonResponse(['success' => false, 'error' => 'No se pudo registrar la venta'], 500);
}
```

> El `catch (Throwable)` final responde 500 a propósito: el cliente trata un 5xx como "reintentar", y un 4xx como respuesta definitiva. Hoy todo error sale como 400; un fallo de base de datos no debe hacer que una venta offline se marque como rechazada.

### 3.6 Base de datos — paso 11

*(El paso 10 de `actualizar_bd.php` ya existe para asignar imágenes realistas al catálogo base.)*

`database/schema.sql`:
1. En la tabla `ventas`, agregar la columna después de `turno_id` y el índice único:

```sql
uuid_cliente    CHAR(36) NULL COMMENT 'Identificador generado en la caja (idempotencia)',
...
UNIQUE KEY uq_ventas_uuid (uuid_cliente),
```

2. En la tabla `stock_movimientos`, asegurar que `tipo_movimiento` incluya `'anulacion'` (requerido por `ajax/anular_venta.php`):

```sql
tipo_movimiento ENUM('ingreso_lote', 'ajuste_manual', 'venta', 'merma', 'anulacion') NOT NULL,
```

`actualizar_bd.php`, después del paso 10:

```php
// 11. Identificador de venta generado en la caja (idempotencia) + tipo 'anulacion' en stock_movimientos
echo "<p>Verificando columna <b>uuid_cliente</b> en ventas...</p>";
if ($db->query("SHOW COLUMNS FROM ventas LIKE 'uuid_cliente'")->rowCount() == 0) {
    $db->exec("ALTER TABLE ventas ADD COLUMN uuid_cliente CHAR(36) NULL COMMENT 'Identificador generado en la caja (idempotencia)' AFTER turno_id");
    $db->exec("ALTER TABLE ventas ADD UNIQUE KEY uq_ventas_uuid (uuid_cliente)");
    echo "<p style='color:green;'>Columna 'uuid_cliente' agregada.</p>";
} else {
    echo "<p style='color:gray;'>La columna 'uuid_cliente' ya existe.</p>";
}

$colMov = $db->query("SHOW COLUMNS FROM stock_movimientos LIKE 'tipo_movimiento'")->fetch();
if ($colMov && strpos((string) ($colMov['Type'] ?? ''), "'anulacion'") === false) {
    $db->exec("ALTER TABLE stock_movimientos MODIFY COLUMN tipo_movimiento ENUM('ingreso_lote', 'ajuste_manual', 'venta', 'merma', 'anulacion') NOT NULL");
    echo "<p style='color:green;'>Tipo 'anulacion' habilitado en stock_movimientos.</p>";
}
```

Un índice único admite muchas filas con `NULL`, así que las ventas anteriores no estorban.

### 3.7 `app.js` — UUID y sesión vencida

**Envoltorio de `fetch`** (reemplaza las líneas 8-15):

```js
(() => {
    const fetchOriginal = window.fetch.bind(window);
    window.fetch = async (...args) => {
        const res = await fetchOriginal(...args);
        if (res.status === 401) document.dispatchEvent(new CustomEvent('patuju:sesion-vencida'));
        return res;
    };
})();
```

`admin.js` y `encargado.js` conservan su redirección actual: esos paneles no guardan nada en el equipo.

**UUID (con fallback para Chrome Android antiguo):** una variable de módulo `uuidVentaEnCurso`. Se asigna al abrir el modal de cobro en `registrarVenta()` usando `PatujuReglas.generarUuid()` (en 4.0, un helper local equivalente con `crypto.randomUUID()` y fallback `crypto.getRandomValues()`) y se limpia solo cuando la venta termina (éxito en línea o guardada en el equipo). Si el cajero reintenta el mismo cobro tras un error de red, viaja el **mismo** UUID; ese es todo el sentido.

**`mostrarSesionVencida()`:** modal nuevo `#modal-sesion` (misma estructura `.modal-overlay` que los demás, con `role="dialog"` y `aria-labelledby`). Texto: "Tu sesión venció. Inicia sesión para seguir." Botón: "Iniciar sesión" → `login.php`. Si `#modal-cobro` está abierto cuando llega el evento `patuju:sesion-vencida`, se marca una bandera `sesionVencidaPendiente = true` y el modal se muestra recién al cerrarse `#modal-cobro` (nunca tapa un cobro en curso). En 4.4 el texto incluye las ventas por enviar.

### 3.8 Iconos

Agregar a `assets/img/icons.svg`, con los mismos atributos que el resto de símbolos (`viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"`):

```xml
<symbol id="wifi" …>
  <path d="M5 12.55a11 11 0 0 1 14.08 0"/><path d="M1.42 9a16 16 0 0 1 21.16 0"/>
  <path d="M8.53 16.11a6 6 0 0 1 6.95 0"/><line x1="12" y1="20" x2="12.01" y2="20"/>
</symbol>
<symbol id="wifi-off" …>
  <line x1="1" y1="1" x2="23" y2="23"/><path d="M16.72 11.06A10.94 10.94 0 0 1 19 12.55"/>
  <path d="M5 12.55a10.94 10.94 0 0 1 5.17-2.39"/><path d="M10.71 5.05A16 16 0 0 1 22.58 9"/>
  <path d="M1.42 9a15.91 15.91 0 0 1 4.7-2.88"/><path d="M8.53 16.11a6 6 0 0 1 6.95 0"/>
  <line x1="12" y1="20" x2="12.01" y2="20"/>
</symbol>
<symbol id="cloud-up" …>
  <polyline points="16 16 12 12 8 16"/><line x1="12" y1="12" x2="12" y2="21"/>
  <path d="M20.39 18.39A5 5 0 0 0 18 9h-1.26A8 8 0 1 0 3 16.3"/>
</symbol>
<symbol id="cloud-check" …>
  <path d="M18 10h-1.26A8 8 0 1 0 9 20h9a5 5 0 0 0 0-10z"/><polyline points="9 14 11 16 15 12"/>
</symbol>
```

Revisar en pantalla que el trazo se vea igual de grueso que el de los iconos vecinos.

### 3.9 Pruebas del bloque

`tests/Support/TestCase.php`: agregar un parámetro opcional a `sell()` o un método nuevo para enviar campos extra.

```php
protected function sellWith(array $extra, array $items, float $cash, string $user = 'caja_caja_central'): HttpResponse
{
    return $this->post('/ajax/registrar_venta.php', $extra + [
        'items' => $items, 'monto_recibido' => $cash, 'metodo_pago' => 'efectivo',
    ], $user);
}
```

`tests/Integration/VentaIdempotenciaTest.php`:

| Prueba | Afirmaciones |
|---|---|
| `testMismoUuidRegistraUnaSolaVenta` | Dos envíos con el mismo UUID → `COUNT(*) FROM ventas` = 1; stock descontado una vez; la segunda respuesta trae `duplicada = true` y el mismo `venta_id`. |
| `testUuidDistintoRegistraOtraVenta` | Dos UUID → dos ventas. |
| `testUuidMalFormadoResponde422` | `uuid: 'abc'` → 422, sin ventas. |
| `testSinUuidFuncionaComoAntes` | Sin UUID → 200; `uuid_cliente` es `NULL`. |
| `testUuidSeGuardaEnMinusculas` | Enviar en mayúsculas y repetir en minúsculas → una sola venta. |
| `testMismoUuidDesdeOtroCajeroResponde409` | El cajero de otra sucursal reenvía el mismo UUID → 409 `otra_sesion`, sin exponer datos de la venta original. |

`tests/Integration/PingTest.php`: sin sesión → 401; con sesión y sin turno → `turno_id` nulo; con turno → su id; usuario desactivado → 401.

**Cierre del bloque:** suite completa en verde; con DevTools en "Offline" la tipografía es la correcta; repetir a mano la misma petición de venta (copiar como `fetch` desde Network) deja una sola fila.

---

## 4. Bloque 4.1 — Aplicación instalable

### 4.1 Iconos de la aplicación

Tres PNG en `assets/img/pwa/`: `icon-192.png`, `icon-512.png` y `maskable-512.png` (el dibujo ocupa el 60% central sobre fondo `#e3a21a`, para que Android pueda recortarlo en círculo).

No hay conversor de imágenes instalado. Se generan una vez con el navegador: abrir la consola en cualquier página del proyecto y ejecutar

```js
async function exportar(lado, margen, fondo, nombre) {
    const img = new Image(); img.src = 'assets/img/favicon.svg'; await img.decode();
    const c = Object.assign(document.createElement('canvas'), { width: lado, height: lado });
    const x = c.getContext('2d');
    if (fondo) { x.fillStyle = fondo; x.fillRect(0, 0, lado, lado); }
    const d = lado * (1 - 2 * margen);
    x.drawImage(img, lado * margen, lado * margen, d, d);
    const a = Object.assign(document.createElement('a'), { download: nombre, href: c.toDataURL('image/png') });
    a.click();
}
await exportar(192, 0, null, 'icon-192.png');
await exportar(512, 0, null, 'icon-512.png');
await exportar(512, 0.2, '#e3a21a', 'maskable-512.png');
```

Comprobar el recorte en DevTools → Application → Manifest ("Show only the minimum safe area for maskable icons").

### 4.2 `manifest.webmanifest`

```json
{
  "id": "./index.php",
  "name": "Patujú Caja",
  "short_name": "Patujú",
  "description": "Caja de las sucursales Patujú",
  "lang": "es",
  "start_url": "./index.php",
  "scope": "./",
  "display": "standalone",
  "orientation": "any",
  "background_color": "#f3efe6",
  "theme_color": "#f3efe6",
  "icons": [
    { "src": "assets/img/pwa/icon-192.png", "sizes": "192x192", "type": "image/png" },
    { "src": "assets/img/pwa/icon-512.png", "sizes": "512x512", "type": "image/png" },
    { "src": "assets/img/pwa/maskable-512.png", "sizes": "512x512", "type": "image/png", "purpose": "maskable" }
  ]
}
```

En el `<head>` de `index.php` y `login.php` (no en `landing.php`):

```html
<link rel="manifest" href="manifest.webmanifest">
<meta name="theme-color" content="#f3efe6">
```

`.htaccess`: `AddType application/manifest+json .webmanifest`.

### 4.3 `sw.php`

```php
<?php
/**
 * PATUJU POS — Service Worker
 * Se sirve por PHP para que la versión se calcule sola a partir de los archivos del armazón.
 * No inicia sesión ni usa la base de datos.
 */
header('Content-Type: application/javascript; charset=utf-8');
header('Cache-Control: no-cache');

$envFile = getenv('PATUJU_ENV_FILE') ?: __DIR__ . '/.env';
$env = file_exists($envFile) ? (parse_ini_file($envFile) ?: []) : [];
if (($env['PWA_ENABLED'] ?? '1') === '0') {
    // Interruptor de emergencia: este SW se desinstala y recarga las pestañas abiertas
    echo "self.addEventListener('install',()=>self.skipWaiting());"
       . "self.addEventListener('activate',e=>e.waitUntil((async()=>{"
       . "for(const k of await caches.keys())if(k.startsWith('patuju-'))await caches.delete(k);"
       . "await self.registration.unregister();"
       . "for(const c of await self.clients.matchAll())c.navigate(c.url);})()));";
    exit;
}

$armazon = [
    'assets/css/styles.css', 'assets/css/zoom.css',
    'assets/js/vendor/qrcode.min.js',
    'assets/js/app.js',
    'assets/js/pwa/reglas.js', 'assets/js/pwa/db.js', 'assets/js/pwa/conexion.js',
    'assets/js/pwa/cola.js', 'assets/js/pwa/sync.js', 'assets/js/pwa/pwa.js',
    'assets/img/icons.svg', 'assets/img/favicon.svg', 'assets/img/default.png',
    'assets/img/pwa/icon-192.png',
    'assets/fonts/inter-var.woff2',
    'offline.html', 'manifest.webmanifest',
];
$armazon = array_values(array_filter($armazon, fn($f) => is_file(__DIR__ . '/' . $f)));
$version = substr(sha1(implode('|', array_map(
    fn($f) => $f . ':' . filemtime(__DIR__ . '/' . $f), $armazon
)) . filemtime(__FILE__)), 0, 12);
?>
const VERSION = <?= json_encode($version) ?>;
const ARMAZON = <?= json_encode($armazon) ?>;
const CACHE_ESTATICOS = 'patuju-estaticos';
const CACHE_PAGINAS  = 'patuju-paginas';
const CACHE_IMAGENES = 'patuju-imagenes';
const BASE = new URL('./', self.location).pathname;      // "/patuju/" en XAMPP, "/" en producción
const SOLO_RED = ['login.php', 'encargado.php', 'admin.php', 'logout.php', 'actualizar_bd.php'];

self.addEventListener('install', (e) => {
    // Copia base sin "?v=": garantiza que la caja abra sin red desde la primera instalación
    e.waitUntil(caches.open(CACHE_ESTATICOS).then((c) => c.addAll(ARMAZON)));
    // Sin skipWaiting: un SW nuevo toma el control la próxima vez que se abra la caja
});

self.addEventListener('activate', (e) => {
    e.waitUntil(self.clients.claim());
});

self.addEventListener('fetch', (e) => {
    const req = e.request;
    if (req.method !== 'GET') return;
    const url = new URL(req.url);
    if (url.origin !== self.location.origin || !url.pathname.startsWith(BASE)) return;
    const ruta = url.pathname.slice(BASE.length);

    if (ruta.startsWith('ajax/')) return;                       // los datos nunca pasan por la caché

    if (req.mode === 'navigate') {
        if (ruta === 'index.php') return e.respondWith(paginaCaja(req));
        if (SOLO_RED.includes(ruta)) return e.respondWith(fetch(req).catch(() => caches.match('offline.html')));
        return;                                                 // landing y demás: como siempre
    }
    if (ARMAZON.includes(ruta)) return e.respondWith(estatico(req));
    if (ruta.startsWith('assets/img/') && !ruta.startsWith('assets/img/landing/')) {
        return e.respondWith(imagenProducto(req));
    }
});

async function paginaCaja(req) {
    const cache = await caches.open(CACHE_PAGINAS);
    try {
        // La petición de navegación se pasa tal cual (sin opciones) para no alterar su modo de redirección
        const res = await Promise.race([
            fetch(req),
            new Promise((_, mal) => setTimeout(() => mal(new Error('red lenta')), 4000)),
        ]);
        // Una redirección a login llega como "opaqueredirect" (ok = false); se comprueba también !res.redirected
        if (res.ok && !res.redirected) await cache.put('index.php', res.clone());
        return res;
    } catch (err) {
        return (await cache.match('index.php')) || (await caches.match('offline.html'));
    }
}

// Los archivos se guardan por su URL completa. "app.js?v=1731600000" es inmutable:
// si está guardado se sirve tal cual; si la página pide una versión nueva, se trae y reemplaza a la anterior.
async function estatico(req) {
    const cache = await caches.open(CACHE_ESTATICOS);
    const exacta = await cache.match(req);
    if (exacta) return exacta;
    try {
        const res = await fetch(req);
        if (res.ok) {
            for (const vieja of await cache.keys(req, { ignoreSearch: true })) await cache.delete(vieja);
            await cache.put(req, res.clone());
        }
        return res;
    } catch (err) {
        // Sin red y sin esa versión exacta: sirve la que haya (la copia base de la instalación)
        const otra = await cache.match(req, { ignoreSearch: true });
        if (otra) return otra;
        throw err;
    }
}

async function imagenProducto(req) {
    const cache = await caches.open(CACHE_IMAGENES);
    const guardada = await cache.match(req);
    if (guardada) return guardada;
    try {
        const res = await fetch(req);
        if (res.ok) {
            // Reemplaza versiones ?v= anteriores de la misma foto para no llenar cuota en Android
            for (const vieja of await cache.keys(req, { ignoreSearch: true })) await cache.delete(vieja);
            await cache.put(req, res.clone());
        }
        return res;
    } catch (err) {
        // Sin red y con distinto ?v=: sirve la versión previa que haya o default.png
        const otra = await cache.match(req, { ignoreSearch: true });
        if (otra) return otra;
        return (await caches.match('assets/img/default.png')) || Response.error();
    }
}

self.addEventListener('message', (e) => {
    const tipo = e.data && e.data.tipo;
    if (tipo === 'CERRAR_SESION') e.waitUntil(caches.delete(CACHE_PAGINAS));
    if (tipo === 'PRECARGAR_IMAGENES') {                        // bloque 4.2
        e.waitUntil(caches.open(CACHE_IMAGENES).then((c) =>
            Promise.allSettled((e.data.urls || []).map(async (u) => {
                if (!(await c.match(u))) await c.add(u);
            }))));
    }
});
```

Notas:

- `cache.addAll()` falla entero si **un** archivo responde 404, y entonces el SW no se instala. Por eso la lista se filtra con `is_file()`; aun así, comprobar en DevTools que el SW queda "activated".
- **Versiones coherentes sin intervención del cajero.** `index.php` (red primero) nombra cada archivo con su `?v=`. Con red, una versión nueva de `app.js` llega junto con la página nueva; sin red, la página guardada pide exactamente los archivos con los que se guardó. Nunca se mezcla un `app.js` nuevo con una página vieja, y no hace falta ningún botón de actualizar.
- Los archivos que se piden **sin** `?v=` (`icons.svg`, la fuente, `default.png`, `offline.html`) se renuevan cuando cambia `VERSION`: el navegador detecta un `sw.php` distinto, lo instala y el `addAll` reescribe la copia base.
- Una caja que queda abierta todo el día sigue con la página que cargó, igual que hoy. La versión nueva entra la próxima vez que se abre la caja con conexión.
- `default.png` se usa en el `onerror` de las fotos; confirmar que existe en `assets/img/` y, si no, crearlo.

### 4.4 `offline.html`

Página estática y autocontenida: CSS dentro de `<style>`, sin fuente externa (usa la pila del sistema) y sin imágenes. Copiar los valores de los tokens (`#f3efe6`, `#231c10`, `#e3a21a`, `#2a1c00`).

Contenido:

- `<h1>` "Necesitas conexión para esta pantalla".
- Párrafo: "La caja sigue funcionando sin conexión. Los paneles y el inicio de sesión necesitan internet."
- Botón principal "Reintentar" (`location.reload()`).
- Enlace secundario "Ir a la caja" (`index.php`).

### 4.5 `assets/js/pwa/pwa.js`

```js
const PatujuPWA = (() => {
    let registro = null;
    let avisoInstalar = null;
    const oyentes = new Set();
    const avisar = () => oyentes.forEach((fn) => fn());

    async function registrar() {
        if (!('serviceWorker' in navigator)) return;
        registro = await navigator.serviceWorker.register('sw.php', { scope: './' });
    }

    window.addEventListener('beforeinstallprompt', (e) => { e.preventDefault(); avisoInstalar = e; avisar(); });
    window.addEventListener('appinstalled', () => { avisoInstalar = null; avisar(); });

    const estaInstalada = () => matchMedia('(display-mode: standalone)').matches || Boolean(navigator.standalone);
    const puedeInstalar = () => !!avisoInstalar && !estaInstalada();
    async function instalar() {
        if (!avisoInstalar) return false;
        avisoInstalar.prompt();
        const { outcome } = await avisoInstalar.userChoice;
        avisoInstalar = null; avisar();
        return outcome === 'accepted';
    }

    async function cerrarSesion() {
        const sw = navigator.serviceWorker && navigator.serviceWorker.controller;
        if (sw) sw.postMessage({ tipo: 'CERRAR_SESION' });
        location.href = 'logout.php';
    }

    return { registrar, puedeInstalar, instalar, estaInstalada, cerrarSesion,
             alCambiar: (fn) => oyentes.add(fn) };
})();
```

- En `index.php`, el enlace "Salir" pasa de `<a href="logout.php">` a un botón que llama a `App.salir()`.
- En `login.php`: cargar `pwa.js`, llamar a `PatujuPWA.registrar()` y agregar bajo el formulario un botón secundario `#btn-instalar` ("Instalar Patujú Caja"), oculto con el atributo `hidden` hasta que `puedeInstalar()` sea verdadero. Cambiar el mensaje "Error de conexión" del `catch` por "Sin conexión. Necesitas internet para iniciar sesión."
- No hay aviso de versión nueva ni recarga automática: la página nunca se recarga sola (ver las notas de 4.3).

### 4.6 Pruebas del bloque

`tests/Integration/PwaAssetsTest.php`:

| Prueba | Afirmaciones |
|---|---|
| `testManifestEsJsonValido` | 200; decodifica; `start_url` y `scope` presentes; cada `icons[].src` existe en disco. |
| `testServiceWorkerSeSirveComoJavascript` | 200; `Content-Type` empieza por `application/javascript`; `Cache-Control: no-cache`; el cuerpo contiene `const VERSION`. |
| `testServiceWorkerNoRequiereSesion` | Sin cookies → 200. |
| `testVersionCambiaAlTocarUnArchivo` | Leer la versión, `touch()` de un archivo del armazón con otra fecha, volver a leer → distinta. Restaurar la fecha al terminar. |
| `testOfflineHtmlResponde` | 200 y sin `http://` ni `https://` en el cuerpo (autocontenida). |
| `testLandingNoEnlazaElManifest` | `landing.php` no contiene `manifest.webmanifest`. |
| `testCajaYLoginEnlazanElManifest` | Ambas lo contienen. |

**Cierre del bloque (navegador):**

1. DevTools → Application → Manifest sin errores; "Installability" sin avisos.
2. Service Worker "activated and is running"; la caché `patuju-estaticos` contiene todos los archivos del armazón.
3. Marcar "Offline" y recargar `index.php`: abre el armazón (los datos fallan todavía; es lo esperado en este bloque).
4. "Offline" + `encargado.php`: aparece `offline.html`.
5. `landing.php`: en Network ninguna petición dice "(ServiceWorker)" en la columna de tamaño.
6. Editar `styles.css` y recargar con red: la página pide `styles.css?v=<nuevo>` y en `patuju-estaticos` queda una sola entrada de `styles.css` (la nueva). Marcar "Offline" y recargar: carga esa misma versión. Nada se recarga solo.
7. `PWA_ENABLED=0` en `.env`, recargar dos veces: el SW desaparece de Application.

---

## 5. Bloque 4.2 — Datos en el equipo y conexión

### 5.1 `assets/js/pwa/reglas.js`

Lógica pura. El envoltorio permite cargarlo en la página, en el Service Worker y en Node:

```js
(function (raiz, fabrica) {
    const api = fabrica();
    if (typeof module === 'object' && module.exports) module.exports = api;
    else raiz.PatujuReglas = api;
})(typeof self !== 'undefined' ? self : globalThis, function () {
    'use strict';

    const aCentavos  = (v) => Math.round(Number(v) * 100);
    const deCentavos = (c) => (c / 100).toFixed(2);
    const totalCentavos = (items) => items.reduce((s, i) => s + i.precio_centavos * i.cantidad, 0);
    const cambioCentavos = (total, recibido) => (recibido >= total ? recibido - total : null);
    const esUuid = (t) => /^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i.test(String(t));

    // Compatible con Chrome Android antiguo (< 92) o pruebas LAN donde randomUUID puede faltar
    function generarUuid() {
        const c = typeof crypto !== 'undefined' ? crypto : null;
        if (c && typeof c.randomUUID === 'function') return c.randomUUID();
        const bytes = new Uint8Array(16);
        if (c && typeof c.getRandomValues === 'function') {
            c.getRandomValues(bytes);
        } else {
            for (let i = 0; i < 16; i++) bytes[i] = Math.floor(Math.random() * 256);
        }
        bytes[6] = (bytes[6] & 0x0f) | 0x40;
        bytes[8] = (bytes[8] & 0x3f) | 0x80;
        const hex = Array.from(bytes, (b) => b.toString(16).padStart(2, '0')).join('');
        return `${hex.slice(0, 8)}-${hex.slice(8, 12)}-${hex.slice(12, 16)}-${hex.slice(16, 20)}-${hex.slice(20)}`;
    }

    // Compatible con tablets Android con Chrome < 103 (sin AbortSignal.timeout)
    async function fetchConTimeout(url, opciones, ms) {
        const ctrl = new AbortController();
        const id = setTimeout(() => ctrl.abort(), ms);
        try {
            return await fetch(url, Object.assign({}, opciones, { signal: ctrl.signal }));
        } finally {
            clearTimeout(id);
        }
    }

    const prefijoEquipo = (dispositivoId) =>
        String(dispositivoId || '00').replace(/[^0-9a-f]/gi, '').slice(0, 2).toUpperCase().padEnd(2, '0');

    // secuencia = { fecha: 'AAAA-MM-DD', n: 6 } | null   ·   fecha = 'AAAA-MM-DD' (día local)
    function siguienteFolio(secuencia, fecha, prefijo) {
        const n = secuencia && secuencia.fecha === fecha ? secuencia.n + 1 : 1;
        const tag = prefijo ? prefijo + '-' : '';
        return { folio: 'P-' + tag + String(n).padStart(4, '0'), secuencia: { fecha, n } };
    }

    function intervaloLatido(fallosSeguidos, enLinea) {
        if (enLinea) return 30000;
        return [5000, 10000, 20000][Math.max(fallosSeguidos, 1) - 1] || 30000;   // 4.º fallo en adelante: 30 s
    }

    // estado = { nombre: 'iniciando'|'en_linea'|'sin_conexion', fallos: 0 }
    function siguienteConexion(estado, evento) {
        switch (evento) {
            case 'ping_ok':
            case 'respuesta_ok':
                return { nombre: 'en_linea', fallos: 0 };
            case 'venta_fallo_red':                       // un cobro que no llegó decide de inmediato
                return { nombre: 'sin_conexion', fallos: Math.max(estado.fallos, 2) };
            case 'ping_fallo': {
                const fallos = estado.fallos + 1;
                const cae = fallos >= 2 || estado.nombre !== 'en_linea';
                return { nombre: cae ? 'sin_conexion' : estado.nombre, fallos };
            }
            default:
                return estado;
        }
    }

    // datos = { conexion, pendientes, rechazadas, enviando: {hechas,total}|null, sesionVencida, otraSesion }
    function derivarIndicador(d) {
        const n = d.pendientes;
        if (d.sesionVencida) return { estado: 'atencion', icono: 'warning', tono: 'peligro', texto: 'Inicia sesión', contador: n };
        if (d.otraSesion)    return { estado: 'atencion', icono: 'warning', tono: 'peligro', texto: 'Ventas de otro cajero', contador: n };
        if (d.rechazadas > 0) return { estado: 'atencion', icono: 'warning', tono: 'peligro',
            texto: 'Revisar ' + d.rechazadas + (d.rechazadas === 1 ? ' venta' : ' ventas'), contador: d.rechazadas };
        if (d.enviando) return { estado: 'enviando', icono: 'refresh', tono: 'neutro',
            texto: 'Enviando ' + d.enviando.hechas + ' de ' + d.enviando.total, contador: d.enviando.total - d.enviando.hechas };
        if (d.conexion !== 'en_linea') return { estado: 'sin_conexion', icono: 'wifi-off', tono: 'aviso',
            texto: n > 0 ? 'Sin conexión · ' + n + ' por enviar' : 'Sin conexión', contador: n };
        if (n > 0) return { estado: 'pendiente', icono: 'cloud-up', tono: 'neutro', texto: n + ' por enviar', contador: n };
        return { estado: 'en_linea', icono: 'wifi', tono: 'neutro', texto: 'En línea', contador: 0 };
    }

    const catalogoAntiguo = (actualizadoAt, ahora) => ahora - actualizadoAt > 12 * 3600 * 1000;

    return { aCentavos, deCentavos, totalCentavos, cambioCentavos, esUuid, generarUuid, fetchConTimeout,
             prefijoEquipo, siguienteFolio, intervaloLatido, siguienteConexion, derivarIndicador,
             catalogoAntiguo /* + las de 4.3 y 4.4 */ };
});
```

`derivarIndicador` concreta la sección 4.5 del plan: la conexión solo tiene tres estados reales (`iniciando`, `en_linea`, `sin_conexion`); "enviando" y "atención" se **derivan** de la cola. Es el mismo comportamiento con menos estados que mantener.

`tests/js/reglas.test.js`:

```js
const test = require('node:test');
const assert = require('node:assert/strict');
const R = require('../../assets/js/pwa/reglas.js');

test('los importes se suman en centavos', () => {
    assert.equal(R.aCentavos('0.10') + R.aCentavos('0.20'), 30);
    assert.equal(R.totalCentavos([{ precio_centavos: 350, cantidad: 3 }]), 1050);
});
test('un solo ping fallido no saca de línea', () => {
    let e = { nombre: 'en_linea', fallos: 0 };
    e = R.siguienteConexion(e, 'ping_fallo');
    assert.equal(e.nombre, 'en_linea');
    assert.equal(R.siguienteConexion(e, 'ping_fallo').nombre, 'sin_conexion');
});
test('un cobro que no llega pasa a sin conexión de inmediato', () => {
    assert.equal(R.siguienteConexion({ nombre: 'en_linea', fallos: 0 }, 'venta_fallo_red').nombre, 'sin_conexion');
});
test('el folio reinicia cada día y admite prefijo de equipo', () => {
    const a = R.siguienteFolio({ fecha: '2026-12-13', n: 6 }, '2026-12-13', 'A3');
    assert.equal(a.folio, 'P-A3-0007');
    assert.equal(R.siguienteFolio(a.secuencia, '2026-12-14', 'A3').folio, 'P-A3-0001');
});
test('generarUuid produce un UUID v4 válido', () => {
    assert.equal(R.esUuid(R.generarUuid()), true);
});
```

Cubrir además: `cambioCentavos` con recibido insuficiente, `intervaloLatido` en sus cuatro escalones, cada rama de `derivarIndicador` (incluido el singular "1 venta"), `catalogoAntiguo` en el borde de 12 h.

### 5.2 `assets/js/pwa/db.js`

```js
const PatujuDB = (() => {
    const NOMBRE = 'patuju-pos', VERSION = 1;
    let promesa = null;

    function abrir() {
        if (promesa) return promesa;
        promesa = new Promise((ok, mal) => {
            const req = indexedDB.open(NOMBRE, VERSION);
            req.onupgradeneeded = () => {
                const db = req.result;
                if (!db.objectStoreNames.contains('kv')) db.createObjectStore('kv', { keyPath: 'clave' });
                if (!db.objectStoreNames.contains('catalogo')) db.createObjectStore('catalogo', { keyPath: 'sucursal_id' });
                if (!db.objectStoreNames.contains('ventas')) {
                    const s = db.createObjectStore('ventas', { keyPath: 'uuid' });
                    s.createIndex('estado', 'estado');
                    s.createIndex('creado_at', 'creado_at');
                }
            };
            req.onsuccess = () => ok(req.result);
            req.onerror = () => { promesa = null; mal(req.error); };
        });
        return promesa;
    }

    // Ejecuta fn(almacén) en una transacción y resuelve cuando la transacción termina
    async function tx(almacen, modo, fn) {
        const db = await abrir();
        return new Promise((ok, mal) => {
            const t = db.transaction(almacen, modo);
            let resultado;
            Promise.resolve(fn(t.objectStore(almacen))).then((r) => { resultado = r; }, mal);
            t.oncomplete = () => ok(resultado);
            t.onerror = t.onabort = () => mal(t.error);
        });
    }
    const pedir = (req) => new Promise((ok, mal) => { req.onsuccess = () => ok(req.result); req.onerror = () => mal(req.error); });

    const leer    = (clave) => tx('kv', 'readonly', (s) => pedir(s.get(clave))).then((r) => (r ? r.valor : null));
    const guardar = (clave, valor) => tx('kv', 'readwrite', (s) => pedir(s.put({ clave, valor })));
    const borrar  = (clave) => tx('kv', 'readwrite', (s) => pedir(s.delete(clave)));

    const guardarCatalogo = (sucursalId, datos) =>
        tx('catalogo', 'readwrite', (s) => pedir(s.put({ sucursal_id: sucursalId, datos, actualizado_at: Date.now() })));
    const leerCatalogo = (sucursalId) => tx('catalogo', 'readonly', (s) => pedir(s.get(sucursalId)));

    const agregarVenta = (venta) => tx('ventas', 'readwrite', (s) => pedir(s.add(venta)));   // add: falla si el uuid existe
    const actualizarVenta = (uuid, cambios) => tx('ventas', 'readwrite', async (s) => {
        const actual = await pedir(s.get(uuid));
        if (!actual) return null;
        const nueva = Object.assign(actual, cambios);
        await pedir(s.put(nueva));
        return nueva;
    });
    const ventasPorEstado = (estado) =>
        tx('ventas', 'readonly', (s) => pedir(s.index('estado').getAll(estado)))
            .then((l) => l.sort((a, b) => a.creado_at.localeCompare(b.creado_at)));

    async function pedirPersistencia() {
        if (navigator.storage && navigator.storage.persist) return navigator.storage.persist();
        return false;
    }

    return { abrir, leer, guardar, borrar, guardarCatalogo, leerCatalogo,
             agregarVenta, actualizarVenta, ventasPorEstado, pedirPersistencia /* + contarVentas, recuperarEnviando, purgarSincronizadas */ };
})();
```

Cuidados con IndexedDB:

- Una transacción se cierra sola en cuanto no tiene peticiones pendientes. Dentro de `tx()` **no** se puede hacer `await fetch(...)` ni ningún otro `await` que no sea una petición a la propia base.
- `db.js` no usa `window` ni `document`: también lo carga el Service Worker.
- Abrir la base una sola vez (la promesa se guarda) evita bloqueos entre conexiones.

### 5.3 `assets/js/pwa/conexion.js`

```js
const PatujuConexion = (() => {
    let estado = { nombre: 'iniciando', fallos: 0 };
    let temporizador = null;
    let pendientes = () => 0;                 // lo inyecta app.js: cuántas ventas hay por enviar
    const oyentes = new Set();

    function reportar(evento) {
        const antes = estado.nombre;
        estado = PatujuReglas.siguienteConexion(estado, evento);
        if (estado.nombre !== antes) oyentes.forEach((fn) => fn(estado.nombre, antes));
    }

    async function pingAhora() {
        try {
            const res = await PatujuReglas.fetchConTimeout('ajax/ping.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ pendientes: await pendientes() }),
                cache: 'no-store',
            }, 5000);
            // 401 también es "hay red": el servidor real respondió
            if (res.status === 401) {
                reportar('ping_ok');
                return null;
            }
            if (!res.ok) throw new Error('servidor');
            // Protección contra portales cautivos Wi-Fi que devuelven HTTP 200 HTML
            const data = await res.json().catch(() => null);
            if (!data || data.ok !== true) throw new Error('portal_cautivo');
            reportar('ping_ok');
            return data;
        } catch (err) {
            reportar('ping_fallo');
            return null;
        } finally {
            programar();
        }
    }

    function programar() {
        clearTimeout(temporizador);
        if (document.hidden) return;
        temporizador = setTimeout(pingAhora,
            PatujuReglas.intervaloLatido(estado.fallos, estado.nombre === 'en_linea'));
    }

    function iniciar(opciones) {
        if (opciones && opciones.pendientes) pendientes = opciones.pendientes;
        window.addEventListener('online', pingAhora);            // solo una pista: confirma con un ping
        window.addEventListener('offline', pingAhora);
        document.addEventListener('visibilitychange', () => { if (!document.hidden) pingAhora(); });
        return pingAhora();
    }

    return { iniciar, reportar, pingAhora, estado: () => estado.nombre, alCambiar: (fn) => oyentes.add(fn) };
})();
```

El `fetch` de `ping.php` pasa por el envoltorio de 4.0, así que un 401 dispara `patuju:sesion-vencida` sin código adicional.

### 5.4 Cambios en `app.js`

**Guardar y leer el catálogo:**

```js
let catalogoDelEquipo = null;      // null = vino del servidor; número = fecha en que se guardó

async function cargarProductos() {
    const sucursalId = parseInt(document.body.dataset.sucursalId, 10);
    try {
        const res = await PatujuReglas.fetchConTimeout('ajax/productos.php', {}, 8000);
        const data = await res.json();
        if (!data.success) return;
        productos = data.data;
        catalogoDelEquipo = null;
        PatujuConexion.reportar('respuesta_ok');
        await PatujuDB.guardarCatalogo(sucursalId, productos);
        precargarImagenes(productos);
    } catch (err) {
        const guardado = await PatujuDB.leerCatalogo(sucursalId);
        if (!guardado) return mostrarCatalogoNoDisponible();
        productos = guardado.datos;
        catalogoDelEquipo = guardado.actualizado_at;
    }
    renderCatalogo();
    renderFiltros();
    renderAvisoCatalogo();
}

function precargarImagenes(cats) {
    const sw = navigator.serviceWorker && navigator.serviceWorker.controller;
    if (!sw) return;
    // Usar resolverImagen(p) para guardar la URL exacta (con ?v=IMG_VER) que pide el <img>
    const urls = cats.flatMap((c) => c.productos.map((p) => 'assets/img/' + resolverImagen(p)));
    sw.postMessage({ tipo: 'PRECARGAR_IMAGENES', urls: [...new Set(urls)] });
}
```

- `mostrarCatalogoNoDisponible()` reemplaza el "Cargando productos..." eterno por: "No se pudo cargar el catálogo. Revisa la conexión." y un botón "Reintentar".
- `renderAvisoCatalogo()` muestra el aviso de catálogo antiguo cuando `catalogoDelEquipo` existe y `PatujuReglas.catalogoAntiguo(...)` es verdadero. Formato de la fecha con `toLocaleString('es-BO', …)`.
- En `renderFiltros()`, mover el `container.addEventListener('click', …)` a `init()`. Hoy se agrega un listener por cada llamada a `cargarProductos()`.

**Turno y sesión:** `checkTurnoAbierto()` guarda `PatujuDB.guardar('turno', data.turno)` cuando responde el servidor (y `null` si no hay turno). En su `catch` lee el turno guardado: si existe, la caja queda lista para vender; si no, el modal de apertura muestra "Necesitas conexión para abrir el turno" con "Reintentar" y el botón "Abrir Turno" deshabilitado. Al iniciar, guardar también `sesion` con los `data-*` del `<body>`.

**Identidad:** si la sesión guardada en el equipo es de **otro** usuario que el del `<body>`, no se borra la cola; solo se actualiza `sesion`. Las ventas del cajero anterior siguen ahí hasta enviarse (reglas de 3.7 del plan).

**Borrador de carrito:** al final de `renderCarrito()`, `PatujuDB.guardar('borrador_carrito', { usuario_id, carrito })`. En `init()`, restaurarlo solo si es del mismo usuario. No esperar (`await`) el guardado: el toque en el producto debe responder al instante.

**Arranque:** `init()` pasa a ser asíncrona.

```js
async function init() {
    await PatujuDB.abrir();
    PatujuDB.pedirPersistencia();
    await restaurarBorrador();
    PatujuPWA.registrar();
    PatujuConexion.alCambiar(renderIndicador);
    await PatujuConexion.iniciar({ pendientes: async () => 0 /* 4.3: PatujuCola.resumen() */ });
    checkTurnoAbierto();
    cargarProductos();
    // … resto de init() actual
}
```

### 5.5 Indicador y franja

HTML en `index.php`, dentro de `.topbar__actions`, antes del botón "Turno":

```html
<button type="button" class="conexion" id="conexion" data-tono="neutro" aria-haspopup="dialog"
        aria-label="En línea" onclick="App.abrirCentroSync()">
    <svg class="icon" aria-hidden="true" focusable="false"><use href="assets/img/icons.svg#wifi"></use></svg>
    <span class="conexion__texto">En línea</span>
    <span class="conexion__contador" hidden>0</span>
</button>
```

Como **últimos hijos de `<header class="topbar">`** (dentro de la barra, no de la rejilla `.app`):

```html
<div class="franja-conexion" id="franja-conexion" hidden></div>
<div class="visually-hidden" id="conexion-anuncio" role="status" aria-live="polite"></div>
```

CSS (`styles.css`):

```css
.conexion {
    display: inline-flex; align-items: center; gap: 0.4rem;
    min-height: 48px; min-width: 48px; padding: 0.35rem 0.8rem;
    border: 1px solid var(--color-border); border-radius: var(--radius-full);
    background: var(--color-surface-2); color: var(--color-text);
    font: inherit; font-size: 0.87rem; font-weight: 600; font-variant-numeric: tabular-nums;
    cursor: pointer; touch-action: manipulation;
    transition: background-color var(--transition), border-color var(--transition), color var(--transition);
}
.conexion[data-tono="aviso"]   { background: var(--color-warning-bg); border-color: transparent; color: var(--color-warning); }
.conexion[data-tono="peligro"] { background: var(--color-danger-bg);  border-color: transparent; color: var(--color-danger); }
.conexion[data-estado="enviando"] .icon { animation: conexion-giro 1s linear infinite; }
@keyframes conexion-giro { to { transform: rotate(360deg); } }

.topbar { flex-wrap: wrap; }                 /* en ≤768px ya lo hace; se extiende a todos los anchos */
.franja-conexion {
    flex: 0 0 100%;                          /* fila propia bajo la marca y las acciones */
    padding: 0.45rem 0.8rem; border-radius: var(--radius-md);
    font-size: 0.93rem; line-height: 1.4;
    background: var(--color-warning-bg); color: var(--color-warning);
}
.franja-conexion[hidden] { display: none; }

@media (max-width: 768px) {
    .conexion { padding: 0.35rem 0.6rem; }
    .conexion__texto { display: none; }          /* el nombre accesible va en aria-label */
}
```

- El bloque `prefers-reduced-motion` que ya existe en `styles.css` detiene el giro; no hace falta otra regla.
- La franja va dentro de la barra superior a propósito: la rejilla `.app` define sus filas en tres sitios (`styles.css` líneas 106, 978 y 1401) y un hijo nuevo que aparece y desaparece descolocaría el catálogo y el carrito. Dentro de la barra, la fila `auto` del encabezado crece sola y el catálogo (`1fr`) cede ese alto.
- **Escala del 110% y teclado virtual Android.** `assets/css/zoom.css` aplica `zoom: 1.1` a toda la interfaz. Un celular de 360px deja unos 327px útiles: comprobar el indicador y la franja con esa escala activa, no con `styles.css` solo. Cualquier alto nuevo basado en el viewport (el tope de la hoja del centro de sincronización y el cuerpo de `#modal-cobro` / `#modal-sync` / `#modal-sesion` cuando aparece el teclado virtual Android) usa `max-height: calc(90dvh / var(--ui-zoom))` con `overflow-y: auto` para que el botón principal nunca quede oculto.
- Si `.visually-hidden` no existe en `styles.css`, agregarla (recorte de 1px, `position: absolute`).

`renderIndicador()` en `app.js`:

```js
let ultimoEstadoAnunciado = null;

function renderIndicador() {
    const r = /* 4.3 */ { pendientes: 0, rechazadas: 0 };
    const ind = PatujuReglas.derivarIndicador({
        conexion: PatujuConexion.estado(), pendientes: r.pendientes, rechazadas: r.rechazadas,
        enviando: null, sesionVencida, otraSesion: false,
    });
    const el = $('#conexion');
    el.dataset.tono = ind.tono;
    el.dataset.estado = ind.estado;
    el.setAttribute('aria-label', ind.texto);
    el.querySelector('use').setAttribute('href', 'assets/img/icons.svg#' + ind.icono);
    el.querySelector('.conexion__texto').textContent = ind.texto;
    const cont = el.querySelector('.conexion__contador');
    cont.hidden = ind.contador === 0;
    cont.textContent = ind.contador;

    const franja = $('#franja-conexion');
    franja.hidden = ind.estado !== 'sin_conexion';
    if (!franja.hidden) franja.textContent = franjaYaVista
        ? 'Sin conexión · solo efectivo'
        : 'Sin conexión. Sigue cobrando en efectivo: las ventas se guardan en este equipo y se envían solas al volver la señal.';
    if (!franja.hidden) franjaYaVista = true;

    if (ind.estado !== ultimoEstadoAnunciado) {            // se anuncia el cambio de estado, no cada ping
        $('#conexion-anuncio').textContent = ind.texto;
        ultimoEstadoAnunciado = ind.estado;
    }
}
```

`franjaYaVista` vive en `sessionStorage` para que el texto largo salga una vez por sesión.

**Cierre del bloque:**

1. Cargar en línea; en Application → IndexedDB aparecen `kv` (sesion, turno) y `catalogo`.
2. Marcar "Offline": en menos de 10 s el indicador dice "Sin conexión" y aparece la franja; el catálogo sigue completo, con fotos.
3. Armar un carrito, cerrar la pestaña, reabrir sin red: el carrito reaparece.
4. Borrar IndexedDB y abrir sin red: mensaje claro de que falta conexión, no una pantalla en blanco.
5. A 360px de ancho (con la escala del 110% activa) el indicador sigue visible, la barra no se desborda y la franja no tapa el catálogo ni el carrito.
6. `node --test tests/js/` en verde.

---

## 6. Bloque 4.3 — Vender sin conexión

### 6.1 `assets/js/pwa/cola.js`

```js
const PatujuCola = (() => {
    const oyentes = new Set();
    const avisar = () => oyentes.forEach((fn) => fn());

    // datos = { uuid, carrito, metodo, recibido, sesion, turno }
    function construir(d) {
        const R = PatujuReglas;
        const items = d.carrito.map((i) => ({
            id: i.id, nombre: i.nombre, cantidad: i.cantidad, precio_centavos: R.aCentavos(i.precio),
        }));
        const total = R.totalCentavos(items);
        const recibido = d.metodo === 'efectivo' ? R.aCentavos(d.recibido) : total;
        return {
            uuid: d.uuid, folio: null,
            usuario_id: d.sesion.usuario_id, usuario_nombre: d.sesion.usuario_nombre,
            sucursal_id: d.sesion.sucursal_id, turno_id: d.turno.id,
            items, total_centavos: total,
            metodo_pago: d.metodo, recibido_centavos: recibido, cambio_centavos: recibido - total,
            creado_at: new Date().toISOString(),
            estado: 'pendiente', intentos: 0, ultimo_error: null,
            venta_id: null, incidencias: [], sincronizada_at: null,
        };
    }

    async function obtenerDispositivoId() {
        let id = await PatujuDB.leer('dispositivo_id');
        if (!id) {
            id = PatujuReglas.generarUuid();
            await PatujuDB.guardar('dispositivo_id', id);
        }
        return id;
    }

    async function agregar(venta) {
        const hoy = new Date().toLocaleDateString('en-CA');          // AAAA-MM-DD en hora local
        const prefijo = PatujuReglas.prefijoEquipo(await obtenerDispositivoId());
        const { folio, secuencia } = PatujuReglas.siguienteFolio(await PatujuDB.leer('folio_seq'), hoy, prefijo);
        venta.folio = folio;
        await PatujuDB.agregarVenta(venta);        // primero la venta: si falla, el folio no se gasta
        await PatujuDB.guardar('folio_seq', secuencia);
        pedirEnvioEnSegundoPlano();
        avisar();
        return venta;
    }

    async function pedirEnvioEnSegundoPlano() {    // se completa en 4.4
        try {
            const reg = await navigator.serviceWorker.ready;
            if (reg.sync) await reg.sync.register('patuju-ventas');
        } catch (err) { /* sin Background Sync: se envía con la app abierta */ }
    }

    return { construir, agregar, avisar, alCambiar: (fn) => oyentes.add(fn),
             pendientes: () => PatujuDB.ventasPorEstado('pendiente'),
             rechazadas: () => PatujuDB.ventasPorEstado('rechazada'),
             resumen: () => PatujuDB.contarVentas() };
})();
```

Si `PatujuDB.agregarVenta()` falla (almacenamiento lleno, base bloqueada), **la venta no se da por hecha**: el cajero ve "No se pudo guardar la venta en este equipo. No entregues el pedido y avisa a tu encargado." y el carrito queda intacto. Es el único caso en que cobrar se detiene.

### 6.2 `procesarVentaConfirmada()` y `guardarEnEquipo()`

```js
async function procesarVentaConfirmada() {
    const btn = $('#btn-confirmar-cobro');
    if (btn.disabled) return;                                   // segundo toque
    btn.disabled = true;

    const metodo = document.querySelector('input[name="metodo_pago"]:checked').value;
    const recibidoInput = parseFloat($('#cobro-recibido').value) || 0;

    const venta = PatujuCola.construir({
        uuid: uuidVentaEnCurso, carrito, metodo, recibido: recibidoInput,
        sesion: sesionActual(), turno: turnoActual,
    });
    // Validar en centavos enteros (evita errores de coma flotante)
    if (metodo === 'efectivo' && PatujuReglas.cambioCentavos(venta.total_centavos, venta.recibido_centavos) === null) {
        toast('El monto recibido es menor al total', 'error');
        return restaurarBotonCobro();
    }

    if (PatujuConexion.estado() !== 'en_linea') {               // sin conexión: no se intenta la red
        return guardarEnEquipo(venta, { intentarSync: false });
    }

    btn.textContent = 'Guardando…';
    try {
        const res = await PatujuReglas.fetchConTimeout('ajax/registrar_venta.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                uuid: venta.uuid, items: carrito, metodo_pago: metodo,
                monto_recibido: Number(PatujuReglas.deCentavos(venta.recibido_centavos)),
            }),
        }, 8000);
        if (res.status === 401 || res.status >= 500) throw new Error('sin_respuesta_util');
        const data = await res.json().catch(() => null);
        if (!data || typeof data.success !== 'boolean') throw new Error('portal_cautivo');
        PatujuConexion.reportar('respuesta_ok');
        if (data.success) return ventaRegistradaEnLinea(data, venta);
        toast(data.error || 'No se pudo registrar la venta', 'error');   // respuesta real: no se guarda en el equipo
        restaurarBotonCobro();
    } catch (err) {
        const esFalloServidor = err.message === 'sin_respuesta_util';
        if (!esFalloServidor) PatujuConexion.reportar('venta_fallo_red');
        // Si falló por 401 o 5xx, no reintentar inmediatamente en bucle
        await guardarEnEquipo(venta, { intentarSync: false });
    }
}

async function guardarEnEquipo(venta, opciones = {}) {
    try {
        await PatujuCola.agregar(venta);
    } catch (err) {
        const msg = err && err.name === 'QuotaExceededError'
            ? 'Sin espacio disponible en este equipo. No entregues el pedido y avisa a tu encargado.'
            : 'No se pudo guardar la venta en este equipo. No entregues el pedido y avisa a tu encargado.';
        toast(msg, 'error');
        return restaurarBotonCobro();
    }
    const itemsSnapshot = carrito.map((i) => ({ ...i }));
    toast('Venta guardada en este equipo · ' + venta.folio, 'success');
    descontarStockLocal(venta);
    terminarCobro();                                            // vacía carrito, cierra modal, limpia uuidVentaEnCurso
    if (imprimirPendiente) imprimirTicket(venta.folio, itemsSnapshot, venta.total_centavos / 100,
        document.body.dataset.sucursalNombre, venta.metodo_pago,
        venta.recibido_centavos / 100, venta.cambio_centavos / 100, { provisional: true });
    if (sesionVencidaPendiente) mostrarSesionVencida();         // muestra el modal 401 recién al cerrar el cobro
    if (opciones.intentarSync && PatujuConexion.estado() === 'en_linea') PatujuSync.enviarCola();   // 4.4
}
```

Tres decisiones que no deben cambiarse sin consultar:

1. **Una respuesta del servidor con `success: false` (por ejemplo, stock insuficiente en línea) no se guarda en el equipo.** Es una respuesta válida: se muestra el error como hoy.
2. **Un 401, un 5xx o un HTTP 200 HTML de portal cautivo durante el cobro sí se guarda en el equipo (y no dispara un reintento inmediato en bucle).** El cliente está en el mostrador; la venta ocurre y se envía cuando vuelva la sesión/servicio.
3. **Una venta en línea con QR que se queda sin respuesta se guarda con su método real (`qr`).** La restricción "solo efectivo" aplica a lo que el cajero puede **elegir** estando sin conexión; el servidor acepta `['efectivo', 'qr']` en modo offline justamente para este caso.

`ventaRegistradaEnLinea()` es el bloque de éxito actual (toast, ticket, vaciar carrito, `cargarTotalDia()`, `cargarProductos()`).

### 6.3 Variante sin conexión del modal de cobro

En `registrarVenta(imprimir)`, después de abrir el modal (recordar que la caja actual usa `seleccionarMetodoPago()` y solo tiene Efectivo y QR):

```js
const sinConexion = PatujuConexion.estado() !== 'en_linea';
document.querySelectorAll('input[name="metodo_pago"]').forEach((r) => {
    r.disabled = sinConexion && r.value !== 'efectivo';
});
if (sinConexion) seleccionarMetodoPago('efectivo');
$('#cobro-ayuda-metodos').hidden = !sinConexion;       // "QR necesita conexión"
$('#btn-confirmar-cobro').textContent = sinConexion ? 'Cobrar sin conexión' : 'Confirmar y Registrar Venta';
```

- Agregar `<p id="cobro-ayuda-metodos" class="cobro__ayuda" hidden>` bajo los métodos y enlazarlo con `aria-describedby` en el radio de QR.
- Los botones de monto rápido (`Exacto`, `10`, `20`, `50`, `100`) permanecen activos en modo sin conexión.
- Dar a la etiqueta de QR deshabilitada un estado visible (`opacity: 0.5; cursor: not-allowed`) con una clase, no con estilo en línea.
- Si la conexión cambia con el modal abierto, volver a aplicar la variante (suscribir a `PatujuConexion.alCambiar`).

### 6.4 Stock local, total del día, historial, ticket y turno

Agregar a `reglas.js`:

```js
// Devuelve un catálogo nuevo con el stock descontado; no modifica el original
function aplicarVentasAlStock(catalogo, ventas) {
    const vendidas = new Map();
    ventas.forEach((v) => v.items.forEach((i) => vendidas.set(i.id, (vendidas.get(i.id) || 0) + i.cantidad)));
    return catalogo.map((cat) => ({ ...cat, productos: cat.productos.map((p) => ({
        ...p, cantidad_disponible: parseInt(p.cantidad_disponible, 10) - (vendidas.get(parseInt(p.id, 10)) || 0),
    })) }));
}

// turno = { monto_apertura, egresos_menores }  ·  ventas = por enviar de este turno
function estimarCorteX(turno, ventas) {
    const total = ventas.reduce((s, v) => s + v.total_centavos, 0);
    const efectivo = ventas.filter((v) => v.metodo_pago === 'efectivo').reduce((s, v) => s + v.total_centavos, 0);
    return { ventas_centavos: total, num_ventas: ventas.length,
             efectivo_esperado_centavos: aCentavos(turno.monto_apertura) + efectivo - aCentavos(turno.egresos_menores || 0) };
}
```

| Función de `app.js` | Cambio |
|---|---|
| `renderCatalogo()` | Si `catalogoDelEquipo !== null`: la etiqueta dice "Stock aprox. 12"; con stock ≤ 0 dice "Verifica en vitrina" y la tarjeta **no** lleva la clase `agotado` ni `disabled`; el `max` del input se omite. Aprovechar para pasar los `style=""` de las etiquetas de stock a clases (`producto-card__stock--agotado`, etc.). |
| `cambiarCantidad()` | El tope por stock solo aplica cuando el catálogo vino del servidor. |
| `cargarProductos()` (rama sin red) | `productos = PatujuReglas.aplicarVentasAlStock(guardado.datos, await PatujuCola.pendientes())`. |
| `cargarTotalDia()` | Guardar el último total del servidor en `kv` (`total_dia`). Mostrar `Bs. X (N ventas)` y, si hay pendientes, ` + 3 por enviar`. Sin red usa el guardado. |
| `verHistorial()` | Filas de `PatujuCola.pendientes()` primero, con la etiqueta "Por enviar" y el folio en la columna `#`. En filas pendientes: **Reimprimir** imprime el ticket provisional y **Anular** queda `disabled` (con `title="Anular requiere conexión y que la venta ya se haya enviado"`). Sin conexión: solo filas locales, "Anular" deshabilitado y aviso "Sin conexión: ves las ventas guardadas en este equipo." |
| `imprimirTicket(..., opciones)` | Con `opciones.provisional`: "Ticket provisional: **P-A3-0007**" y, antes del pie, "Registrado sin conexión". Recibe siempre una copia inmutable de los ítems para que cancelar el diálogo de impresión Android no afecte la venta. |
| `abrirModalGestionTurno()` | Sin red: `PatujuReglas.estimarCorteX(turnoActual, pendientesDelTurno)` rotulado "Estimado con los datos de este equipo…"; inputs y botones de egreso y cierre con `disabled` y un texto de motivo. |

El estimado local solo conoce las ventas hechas sin conexión; por eso el rótulo. No sumarlo al último Corte X del servidor sin decirlo.

### 6.5 Pruebas del bloque

`tests/js/reglas.test.js`: `aplicarVentasAlStock` (varias ventas del mismo producto, no muta el original, admite resultado negativo), `estimarCorteX` (solo efectivo cuenta para el efectivo esperado), `cambioCentavos`.

**Cierre del bloque (navegador, "Offline" activado):**

1. Diez cobros seguidos: cada uno confirma al instante; en IndexedDB → `ventas` hay 10 filas `pendiente` con folios `P-XX-0001` a `P-XX-0010`.
2. QR no se puede seleccionar ni con teclado; el motivo se lee; los botones de monto rápido funcionan.
3. El stock mostrado baja; un producto en 0 sigue vendible.
4. Imprimir: el ticket muestra el folio y la leyenda; cancelar la impresión no afecta el guardado.
5. Historial: 10 filas "Por enviar" con "Reimprimir" activo y "Anular" deshabilitado. Total del día: "+ 10 por enviar".
6. Con red, bloquear solo `registrar_venta.php` (DevTools → Network → *Block request URL*): tras 8 s la venta queda guardada en el equipo.
7. Simular fallo de guardado (Application → *Storage* → simular cuota de 0 MB): aparece el mensaje de "no entregues el pedido" y el carrito sigue intacto.

---

## 7. Bloque 4.4 — Sincronización

### 7.1 Base de datos — pasos 12 y 13

SQL en la sección 4.7 del plan. En `actualizar_bd.php`, después del paso 11 (`uuid_cliente`): un `SHOW COLUMNS … LIKE` por columna (`origen`, `folio_offline`, `sincronizada_at` en `ventas`; `ultimo_contacto_at`, `pendientes_reportados` en `turnos_caja`) como **paso 12**, y un `SHOW TABLES LIKE 'ventas_incidencias'` antes del `CREATE TABLE` como **paso 13**. En `schema.sql`, `ventas_incidencias` va después de `detalle_ventas` y su `DROP TABLE IF EXISTS` antes que el de `ventas` (por la clave foránea).

Además, en `ajax/anular_venta.php`, comprobar antes del `DELETE` que si la venta tiene `turno_id`, ese turno no esté `'cerrado'` (evita descuadrar un Corte Z ya cerrado).

Agregar una prueba a `ActualizarBdTest`: ejecutar la migración dos veces seguidas no falla ni duplica nada.

### 7.2 `registrarVentaOffline()`

```php
function registrarVentaOffline(PDO $db, array $sesion, array $input, string $uuid): array
{
    $metodo = $input['metodo_pago'] ?? 'efectivo';
    if (!in_array($metodo, ['efectivo', 'qr'], true)) {
        throw new VentaError('Método de pago no válido', 422);
    }
    [$usuarioId, $sucursalId] = resolverDuenoVentaOffline($sesion, $input);     // puede lanzar 409 otra_sesion
    $turnoId = (int) ($input['turno_id'] ?? 0);

    $db->beginTransaction();

    // 1. El turno debe ser de ese cajero en esa sucursal (abierto o cerrado)
    $stmt = $db->prepare("
        SELECT id, estado, UNIX_TIMESTAMP(hora_apertura) AS apertura
        FROM turnos_caja WHERE id = ? AND usuario_id = ? AND sucursal_id = ? FOR UPDATE
    ");
    $stmt->execute([$turnoId, $usuarioId, $sucursalId]);
    $turno = $stmt->fetch();
    if (!$turno) throw new VentaError('El turno de la venta no corresponde a este cajero', 422);

    $incidencias = [];

    // 2. Hora real de la venta, acotada al turno. Todo en segundos Unix: sin zonas horarias de por medio
    $ts = strtotime((string) ($input['creado_at'] ?? ''));
    $ahora = time();
    if ($ts === false || $ts < (int) $turno['apertura'] || $ts > $ahora + 300 || $ts < $ahora - 72 * 3600) {
        $incidencias[] = ['tipo' => 'hora_ajustada', 'detalle' => 'La hora del equipo no era fiable; se usó la del servidor'];
        $ts = $ahora;
    }

    // 3. Productos: se agrupan como en el modo en línea; se registra lo cobrado
    //    Por cada producto:
    //    SELECT p.nombre, p.activo, p.precio, ss.cantidad_disponible, ss.precio_sucursal, ss.disponible_venta
    //    FROM productos p LEFT JOIN stock_sucursal ss ON ss.producto_id = p.id AND ss.sucursal_id = ?
    //    WHERE p.id = ? FOR UPDATE
    //      · sin fila en productos            → VentaError('Producto inexistente', 422)
    //      · inactivo / no habilitado / sin fila de stock → incidencia producto_inactivo
    //      · |precio servidor − precio caja| ≥ 0.005      → incidencia precio_distinto (valor_servidor, valor_caja)
    //      · stock !== null && stock < cantidad            → incidencia stock_insuficiente (faltante)
    //    Stock:  si existe fila en stock_sucursal: UPDATE stock_sucursal SET cantidad_disponible = GREATEST(cantidad_disponible - ?, 0) WHERE …
    //            si NO existe fila en stock_sucursal: omitir UPDATE y registrar movimiento con anterior = 0, posterior = 0
    //    Movimiento: stock_anterior real, stock_posterior = max(anterior − cantidad, 0), motivo "Venta #N (sin conexión)"

    // 4. Importes: total = Σ(precio de la caja × cantidad). Si el total enviado difiere en más de 0.01 → 422
    //    efectivo: monto_recibido del cuerpo, nunca menor que el total; cambio = recibido − total

    // 5. Cabecera
    //    INSERT INTO ventas (total, items_count, sucursal_id, usuario_id, metodo_pago, monto_recibido, cambio,
    //                        turno_id, nota, fecha, uuid_cliente, origen, folio_offline, sincronizada_at)
    //    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, FROM_UNIXTIME(?), ?, 'offline', ?, NOW())

    // 6. Detalle y movimientos (igual que en línea)

    // 7. Turno ya cerrado: el corte se corrige con esta venta
    if ($turno['estado'] === 'cerrado') {
        $db->prepare("
            UPDATE turnos_caja
            SET ventas_sistema = COALESCE(ventas_sistema, 0) + ?,
                diferencia     = COALESCE(diferencia, 0) - ?,
                notas          = TRIM(CONCAT(COALESCE(notas, ''), ' ', ?))
            WHERE id = ?
        ")->execute([$total, $total, "[Venta #{$ventaId} por Bs. " . number_format($total, 2) . " sincronizada tras el cierre]", $turnoId]);
        $incidencias[] = ['tipo' => 'turno_cerrado', 'detalle' => 'Llegó después del cierre del turno; el corte se recalculó'];
    }

    // 8. Incidencias
    foreach ($incidencias as $inc) registrarIncidencia($db, $ventaId, $inc);

    $db->commit();
    return respuestaDeVenta($db, $ventaId, false);
}

function resolverDuenoVentaOffline(array $sesion, array $input): array
{
    $usuarioId  = (int) ($input['usuario_id'] ?? 0);
    $sucursalId = (int) ($input['sucursal_id'] ?? 0);
    if ($usuarioId <= 0 || $sucursalId <= 0) throw new VentaError('Venta sin cajero o sucursal', 422);

    if ($usuarioId === $sesion['usuario_id'] && $sucursalId === $sesion['sucursal_id']) {
        return [$usuarioId, $sucursalId];
    }
    // En nombre del cajero: admin, o encargado con la sucursal a cargo
    if ($sesion['rol'] === 'admin' || ($sesion['rol'] === 'encargado' && puede('cerrar_turno', $sucursalId))) {
        return [$usuarioId, $sucursalId];
    }
    throw new VentaError('Estas ventas pertenecen a otro cajero', 409, 'otra_sesion');
}
```

Detalles que importan:

- `diferencia = monto_cierre − (apertura + ventas − egresos)`: al sumar una venta al sistema, la diferencia **baja** en ese importe. El efectivo ya estaba en el conteo, así que un "sobrante" aparente se corrige solo.
- En el corte actual `calcularVentasTurno()` suma `SUM(total)` sin separar por método de pago; por tanto, al llegar una venta tardía a un turno cerrado, se suma a `ventas_sistema` y ajusta `diferencia` con ese mismo criterio para cualquier método válido (`efectivo` o `qr`).
- `FROM_UNIXTIME()` convierte a la zona horaria de la sesión MySQL, la misma que usan `NOW()` y `CURDATE()` en el resto del sistema. No convertir zonas en PHP.
- Si se lanza `VentaError` dentro de la transacción, hacer `rollBack()` antes de propagar (un `try/catch` que envuelva el cuerpo).
- `respuestaDeVenta()` ahora incluye las incidencias leídas de la tabla.

### 7.3 `reglas.js` — envío

```js
function cuerpoVentaOffline(v) {
    return {
        uuid: v.uuid, origen: 'offline', folio: v.folio,
        usuario_id: v.usuario_id, sucursal_id: v.sucursal_id, turno_id: v.turno_id,
        creado_at: v.creado_at,
        items: v.items.map((i) => ({ id: i.id, nombre: i.nombre, cantidad: i.cantidad, precio: Number(deCentavos(i.precio_centavos)) })),
        metodo_pago: v.metodo_pago,
        monto_recibido: Number(deCentavos(v.recibido_centavos)),
        total: Number(deCentavos(v.total_centavos)),
    };
}

function clasificarRespuesta(status, cuerpo) {
    if (status === 200 && cuerpo && cuerpo.success) return 'ok';
    // HTTP 200 sin JSON válido = portal cautivo Wi-Fi o proxy roto: nunca rechazar la venta
    if (status === 200 && (!cuerpo || typeof cuerpo.success !== 'boolean')) return 'reintentar';
    if (status === 401) return 'sesion';
    if (status === 409 && cuerpo && cuerpo.codigo === 'otra_sesion') return 'otra_sesion';
    if (status === 0 || status >= 500 || status === 408 || status === 429) return 'reintentar';
    return 'rechazada';                    // 4xx restante: la venta no va a pasar tal como está
}
```

### 7.4 `assets/js/pwa/sync.js`

Sin `document` ni `window`: lo cargan la página y el Service Worker.

```js
const PatujuSync = (() => {
    let activo = false;
    const oyentes = new Set();
    const avisar = (p) => oyentes.forEach((fn) => fn(p));

    async function enviarVenta(venta) {
        await PatujuDB.actualizarVenta(venta.uuid, { estado: 'enviando', intentos: venta.intentos + 1 });
        let status = 0, cuerpo = null;
        try {
            const res = await PatujuReglas.fetchConTimeout('ajax/registrar_venta.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify(PatujuReglas.cuerpoVentaOffline(venta)),
            }, 10000);
            status = res.status;
            cuerpo = await res.json().catch(() => null);
        } catch (err) { status = 0; }

        const resultado = PatujuReglas.clasificarRespuesta(status, cuerpo);
        if (resultado === 'ok') {
            await PatujuDB.actualizarVenta(venta.uuid, {
                estado: 'sincronizada', venta_id: cuerpo.venta_id,
                incidencias: cuerpo.incidencias || [], sincronizada_at: new Date().toISOString(), ultimo_error: null,
            });
        } else if (resultado === 'rechazada') {
            await PatujuDB.actualizarVenta(venta.uuid, {
                estado: 'rechazada', ultimo_error: (cuerpo && cuerpo.error) || 'El servidor no aceptó la venta',
            });
        } else {
            await PatujuDB.actualizarVenta(venta.uuid, { estado: 'pendiente' });
        }
        return resultado;
    }

    async function enviarCola() {
        const cuerpo = async () => {
            if (activo) return { parada: 'en_curso' };
            activo = true;
            const resumen = { enviadas: 0, rechazadas: 0, parada: null };
            try {
                await PatujuDB.recuperarEnviando();
                const lista = await PatujuDB.ventasPorEstado('pendiente');
                for (let i = 0; i < lista.length; i++) {
                    avisar({ hechas: i, total: lista.length });
                    const r = await enviarVenta(lista[i]);
                    if (r === 'ok') resumen.enviadas++;
                    else if (r === 'rechazada') resumen.rechazadas++;
                    else { resumen.parada = r; break; }           // reintentar | sesion | otra_sesion
                }
                if (!resumen.parada) await PatujuDB.guardar('ultimo_envio_at', Date.now());
            } finally {
                activo = false;
                avisar(null);
            }
            return resumen;
        };
        const locks = self.navigator && self.navigator.locks;
        if (!locks) return cuerpo();
        return locks.request('patuju-sync', { ifAvailable: true }, (lock) => (lock ? cuerpo() : { parada: 'en_curso' }));
    }

    return { enviarCola, enviarVenta, enCurso: () => activo, alProgreso: (fn) => oyentes.add(fn) };
})();
```

- `recuperarEnviando()` se llama **dentro** del bloqueo: solo así es seguro devolver a `pendiente` lo que quedó en `enviando`.
- Una venta de otro cajero detiene toda la cola. Si en el mismo equipo hay ventas de dos cajeros, se envían en orden cuando entre cada dueño o un encargado; no hay que reordenar.

En `sw.php`, al inicio del script (generando el `?v=` con PHP para que un cambio en `sync.js` siempre invalide la caché HTTP del SW) y al final:

```php
importScripts(
    <?= json_encode('assets/js/pwa/reglas.js?v=' . (filemtime(__DIR__ . '/assets/js/pwa/reglas.js') ?: 1)) ?>,
    <?= json_encode('assets/js/pwa/db.js?v=' . (filemtime(__DIR__ . '/assets/js/pwa/db.js') ?: 1)) ?>,
    <?= json_encode('assets/js/pwa/sync.js?v=' . (filemtime(__DIR__ . '/assets/js/pwa/sync.js') ?: 1)) ?>
);
```

```js
self.addEventListener('sync', (e) => {
    if (e.tag !== 'patuju-ventas') return;
    e.waitUntil(PatujuSync.enviarCola().then((r) => {
        // Rechazar la promesa hace que Android lo reintente más tarde
        if (r.parada === 'reintentar') throw new Error('sin red todavía');
    }));
});
```

En el SW los archivos declaran `const PatujuDB = …` en el ámbito global del worker, igual que en la página; `sync.js` ya usa `self.navigator` para ser válido en ambos.

### 7.5 `app.js` — orquestación

```js
async function sincronizar() {
    if (PatujuConexion.estado() !== 'en_linea') return;
    const r = await PatujuSync.enviarCola();
    otraSesion    = r.parada === 'otra_sesion';
    sesionVencida = r.parada === 'sesion' || sesionVencida;
    if (r.parada === 'reintentar') PatujuConexion.reportar('ping_fallo');
    PatujuCola.avisar();
    if (r.enviadas > 0) { cargarProductos(); cargarTotalDia(); checkTurnoAbierto(); }
    if (r.enviadas > 0 && !r.parada) toast(r.enviadas === 1 ? 'Se envió 1 venta' : 'Se enviaron ' + r.enviadas + ' ventas');
}
```

Se llama: cuando `PatujuConexion.alCambiar` informa `en_linea`; al final de `init()`; desde "Enviar ahora"; y tras `guardarEnEquipo()` si hay conexión. `PatujuSync.alProgreso` y `PatujuCola.alCambiar` llaman a `renderIndicador()`; ahí se reemplazan los valores provisionales del bloque 4.2 por `await PatujuCola.resumen()` y el progreso real.

**Centro de sincronización** (`#modal-sync`, estructura `.modal-overlay` estándar; en ≤768px se ancla abajo como el carrito). Contenido según la sección 3.5 del plan. Reglas:

- Renderizar con `escapeHtml()` cada dato de la venta.
- El foco entra al título al abrir y vuelve al indicador al cerrar; Escape cierra.
- "Enviar ahora" muestra "Enviando…" y queda deshabilitado durante el envío.
- Motivos de rechazo en lenguaje llano: mostrar `ultimo_error` del servidor (ya viene en español) seguido de "Avísale a tu encargado."

**`exportarRespaldo()`** en `cola.js`: pendientes + rechazadas → `Blob` JSON → descarga `patuju-ventas-<sucursal>-<fecha>.json`.

**Sesión vencida:** el modal de 4.0 ahora dice "Tu sesión venció. Inicia sesión para enviar 3 ventas guardadas." cuando hay pendientes. No se abre encima del modal de cobro: si hay un cobro en curso, esperar a que termine.

**`cerrarTurno()`:** al inicio, si `resumen.pendientes > 0`, toast "Tienes N ventas por enviar (Bs. X). Envíalas antes de cerrar el turno." y abrir el centro de sincronización. Reemplazar el `confirm()` y el `alert()` actuales no entra en esta fase.

**`salir()`:**

```js
async function salir() {
    const r = await PatujuCola.resumen();
    if (r.pendientes > 0 && !confirm('Hay ' + r.pendientes + ' ventas guardadas en este equipo que aún no se enviaron. '
        + 'No se pierden, pero solo se envían cuando vuelvas a entrar. ¿Salir de todos modos?')) return;
    PatujuPWA.cerrarSesion();
}
```

### 7.6 Pruebas del bloque

`tests/Support/TestCase.php`: método `sellOffline(array $venta, string $user)` que arma el cuerpo offline con valores por defecto (UUID nuevo, `creado_at` ahora, turno abierto del usuario).

`tests/Integration/VentaOfflineTest.php`: los 14 casos de la tabla del bloque 4.4 del plan, con una corrección: **el método `qr` en modo offline se acepta** (ver 6.2, decisión 3); el caso de rechazo es un método inexistente (`'cheque'` → 422). Casos adicionales:

| Prueba | Afirmaciones |
|---|---|
| `testVentaOfflineUsaLaHoraDeLaCaja` | `creado_at` 40 min atrás (dentro del turno) → `ventas.fecha` ≈ esa hora; `sincronizada_at` ≈ ahora. |
| `testTotalQueNoCuadraConLosItemsResponde422` | `total` distinto de Σ items → 422, sin venta. |
| `testVentaOfflineConQrSeAcepta` | Método `qr` en modo offline → 200; `monto_recibido` = total y `cambio` = 0. |
| `testCorteZSeRecalculaConVentaTardia` | Abrir turno, cerrarlo con conteo = apertura + 14, sincronizar venta de 14 → `diferencia` pasa de 14.00 a 0.00 y `notas` contiene "sincronizada tras el cierre". |
| `testPingGuardaContactoYPendientes` | `POST ping {pendientes: 3}` → columnas del turno actualizadas. |

`tests/js/reglas.test.js`: `clasificarRespuesta` para 200 con `success:true`, **200 sin JSON válido (portal cautivo → `reintentar`)**, 401, 409 con y sin código, 422, 500, 0; `cuerpoVentaOffline` (importes con dos decimales exactos).

**Cierre del bloque:** escenarios 2, 3, 8, 9, 10, 11, 14, 15, 16 y 17 de la matriz del plan. Para el 16 (app cerrada): en DevTools → Application → Service Workers hay un campo "Sync" para disparar la etiqueta `patuju-ventas` a mano.

---

## 8. Bloque 4.5 — Supervisión

### 8.1 Servidor

**`ajax/historial.php`:** agregar al `SELECT` del listado `v.origen`, `v.folio_offline`, `v.sincronizada_at` y `(SELECT COUNT(*) FROM ventas_incidencias i WHERE i.venta_id = v.id AND i.revisada_at IS NULL) AS incidencias_pendientes`. Nuevo filtro opcional `?origen=offline` (validar contra la lista `['online','offline']`).

**`ajax/incidencias.php`** (nuevo):

| Petición | Respuesta |
|---|---|
| `GET ?sucursal_id=X&pendientes=1` | Incidencias con venta, sucursal, cajero, tipo, detalle y valores. Requiere `puede('ver_auditoria_sucursal')`; el filtro de sucursal pasa por `sucursalSolicitadaPermitida()`; sin filtro, el encargado ve sus sucursales (`obtenerSucursalesAsignadas()`) y el admin todas. Límite 200. |
| `POST {accion:'revisar', id}` | Comprueba que la venta de esa incidencia es de una sucursal permitida; `UPDATE … SET revisada_por = ?, revisada_at = NOW() WHERE id = ? AND revisada_at IS NULL`. |

Mismo patrón de permisos que `turno_caja.php?auditoria`: una sucursal manipulada en la URL responde 403.

**`ajax/turno_caja.php?abiertos=1`:** el `SELECT t.*` ya trae las columnas nuevas; añadir `sin_contacto_seg` = `TIMESTAMPDIFF(SECOND, t.ultimo_contacto_at, NOW())` para que el cliente no dependa de su reloj.

### 8.2 Interfaz

| Dónde | Cambio |
|---|---|
| Auditoría de ventas (encargado y admin) | Etiqueta "Sin conexión" junto al número de venta; en el detalle, folio provisional y hora de llegada. Filtro "Solo ventas sin conexión". |
| Auditoría → nueva lista "Diferencias por revisar" | Una fila por incidencia: tipo en palabras ("Faltó stock", "Precio distinto", "Llegó tras el cierre", "Producto no habilitado", "Hora corregida"), detalle, venta, cajero, botón "Marcar como revisada". Estado vacío: "No hay diferencias por revisar." |
| Turnos abiertos (encargado) | Si `sin_contacto_seg > 120` o `pendientes_reportados > 0`: línea "Sin contacto desde 10:42 · 3 ventas por enviar" con el icono `wifi-off` y tono de aviso. |
| Cierre supervisado | Si el turno tiene `pendientes_reportados > 0`, texto de advertencia dentro del diálogo de cierre antes del botón de confirmar. |
| Exportación CSV de ventas | Columnas "Origen" y "Folio provisional". |

Reutilizar las clases de tablas y etiquetas que ya usan `encargado.js` y `admin.js`; revisar esos archivos antes de crear estilos nuevos.

### 8.3 Pruebas

`tests/Integration/IncidenciasTest.php`: caja → 403; encargado ve solo sus sucursales; sucursal ajena en la URL → 403; marcar revisada registra quién y cuándo; marcar dos veces no cambia el primer registro; admin ve todas. Ampliar `HistorialTest` (campos nuevos y filtro `origen`) y `TurnoCajaTest` (`abiertos` con contacto).

---

## 9. Bloque 4.6 — Cierre

1. **Matriz manual** del plan (28 escenarios) en una tablet y un celular Android reales, con la app instalada, teclado virtual, portal cautivo simulado y cortes de red reales (modo avión).
2. **Accesibilidad:** recorrer con teclado todo lo nuevo; TalkBack en el indicador, la franja, el cobro sin conexión y el centro de sincronización; contraste de los textos sobre `--color-warning-bg` y `--color-danger-bg`; zoom al 200% sin desbordes.
3. **Rendimiento:** medir el tiempo entre el toque en "Cobrar sin conexión" y el toast (objetivo < 150 ms en el celular más modesto disponible). Lighthouse en `index.php`: instalable, accesibilidad ≥ 90.
4. **Documentación:**
   - `README.md`: instalar la app; qué hacer sin conexión; `node --test tests/js/`.
   - `GUIA_DESPLIEGUE_Y_PRUEBAS.md`: HTTPS obligatorio; `PWA_ENABLED`; carpeta de sesiones propia; `adb reverse`; cómo desactivar optimización de batería para Chrome/Patujú Caja en Android (MIUI/One UI/Doze); cómo forzar la actualización.
   - `.env.example`: `PWA_ENABLED=1`.
   - `ARQUITECTURA.md`, `ROADMAP.md`, `estado_en_desarrollo.md`: Fase 4 completada.
   - `IT_PWA.md`: corregir la afirmación de que ya existía un Service Worker.
   - `docs/GUIA_CAJA_SIN_CONEXION.md`: una página para cajeros y encargados (qué significa cada estado del indicador; cómo configurar la tablet Android sin ahorro agresivo de batería; qué hacer si al final del día no volvió la señal: no borrar datos del navegador, no desinstalar, avisar al encargado, descargar respaldo).
5. **Despliegue:** respaldo de la BD → subir archivos → `actualizar_bd.php` → prueba de humo (login, venta en línea, instalar, venta sin conexión, envío) → piloto de una semana en una sucursal → resto.

---

## 10. Errores frecuentes

| Error | Consecuencia | Cómo evitarlo |
|---|---|---|
| Generar el UUID en cada intento de envío | Reintentar duplica la venta | El UUID nace al abrir el cobro y no cambia hasta que la venta termina. |
| Decidir el estado con `navigator.onLine` | Wifi sin internet = "en línea" y cobros colgados 8 s | Solo el ping y los fallos reales deciden. |
| Guardar respuestas de `ajax/*` en la caché del SW | Stock y turnos viejos presentados como actuales | El SW no toca `ajax/`. Los datos van a IndexedDB, de forma explícita. |
| `await fetch()` dentro de una transacción de IndexedDB | `TransactionInactiveError` | Leer, cerrar la transacción, hacer la red, abrir otra para escribir. |
| `skipWaiting()` en `install` o recargar la página al cambiar el SW | La app se recarga a mitad de un cobro | El SW nuevo entra al reabrir la caja; la página nunca se recarga sola. |
| Guardar los estáticos sin su `?v=` | Página nueva con `app.js` viejo (o al revés) | La clave de caché es la URL completa; `ignoreSearch` solo como último recurso sin red. |
| Usar `100vh` en un alto nuevo | Con la escala del 110% el elemento se sale de la pantalla | Dividir por `var(--ui-zoom)`, como en `zoom.css`. |
| Rutas absolutas (`/assets/...`) en el SW o el manifest | Funciona en producción y falla en `/patuju/` (o al revés) | Siempre relativas. |
| Sumar importes con decimales | Totales con un centavo de diferencia | Centavos enteros en `reglas.js`. |
| Tratar un 5xx como rechazo definitivo | Una caída del servidor marca ventas buenas como rechazadas | 5xx, 408, 429 y errores de red = reintentar. |
| Borrar la cola al cerrar sesión | Ventas perdidas | Al salir solo se borra la copia de `index.php`. |
| Enviar ventas ajenas con la sesión actual | Ventas a nombre del cajero equivocado | El cuerpo lleva el dueño; el servidor responde 409 `otra_sesion`. |
| Convertir zonas horarias en PHP | Ventas con la hora corrida | Segundos Unix de punta a punta y `FROM_UNIXTIME()`. |
| Olvidar `schema.sql` o `actualizar_bd.php` | Instalaciones nuevas o existentes rotas | Todo cambio de BD va en los dos. |
| Usar "offline", "sync", "caché" en la interfaz | El cajero no entiende el mensaje | "Sin conexión", "por enviar", "guardada en este equipo". |
| Probar solo con el modo "Offline" de DevTools | No aparecen los casos de señal inestable, portales cautivos ni teclado virtual | Modo avión, wifi sin internet y equipos Android reales. |
| Usar `AbortSignal.timeout()` o `crypto.randomUUID()` sin fallback | `TypeError` en tablets Android con Chrome < 103 y la caja queda inutilizable | Usar `PatujuReglas.fetchConTimeout()` (`AbortController`) y `PatujuReglas.generarUuid()`. |
| Dejar cookie de sesión con `lifetime: 0` | Android borra la sesión al matar la PWA por memoria o al reiniciar el equipo | Fijar `lifetime = 43200` junto con `gc_maxlifetime` en `config/auth.php` y cargarlo en `login.php`. |
| Tratar HTTP 200 sin JSON como `ping_ok` o `rechazada` | Un Wi-Fi con portal cautivo marca ventas buenas como rechazadas | Exigir JSON `{ok: true}` en `ping.php` y tratar 200 no-JSON como `reintentar` en `sync.js`. |
| Precargar imágenes sin el `?v=` que usa `resolverImagen()` | Las fotos en caché no coinciden con el `<img src>` y se ven rotas offline | Precargar con `resolverImagen(p)` y usar fallback `ignoreSearch: true` en `sw.php`. |
| Devolver una venta duplicada por UUID sin verificar permisos | Fuga de datos si otro cajero o sucursal reenvía un UUID ajeno | Validar dueño/sucursal/supervisor en `asegurarPermisoSobreVentaExistente()` antes de responder. |
