# 04 — Datos, contenido y copy

## 1. Modelo de datos del sitio

El sitio de marketing consume un **snapshot JSON** generado desde el POS. No se conecta a la BD en producción.

```text
public/data/
├── site.json          # configuración + menú + packs + catering + ciudades
└── sucursales.json    # sucursales para el store locator
```

### 1.1 `site.json`

```json
{
  "marca": {
    "nombre": "Patuju",
    "claim": "La salteña que se hornea mientras tú llegas",
    "descripcion_corta": "Salteñas bolivianas horneadas por tandas, todos los días.",
    "telefono_central": "+591 2 2441234",
    "email": "info@patuju.com.bo",
    "redes": {
      "instagram": "https://instagram.com/...",
      "facebook": "https://facebook.com/...",
      "tiktok": "https://tiktok.com/@..."
    }
  },
  "whatsapp": {
    "central": "59170000000",
    "por_ciudad": {
      "Cochabamba": "59170000001",
      "La Paz": "59170000002",
      "Santa Cruz": "59170000003"
    }
  },
  "menu": {
    "categorias": [
      {
        "id": "saltenas",
        "nombre": "Salteñas",
        "productos": [
          {
            "id": "saltena-carne",
            "nombre": "Salteña de Carne",
            "descripcion": "Jigote jugoso, huevo de codorniz y masa dorada.",
            "precio": 8.0,
            "moneda": "BOB",
            "imagen": "assets/img/menu/saltena-carne.webp",
            "etiquetas": ["favorita"]
          }
        ]
      }
    ]
  },
  "packs": [
    {
      "id": "combo-mananero",
      "nombre": "Combo Mañanero",
      "descripcion": "1 salteña grande a elección + 1 jugo de guineo frío.",
      "precio": 12.0,
      "badge": "Para empezar el día",
      "imagen": "assets/img/packs/combo-mananero.webp"
    }
  ],
  "catering": {
    "titulo": "Patuju Empresas & Catering",
    "descripcion": "Atendemos reuniones de directorio, talleres, agasajos escolares y cumpleaños desde 20 hasta 500+ personas.",
    "min_personas": 20,
    "max_personas": 500
  }
}
```

### 1.2 Fuente de cada dato

| Dato | Origen | Frecuencia |
|---|---|---|
| Sucursales | BD POS (`sucursales`) + geocodificación | Al cambiar sucursales |
| Productos/categorías | BD POS (`productos`, `categorias`) | Al cambiar catálogo |
| Precios | BD POS (precio base) | Al cambiar precios |
| Packs | Contenido de marketing | Manual |
| Catering | Contenido de marketing | Manual |
| WhatsApp/redes | Configuración del sitio | Manual |

> Si el POS maneja precios por sucursal (`stock_sucursal`), el sitio muestra el precio base y una nota: "Precio referencial; puede variar por sucursal".

---

## 2. Contenido aprobado (del plan de la imagen)

### 2.1 El Secreto Patuju — Calidad y diferenciación de marca

**Objetivo de mercado:** explicar por qué la salteña Patuju es superior y disipar dudas del consumidor.

Puntos clave ilustrados:

1. **Horneada Continua** — No recalentamos. Se hornea por tandas a lo largo de la mañana para garantizar temperatura y frescura.
2. **El Jigote Perfecto** — Caldo abundante y sabroso sin remojar la masa ni desarmarla.
3. **El Sello de la Casa** — Huevo de codorniz entero en nuestras salteñas grandes, un distintivo prémium de Patuju.
4. **Maridaje Tradicional** — Jugos naturales licuados en el día (guineo y papaya) para el paladar boliviano.

### 2.2 Bebidas de la Casa

- Jugo de guineo — **Bs 7.00**
- Refresco de papaya — **Bs 5.00**
- Gaseosas personales y familiares (1 L, 2 L, 3 L)

### 2.3 Packs para Compartir (familias y amigos)

| Pack | Contenido | Enfoque |
|---|---|---|
| **Combo Mañanero** | 1 salteña grande a elección + 1 jugo de guineo frío | Desayuno individual |
| **Pack Familiar Fin de Semana** | 6 grandes surtidas + 4 pequeñas + 1 gaseosa 2 L | Fin de semana en familia |
| **Caja Golosa** | Docena mixta con empaque resistente para llevar a casa intacta | Compartir / regalo |

### 2.4 Patuju Empresas & Catering (B2B)

**Propuesta comercial:** "Atendemos reuniones de directorio, talleres, agasajos escolares y cumpleaños desde 20 hasta 500+ personas."

Elementos:
- Beneficios: entrega programada, facturación, combos armados, atención dedicada.
- CTA: "Solicitar cotización" (formulario o WhatsApp con mensaje prellenado).
- Prueba social: logos o testimonios (pendiente de definir).

### 2.5 CTAs principales

- **Ver Sucursal más Cercana** → lleva al mapa interactivo y, si el usuario acepta, activa geolocalización.
- **Pedido Rápido por WhatsApp** → botón de compra inmediata con mensaje prellenado.

---

## 3. Copy base por sección

### Hero

- **H1:** La salteña que se hornea mientras tú llegas.
- **Subtítulo:** Tradición boliviana, jigote jugoso y masa dorada. Encuentra tu Patuju más cercana o pide por WhatsApp.
- **CTA 1:** Ver sucursal más cercana.
- **CTA 2:** Pedir por WhatsApp.
- **Badges:** Horneado por tandas · Huevo de codorniz · Jugos del día.

### Menú

- **Título:** Lo que sale del horno.
- **Bajada:** Salteñas, empanadas, pasteles y bebidas de la casa. Precios referenciales.
- **Nota:** "Los precios pueden variar según la sucursal."

### Packs

- **Título:** Para compartir (o no).
- **Bajada:** Combos pensados para la mañana, el fin de semana y la oficina.

### Catering

- **Título:** Patuju Empresas & Catering.
- **Bajada:** Llevamos la tradición a tu reunión, taller o celebración.
- **CTA:** Solicitar cotización.

### Store Locator

- **Título:** Encuentra tu Patuju.
- **Bajada:** Estamos en Cochabamba, La Paz y Santa Cruz. Activa tu ubicación o elige una ciudad.
- **CTA:** Ver todas las sucursales.

### CTA final

- **Título:** ¿Se antojó?
- **Bajada:** Escríbenos y te decimos qué está saliendo del horno ahora.
- **Botón:** Pedir por WhatsApp.

---

## 4. Tono y estilo

- Español boliviano, cercano, sin exageraciones.
- Frases cortas; una idea por bloque.
- Evitar superlativos vacíos ("la mejor del mundo"); usar hechos concretos (horneado por tandas, huevo de codorniz, jugos del día).
- No usar mayúsculas sostenidas ni signos de exclamación en exceso.
- Precios siempre con `Bs` y dos decimales cuando aplique.

---

## 5. Activos visuales necesarios

| Activo | Uso | Formato |
|---|---|---|
| Logo principal y variante clara | Navbar/footer | SVG |
| Hero (salteña + vapor + mesa) | Hero | WebP/AVIF + fallback JPG |
| 4 ilustraciones del Secreto | Cards | SVG o WebP |
| Fotos de producto por categoría | Menú | WebP 800×600 |
| Fotos de packs | Packs | WebP 800×600 |
| Foto corporativa/catering | B2B | WebP 1200×800 |
| Pin de mapa numerado | Store locator | SVG |
| Favicon y OG image | SEO | PNG 1200×630 |

> Mientras no existan fotos reales, usar los SVG actuales de `assets/img/landing/` como placeholders y reemplazarlos antes de producción.

---

## 6. SEO y datos estructurados

### Metadatos por página

| Página | Title | Meta description |
|---|---|---|
| `/` | Patuju — Salteñas bolivianas horneadas al día | Salteñas, empanadas y bebidas de la casa. Encuentra tu sucursal en Cochabamba, La Paz y Santa Cruz o pide por WhatsApp. |
| `/sucursales` | Sucursales Patuju — Encuentra la más cercana | Mapa y direcciones de todas las sucursales Patuju. Horarios, teléfonos y cómo llegar. |
| `/menu` | Menú Patuju — Salteñas, empanadas y bebidas | Catálogo completo con precios referenciales. |
| `/catering` | Catering y empresas — Patuju | Atendemos eventos desde 20 hasta 500+ personas. Solicita cotización. |

### JSON-LD

- `Restaurant` o `FastFoodRestaurant` para la marca.
- `LocalBusiness` por sucursal (dirección, teléfono, horario, geo) en `/sucursales`.
- `Menu` + `MenuItem` en `/menu`.
- `BreadcrumbList` en páginas internas.
- `Organization` + `sameAs` para redes sociales.

### Otros

- `sitemap.xml` y `robots.txt`.
- Canonical en todas las páginas.
- Open Graph y Twitter Card con imagen 1200×630.
- URLs limpias y en español; sin parámetros innecesarios.
- `hreflang` no aplica (solo español).
