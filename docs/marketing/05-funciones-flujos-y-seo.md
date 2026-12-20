# 05 — Funciones, flujos, analítica y calidad

## 1. Matriz de funciones por vista

| Vista | Acción del usuario | Respuesta del sistema | Componente |
|---|---|---|---|
| Global | Abrir menú móvil | Muestra/oculta navegación, actualiza `aria-expanded` | `main.js` |
| Global | Hacer scroll | Navbar sólida + scrollspy | `main.js` |
| Global | Click en CTA WhatsApp | Abre `wa.me` con mensaje contextual | `main.js` |
| Home | Click "Ver sucursal más cercana" | Scroll a `#sucursales` y foco en el locator | `main.js` + `store-locator.js` |
| Menú | Cambiar categoría | Filtra cards sin recargar | `menu.js` |
| Menú | Click "Pedir" en producto | WhatsApp con producto y cantidad | `menu.js` |
| Packs | Click "Pedir pack" | WhatsApp con pack y ciudad | `main.js` |
| Catering | Enviar formulario | Valida, envía y muestra confirmación | `catering.js` + backend |
| Sucursales | Permitir ubicación | Calcula distancia y selecciona la más cercana | `store-locator.js` |
| Sucursales | Filtrar por ciudad | Filtra lista y markers | `store-locator.js` |
| Sucursales | Buscar por zona | Filtra lista en local | `store-locator.js` |
| Sucursales | Click marker | Activa card + scroll | `store-locator.js` |
| Sucursales | Click card | Centra mapa + info window | `store-locator.js` |
| Sucursales | Click "Cómo llegar" | Abre Google Maps directions | `store-locator.js` |
| Sucursales | Deep link `?branch=` | Selecciona la sucursal indicada | `store-locator.js` |

---

## 2. Flujo de pedido por WhatsApp (sin carrito)

```text
Producto/Pack → Click "Pedir por WhatsApp"
   → buildWhatsAppLink(producto, ciudad)
   → https://wa.me/591XXXXXXXX?text=<mensaje codificado>
   → WhatsApp abre con mensaje listo para enviar
   → El cliente confirma disponibilidad y entrega con el operador
```

### Plantillas de mensaje

**Producto:**

```text
Hola Patuju 👋 Quiero pedir:
• 2x Salteña de Carne
• 1x Jugo de guineo
Ciudad: La Paz
¿Me confirmas disponibilidad y entrega?
```

**Pack:**

```text
Hola Patuju 👋 Me interesa el Pack Familiar Fin de Semana
(6 grandes surtidas + 4 pequeñas + 1 gaseosa 2L).
Ciudad: Cochabamba
¿Me confirmas precio y entrega?
```

**Catering:**

```text
Hola Patuju 👋 Quiero cotizar catering:
• Empresa: [nombre]
• Ciudad: [ciudad]
• Fecha: [fecha]
• Personas: [cantidad]
• Tipo de evento: [evento]
¿Me pueden enviar una propuesta?
```

Reglas:
- Codificar con `encodeURIComponent`.
- Usar el número de la ciudad si existe; si no, el central.
- No incluir datos personales sensibles en la URL.
- Si el usuario no elige cantidad, usar 1 por defecto.

---

## 3. Flujo de catering

```text
Formulario → Validación cliente (HTML5 + JS)
   → Validación servidor (PHP)
   → Honeypot + rate limit
   → Envío:
        a) WhatsApp con mensaje estructurado (por defecto), o
        b) Correo con `mail()` / SMTP (si está configurado)
   → Pantalla de éxito con siguiente paso
   → Evento analytics `catering_submit`
```

Campos mínimos:
- Nombre y apellido *
- Empresa (opcional)
- Teléfono / WhatsApp *
- Correo (opcional)
- Ciudad * (select)
- Fecha del evento *
- Cantidad de personas * (mín. 20)
- Tipo de evento * (directorio, taller, escolar, cumpleaños, otro)
- Comentarios

Validaciones:
- Teléfono con 7–11 dígitos.
- Correo válido si se completa.
- Fecha no pasada.
- Personas entre 20 y 500 (o "500+").
- Mensaje de error junto al campo, no solo alert.

---

## 4. Analítica

Eventos mínimos (GA4 o Plausible):

| Evento | Cuándo | Parámetros |
|---|---|---|
| `whatsapp_click` | Click en cualquier CTA WhatsApp | `contexto` (hero/menu/pack/catering/sucursal), `ciudad`, `producto` |
| `store_locator_view` | La sección entra al viewport | `pagina` |
| `store_locator_geolocate` | Click en permitir ubicación | `resultado` (granted/denied/error) |
| `branch_select` | Selección de sucursal | `codigo`, `ciudad`, `origen` (marker/card/deep-link/geo) |
| `branch_directions` | Click "Cómo llegar" | `codigo`, `ciudad` |
| `menu_filter` | Cambio de categoría | `categoria` |
| `catering_submit` | Envío exitoso | `ciudad`, `personas`, `tipo_evento` |
| `catering_error` | Error de validación/envío | `motivo` |

Reglas:
- No cargar analítica hasta que el usuario interactúe o tras consentimiento (si se usa cookie banner).
- No enviar coordenadas ni datos personales.
- Documentar IDs de medición en `.env.example`.

---

## 5. SEO local

- Una URL por ciudad si se decide crear landings locales (`/sucursales/la-paz`), con contenido único (no duplicado).
- `LocalBusiness` por sucursal con `address`, `telephone`, `openingHours`, `geo`, `hasMap`.
- Enlaces `sameAs` a Google Business Profile de cada sucursal (si existen).
- Texto visible con ciudad y zonas ("Sopocachi", "Calacoto") para búsquedas locales.
- Evitar páginas duplicadas por parámetros; usar canonical.
- `sitemap.xml` generado con las URLs públicas.
- Revisar en Search Console tras el despliegue.

---

## 6. Rendimiento

| Métrica | Objetivo |
|---|---|
| LCP | < 2.5 s en 4G |
| CLS | < 0.1 |
| INP | < 200 ms |
| Peso inicial | < 500 KB (sin mapa) |
| Imágenes | WebP/AVIF, `loading="lazy"`, `width`/`height` explícitos |
| Fuentes | Máximo 2 familias, `font-display: swap`, subset latino |
| JS | Sin frameworks; módulos pequeños y diferidos |
| Mapa | Carga diferida al acercarse a la sección |

---

## 7. Seguridad

- Escapar toda salida PHP con `htmlspecialchars(..., ENT_QUOTES, 'UTF-8')`.
- Validar y sanitizar entradas del formulario de catering.
- CSRF token en el formulario si hay sesión; si es público sin sesión, usar honeypot + rate limit por IP.
- Rate limit: máximo 3 envíos por IP cada 10 minutos.
- No exponer errores internos al usuario; registrar en log.
- API key de Google restringida por referrer y API.
- Cabeceras: `X-Content-Type-Options`, `Referrer-Policy`, `Content-Security-Policy` compatible con Google Maps.
- No incluir enlaces a `admin.php`, `index.php` ni endpoints del POS.
- HTTPS obligatorio en producción.

---

## 8. Accesibilidad (checklist)

- [ ] Todos los botones de icono tienen `aria-label`.
- [ ] Navegación completa con teclado.
- [ ] Foco visible en todos los interactivos.
- [ ] Contraste AA en texto y botones.
- [ ] Formularios con `<label>` asociado y mensajes de error anunciados.
- [ ] Imágenes con `alt` útil; decorativas con `alt=""`.
- [ ] `prefers-reduced-motion` respetado.
- [ ] El mapa tiene alternativa textual (lista de sucursales).
- [ ] Videos/animaciones no se reproducen automáticamente.
- [ ] Zoom del navegador al 200% sin pérdida de contenido.

---

## 9. Manejo de errores

| Escenario | Mensaje/acción |
|---|---|
| JSON de sucursales no carga | "No pudimos cargar las sucursales. Llámanos al …" + enlaces de respaldo |
| Google Maps no carga | Lista visible + "Abrir en Google Maps" |
| Geolocalización denegada | "Puedes elegir tu ciudad manualmente" |
| Búsqueda sin resultados | "No encontramos sucursales con ese criterio" + botón limpiar |
| Formulario catering falla | Mantener datos, mostrar error y ofrecer WhatsApp como alternativa |
| Imagen no carga | Placeholder con fondo de marca y `alt` |
