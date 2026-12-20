# 01 — Base de investigación: qué tomamos de Wistupiku

## 1. Resumen de la fuente

Wistupiku es un WordPress 6.0.18 con WooCommerce legacy. Su tienda está rota: las fichas de producto devuelven el home, no hay API de WooCommerce, no hay precios ni stock públicos y el sitemap no incluye productos. Lo único extraíble con calidad es:

- 6 categorías y 38 productos (nombre + slug).
- 34 sucursales con dirección y teléfono.
- Estructura de navegación y patrón de "lista de sucursales + mapa".

La evidencia completa está en [`../INVESTIGACION_WISTUPIKU_SCRAPING.md`](../INVESTIGACION_WISTUPIKU_SCRAPING.md) y el dataset normalizado en [`../wistupiku-dataset.json`](../wistupiku-dataset.json).

---

## 2. Qué copiamos (estructura, no contenido)

| Patrón de Wistupiku | Aplicación en Patuju Web |
|---|---|
| Landing con secciones ancladas (menú, tiendas, contacto) | One-page con Hero, Secreto, Menú, Packs, Catering y Store Locator |
| Página de menú agrupada por categorías | Tabs/filtros por categoría con cards de producto |
| Página de sucursales agrupada por ciudad | Store locator con filtro Cochabamba / La Paz / Santa Cruz |
| Mapa interactivo + listado de sucursales | Mapa Google Maps + lista lateral numerada y sincronizada |
| Tarjetas de sucursal con dirección y teléfono | Card con dirección, horario, "Cómo llegar" y WhatsApp |
| CTA de pedido/delivery | CTA "Pedido rápido por WhatsApp" con mensaje prellenado |
| Mapa embebido de Google My Maps | Google Maps JavaScript API (control total, markers y eventos) |
| Menú de navegación simple y sticky | Navbar sticky con scrollspy y menú móvil |

## 3. Qué NO copiamos

- **Datos de Wistupiku:** sus sucursales, teléfonos, precios y productos son de otra empresa. El dataset es solo referencia estructural.
- **Marca, copy, imágenes y tipografías:** se usa identidad Patuju.
- **WordPress / WooCommerce / Visual Composer:** no se replica esa deuda técnica.
- **Mapas embebidos de Google My Maps:** no permiten sincronización fina ni geolocalización; se usa JS API.
- **Formularios que envían a `/gracias/` sin backend:** Patuju usará WhatsApp o correo con validación.

---

## 4. Lecciones técnicas aplicables

1. **El listado de sucursales debe existir aunque el mapa falle.** En Wistupiku el mapa es un embed; si no carga, el usuario pierde la información. En Patuju la lista es el componente principal y el mapa es una mejora progresiva.
2. **Los datos deben venir de una fuente propia y versionada.** No depender de scraping en producción.
3. **La página de menú debe ser indexable.** Wistupiku tiene las fichas rotas y sin sitemap de productos; Patuju debe generar HTML semántico y `schema.org`.
4. **Evitar el "todo en un solo archivo".** La landing actual (`landing.php`, 320 líneas) mezcla datos, vistas y JS. El nuevo proyecto separa partials, datos y assets.
5. **No exponer el POS.** La landing actual enlaza a `login.php` y `admin.php`; el sitio de marketing debe ser público y autónomo.

---

## 5. Datos de Patuju vs. datos de referencia

| Dato | Fuente para Patuju Web |
|---|---|
| Sucursales | Tabla `sucursales` del POS (solo `activo = 1 AND es_interna = 0`) |
| Productos y categorías | Tablas `productos` y `categorias` del POS |
| Precios | Precio base del POS; aclarar que puede variar por sucursal |
| Packs y catering | Contenido de marketing definido en este proyecto (no existen en el POS) |
| Coordenadas | Geocodificación de direcciones (Google Geocoding o carga manual) |
| WhatsApp | Números por ciudad definidos en `site.json` |

El exportador `tools/export_landing_data.php` será el único puente entre ambos proyectos.
