# 06 — Plan de implementación

## 1. Enfoque

Construir primero la estructura y los datos, luego el store locator (pieza de mayor complejidad) y finalmente los flujos comerciales. Cada fase debe quedar desplegable y verificable por separado.

---

## 2. Fases

### Fase 0 — Base y datos (1–2 días)

- [ ] Definir identidad visual final (logo, tipografía, paleta) a partir de `assets/css/landing.css`.
- [ ] Crear el subproyecto `patuju-web/` (o `marketing/`) con la estructura de carpetas propuesta.
- [ ] Crear `.env.example` con `GOOGLE_MAPS_API_KEY`, `WHATSAPP_CENTRAL`, `ANALYTICS_ID`.
- [ ] Implementar `tools/export_landing_data.php`:
  - Lee `sucursales` (`activo = 1 AND es_interna = 0`), `categorias` y `productos`.
  - Genera `public/data/site.json` y `public/data/sucursales.json`.
  - No escribe en la BD.
- [ ] Geocodificar direcciones (Google Geocoding o carga manual) y completar `lat`/`lng`.
- [ ] Definir packs, precios y contenido de catering en `site.json`.
- [ ] Crear el snapshot inicial y validarlo con un JSON Schema simple.

**Criterio de aceptación:** el snapshot contiene todas las sucursales activas con coordenadas y el catálogo; el sitio puede leerlo sin la BD.

### Fase 1 — Landing estática (2–3 días)

- [ ] `index.php` con partials: head, nav, hero, secreto, menú, packs, catering, store locator (resumen), CTA final, footer.
- [ ] `base.css` con tokens, reset, tipografía y utilidades.
- [ ] `landing.css` con estilos de secciones y responsive.
- [ ] `main.js`: navbar sticky, menú móvil, scrollspy, reveals con `prefers-reduced-motion`.
- [ ] `menu.js`: tabs de categoría y CTA WhatsApp.
- [ ] Imágenes placeholder y textos aprobados.
- [ ] Metadatos SEO base y Open Graph.

**Criterio de aceptación:** home navegable en desktop y móvil, sin errores de consola, Lighthouse ≥ 90 en accesibilidad y SEO.

### Fase 2 — Store Locator MVP (3–4 días)

- [ ] `sucursales.php` con layout lista + mapa.
- [ ] Render de cards en servidor (funciona sin JS).
- [ ] `store-locator.js`: init, markers, sincronización, filtros, búsqueda, deep link.
- [ ] Geolocalización + Haversine + distancia.
- [ ] Fallback sin API key / error de mapa.
- [ ] `store-locator.css` responsive (mapa arriba en móvil).
- [ ] Pruebas de los estados de geolocalización.

**Criterio de aceptación:** se cumplen los 9 criterios del documento 03.

### Fase 3 — Conversión (2 días)

- [ ] Plantillas de WhatsApp por producto, pack, sucursal y catering.
- [ ] `catering.php` + validación cliente/servidor + honeypot + rate limit.
- [ ] Envío por WhatsApp o correo según configuración.
- [ ] Pantallas de éxito/error.
- [ ] Eventos de analítica.

**Criterio de aceptación:** cada CTA abre WhatsApp con el mensaje correcto; el formulario valida y confirma sin recargar.

### Fase 4 — SEO, rendimiento y calidad (2 días)

- [ ] `sitemap.xml`, `robots.txt`, canonical, JSON-LD.
- [ ] Optimización de imágenes (WebP/AVIF, lazy loading).
- [ ] Revisión de accesibilidad con teclado y lector de pantalla.
- [ ] Lighthouse en `/` y `/sucursales`.
- [ ] Cabeceras de seguridad.
- [ ] Pruebas cross-browser y móviles reales.

**Criterio de aceptación:** Lighthouse ≥ 90 en performance, accesibilidad, SEO y buenas prácticas (móvil).

### Fase 5 — Despliegue (1 día)

- [ ] Configurar dominio/subdominio y HTTPS.
- [ ] Configurar key de Google Maps restringida al dominio.
- [ ] Configurar analítica y Search Console.
- [ ] Smoke test post-despliegue.
- [ ] Documentar operación (cómo regenerar el snapshot).

---

## 3. Dependencias críticas

| Dependencia | Responsable | Impacto si falta |
|---|---|---|
| API key de Google Maps + facturación | Cliente/dev | Store locator cae a fallback (solo lista) |
| Coordenadas de sucursales | Dev/operaciones | Sucursales no aparecen en el mapa |
| Fotos reales de producto/packs | Cliente | Placeholders SVG |
| Números de WhatsApp por ciudad | Cliente | CTA usa número central |
| Definición de precios referenciales | Cliente | Cards sin precio o con "consultar" |
| Textos legales (privacidad/términos) | Cliente/legal | Páginas incompletas |

---

## 4. Riesgos

| Riesgo | Mitigación |
|---|---|
| Costo de Google Maps | Carga diferida, sin Places/Street View, presupuesto y alertas |
| API key expuesta | Restricción por referrer, `.env` fuera del repo, rotación |
| Datos desactualizados | Exportador único + revisión periódica |
| Precios por sucursal distintos | Mostrar precio base + nota; evaluar selector de ciudad |
| Fotos inexistentes | Placeholders y carga posterior sin cambiar estructura |
| POS y marketing se acoplan | Snapshot JSON; el marketing nunca consulta la BD en runtime |
| Duplicación de estilos | Extraer tokens compartidos o documentar la fuente |

---

## 5. Preguntas abiertas

1. ¿El sitio vivirá en un subdominio (`www.patuju.com.bo`) o en una carpeta (`/web`)? ¿Se extrae como repositorio aparte?
2. ¿Cuántas sucursales se publican y en qué ciudades? ¿Se mantiene la lista de 15 o se usan las reales de la BD?
3. ¿Los precios son iguales en todas las sucursales o varían? ¿Se muestra el precio base o se pide "consultar"?
4. ¿Qué número de WhatsApp recibe los pedidos por ciudad? ¿Hay atención fuera de horario?
5. ¿El catering se gestiona por WhatsApp, correo o un CRM? ¿Quién responde?
6. ¿Se usarán fotos reales o ilustraciones? ¿Hay manual de marca?
7. ¿Se requiere facturación/aviso legal para catering B2B?
8. ¿Se implementará consentimiento de cookies/analítica?

---

## 6. Orden sugerido de trabajo

```text
Fase 0 (datos) → Fase 1 (landing) → Fase 2 (store locator) → Fase 3 (conversión) → Fase 4 (SEO/QA) → Fase 5 (deploy)
```

El store locator puede desarrollarse en paralelo a la landing si los datos y el diseño visual ya están definidos.
