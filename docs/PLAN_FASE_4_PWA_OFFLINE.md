# Plan de Fase 4 — Caja que sigue vendiendo sin internet (PWA + offline)

**Fecha:** 2026-11-10
**Estado:** plan aprobado en sus decisiones de negocio; listo para implementar por bloques.
**Guía paso a paso:** [GUIA_IMPLEMENTACION_FASE_4.md](GUIA_IMPLEMENTACION_FASE_4.md) (código, funciones y verificación por bloque)
**Documentos relacionados:** [ROADMAP.md](ROADMAP.md) · [estado_en_desarrollo.md](estado_en_desarrollo.md) · [IT_PWA.md](IT_PWA.md) (justificación general) · [ARQUITECTURA.md](ARQUITECTURA.md)

Este documento es el traspaso para quien implemente. Cada bloque (4.0 a 4.6) se puede desplegar y verificar por separado y corresponde a un commit o a un grupo pequeño de commits.

---

## 1. Qué resuelve esta fase

Las cajas de las sucursales entran a un servidor central por internet. Hoy, si la señal de la sucursal cae en plena mañana, la caja deja de cobrar: `procesarVentaConfirmada()` muestra "Error de conexión" y la venta no existe en ningún lado.

Al terminar la fase:

1. La caja se instala como aplicación en la tablet o el celular Android y abre aunque no haya señal.
2. El cajero sigue cobrando en efectivo sin conexión. Cada venta queda guardada en el equipo.
3. Al volver la señal, las ventas se envían solas, sin duplicarse, y el arqueo cuadra con el efectivo.
4. El encargado ve qué ventas se hicieron sin conexión y qué diferencias dejaron (stock, precios).

### Decisiones ya tomadas (2026-11-10)

| Tema | Decisión |
|---|---|
| Alcance | Solo la **vista Caja** (`index.php`) funciona sin conexión. Encargado y Admin siguen necesitando conexión y lo dicen con claridad. |
| Stock al sincronizar | **Registrar y avisar.** La venta ya ocurrió: se registra siempre, el stock no baja de 0 y el faltante queda como incidencia para el encargado. |
| Pagos sin conexión | **Solo efectivo.** QR y tarjeta se deshabilitan con una explicación visible. |
| Servidor | **Central en internet**, con dominio y HTTPS. |
| Equipos | **Tablet Android y celular Android** con Chrome. No se optimiza para iOS ni escritorio en esta fase (deben seguir funcionando en línea como hoy). |

### Fuera de alcance

- Abrir turno, registrar egresos y cerrar turno (Corte Z) sin conexión.
- Paneles de Encargado y Admin sin conexión.
- Login sin conexión.
- Sincronización entre un servidor local por sucursal y la central.
- Notificaciones push.

---

## 2. Lo que hay hoy (verificado en el código)

Hechos que condicionan el diseño. Quien implemente debe partir de aquí y no de [IT_PWA.md](IT_PWA.md).

| Hallazgo | Dónde | Consecuencia |
|---|---|---|
| **No existe ningún Service Worker ni manifest.** `IT_PWA.md` afirma que ya hay uno "desarrollado y completo"; no es cierto en este repositorio. | raíz del proyecto | Se construye desde cero. Corregir esa afirmación en `IT_PWA.md` en el bloque 4.6. |
| La tipografía se carga de Google Fonts con `@import`. | `assets/css/styles.css:6` | Sin conexión la app pierde la fuente. Hay que servir Inter desde el propio servidor. |
| Un 401 redirige de inmediato a `login.php`. | `assets/js/app.js:8-15` | Si la sesión vence con un carrito armado o con ventas por enviar, el cajero pierde el contexto. Hay que reemplazarlo por un aviso que conserve el carrito. |
| La venta no tiene identificador propio del cliente. | `ajax/registrar_venta.php`, tabla `ventas` | Si la respuesta se pierde por la red después del `commit`, reintentar duplica la venta. Es un defecto actual, independiente del modo offline; se corrige en 4.0. |
| El servidor toma usuario, sucursal y turno de la sesión, y exige turno abierto y stock suficiente. | `ajax/registrar_venta.php:41-98` | Una venta offline llega tarde: el turno puede estar cerrado, el stock puede no alcanzar y el precio pudo cambiar. Hace falta un modo de registro tolerante y auditable. |
| `ventas.fecha` es `DEFAULT CURRENT_TIMESTAMP`. | `database/schema.sql:170-189` | Una venta sincronizada dos horas después aparecería a la hora equivocada en los gráficos de hora pico. Hay que guardar la hora real de la venta. |
| `index.php` se renderiza en el servidor con la sucursal y el rol, pero no expone `usuario_id` ni el nombre del cajero. | `index.php:33` | La cola local necesita saber de quién es cada venta. Se agregan `data-usuario-id` y `data-usuario-nombre`. |
| La sesión PHP usa el tiempo de vida por defecto. | `config/auth.php:7-15` | Con el valor por defecto de PHP (24 min de inactividad) una caja quieta pierde la sesión a media mañana. Se fija una duración acorde a un turno. |
| En móvil (≤768px) la barra superior oculta sucursal, total del día y reloj. | `assets/css/styles.css:1382-1420` | El indicador de conexión debe entrar en esa barra compacta y seguir visible a 360px. |
| `tests/` usa el servidor embebido de PHP, que **no lee `.htaccess`**. | `tests/Support/Server.php` | Las cabeceras del Service Worker se emiten desde PHP, no desde Apache, para poder probarlas. |
| `.htaccess` bloquea `.md`, `.sql`, `.env`, `.ini`, `.log`, `.bak`. | `.htaccess:31` | `manifest.webmanifest`, `sw.php` y `offline.html` no chocan con esas reglas. |
| Node 26 y `C:\xampp\php\php.exe` están disponibles en el equipo de desarrollo. | — | La lógica pura de la cola se puede probar con `node --test` sin instalar dependencias. |

---

## 3. Experiencia de uso

La caja es una herramienta de trabajo: mañana de hora pico, fila de clientes, una mano ocupada, tablet o celular. La regla que ordena todo lo demás:

> **Cobrar nunca se bloquea por la red. El estado de la conexión siempre se ve, y nunca grita.**

Estar sin conexión no es un error del cajero ni del sistema: se muestra con el color de aviso (`--color-warning`), no con el de peligro. El rojo queda para lo que requiere una acción (una venta rechazada, la sesión vencida).

### 3.1 Indicador de conexión (barra superior)

Un único control, siempre visible, que al tocarlo abre el Centro de sincronización (3.5). Cada estado tiene icono y texto; el color no es la única señal.

| Estado | Icono | Texto en tablet | En celular (≤768px) | Tono |
|---|---|---|---|---|
| En línea, nada por enviar | `wifi` | En línea | solo icono | neutro |
| Sin conexión | `wifi-off` | Sin conexión · 3 por enviar | icono + contador | aviso |
| Enviando | `refresh` girando | Enviando 2 de 5 | icono + "2/5" | neutro |
| Requiere atención | `warning` | Revisar 1 venta / Inicia sesión | icono + contador | peligro |

- Zona táctil mínima de 48×48px aunque el icono sea más chico.
- `aria-label` completo en la variante de solo icono ("Sin conexión, 3 ventas por enviar").
- Los cambios de estado se anuncian una vez en una región `aria-live="polite"`; los pings periódicos no anuncian nada.
- El giro del icono solo ocurre mientras hay envío real y se detiene con `prefers-reduced-motion`.
- Histéresis: la caja pasa a "sin conexión" tras **un** fallo de red de una venta o **dos** pings fallidos seguidos, y vuelve a "en línea" con un ping correcto. Evita que el indicador parpadee con una señal inestable.

### 3.2 Franja sin conexión

Una línea fija bajo la barra superior, solo mientras no hay conexión. No es un modal ni un toast: no tapa el catálogo ni pide cerrar nada.

- Primera vez en la sesión: "Sin conexión. Sigue cobrando en efectivo: las ventas se guardan en este equipo y se envían solas al volver la señal."
- Después: "Sin conexión · solo efectivo".
- Al recuperar la conexión se reemplaza durante unos segundos por "Conexión recuperada · enviando 3 ventas" y luego desaparece.
- El catálogo reserva la altura de la franja para que nada salte al aparecer.

### 3.3 Cobro sin conexión

El modal de cobro es el mismo. Cambia lo mínimo:

- Efectivo queda seleccionado. QR y Tarjeta se ven deshabilitados (atributo `disabled`, no solo opacidad) con un texto de ayuda debajo: "QR y tarjeta necesitan conexión".
- El botón principal dice **"Cobrar sin conexión"** en vez de "Confirmar y Registrar Venta".
- La confirmación es inmediata (objetivo: menos de 150 ms desde el toque), porque no se espera a la red.
- Toast de éxito con su propio icono: "Venta guardada en este equipo · P-0007". En línea sigue siendo "Venta #1234 registrada — Bs. 19.00".
- Si la caja creía estar en línea y la petición no responde en 8 segundos, la venta **no falla**: se guarda en el equipo con el mismo identificador y el cajero ve el mismo toast de venta guardada. El botón muestra "Guardando…" mientras tanto y no permite un segundo toque.

### 3.4 Ticket, historial y total del día

- **Ticket:** el número de venta no existe hasta sincronizar. Se imprime "Ticket provisional P-0007" y la línea "Registrado sin conexión". El folio provisional se guarda también en el servidor para poder relacionar el papel con la venta.
- **Historial de hoy:** las ventas por enviar aparecen primero, con la etiqueta "Por enviar" y su folio en lugar del número. Sin conexión, el historial muestra solo lo que hay en el equipo y lo dice: "Sin conexión: ves las ventas guardadas en este equipo."
- **Total del día** (barra superior en tablet): "Bs. 1.240,00 (53 ventas) + 3 por enviar".

### 3.5 Centro de sincronización

Se abre al tocar el indicador. En celular es una hoja inferior (mismo patrón que el carrito); en tablet, el modal estándar.

1. **Cabecera:** estado actual y "Último envío: hoy 10:42".
2. **Por enviar:** lista con folio, hora, resumen de productos y total; al pie, cantidad y suma. Botón **"Enviar ahora"**; sin conexión queda deshabilitado con el motivo al lado ("Se enviarán solas al volver la señal").
3. **Necesitan revisión:** solo aparece si hay ventas rechazadas. Cada una muestra el motivo en lenguaje llano y qué hacer ("Avísale a tu encargado").
4. **Enviadas hoy:** plegado por defecto. Cada venta muestra su número definitivo y, si dejó incidencias, una etiqueta ("Stock ajustado", "Precio distinto").
5. **Descargar respaldo:** baja un archivo con las ventas por enviar. Es la salida de emergencia si hay que cambiar de equipo.
6. **Instalar aplicación:** visible solo si el navegador lo permite y la app no está instalada.

Estado vacío: "Todo al día. No hay ventas por enviar."

### 3.6 Turno sin conexión

- **Sin turno abierto y sin conexión:** el modal de apertura explica "Necesitas conexión para abrir el turno" y ofrece "Reintentar". No se puede vender.
- **Resumen (Corte X):** el servidor no responde, así que se muestra un estimado local rotulado: "Estimado con los datos de este equipo. El resumen exacto aparece al volver la conexión."
- **Egreso y cierre:** deshabilitados con el motivo visible.
- **Cierre con ventas por enviar (ya en línea):** se bloquea con "Tienes 3 ventas por enviar (Bs. 84,00). Envíalas antes de cerrar el turno." y un botón "Enviar ahora".
- **Salir con ventas por enviar:** confirmación explícita: "Hay 3 ventas guardadas en este equipo que aún no se enviaron. No se pierden, pero solo se envían cuando vuelvas a entrar. ¿Salir de todos modos?"

### 3.7 Sesión vencida

Al volver la conexión puede que la sesión del servidor ya no exista. En vez de redirigir:

- Modal: "Tu sesión venció. Inicia sesión para enviar 3 ventas guardadas." Botón "Iniciar sesión".
- El carrito en curso y la cola se conservan en el equipo y reaparecen al volver.
- Si quien inicia sesión es **otro cajero**, las ventas guardadas no se envían a su nombre. El centro de sincronización muestra: "Estas ventas son de María. Debe iniciar sesión María o un encargado para enviarlas."
- Un encargado o admin con permiso sobre la sucursal sí puede enviarlas; quedan registradas a nombre del cajero original.

### 3.8 Catálogo y stock sin conexión

- El catálogo, los precios y las imágenes vienen de la última carga en línea.
- Si esa carga tiene más de 12 horas: "Precios y productos de ayer 18:40. Se actualizan al volver la conexión."
- El stock local se descuenta con cada venta para que el número sea útil, pero se rotula "Stock aprox." y **no bloquea**: un producto en 0 sigue vendible con la etiqueta "Verifica en vitrina". Motivo: el encargado pudo registrar una horneada que este equipo no vio.
- En línea, el comportamiento actual (bloqueo por stock) no cambia.

### 3.9 Instalación y actualización

- **Instalar:** no se interrumpe al cajero con un aviso al cargar. El acceso está en la pantalla de login (un botón secundario "Instalar Patujú Caja") y en el centro de sincronización. Se oculta si la app ya corre instalada.
- **Actualizar:** cuando hay una versión nueva, aparece un aviso discreto "Hay una versión nueva" con el botón "Actualizar". Nunca se recarga sola, y el botón se deshabilita mientras hay un carrito armado o un modal abierto.
- **Paneles sin conexión:** `encargado.php`, `admin.php` y `login.php` muestran una página propia: "Este panel necesita conexión", con "Reintentar" y, si corresponde, "Ir a Caja".

### 3.10 Reglas de interfaz para todo lo nuevo

- Usar los tokens de `styles.css` (`--color-warning-bg`, `--color-surface-2`, `--radius-*`, `--transition`); ningún color nuevo escrito a mano y ningún `style=""` en línea en el HTML nuevo.
- Iconos nuevos en `assets/img/icons.svg` con el mismo trazo (24×24, `stroke-width="2"`, extremos redondeados): `wifi`, `wifi-off`, `cloud-up`, `cloud-check`.
- Importes con cifras tabulares (`font-variant-numeric: tabular-nums`) para que los totales no bailen.
- Texto mínimo de 14px en la franja y las etiquetas; contraste AA sobre los fondos de aviso (el par `--color-warning` sobre `--color-warning-bg` ya cumple).
- Todo control nuevo se alcanza con teclado y tiene foco visible; los modales nuevos atrapan y devuelven el foco y se cierran con Escape.
- Verificar a 360px, 768px y 1024px, en vertical y horizontal.

---

## 4. Arquitectura

```text
┌──────────────────────────── Navegador (Chrome Android) ────────────────────────────┐
│                                                                                    │
│  index.php (vista Caja)                                                            │
│   ├─ app.js ............ interfaz de caja (existente, se adapta)                    │
│   ├─ pwa/reglas.js ..... lógica pura: importes, folio, estados, reintentos         │
│   ├─ pwa/db.js ......... IndexedDB "patuju-pos"                                    │
│   ├─ pwa/conexion.js ... estado de la conexión (ping + fallos de red)              │
│   ├─ pwa/cola.js ....... ventas por enviar                                         │
│   ├─ pwa/sync.js ....... envío de la cola (sin DOM; reutilizable desde el SW)      │
│   └─ pwa/pwa.js ........ registro del SW, instalar, actualizar                     │
│                                                                                    │
│  sw.php (Service Worker)                                                           │
│   ├─ precache del armazón (CSS, JS, iconos, fuente, offline.html)                  │
│   ├─ index.php: red primero, copia guardada si no hay red                          │
│   ├─ ajax/*: nunca se guardan (pasan directo a la red)                             │
│   └─ Background Sync: envía la cola aunque la app esté cerrada                     │
└────────────────────────────────────────────────────────────────────────────────────┘
                                         │ HTTPS
┌──────────────────────────────── Servidor central ──────────────────────────────────┐
│  ajax/ping.php ............. ¿hay red y sesión? + reporta ventas pendientes        │
│  ajax/registrar_venta.php .. modo en línea (estricto) y modo offline (tolerante)   │
│  config/venta_servicio.php . lógica de registro compartida por ambos modos         │
│  ventas (+uuid, origen, folio, sincronizada_at) · ventas_incidencias               │
└────────────────────────────────────────────────────────────────────────────────────┘
```

### 4.1 Principios

1. **Los datos viven en IndexedDB, no en la caché del Service Worker.** El SW solo guarda el armazón (archivos). Catálogo, turno y ventas se guardan de forma explícita desde la aplicación, donde se pueden probar y depurar.
2. **Idempotencia de punta a punta.** Cada venta nace con un UUID en el cliente antes del primer intento. El servidor nunca registra dos veces el mismo UUID.
3. **La venta offline es un hecho, no una solicitud.** El servidor la registra y documenta las diferencias; no la rechaza por stock, precio o turno cerrado.
4. **El modo en línea no cambia de comportamiento**, salvo que ahora también envía el UUID.
5. **Sin dependencias nuevas.** JavaScript clásico como el actual (sin empaquetador), PHP sin librerías extra.

### 4.2 Archivos

**Nuevos**

| Archivo | Contenido |
|---|---|
| `manifest.webmanifest` | Nombre, iconos, colores, `display: standalone`, `start_url: index.php`, `scope: ./`. |
| `sw.php` | Service Worker servido por PHP para calcular la versión a partir de los archivos (ver 4.4). |
| `offline.html` | Página sin conexión para login y paneles. Autocontenida (CSS en línea, sin recursos externos). |
| `assets/js/pwa/reglas.js` | Funciones puras, cargables en navegador, SW y Node. |
| `assets/js/pwa/db.js` | Apertura y migraciones de IndexedDB; operaciones por almacén. |
| `assets/js/pwa/conexion.js` | Máquina de estados de conexión y latido. |
| `assets/js/pwa/cola.js` | Alta, lectura y cambio de estado de ventas por enviar. |
| `assets/js/pwa/sync.js` | Envío de la cola. Sin acceso al DOM. |
| `assets/js/pwa/pwa.js` | Registro del SW, instalación, aviso de versión nueva. |
| `assets/fonts/inter-var.woff2` | Inter variable, subconjunto latino (licencia OFL). |
| `assets/img/pwa/icon-192.png`, `icon-512.png`, `maskable-512.png` | Iconos de la app, generados desde `favicon.svg`. |
| `ajax/ping.php` | Latido autenticado. |
| `config/venta_servicio.php` | `registrarVenta()` compartido por los dos modos. |
| `tests/Integration/VentaIdempotenciaTest.php`, `VentaOfflineTest.php`, `PingTest.php`, `PwaAssetsTest.php` | Pruebas de servidor. |
| `tests/js/*.test.js` | Pruebas de `reglas.js` con `node --test`. |

**Modificados**

| Archivo | Cambio |
|---|---|
| `index.php` | `<link rel="manifest">`, `theme-color`, atributos `data-usuario-id` y `data-usuario-nombre`, indicador y franja, centro de sincronización, scripts `pwa/*`. |
| `login.php` | Manifest, registro del SW, botón de instalar, mensaje sin conexión. |
| `logout.php` | Sin cambios de lógica; el cliente avisa al SW antes de navegar para borrar la copia de `index.php`. |
| `assets/js/app.js` | Cobro con UUID y cola, 401 sin redirección dura, catálogo y turno desde el equipo, historial y total con pendientes, borrador de carrito. |
| `assets/css/styles.css` | `@font-face` local en lugar del `@import`; estilos del indicador, franja, centro de sincronización y estados deshabilitados. |
| `assets/img/icons.svg` | Cuatro iconos nuevos. |
| `ajax/registrar_venta.php` | Delegar en `venta_servicio.php`; aceptar `uuid` y `origen`. |
| `ajax/turno_caja.php` | Turnos abiertos con último contacto y pendientes; recálculo del Corte Z si llegan ventas tardías. |
| `ajax/historial.php` | Devolver `origen`, `folio_offline` y cantidad de incidencias por venta. |
| `config/auth.php` | Duración de sesión acorde a un turno. |
| `database/schema.sql`, `actualizar_bd.php` | Columnas e índices nuevos, tabla `ventas_incidencias` (pasos 10 a 12, idempotentes). |
| `assets/js/encargado.js`, `encargado.php`, `assets/js/admin.js`, `admin.php` | Etiqueta "Sin conexión" en ventas, lista de incidencias, último contacto de cada caja. |
| `.htaccess` | Tipo MIME de `.webmanifest`; caché larga para `assets/fonts/`. |
| `README.md`, `docs/*` | Operación, pruebas y estado. |

### 4.3 Datos en el equipo (IndexedDB `patuju-pos`, versión 1)

| Almacén | Clave | Contenido |
|---|---|---|
| `kv` | `clave` | `sesion` (usuario_id, usuario_nombre, rol, sucursal_id, sucursal_nombre, guardado_at) · `turno` (id, hora_apertura, monto_apertura) · `dispositivo_id` (UUID del equipo) · `folio_seq` (fecha + contador) · `borrador_carrito` · `ultimo_envio_at` |
| `catalogo` | `sucursal_id` | La respuesta completa de `ajax/productos.php` y `actualizado_at`. |
| `ventas` | `uuid` | Una fila por venta hecha sin conexión (estructura abajo). Índices: `estado`, `creado_at`. |

```js
// Registro del almacén "ventas"
{
  uuid: "0f8b…",               // crypto.randomUUID()
  folio: "P-0007",             // provisional, por equipo y día
  usuario_id: 5, usuario_nombre: "María",
  sucursal_id: 1, turno_id: 42,
  items: [{ id: 1, nombre: "Salteña Grande de Carne", cantidad: 2, precio_centavos: 700 }],
  total_centavos: 1400,
  metodo_pago: "efectivo",
  recibido_centavos: 2000, cambio_centavos: 600,
  creado_at: "2026-11-10T11:42:07.120Z",   // hora real de la venta, en UTC
  estado: "pendiente",          // pendiente → enviando → sincronizada | rechazada
  intentos: 0, ultimo_error: null,
  venta_id: null, incidencias: [], sincronizada_at: null
}
```

- Los importes se guardan y se suman en **centavos enteros**; solo se convierten a decimal al mostrar o enviar. Evita errores de coma flotante en totales.
- Las ventas sincronizadas se conservan 48 horas (historial y reimpresión) y luego se borran. Las pendientes y rechazadas **nunca** se borran solas.
- Al iniciar se pide `navigator.storage.persist()` para que Android no desaloje los datos bajo presión de almacenamiento.
- Si al iniciar quedó alguna venta en `enviando` (la app se cerró a mitad de un envío), vuelve a `pendiente`. El UUID garantiza que reenviarla no duplica.

### 4.4 Service Worker (`sw.php`)

Se sirve por PHP para que la versión se calcule sola: un hash de las fechas de modificación de los archivos del armazón. Desplegar archivos nuevos cambia el hash, el navegador detecta un SW distinto y lo instala. Nadie tiene que acordarse de subir un número de versión.

```php
// sw.php (esquema)
header('Content-Type: application/javascript; charset=utf-8');
header('Cache-Control: no-cache');          // el navegador siempre revalida el SW
$armazon = ['assets/css/styles.css', 'assets/js/app.js', /* … */];
$version = substr(sha1(implode('|', array_map(
    fn($f) => $f . filemtime(__DIR__ . '/' . $f), $armazon))), 0, 12);
// Interruptor de emergencia: PWA_ENABLED=0 en .env sirve un SW que se desinstala solo
```

- No inicia sesión ni toca la base de datos.
- Rutas **relativas** siempre: el proyecto corre en `/patuju/` en XAMPP y en la raíz en producción.

| Petición | Estrategia |
|---|---|
| Armazón (`styles.css`, `app.js`, `pwa/*.js`, `icons.svg`, fuente, iconos, `default.png`, `offline.html`) | Precache al instalar, en una caché con la versión en el nombre. Se sirve de la caché. |
| `assets/img/*` de productos | Caché primero; se llenan cuando el catálogo carga en línea, para que las fotos existan sin conexión. |
| Navegación a `index.php` | Red primero con límite de 4 s; si no hay red, la última copia guardada; si no hay copia, `offline.html`. Solo se guarda una respuesta 200 que no venga de una redirección (nunca se guarda la página de login en su lugar). |
| Navegación a `login.php`, `encargado.php`, `admin.php`, `logout.php` | Solo red; sin red, `offline.html`. |
| `ajax/*` | El SW no interviene. |
| `landing.php`, `assets/css/landing.css`, `assets/img/landing/*` y todo lo demás | El SW no interviene: la web pública queda igual que hoy. |

- **Activación:** el SW nuevo espera. Solo toma el control cuando el cajero toca "Actualizar" (mensaje `SKIP_WAITING`) y la página se recarga una vez. Al activarse borra las cachés de versiones anteriores.
- **Salir:** antes de ir a `logout.php`, la página envía el mensaje `CERRAR_SESION` y el SW borra la copia de `index.php` (contiene nombre de sucursal y rol). La cola de ventas **no** se borra al salir.
- **Background Sync:** al encolar una venta se registra la etiqueta `patuju-ventas`. Cuando Android recupera la señal, el SW ejecuta el mismo `sync.js` con `importScripts`, aunque la app esté cerrada. Si la sesión venció, se detiene sin error y el envío se completa al abrir la app.

### 4.5 Estado de conexión (`conexion.js`)

```text
                 ping OK                          fallo de red en venta / 2 pings fallidos
   ┌──────────┐ ───────────▶ ┌──────────┐ ─────────────────────────────────▶ ┌──────────────┐
   │ iniciando│              │ en_linea │                                    │ sin_conexion │
   └──────────┘ ◀─────────── └──────────┘ ◀───────────────────────────────── └──────────────┘
        sin red y hay datos        │  hay pendientes        ping OK                  
                                   ▼
                            ┌──────────────┐  401 / otra sesión / rechazo   ┌──────────┐
                            │ sincronizando│ ─────────────────────────────▶ │ atencion │
                            └──────────────┘                                └──────────┘
```

- `navigator.onLine` y los eventos `online`/`offline` solo sirven de pista para adelantar un ping; nunca deciden el estado. Una tablet conectada a un wifi sin salida a internet informa "online".
- Latido a `ajax/ping.php`: cada 30 s en línea; sin conexión, 5 s → 10 s → 20 s → 30 s (máximo). Se pausa con la pestaña oculta y se dispara al volver a ser visible.
- Límite de 5 s por ping y 8 s por venta, con `AbortController`.
- En estado `sin_conexion`, cobrar **no intenta la red**: guarda directo en el equipo. Es lo que hace el cobro instantáneo.

### 4.6 Envío de la cola (`sync.js`)

Se dispara al pasar a `en_linea`, al iniciar la app, al encolar una venta estando en línea, al volver a ser visible la pestaña y con "Enviar ahora".

- Una venta por petición, en orden de `creado_at`. Con señal inestable el envío se retoma donde quedó.
- `navigator.locks.request('patuju-sync', { ifAvailable: true })` impide que dos pestañas o la página y el SW envíen a la vez. La idempotencia del servidor es la segunda barrera.

| Respuesta del servidor | Qué hace el cliente |
|---|---|
| 200 `success` (o `duplicada: true`) | Marca `sincronizada`, guarda `venta_id` e incidencias, sigue con la siguiente. |
| Error de red, tiempo agotado, 5xx | Detiene el envío, vuelve a `sin_conexion`, la venta queda `pendiente`. |
| 401 | Detiene el envío. Estado `atencion` con "Inicia sesión para enviar…". |
| 409 `otra_sesion` | Detiene el envío. Estado `atencion` con el nombre del cajero dueño de las ventas. |
| 422 (venta inválida: producto inexistente, método no permitido, datos corruptos) | Marca `rechazada` con el motivo, sigue con la siguiente. |

Tras cada envío completo se refrescan catálogo, turno y total del día.

### 4.7 Servidor

#### Contrato de `ajax/registrar_venta.php`

```jsonc
// En línea (igual que hoy, más el uuid)
{ "uuid": "0f8b…", "items": [{ "id": 1, "cantidad": 2 }],
  "metodo_pago": "efectivo", "monto_recibido": 20 }

// Offline (enviado por sync.js)
{ "uuid": "0f8b…", "origen": "offline", "folio": "P-0007",
  "usuario_id": 5, "sucursal_id": 1, "turno_id": 42,
  "creado_at": "2026-11-10T11:42:07.120Z",
  "items": [{ "id": 1, "nombre": "Salteña Grande de Carne", "cantidad": 2, "precio": 7.00 }],
  "metodo_pago": "efectivo", "monto_recibido": 20.00, "total": 14.00 }

// Respuesta offline
{ "success": true, "venta_id": 1234, "duplicada": false,
  "incidencias": [{ "tipo": "stock_insuficiente", "producto_id": 1, "detalle": "Faltaron 2 u." }] }
```

#### Reglas de `registrarVenta()` (`config/venta_servicio.php`)

Comunes a ambos modos:

1. `uuid` con formato UUID v4; si falta en modo en línea se acepta (clientes viejos durante el despliegue), en modo offline es obligatorio (422).
2. Si el `uuid` ya existe, se devuelve la venta original con `duplicada: true` y estado 200, sin tocar nada. Si dos peticiones idénticas compiten, la que pierde el índice único captura el error 1062 y devuelve lo mismo.

Modo en línea: exactamente el comportamiento actual (turno abierto obligatorio, stock suficiente, precio del servidor, vuelto calculado en el servidor).

Modo offline:

| Situación | Qué hace el servidor | Incidencia |
|---|---|---|
| `usuario_id`/`sucursal_id` del cuerpo no coinciden con la sesión | Si la sesión es admin o encargado con `puede('cerrar_turno', sucursal)`, registra a nombre del cajero original. Si no, **409 `otra_sesion`**. | — |
| `turno_id` no pertenece a ese usuario y sucursal | 422. | — |
| Método de pago `qr` o `tarjeta` | Se acepta. La regla "solo efectivo" limita lo que el cajero puede **elegir** sin conexión; una venta en línea con QR cuya respuesta se perdió llega por esta vía y debe registrarse. Un método inexistente responde 422. | — |
| Producto que ya no existe | 422. | — |
| Producto inactivo o no habilitado en la sucursal | Registra con el nombre y precio enviados. | `producto_inactivo` |
| Stock menor que lo vendido | Registra. `cantidad_disponible = GREATEST(cantidad_disponible - ?, 0)`. El movimiento de stock guarda el anterior y el posterior reales. | `stock_insuficiente` con el faltante |
| Precio del servidor distinto del cobrado | Registra con el **precio cobrado** (es el efectivo que hay en caja). | `precio_distinto` con ambos valores |
| Turno ya cerrado | Registra con ese `turno_id`, recalcula `ventas_sistema` y `diferencia` del turno y añade a sus notas "[Ventas sincronizadas tras el cierre: N por Bs. X]". | `turno_cerrado` |
| `creado_at` fuera de [apertura del turno, ahora] o con más de 72 h | Usa la hora del servidor. | `hora_ajustada` |

- `ventas.fecha` toma la hora real de la venta (convertida de UTC a la zona del servidor); `sincronizada_at` guarda cuándo llegó. Así la hora pico de Analítica refleja cuándo se vendió.
- Todo ocurre en una transacción por venta, con los mismos bloqueos `FOR UPDATE` que hoy.
- La respuesta nunca incluye datos de otras sucursales ni de otros usuarios.

#### `ajax/ping.php`

- `verificarSesionAjax()`: sin sesión responde 401, que el cliente distingue de "sin red".
- Acepta `pendientes` (entero) y lo guarda junto con la hora en el turno abierto del usuario.
- Responde `{ ok, hora_servidor, turno_id }`. Si el turno guardado en el equipo ya no está abierto, el cliente lo sabe en el primer ping.
- Una sola consulta de escritura; nada de catálogo ni stock.

#### Base de datos

```sql
-- ventas
ALTER TABLE ventas
  ADD COLUMN uuid_cliente    CHAR(36)    NULL COMMENT 'Identificador generado en la caja (idempotencia)',
  ADD COLUMN origen          ENUM('online','offline') NOT NULL DEFAULT 'online',
  ADD COLUMN folio_offline   VARCHAR(20) NULL COMMENT 'Folio provisional impreso en el ticket',
  ADD COLUMN sincronizada_at TIMESTAMP   NULL COMMENT 'Cuándo llegó al servidor una venta offline',
  ADD UNIQUE KEY uq_ventas_uuid (uuid_cliente),
  ADD INDEX idx_ventas_origen (origen, fecha);

-- turnos_caja
ALTER TABLE turnos_caja
  ADD COLUMN ultimo_contacto_at    TIMESTAMP NULL COMMENT 'Último ping de la caja',
  ADD COLUMN pendientes_reportados INT NOT NULL DEFAULT 0 COMMENT 'Ventas offline que la caja dijo tener por enviar';

-- incidencias
CREATE TABLE ventas_incidencias (
    id           INT AUTO_INCREMENT PRIMARY KEY,
    venta_id     INT NOT NULL,
    tipo         ENUM('stock_insuficiente','precio_distinto','turno_cerrado','producto_inactivo','hora_ajustada') NOT NULL,
    producto_id  INT NULL,
    detalle      VARCHAR(255) NOT NULL,
    valor_servidor DECIMAL(10,2) NULL,
    valor_caja     DECIMAL(10,2) NULL,
    revisada_por INT NULL,
    revisada_at  TIMESTAMP NULL,
    created_at   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (venta_id)     REFERENCES ventas(id)    ON DELETE CASCADE,
    FOREIGN KEY (producto_id)  REFERENCES productos(id) ON DELETE SET NULL,
    FOREIGN KEY (revisada_por) REFERENCES usuarios(id)  ON DELETE SET NULL,
    INDEX idx_inc_venta (venta_id),
    INDEX idx_inc_pendientes (revisada_at, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

- Se versiona en `database/schema.sql` (fuente única) y se replica como pasos 10, 11 y 12 de `actualizar_bd.php`, cada uno comprobando antes si la columna o la tabla ya existe, igual que los pasos 1 a 9.

---

## 5. Bloques de trabajo

Tamaños orientativos: S (medio día), M (un día), L (dos a tres días). Cada bloque termina con la suite PHPUnit en verde, `php -l` y `node --check` sin errores, y la verificación en navegador que se indica.

### Bloque 4.0 — Preparación (M)

No cambia nada visible, pero corrige un defecto actual y despeja el camino.

- [ ] Servir Inter desde `assets/fonts/` con `@font-face` y `font-display: swap`; quitar el `@import` de `styles.css`. (`landing.css` conserva el suyo: la web pública no entra en esta fase.)
- [ ] `index.php`: agregar `data-usuario-id` y `data-usuario-nombre` al `<body>`.
- [ ] `config/auth.php`: fijar `session.gc_maxlifetime` en 12 horas antes de `session_start()`.
- [ ] `ajax/ping.php` (por ahora sin `pendientes`).
- [ ] Extraer la lógica de `registrar_venta.php` a `config/venta_servicio.php` sin cambiar comportamiento; la suite actual de `VentaTest` debe pasar sin tocarla.
- [ ] Columna `uuid_cliente` con índice único (schema + paso 10 de `actualizar_bd.php`).
- [ ] `app.js`: generar el UUID al abrir el modal de cobro y enviarlo; el servidor responde idempotente.
- [ ] `app.js`: reemplazar la redirección dura por 401 con el modal de sesión vencida (por ahora sin cola; conserva el carrito en memoria).
- [ ] Iconos nuevos en `icons.svg`.

**Pruebas:** `VentaIdempotenciaTest` (mismo UUID dos veces → una venta, un descuento de stock, misma respuesta; UUID mal formado → 422; sin UUID → funciona como hoy) · `PingTest` (sin sesión 401; con sesión 200; usuario desactivado 401).
**Se da por bueno cuando:** con DevTools sin red, la caja muestra la tipografía correcta; un doble envío forzado de la misma venta deja una sola fila en `ventas`.

### Bloque 4.1 — Aplicación instalable y armazón sin conexión (M)

- [ ] `manifest.webmanifest` e iconos PNG (192, 512 y maskable con margen de seguridad del 20%).
- [ ] `sw.php` con precache, estrategias de 4.4 e interruptor `PWA_ENABLED`.
- [ ] `offline.html` con los tokens de marca.
- [ ] `pwa.js`: registro del SW desde `index.php` y `login.php`, captura de `beforeinstallprompt`, botón de instalar, aviso de versión nueva.
- [ ] Mensaje `CERRAR_SESION` al salir.
- [ ] `.htaccess`: `AddType application/manifest+json .webmanifest`.

**Pruebas:** `PwaAssetsTest` (el manifest es JSON válido y sus iconos existen; `sw.php` responde 200 con `Content-Type` de JavaScript y `Cache-Control: no-cache`; el hash cambia al tocar un archivo del armazón; `offline.html` responde 200; `landing.php` no enlaza el manifest).
**Se da por bueno cuando:** Chrome Android ofrece instalar; Lighthouse marca la app como instalable; con la app instalada y sin red, `index.php` abre el armazón y `encargado.php` muestra la página sin conexión; la landing pública se comporta igual que antes.

### Bloque 4.2 — Datos en el equipo y estado de conexión (L)

- [ ] `reglas.js` y `db.js`.
- [ ] `conexion.js` con latido e histéresis.
- [ ] Guardar en el equipo catálogo, turno y sesión cada vez que cargan en línea; leerlos de ahí cuando la red falla.
- [ ] Precargar las imágenes de productos al cargar el catálogo en línea.
- [ ] Indicador de conexión, franja y región `aria-live`.
- [ ] Borrador de carrito: se guarda con cada cambio y se restaura al abrir.
- [ ] Arranque sin red: si hay sesión y turno guardados, la caja abre lista para vender; si no, explica qué falta.
- [ ] Aviso de catálogo con más de 12 horas.

**Pruebas (`node --test`):** transiciones de estado, histéresis, intervalos de reintento, antigüedad del catálogo.
**Se da por bueno cuando:** al cortar la red el indicador cambia en menos de 10 s y el catálogo sigue completo con fotos; al cerrar y reabrir la app sin red, el carrito a medio armar reaparece.

### Bloque 4.3 — Vender sin conexión (L)

- [ ] `cola.js`: alta de venta con UUID, folio y totales en centavos.
- [ ] Cobro: sin conexión guarda directo; en línea intenta la red 8 s y, si no responde, guarda con el mismo UUID.
- [ ] Modal de cobro en su variante sin conexión (3.3).
- [ ] Stock local aproximado y etiqueta "Verifica en vitrina" (3.8).
- [ ] Ticket provisional (3.4).
- [ ] Historial y total del día con las ventas por enviar.
- [ ] Turno sin conexión: estimado local, egreso y cierre deshabilitados con motivo (3.6).

**Pruebas (`node --test`):** suma de importes en centavos, generación de folio (reinicia cada día, no se repite), cálculo de vuelto, estimado de Corte X.
**Se da por bueno cuando:** sin red se cobran 10 ventas seguidas, cada una en menos de 150 ms; QR y tarjeta no se pueden elegir; el ticket imprime el folio; nada llega todavía al servidor (el envío es el bloque siguiente).

> Los bloques 4.3 y 4.4 se despliegan **juntos** en producción. Vender sin poder enviar no debe llegar a una sucursal.

### Bloque 4.4 — Sincronización (L)

- [ ] Servidor: modo offline de `registrarVenta()` con todas las reglas de 4.7; columnas `origen`, `folio_offline`, `sincronizada_at`; tabla `ventas_incidencias` (pasos 11 y 12).
- [ ] `sync.js` con bloqueo y tabla de respuestas de 4.6.
- [ ] Centro de sincronización (3.5), con descarga de respaldo.
- [ ] Sesión vencida y ventas de otro cajero (3.7).
- [ ] Bloqueo de cierre de turno y confirmación al salir con ventas por enviar.
- [ ] Background Sync desde el SW.
- [ ] `ping.php` recibe `pendientes`; columnas `ultimo_contacto_at` y `pendientes_reportados`.

**Pruebas (`VentaOfflineTest`):**

| Caso | Resultado esperado |
|---|---|
| Venta offline normal | Venta con `origen='offline'`, `fecha` = hora de la caja, `sincronizada_at` no nulo, stock descontado, movimiento registrado. |
| Mismo UUID enviado dos veces | Una sola venta; la segunda respuesta trae `duplicada: true`. |
| Venta ya registrada en línea cuyo UUID vuelve como offline | No se duplica. |
| Stock insuficiente | Venta registrada, stock en 0 (nunca negativo), incidencia con el faltante. |
| Precio cambiado en el servidor | Total = lo cobrado; incidencia con ambos precios. |
| Turno cerrado antes de sincronizar | Venta ligada al turno; `ventas_sistema` y `diferencia` recalculados; nota añadida; incidencia. |
| Otro cajero con sesión | 409 `otra_sesion`, nada registrado. |
| Encargado de la sucursal envía ventas del cajero | Registrada a nombre del cajero. |
| Encargado de otra sucursal | 403/409, nada registrado. |
| `turno_id` de otro usuario | 422. |
| Método `qr` en modo offline | Registrada (cubre el cobro en línea cuya respuesta se perdió). |
| Método inexistente (`cheque`) | 422. |
| `creado_at` en el futuro o anterior a la apertura | Hora del servidor e incidencia `hora_ajustada`. |
| Producto desactivado tras la venta | Registrada, incidencia `producto_inactivo`. |
| Sin sesión | 401, nada registrado. |

**Se da por bueno cuando:** tras vender sin red y recuperar la señal, las ventas aparecen en el servidor en menos de 30 s sin tocar nada; cortar la red a mitad del envío y recuperarla no duplica ni pierde ventas; con la app cerrada, Android envía la cola al volver la señal.

### Bloque 4.5 — Supervisión para encargado y admin (M)

- [ ] `historial.php` devuelve origen, folio e incidencias; Auditoría (encargado y admin) muestra la etiqueta "Sin conexión" y permite filtrar por ella.
- [ ] Lista de incidencias sin revisar por sucursal, con "Marcar como revisada" (queda registrado quién y cuándo). El encargado ve las de sus sucursales; el admin, todas.
- [ ] Turnos abiertos en el panel del encargado: "Sin contacto desde 10:42 · 3 ventas por enviar" cuando el último ping tiene más de 2 minutos.
- [ ] Cierre supervisado de un turno con pendientes reportados: advertencia antes de confirmar ("Esta caja informó 3 ventas por enviar. Si cierras ahora, el corte se recalculará cuando lleguen.").
- [ ] Exportación CSV de ventas incluye origen y folio.

**Pruebas:** permisos de incidencias por rol y sucursal (URL manipulada → 403, como el resto del sistema); marcar revisada; turnos abiertos con último contacto.
**Se da por bueno cuando:** el encargado identifica en menos de un minuto qué ventas se hicieron sin conexión hoy y cuáles dejaron diferencia de stock.

### Bloque 4.6 — Endurecimiento, documentación y despliegue (M)

- [ ] Matriz de pruebas manuales de la sección 6 en tablet y celular Android reales.
- [ ] Revisión de accesibilidad de todo lo nuevo: teclado, foco, lector de pantalla (TalkBack), contraste, 200% de zoom.
- [ ] Revisión con `prefers-reduced-motion`.
- [ ] Documentación: `README.md` (instalar la app, qué hacer sin conexión), `GUIA_DESPLIEGUE_Y_PRUEBAS.md` (HTTPS, interruptor `PWA_ENABLED`, cómo probar en Android), `ARQUITECTURA.md`, `ROADMAP.md`, `estado_en_desarrollo.md`; corregir en `IT_PWA.md` la afirmación de que ya existía un Service Worker.
- [ ] Guía de una página para cajeros y encargados (qué significa cada estado del indicador, qué hacer al final del día si no volvió la señal).
- [ ] Despliegue: dominio con HTTPS, `actualizar_bd.php`, prueba de humo, piloto en **una** sucursal durante una semana antes de extender.

---

## 6. Matriz de pruebas manuales

Chrome Android en tablet y en celular, app instalada. "Sin red" = modo avión o wifi apagado, no solo DevTools.

| # | Escenario | Resultado esperado |
|---|---|---|
| 1 | Vender en línea | Igual que hoy. Una venta por cobro. |
| 2 | Cortar la red, vender 5 veces en efectivo, recuperar | 5 ventas en el servidor, con su hora real, sin duplicados. |
| 3 | Cortar la red justo al confirmar un cobro | Una sola venta, esté donde esté el corte. |
| 4 | Sin red: intentar QR o tarjeta | No se pueden elegir; el motivo es visible. |
| 5 | Sin red: cerrar la app y reabrirla | Abre, conserva el carrito y la cola. |
| 6 | Sin red: apagar y encender el equipo | La cola sigue ahí. |
| 7 | Wifi conectado pero sin internet | El indicador pasa a "sin conexión" (no confía en `navigator.onLine`). |
| 8 | Señal intermitente durante el envío | Termina sin duplicar; el indicador no parpadea. |
| 9 | Sesión vencida con ventas por enviar | Pide iniciar sesión; tras entrar, envía. |
| 10 | Entra otro cajero con ventas ajenas en el equipo | No se envían a su nombre; se explica quién debe entrar. |
| 11 | El encargado entra en ese equipo | Puede enviarlas; quedan a nombre del cajero original. |
| 12 | Vender sin red más unidades que el stock del servidor | Venta registrada, stock en 0, incidencia visible para el encargado. |
| 13 | El admin cambia un precio mientras la caja está sin red | Venta con el precio cobrado e incidencia de precio. |
| 14 | El encargado cierra el turno mientras la caja tiene pendientes | Al sincronizar, el corte se recalcula y la nota lo dice. |
| 15 | Intentar cerrar turno propio con pendientes | Bloqueado con explicación y "Enviar ahora". |
| 16 | App cerrada, vuelve la señal | Android envía la cola en segundo plano. |
| 17 | Dos pestañas abiertas | Una sola envía; no hay duplicados. |
| 18 | Desplegar una versión nueva con un carrito armado | Aparece el aviso; no se recarga sola; "Actualizar" deshabilitado hasta vaciar el carrito. |
| 19 | Salir y entrar con otro usuario sin red | No se ve la caja del usuario anterior; se pide conexión. |
| 20 | `PWA_ENABLED=0` | El SW se desinstala en la siguiente visita y la app vuelve a funcionar solo en línea. |
| 21 | Landing pública | Idéntica a antes; el SW no la toca. |
| 22 | Reloj del equipo mal puesto (un día adelantado) | Venta registrada con hora del servidor e incidencia. |
| 23 | Imprimir ticket sin red | Folio provisional y leyenda "Registrado sin conexión". |
| 24 | TalkBack activado | El cambio de estado se anuncia una vez; todos los controles nuevos tienen nombre. |

### Cómo probar en un Android real contra XAMPP

El Service Worker exige contexto seguro. `localhost` lo es; una IP de la red local no. Dos opciones:

1. **Recomendada:** conectar el equipo por USB y redirigir el puerto: `adb reverse tcp:80 tcp:80`. En el Android se abre `http://localhost/patuju/`.
2. En el Android, `chrome://flags/#unsafely-treat-insecure-origin-as-secure` con la URL `http://192.168.x.x`. Solo para pruebas.

---

## 7. Riesgos

| Riesgo | Mitigación |
|---|---|
| Un error en el Service Worker deja las cajas con una versión rota en caché | Interruptor `PWA_ENABLED=0`; `sw.php` siempre se revalida (`no-cache`); `ajax/*` nunca pasa por la caché; piloto en una sucursal. |
| Android borra los datos del sitio | `navigator.storage.persist()`; app instalada; "Descargar respaldo"; el encargado ve "N ventas por enviar" de cada caja. |
| El cajero borra los datos del navegador o se rompe el equipo | Mismo respaldo; el ping deja constancia en el servidor de cuántas ventas faltaban. Es pérdida real: se documenta el procedimiento de arqueo manual. |
| Ventas offline con precios manipulados | Se registran con el precio cobrado, pero toda diferencia queda como incidencia a nombre del cajero y visible para encargado y admin. |
| El reloj del equipo está mal | El servidor acota la hora al intervalo del turno y marca incidencia. |
| Días sin conexión | La cola no caduca; la franja de catálogo antiguo avisa; a partir de 72 h el servidor usa su propia hora y lo marca. |
| Dos cajeros comparten un equipo | Cada venta guarda su dueño; el servidor rechaza enviarlas con otra sesión. |
| Background Sync no disponible o restringido por ahorro de batería | Es una mejora: el envío principal ocurre con la app abierta. |
| Se despliega 4.3 sin 4.4 | Regla explícita: van juntos a producción. |
| Otro agente modifica `app.js` o `styles.css` en paralelo | Bloques chicos, un commit por bloque, revisar `git status` antes de empezar cada uno. |

---

## 8. Definición de terminado

- [ ] Los 24 escenarios de la matriz pasan en tablet y celular Android reales.
- [ ] Suite PHPUnit completa en verde, incluidas las cuatro clases nuevas; `node --test tests/js/` en verde.
- [ ] Ninguna venta se duplica ni se pierde en las pruebas de corte de red (escenarios 2, 3, 8 y 17).
- [ ] El modo en línea se comporta igual que antes de la fase (la suite previa pasa sin modificar sus expectativas).
- [ ] La landing pública no cambió.
- [ ] Lighthouse: la app es instalable; accesibilidad ≥ 90 en `index.php`.
- [ ] Documentación actualizada y guía de una página para sucursales.
- [ ] Una semana de piloto en una sucursal sin ventas perdidas ni duplicadas.

---

## 9. Para quien implemente

- Seguir el orden de los bloques; no adelantar interfaz de un bloque posterior.
- No hacer commit: el trabajo se audita con `git diff` y se integra por bloques.
- No agregar dependencias (ni npm ni Composer) sin consultarlo.
- Antes de cada bloque: `git status` y leer los archivos que se van a tocar; otro agente puede haberlos cambiado.
- Cualquier regla de negocio que este documento no cubra se pregunta; no se inventa.
- Textos de interfaz en español, tuteo, sin tecnicismos ("sin conexión", nunca "offline" ni "sincronización fallida").
