# 02 — Arquitectura y vistas del sitio de marketing

## 1. Sitemap

```text
/                         Home one-page (principal)
├── #inicio               Hero
├── #secreto              El Secreto Patuju (diferenciación)
├── #menu                 Menú / Bebidas de la casa
├── #packs                Packs para compartir
├── #catering             Patuju Empresas & Catering (B2B)
├── #sucursales           Store Locator (resumen + CTA)
├── #contacto             CTA final / WhatsApp
│
├── /sucursales           Store Locator completo (deep links y SEO local)
├── /menu                 Catálogo completo (opcional, indexable)
├── /catering             Formulario B2B (opcional; el home tiene resumen)
├── /contacto             Datos de contacto y redes
├── /privacidad           Política de privacidad
├── /terminos             Términos de uso
└── /404                  Página no encontrada
```

**Decisión:** el home incluye un resumen del store locator (mapa + 3 sucursales cercanas o destacadas) y `/sucursales` contiene la experiencia completa. Así se evita un home demasiado pesado y se gana una URL indexable para "sucursales Patuju".

---

## 2. Vistas y secciones

### 2.1 Home (`/`)

| # | Sección | Objetivo | Componentes | Interacciones |
|---|---|---|---|---|
| 1 | Navbar | Navegación y CTA | Logo, links ancla, botón WhatsApp, menú móvil | Sticky, scrollspy, cierre al navegar |
| 2 | Hero | Propuesta de valor | H1, subtítulo, 2 CTAs, imagen/SVG, badges (horneado diario, tradición) | CTA "Ver sucursal más cercana" → `#sucursales`; CTA "Pedir por WhatsApp" |
| 3 | El Secreto Patuju | Diferenciación de marca | Título, bajada, 4 cards ilustradas | Reveal on scroll; sin interacción compleja |
| 4 | Menú / Bebidas de la Casa | Mostrar oferta y precios | Tabs de categorías, cards de producto, precios referenciales | Filtro por categoría; CTA WhatsApp por producto |
| 5 | Packs para Compartir | Ticket promedio | 3 cards de packs con contenido y badge | CTA WhatsApp por pack |
| 6 | Patuju Empresas & Catering | Venta B2B | Bloque de beneficios, rango 20–500+ personas, CTA formulario/WhatsApp | Abre `/catering` o WhatsApp con mensaje B2B |
| 7 | Store Locator (resumen) | Llevar a la sucursal | Barra de ubicación, mapa, lista de 3–5 sucursales, botón "Ver todas" | Geolocalización, selección de sucursal, "Cómo llegar" |
| 8 | CTA final | Cierre | Frase de marca, botón WhatsApp, teléfono | WhatsApp |
| 9 | Footer | Información y confianza | Logo, links, contacto, redes, horarios, legales | Links |

### 2.2 Store Locator completo (`/sucursales`)

| Zona | Contenido | Comportamiento |
|---|---|---|
| Barra superior | Ciudad detectada, botón "Permitir acceso a ubicación", buscador por zona | Geolocalización y filtro |
| Filtros | Chips: Todas / Cochabamba / La Paz / Santa Cruz | Filtra lista y markers |
| Mapa | Google Maps con markers numerados | Click en marker → selecciona card |
| Lista lateral | Cards numeradas con nombre, dirección, horario, teléfono, distancia | Click → centra mapa y abre info window |
| Estado vacío | "No hay sucursales en esta ciudad" | Mensaje + reset de filtros |
| Fallback | Sin API key o error de mapa | Lista completa + enlaces "Abrir en Google Maps" |

### 2.3 Menú (`/menu`, opcional)

- Hero corto.
- Tabs por categoría (Empanadas al Horno, Empanadas Fritas, Salteñas/Pasteles, Helados, Bebidas Calientes, Jugos y Refrescos — adaptado al catálogo Patuju).
- Grid de productos con imagen, nombre, descripción corta y precio referencial.
- CTA WhatsApp por producto.
- Schema.org `Menu` + `MenuItem`.

### 2.4 Catering (`/catering`)

- Hero B2B: "Atendemos reuniones de directorio, talleres, agasajos escolares y cumpleaños desde 20 hasta 500+ personas".
- Beneficios: facturación, entrega programada, armado de combos, atención dedicada.
- Formulario: nombre, empresa, teléfono, correo, ciudad, fecha, cantidad de personas, tipo de evento, comentarios.
- Validación cliente + servidor; honeypot; rate limit.
- Envío: WhatsApp con mensaje estructurado o correo (configurable).
- Estado de éxito/error sin recargar (fetch) y fallback sin JS.

### 2.5 Contacto (`/contacto`)

- Teléfonos por ciudad, WhatsApp, correo, redes sociales.
- Horarios de atención.
- Mapa pequeño o enlace al store locator.

---

## 3. Wireframes

### 3.1 Home — desktop

```text
┌──────────────────────────────────────────────────────────────┐
│ [PATUJU]   Inicio  Secreto  Menú  Packs  Empresas  Sucursales │ [WhatsApp] │
├──────────────────────────────────────────────────────────────┤
│  H1: La salteña que se hornea mientras tú llegas             │
│  Subtítulo corto                                             │
│  [Ver sucursal más cercana]  [Pedir por WhatsApp]            │
│                                            [imagen hero]      │
├──────────────────────────────────────────────────────────────┤
│  EL SECRETO PATUJU                                           │
│  [Horneada continua] [Jigote perfecto] [Huevo de codorniz]   │
│  [Maridaje tradicional]                                      │
├──────────────────────────────────────────────────────────────┤
│  MENÚ      [Empanadas] [Salteñas] [Bebidas] [Jugos]          │
│  [card] [card] [card] [card]                                 │
├──────────────────────────────────────────────────────────────┤
│  PACKS PARA COMPARTIR                                        │
│  [Combo Mañanero] [Pack Familiar] [Caja Golosa]              │
├──────────────────────────────────────────────────────────────┤
│  PATUJU EMPRESAS & CATERING                                  │
│  20 a 500+ personas · [Solicitar cotización]                 │
├──────────────────────────────────────────────────────────────┤
│  ENCUENTRA TU PATUJU                                         │
│  ┌───────────────┬───────────────────────────────────────┐   │
│  │ 1. Sucursal A │                                       │   │
│  │ 2. Sucursal B │            MAPA                       │   │
│  │ 3. Sucursal C │                                       │   │
│  └───────────────┴───────────────────────────────────────┘   │
│  [Ver todas las sucursales]                                  │
├──────────────────────────────────────────────────────────────┤
│  FOOTER                                                      │
└──────────────────────────────────────────────────────────────┘
```

### 3.2 Store Locator — desktop

```text
┌──────────────────────────────────────────────────────────────┐
│ [PATUJU]  ...nav...                              [WhatsApp]  │
├──────────────────────────────────────────────────────────────┤
│ 📍 La Paz, Bolivia        [Permitir acceso a ubicación]      │
│ [Todas] [Cochabamba] [La Paz] [Santa Cruz]   [Buscar zona…]  │
├───────────────────────────┬──────────────────────────────────┤
│ ① Sucursal Centro         │                                  │
│   Av. 6 de Agosto #1234   │                                  │
│   08:00–14:00 · 1.2 km    │            MAPA                  │
│   [Cómo llegar] [Wa]      │                                  │
│ ───────────────────────── │                                  │
│ ② Sucursal Calacoto       │                                  │
│   ...                     │                                  │
│ ───────────────────────── │                                  │
│ ③ Sucursal Sopocachi      │                                  │
└───────────────────────────┴──────────────────────────────────┘
```

### 3.3 Store Locator — móvil

```text
┌─────────────────────────┐
│ [PATUJU]        [☰]     │
├─────────────────────────┤
│ 📍 Tu ubicación         │
│ [Permitir ubicación]    │
│ [Todas][CBB][LPZ][SCZ]  │
├─────────────────────────┤
│                         │
│         MAPA            │
│       (45vh)            │
│                         │
├─────────────────────────┤
│ ① Sucursal Centro       │
│   1.2 km · [Cómo llegar]│
├─────────────────────────┤
│ ② Sucursal Calacoto     │
└─────────────────────────┘
```

En móvil el mapa queda arriba y la lista se desplaza debajo; al tocar un marker, la card correspondiente se hace visible con `scrollIntoView({ behavior: "smooth", block: "nearest" })`.

---

## 4. Navegación y estados

- **Navbar:** sticky, fondo sólido al hacer scroll, scrollspy en el home, menú hamburguesa accesible (`aria-expanded`, foco atrapado).
- **Anclas:** `scroll-margin-top` para compensar la navbar fija.
- **Estados de carga:** skeleton en cards del store locator y en el menú si los datos se cargan por fetch.
- **Estados de error:** mapa no disponible → lista + enlaces; datos no disponibles → mensaje con teléfono/WhatsApp.
- **Preferencias:** respetar `prefers-reduced-motion` (sin parallax ni autoplay) y `prefers-color-scheme` si se define tema oscuro.

---

## 5. Sistema visual

Reutilizar los tokens de `assets/css/landing.css` para mantener continuidad de marca:

| Token | Valor actual |
|---|---|
| `--color-bg` | `#f3efe6` |
| `--color-surface` | `#fffdf8` |
| `--color-primary` | `#e3a21a` |
| `--color-primary-ink` | `#7a4e00` |
| `--color-text` | `#231c10` |
| `--color-text-muted` | `#5c5240` |
| `--color-border` | `#ddd4bf` |
| `--color-success` | `#0b7a55` |
| `--color-danger` | `#b42b2b` |

Tipografía sugerida: una serif editorial para títulos (marca/tradición) y una sans legible para UI. Evitar más de 2 familias. Escala tipográfica fluida con `clamp()`.

---

## 6. Responsive

| Breakpoint | Comportamiento |
|---|---|
| `< 640px` | 1 columna; mapa 40–45vh; tabs con scroll horizontal; navbar hamburguesa |
| `640–1024px` | 2 columnas en cards; store locator con mapa arriba y lista abajo |
| `> 1024px` | Store locator 2 columnas (lista 380–420px + mapa flexible); grid de 3–4 cards |

---

## 7. Accesibilidad

- Contraste mínimo AA (revisar `--color-primary` sobre fondos claros; usar `--color-primary-ink` para texto).
- Navegación por teclado en navbar, tabs, cards y mapa (los markers deben ser focusables o tener equivalente en lista).
- `aria-label` en botones de icono, `aria-current` en navegación, `aria-live` para resultados del buscador.
- Textos alternativos descriptivos; imágenes decorativas con `alt=""`.
- No depender solo del color para indicar la sucursal activa (usar número, borde y `aria-selected`).
