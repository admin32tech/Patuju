# 03 — Store Locator con Google Maps

Componente central del sitio: réplica del patrón Wistupiku / Google Maps con **lista lateral de sucursales numeradas + mapa interactivo sincronizado**. Es una mejora progresiva: la lista funciona sin mapa.

---

## 1. Arquitectura del componente

Tres partes que interactúan:

```text
┌─────────────────────────────────────────────────────────────┐
│ 1. BARRA SUPERIOR                                           │
│    📍 Ciudad detectada  ·  [Permitir acceso a ubicación]     │
│    Chips de ciudad  ·  Buscador por zona/dirección           │
├───────────────────────────────┬─────────────────────────────┤
│ 2. LISTA LATERAL              │ 3. MAPA                     │
│    Cards numeradas            │    Google Maps JS API       │
│    (nombre, dirección,        │    Markers numerados        │
│     horario, distancia,       │    Info windows             │
│     Cómo llegar, WhatsApp)    │    Controles de zoom        │
└───────────────────────────────┴─────────────────────────────┘
```

**Regla de sincronización bidireccional:**

- Click en **marker** → activa card + `activeCard.scrollIntoView({ behavior: "smooth", block: "nearest" })`.
- Click en **card** → `map.panTo()` + `map.setZoom(16)` + abre info window.
- Hover en card (solo puntero fino) → resalta marker (opcional).
- Cambio de filtro → reconstruye markers y lista; si la ciudad activa no tiene sucursales, muestra estado vacío.

---

## 2. Contrato de datos

`public/data/sucursales.json`:

```json
{
  "actualizado": "2026-11-07T00:00:00-04:00",
  "ciudades": ["Cochabamba", "La Paz", "Santa Cruz"],
  "sucursales": [
    {
      "id": 1,
      "codigo": "LPZ-CENTRO",
      "ciudad": "La Paz",
      "nombre": "Patuju Centro",
      "direccion": "Av. 6 de Agosto #1234, Sopocachi",
      "telefono": "+591 2 2441234",
      "whatsapp": "59170000000",
      "horario": "07:00 - 14:00",
      "lat": -16.5085,
      "lng": -68.1245,
      "activo": true,
      "destacada": true
    }
  ]
}
```

Reglas:

- `lat`/`lng` son obligatorios para aparecer en el mapa; si faltan, la sucursal se muestra solo en la lista (con aviso "ubicación no disponible").
- `whatsapp` en formato internacional sin `+` ni espacios (`591XXXXXXXX`).
- `horario` en texto corto; si en el futuro hay horarios por día, agregar `horarios: { lun: "...", ... }` sin romper el contrato actual.
- El JSON se genera desde la BD del POS; no se edita a mano en producción.

---

## 3. Funciones (API interna del módulo)

| Función | Responsabilidad |
|---|---|
| `initStoreLocator(options)` | Punto de entrada: lee config, carga datos, inicializa mapa y eventos |
| `loadBranches()` | Fetch/cache del JSON; normaliza y valida |
| `renderBranchCards(branches)` | Genera cards numeradas y estados vacíos |
| `renderMarkers(branches)` | Crea markers numerados y asocia `branch.id` |
| `selectBranch(id, opts)` | Activa card + marker, centra mapa, abre info window |
| `syncActiveCard(id)` | Actualiza clases/`aria-selected` y hace `scrollIntoView` |
| `filterByCity(city)` | Filtra datos, reconstruye markers y cards |
| `searchBranches(query)` | Filtro local por nombre, dirección o zona |
| `geolocateUser()` | `navigator.geolocation.getCurrentPosition` con estados |
| `haversine(a, b)` | Distancia en km entre dos coordenadas |
| `findNearestBranch(coords)` | Sucursal más cercana + distancia |
| `fitMapToBranches(branches)` | Ajusta bounds con padding |
| `openDirections(branch)` | Abre Google Maps directions en nueva pestaña |
| `buildWhatsAppLink(branch, context)` | Genera `wa.me` con mensaje prellenado |
| `handleMapError()` | Fallback: lista + enlaces, sin mapa |
| `track(event, data)` | Envía evento a analítica (si está habilitada) |

---

## 4. Carga de Google Maps

### 4.1 Script

```html
<script
  src="https://maps.googleapis.com/maps/api/js?key=<?= htmlspecialchars($mapsKey) ?>&libraries=marker&loading=async&callback=initStoreLocator"
  async
  defer></script>
```

- `callback=initStoreLocator`: garantiza que el mapa se inicialice cuando la API esté lista.
- `loading=async`: no bloquea el render.
- `libraries=marker`: markers avanzados (opcional; si no se usa, quitar para simplificar).
- Cargar el script **solo cuando la sección esté cerca del viewport** (IntersectionObserver) o al hacer click en "Ver mapa". Evita costo y peso en la primera carga.

### 4.2 API key

- Variable de entorno `GOOGLE_MAPS_API_KEY` en `.env`, leída por `src/config.php`.
- Restringir la key por HTTP referrer (dominio de producción y `localhost` para desarrollo) y por API (solo Maps JavaScript API).
- Nunca commitear la key. `.env.example` documenta la variable vacía.
- Definir presupuesto y alertas en Google Cloud para evitar sorpresas.

### 4.3 Inicialización base

```js
// Estado del módulo
let map;
let infoWindow;
let branches = [];
let branchesById = new Map();
const markers = new Map();

function initStoreLocator() {
  const el = document.getElementById('store-map');
  if (!el || !window.google?.maps) return handleMapError();

  map = new google.maps.Map(el, {
    center: { lat: -16.5, lng: -68.15 },
    zoom: 12,
    mapId: 'PATUJU_MAP_ID', // opcional para estilos cloud
    disableDefaultUI: true,
    zoomControl: true,
    clickableIcons: false,
  });

  infoWindow = new google.maps.InfoWindow();

  loadBranches().then((data) => {
    branches = data.sucursales;
    branchesById = new Map(branches.map((b) => [b.id, b]));
    renderBranchCards(branches);
    renderMarkers(branches);
    fitMapToBranches(branches);
  });

  // ... eventos
}
```

### 4.4 Marker numerado

Opción simple sin librería de markers avanzados: `google.maps.Marker` con `label` numérico y un SVG de pin como `icon`. Opción moderna: `AdvancedMarkerElement` + `PinElement`. Recomendación: empezar con `Marker` clásico (menos fricción) y migrar si se necesita personalización fina.

```js
function createMarker(branch, index) {
  const marker = new google.maps.Marker({
    map,
    position: { lat: Number(branch.lat), lng: Number(branch.lng) },
    title: branch.nombre,
    label: { text: String(index + 1), color: '#2a1c00', fontWeight: '700' },
  });

  marker.addListener('click', () => selectBranch(branch.id, { fromMarker: true }));
  markers.set(branch.id, marker);
  return marker;
}
```

### 4.5 Sincronización marker → card

```js
function selectBranch(id, { fromMarker = false } = {}) {
  const branch = branchesById.get(id);
  if (!branch) return;

  // Card activa
  document.querySelectorAll('.branch-card').forEach((card) => {
    const active = Number(card.dataset.id) === id;
    card.classList.toggle('is-active', active);
    card.setAttribute('aria-selected', active ? 'true' : 'false');
  });

  if (fromMarker) {
    const activeCard = document.querySelector(`.branch-card[data-id="${id}"]`);
    activeCard?.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
  }

  const marker = markers.get(id);
  if (marker) {
    map.panTo(marker.getPosition());
    map.setZoom(16);
    infoWindow.setContent(buildInfoContent(branch));
    infoWindow.open({ map, anchor: marker });
  }
}
```

---

## 5. Geolocalización y sucursal más cercana

### 5.1 Flujo

1. Usuario pulsa "Permitir acceso a ubicación" (o el CTA "Ver sucursal más cercana").
2. `navigator.geolocation.getCurrentPosition(success, error, { enableHighAccuracy: true, timeout: 8000, maximumAge: 300000 })`.
3. Si acepta: calcular distancia a cada sucursal con Haversine, ordenar, seleccionar la más cercana, centrar mapa y mostrar "A 1.2 km".
4. Si rechaza o falla: mantener ciudad por defecto (La Paz) y mostrar aviso discreto "Puedes elegir tu ciudad manualmente".

### 5.2 Haversine

```js
function haversine(a, b) {
  const R = 6371;
  const toRad = (deg) => (deg * Math.PI) / 180;
  const dLat = toRad(b.lat - a.lat);
  const dLng = toRad(b.lng - a.lng);
  const lat1 = toRad(a.lat);
  const lat2 = toRad(b.lat);
  const h = Math.sin(dLat / 2) ** 2 + Math.cos(lat1) * Math.cos(lat2) * Math.sin(dLng / 2) ** 2;
  return 2 * R * Math.asin(Math.sqrt(h));
}
```

### 5.3 Estados de geolocalización

| Estado | UI |
|---|---|
| `prompt` | Botón visible "Permitir acceso a ubicación" |
| `granted` | Chip "📍 Tu ubicación" + distancia en cards |
| `denied` | Aviso "No pudimos acceder a tu ubicación. Elige una ciudad." |
| `unavailable` / `timeout` | Aviso genérico + selector de ciudad |
| Sin soporte | Ocultar botón; dejar selector de ciudad |

> Privacidad: no enviar coordenadas al servidor. Todo el cálculo es local. No pedir ubicación automáticamente al cargar; hacerlo solo tras una acción del usuario.

---

## 6. Filtros, búsqueda y deep links

- **Ciudad:** chips `Todas`, `Cochabamba`, `La Paz`, `Santa Cruz`; actualizan lista, markers y bounds.
- **Búsqueda:** input local (nombre, dirección, zona). Debounce 150 ms. Sin llamadas a API.
- **Deep link:** `/sucursales?branch=LPZ-CENTRO` o `#sucursal-LPZ-CENTRO`; al cargar, seleccionar y centrar. Útil para campañas y Google Business Profile.
- **Persistencia:** recordar última ciudad en `localStorage` (opcional, con consentimiento).

---

## 7. Fallback sin mapa

Si la API key falta, hay error de red o el usuario bloquea el script:

- Mostrar la lista completa de sucursales (siempre renderizada desde HTML/JS).
- Cada card incluye enlace `https://www.google.com/maps/dir/?api=1&destination=LAT,LNG` o búsqueda por dirección si no hay coordenadas.
- Mostrar un placeholder visual con el mensaje "Mapa no disponible. Usa la lista o abre Google Maps".
- No bloquear el resto de la página.

---

## 8. Costos y rendimiento

- Maps JavaScript API se factura por carga de mapa. Cargar solo en la sección de sucursales y solo una vez.
- Evitar Places Autocomplete y Street View en la v1 (costo adicional).
- Cachear `sucursales.json` con `Cache-Control` corto (5–15 min) o generar estático en build.
- Limitar markers a las sucursales activas; si crece a >100, evaluar clustering.
- Presupuesto: definir tope mensual y alerta al 50%/90% en Google Cloud.

---

## 9. Accesibilidad del store locator

- La lista es la fuente principal; el mapa es complementario.
- Cards como `<button>` o `<a>` con `aria-selected` y foco visible.
- `aria-live="polite"` para anunciar "3 sucursales encontradas" al filtrar.
- Info window con contenido textual; no depender de la imagen del mapa.
- Controles de zoom accesibles; evitar `disableDefaultUI` si se quitan todos los controles sin reemplazo.
- Respetar `prefers-reduced-motion`: `panTo` sin animación si el usuario lo prefiere.

---

## 10. Criterios de aceptación

1. La lista de sucursales se ve y funciona con JS deshabilitado o sin API key (HTML generado en servidor).
2. Click en marker resalta y hace scroll a la card correcta.
3. Click en card centra el mapa y abre la info window correcta.
4. "Permitir ubicación" selecciona la sucursal más cercana y muestra distancia.
5. Filtro por ciudad actualiza lista y mapa sin recargar.
6. Deep link abre la sucursal correcta.
7. En móvil, el mapa no tapa la lista y el scroll es fluido.
8. La API key no aparece en el repositorio.
9. El sitio sigue funcionando si Google Maps falla.

---

## 11. Checklist de pruebas

- [ ] Desktop Chrome/Firefox/Edge.
- [ ] Móvil iOS Safari y Android Chrome.
- [ ] Geolocalización aceptada, rechazada, timeout y no soportada.
- [ ] Sin API key / key inválida / cuota excedida.
- [ ] Filtro de ciudad con 0 resultados.
- [ ] Búsqueda con acentos y mayúsculas.
- [ ] Deep link directo y recarga.
- [ ] Navegación solo con teclado.
- [ ] `prefers-reduced-motion`.
- [ ] Lighthouse: performance y accesibilidad ≥ 90 en la página de sucursales.
