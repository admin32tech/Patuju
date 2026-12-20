# Patuju Web — Sitio de Marketing (proyecto separado)

- **Fecha de apertura:** 2026-11-07
- **Estado:** definición de arquitectura (sin implementación aún)
- **Relación con Patuju POS:** proyecto independiente. Comparte marca, sucursales y catálogo como datos de solo lectura, pero **no** incluye caja, stock, ventas ni autenticación operativa.

---

## 1. Qué es y qué no es

| Es | No es |
|---|---|
| Web pública de marketing y marca | El POS operativo |
| Landing + menú + packs + catering + sucursales | Caja, ventas, inventario, turnos |
| Captación de pedidos por WhatsApp | Checkout / pagos en línea |
| Datos de sucursales y precios referenciales | Precios por sucursal en tiempo real |
| Proyecto desacoplado y desplegable aparte | Un módulo dentro de `index.php` / `admin.php` |

> La landing actual `landing.php` vive dentro del POS y expone enlaces a login/admin. El nuevo sitio de marketing debe ser público, sin enlaces operativos visibles (solo un acceso discreto para personal si se decide).

---

## 2. Decisiones base

1. **Stack:** PHP 8.1+ vanilla, JS vanilla y CSS puro, alineado con el proyecto existente. Sin frameworks ni build step obligatorio.
2. **Datos:** snapshot JSON generado desde la BD del POS (`sucursales`, `productos`, `categorias`) mediante un exportador CLI. El sitio de marketing nunca escribe en la BD.
3. **Pedidos:** WhatsApp como único canal transaccional. Sin carrito ni pasarela.
4. **Mapa:** Google Maps JavaScript API con lista lateral sincronizada (patrón Wistupiku). API key fuera del repositorio.
5. **Precios:** referenciales y editables desde el snapshot; si el POS maneja precios por sucursal, el sitio muestra el precio base y aclara que puede variar.
6. **Despliegue:** carpeta independiente extraíble (`patuju-web/` o subdominio `www`). No requiere la sesión del POS.

---

## 3. Documentos de esta base

| Documento | Contenido |
|---|---|
| [01-investigacion-wistupiku.md](01-investigacion-wistupiku.md) | Qué se tomó de Wistupiku (estructura) y qué no (datos/marca) |
| [02-arquitectura-y-vistas.md](02-arquitectura-y-vistas.md) | Sitemap, vistas, secciones, componentes, wireframes y responsive |
| [03-store-locator-google-maps.md](03-store-locator-google-maps.md) | Store Locator: mapa, lista numerada, geolocalización, funciones y código base |
| [04-datos-contenido-y-copy.md](04-datos-contenido-y-copy.md) | Modelo de datos, menú, packs, catering, copy y SEO |
| [05-funciones-flujos-y-seo.md](05-funciones-flujos-y-seo.md) | Matriz de funciones, flujos WhatsApp/catering, analítica y accesibilidad |
| [06-plan-implementacion.md](06-plan-implementacion.md) | Fases, tareas, criterios de aceptación, riesgos y preguntas abiertas |

Referencias externas a esta carpeta:

- Investigación completa de la fuente: [`../INVESTIGACION_WISTUPIKU_SCRAPING.md`](../INVESTIGACION_WISTUPIKU_SCRAPING.md)
- Dataset de referencia (no usar como datos de Patuju): [`../wistupiku-dataset.json`](../wistupiku-dataset.json)
- Landing actual del POS: [`../../landing.php`](../../landing.php) y [`../../assets/css/landing.css`](../../assets/css/landing.css)

---

## 4. Estructura de carpetas propuesta

```text
patuju-web/                      # proyecto de marketing (extraíble)
├── public/                      # raíz web
│   ├── index.php                # landing one-page
│   ├── sucursales.php           # store locator completo (deep links)
│   ├── catering.php             # formulario B2B
│   ├── contacto.php
│   ├── privacidad.php
│   ├── terminos.php
│   ├── 404.php
│   ├── assets/
│   │   ├── css/
│   │   │   ├── base.css         # tokens, reset, tipografía
│   │   │   ├── landing.css      # secciones de la landing
│   │   │   └── store-locator.css
│   │   ├── js/
│   │   │   ├── main.js          # navbar, scrollspy, reveals, menú móvil
│   │   │   ├── menu.js          # filtros de categorías y CTA WhatsApp
│   │   │   ├── store-locator.js # mapa + lista sincronizada
│   │   │   └── analytics.js     # eventos (GA4/Plausible)
│   │   └── img/
│   │       ├── brand/
│   │       ├── menu/
│   │       ├── packs/
│   │       └── sucursales/
│   └── data/
│       ├── site.json            # snapshot generado por el exportador
│       └── sucursales.json      # subconjunto para el store locator
├── src/
│   ├── config.php               # carga .env (API key, WhatsApp, etc.)
│   ├── data.php                 # lectura y validación del snapshot
│   └── partials/
│       ├── head.php
│       ├── nav.php
│       ├── hero.php
│       ├── secreto.php
│       ├── menu.php
│       ├── packs.php
│       ├── catering.php
│       ├── store-locator.php
│       ├── cta-final.php
│       └── footer.php
├── tools/
│   └── export_landing_data.php  # BD POS → public/data/site.json
├── .env.example
└── README.md
```

> Mientras el sitio viva dentro de este repositorio, se puede usar `marketing/` como carpeta raíz del subproyecto. La estructura interna se mantiene igual para poder extraerlo después.

---

## 5. Criterio de éxito

- Un visitante entiende la propuesta y encuentra su sucursal más cercana en menos de 30 segundos.
- El store locator funciona en móvil y escritorio, con o sin permiso de ubicación.
- Cada CTA de producto/pack abre WhatsApp con un mensaje prellenado correcto.
- El sitio no expone funciones ni rutas del POS.
- El snapshot de datos se regenera con un comando y no requiere tocar el frontend.
