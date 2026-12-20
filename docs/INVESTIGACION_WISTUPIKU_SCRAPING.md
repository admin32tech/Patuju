# Investigación de scraping — wistupiku.com aplicado a Patuju POS

- **Fecha:** 2026-11-07
- **Objetivo:** evaluar qué datos de https://www.wistupiku.com/ se pueden extraer de forma automatizada y cómo aplicarlos al proyecto Patuju POS (catálogo de productos y sucursales).
- **Herramienta:** Firecrawl CLI v1.29.0 (API autenticada). Evidencia cruda en `.firecrawl/` (ignorado por Git).
- **Créditos consumidos:** ~12 de 1.025 disponibles.

---

## 1. Resumen ejecutivo

El sitio de Wistupiku es un WordPress 6.0.18 con Visual Composer y restos de WooCommerce (permalinks `/producto/` y `/categoria-producto/`), pero **la tienda está deshabilitada o rota**:

- No existe API REST de WooCommerce (`/wp-json/wc/...` responde 404).
- Las fichas de producto y las categorías **devuelven HTTP 200 pero sirven el home** (soft rewrite), por lo que no hay precio, SKU, stock ni descripción por producto.
- No hay sitemap de productos (`/sitemap_index.xml` da 404; `wp-sitemap.xml` solo lista posts, páginas, categorías, tags y usuarios).
- El formulario `/haz-tu-pedido` tiene los selects de categoría/producto vacíos y no expone precios.

Lo que **sí** es extraíble de forma limpia y confiable:

1. **Catálogo de 38 productos en 6 categorías** (solo nombre + slug + categoría), desde `/nuestro-menu`.
2. **34 sucursales** (nombre, dirección y teléfono) en Cochabamba (16), La Paz (10) y Santa Cruz (8), desde `/sucursales-2`.
3. Metadatos del sitio (tecnología, generador, robots, widgets).

**Conclusión:** sirve como fuente de *seed* para categorías, productos (sin precios) y sucursales de Patuju. Los precios deben definirse manualmente o desde otra fuente.

---

## 2. Ficha técnica del sitio

| Aspecto | Hallazgo |
|---|---|
| CMS | WordPress 6.0.18 (`meta generator`) |
| Page builder | Visual Composer |
| E-commerce | WooCommerce legacy (permalinks `/producto/`, `/categoria-producto/`), sin API activa |
| Tema/estructura | Secciones `div.section_row`, `div.product-hover`, `div.list` |
| Widgets | Tawk.to (chat), Google My Maps embebidos |
| Formularios | `/haz-tu-pedido` → POST a `/gracias/` + reCAPTCHA; selects vacíos |
| Robots.txt | `Disallow: /wp-admin/`, `Allow: /wp-admin/admin-ajax.php`, sitemap `wp-sitemap.xml` |
| Codificación | UTF-8 con mojibake en algunos textos (ej. `MenA�`) |

### Namespaces REST disponibles (`/wp-json/`)

```
oembed/1.0, wp-toolkit/api, wpgmza/v1, wp/v2, wp-site-health/v1, wp-block-editor/v1
```

No hay `wc/store/v1` ni `wc/v3`. Prueba directa:

```
GET https://www.wistupiku.com/wp-json/wc/store/v1/products?per_page=100
→ 404 {"code":"rest_no_route"}
```

### Evidencia de fichas rotas

```
GET https://www.wistupiku.com/producto/empanada-blanca/
→ HTTP 200, pero metadata.url = https://www.wistupiku.com/ (sirve el home)
GET https://www.wistupiku.com/categoria-producto/empanadas-al-horno/
→ mismo comportamiento (home)
```

---

## 3. Inventario de datos scrapeables

| Dato | ¿Disponible? | Fuente | Método |
|---|---|---|---|
| Categorías (6) | Sí | `/nuestro-menu` | XPath `div.product-hover > p` |
| Productos (38) | Sí (nombre + slug) | `/nuestro-menu` | XPath `div.list a.tip` |
| Sucursales (34) | Sí (nombre, dirección, teléfono) | `/sucursales-2` | `h2` + `ul > li` |
| Ciudades | Sí | `/sucursales-2`, `/haz-tu-pedido` | texto / `select[name=ciudad]` |
| Precios | **No** | — | no existen en el sitio |
| SKU / stock | **No** | — | no existen |
| Imágenes de producto | **No** | — | solo imágenes de categoría (`Producto-1..6.png`) |
| Descripciones | **No** | — | fichas redirigen al home |
| Horarios | **No** | — | no publicados |
| Coordenadas | Parcial | Google My Maps embebido | requiere API de Google Maps, no scrape HTML |

---

## 4. Catálogo extraído (38 productos / 6 categorías)

### Empanadas al Horno (6)
| Producto | Slug |
|---|---|
| Empanada Blanca | `empanada-blanca` |
| Empanada Roja | `empanada-roja` |
| Empanada de Carne | `empanada-de-carne` |
| Empanada de Charque | `empanada-de-charque` |
| Empanada de Cuñape | `empanada-de-cunape` |
| Empanada de Pollo | `empanada-de-pollo` |

### Empanadas Fritas (3)
| Producto | Slug |
|---|---|
| Frita de Carne | `frita-de-carne` |
| Frita de Pollo | `frita-de-pollo` |
| Frita de Queso | `frita-de-queso` |

### Salteñas, Pasteles (5)
| Producto | Slug |
|---|---|
| Salteña de Carne | `saltena-de-carne` |
| Salteña de Pollo | `saltena-de-pollo` |
| Huminta | `huminta` |
| Pastel de Queso | `pastel-de-queso` |
| Pan de Arani | `pan-de-arani` |

### Helados (4)
| Producto | Slug |
|---|---|
| Helado de Canela | `helado-de-canela` |
| Helado de Chirimoya | `helado-de-chirimoya` |
| Helado de Frutilla | `helado-de-frutilla` |
| Helado de Leche | `helado-de-leche` |

### Bebidas Calientes (9)
| Producto | Slug |
|---|---|
| Api Blanco | `api-blanco` |
| Api Morado | `api-morado` |
| Arroz con Leche | `arroz-con-leche` |
| Café Destilado con Leche | `cafe-destilado-con-leche` |
| Café Destilado | `cafe-destilado` |
| Leche Caliente | `leche-caliente` |
| Mate (Sobres) | `mate-sobres` |
| Tojorí | `tojori` |
| Tojorí con Leche | `tojori-con-leche` |

### Jugos y Refrescos (11)
| Producto | Slug |
|---|---|
| Jugo de Durazno con Agua | `jugo-de-durazno-con-agua` |
| Jugo de Durazno con Leche | `jugo-de-durazno-con-leche` |
| Jugo de Frutilla con Agua | `jugo-de-frutilla-con-agua` |
| Jugo de Frutilla con Leche | `jugo-de-frutilla-con-leche` |
| Jugo de Papaya con Agua | `jugo-de-papaya-con-agua` |
| Jugo de Papaya con Leche | `jugo-de-papaya-con-leche` |
| Jugo de Plátano con Agua | `jugo-de-platano-con-agua` |
| Jugo de Plátano con Leche | `jugo-de-platano-con-leche` |
| Refresco de Tostada 500 ml | `refresco-de-tostada-500-ml` |
| Refresco de Tumbo 500 ml | `refresco-de-tumbo-500-ml` |
| Refresco en vaso de Pepa 500 ml | `refresco-en-vaso-de-pepa-500-ml` |

---

## 5. Sucursales extraídas (34)

### Cochabamba (16)
| Sucursal | Dirección | Teléfono |
|---|---|---|
| CATOLICA | Av. General Galindo Nro. 1437 | 4483326 |
| VIEDMA | Av. Aniceto Arce Nro. 557 | 4531897 |
| ESTEBAN ARCE | Calle Esteban Arce Nro. 370 entre Jordan y Santivañez | 4503920 |
| SUCRE | Calle Sucre Nro. 434 entre Av. San Martin y 25 de Mayo | 4256813 |
| AYACUCHO | Av. Ayacucho Nro. 119 entre Av. Heroinas y Colombia | 4582566 |
| PRADO | Av. Ballivian Nro. 642 casi calle La Paz | — |
| QUILLACOLLO | Calle 6 de Agosto y 16 de Septiembre | 4364833 |
| AMERICA | Av. America Nro. 152 casi calle Adela Zamudio | 4405127 |
| RECOLETA | Av. Aniceto Padilla Nro. 559 | 4405127 |
| IC | Av. Melchor Perez de Olguin Nro. 1437 | 4405071 |
| LANZA | Calle Lanza Nro. 624 | 4257972 |
| SACABA | Plaza 6 de Agosto, acera este | — |
| AEROPUERTO | Av. Killman, Aeropuerto Jorge Wilsterman, plaza de comidas stand 1 | 4534367 |
| MELCHOR PEREZ | Av. Melchor Perez de Olguin | 4141991 |
| TERMINAL | Av. Ayacucho | 4581208 |
| EL GALLO | Calle Angostura entre Tapacarí y Quillacollo, frente al centro comercial "El Gallo" | — |

### La Paz (10)
| Sucursal | Dirección | Teléfono |
|---|---|---|
| MIRAFLORES | Av. Saavedra Nro. 2202, frente a la iglesia Nuestra Señora de los Remedios | 2220224 / 2221170 |
| PLAZA MURILLO | Calle Comercio Nro. 1057 (Peatonal), Plaza Murillo | 2408563 / 2408869 |
| PLAZA ABAROA | Av. 20 de Octubre Nro. 2463, Plaza Avaroa | 2433092 |
| CALACOTO | Calle 21 Nro. 8475 entre Cordero y Achá, Calacoto | 2795799 |
| BUSCH | Av. Busch s/n entre Guatemala y Jamaica, Edificio Los Cisnes local 2 | 2245170 |
| CIUDAD SATÉLITE (El Alto) | Av. Satélite esq. Diego de Portugal Nro. 724, Ciudad Satélite | 2810188 |
| 6 DE AGOSTO | Av. 6 de Agosto Nro. 2048, Edificio Diana, entre JJ Perez y Aspiazu | 2445819 |
| SANJINES (El Alto) | Av. Alfredo Sanjines Nro. 50, Ciudad Satélite | — |
| ZONA AEROPUERTO | Av. Juan Pablo II s/n, 2do piso Edif. Aeropuerto | — |
| LA JUNGLA | Av. Camacho s/n, segundo nivel de la plaza de comidas La Jungla | — |

### Santa Cruz (8)
| Sucursal | Dirección | Teléfono |
|---|---|---|
| IRALA | Av. Irala esq. calle Independencia Nro. 530 | 3393928 |
| MONSEÑOR | Final 24 de Septiembre, entre calle Celso Castedo y Av. Uruguay Nro. 21 | 3347669 |
| AYACUCHO | Calle Ayacucho esq. calle Santa Bárbara Nro. 389 | 3370548 |
| MONTERO | Calle Independencia | 9227747 |
| DOBLE VIA | Av. Grigota Nro. 805 entre Av. Ibérica y calle San Miguel | 3538900 |
| PIRAI | Avenida Piraí 278, barrio Urbarí | 3541223 |
| COTOCA | Avenida Virgen de Cotoca 4150, barrio Guaracachi | 3470104 |
| REMANSO | Avenida El Remanso (8vo anillo) 9005, barrio Remanso | — |

---

## 6. Estrategia de scraping recomendada

### 6.1 Vía Firecrawl (one-off, recomendada para esta investigación)

```bash
# 1. Descubrir URLs del sitio
firecrawl map "https://www.wistupiku.com" --limit 200 --json -o .firecrawl/wistupiku-map.json

# 2. Catálogo (markdown para revisión + HTML para parseo)
firecrawl scrape "https://www.wistupiku.com/nuestro-menu" -o .firecrawl/wistupiku-menu.md
firecrawl scrape "https://www.wistupiku.com/nuestro-menu" --html -o .firecrawl/wistupiku-menu.html

# 3. Sucursales
firecrawl scrape "https://www.wistupiku.com/sucursales-2" -o .firecrawl/wistupiku-sucursales.md
firecrawl scrape "https://www.wistupiku.com/sucursales-2" --html -o .firecrawl/wistupiku-sucursales.html
```

Cada scrape cuesta 1 crédito. Para una importación única alcanza de sobra.

### 6.2 Vía PHP nativo (repetible, sin servicio externo)

El proyecto es PHP vanilla, así que conviene un script CLI con cURL + DOMDocument + XPath. Selectores verificados:

- **Categoría:** `//div[contains(@class,'section_row')]//div[contains(@class,'product-hover')]/p`
- **Producto:** `//div[contains(@class,'section_row')]//div[contains(@class,'list')]//a[contains(@class,'tip')]`
- **Sucursal:** `//h2[starts-with(normalize-space(.),'Sucursales')]` y el `ul` siguiente: `li` con formato `NOMBRE: dirección telf. teléfono`

Esqueleto de referencia (no incluye conexión PDO para no acoplar la investigación al `.env`):

```php
<?php
// tools/scrape_wistupiku.php — ejecutar solo por CLI
if (PHP_SAPI !== 'cli') { exit("Solo CLI\n"); }

function fetch(string $url): string {
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_TIMEOUT        => 30,
        CURLOPT_USERAGENT      => 'PatujuPOS-Importer/1.0 (+contacto interno)',
    ]);
    $html = curl_exec($ch);
    if ($html === false) {
        throw new RuntimeException('cURL: ' . curl_error($ch));
    }
    curl_close($ch);
    return $html;
}

function dom(string $html): DOMXPath {
    $doc = new DOMDocument();
    libxml_use_internal_errors(true);
    $doc->loadHTML('<?xml encoding="UTF-8">' . $html);
    libxml_clear_errors();
    return new DOMXPath($doc);
}

// --- Catálogo -------------------------------------------------
$xp = dom(fetch('https://www.wistupiku.com/nuestro-menu'));
$categorias = [];

foreach ($xp->query("//div[contains(@class,'section_row')]") as $section) {
    $catNode = $xp->query(".//div[contains(@class,'product-hover')]/p", $section)->item(0);
    if (!$catNode) { continue; }
    $cat = trim($catNode->textContent);

    foreach ($xp->query(".//div[contains(@class,'list')]//a[contains(@class,'tip')]", $section) as $a) {
        $categorias[$cat][] = [
            'nombre' => trim($a->textContent),
            'slug'   => basename(parse_url($a->getAttribute('href'), PHP_URL_PATH)),
        ];
    }
}

// --- Sucursales -----------------------------------------------
$xp = dom(fetch('https://www.wistupiku.com/sucursales-2'));
$sucursales = [];

foreach ($xp->query("//h2[starts-with(normalize-space(.),'Sucursales')]") as $h2) {
    $ciudad = trim(str_replace('Sucursales', '', $h2->textContent));
    $ul = $xp->query("following::ul[1]", $h2)->item(0);
    if (!$ul) { continue; }

    foreach ($xp->query('.//li', $ul) as $li) {
        $texto = trim($li->textContent);
        [$nombre, $resto] = array_map('trim', explode(':', $texto, 2)) + ['', ''];
        preg_match('/telf?\.?\s*([0-9\-\s\/]+)/i', $resto, $m);
        $sucursales[] = [
            'ciudad'   => $ciudad,
            'nombre'   => $nombre,
            'direccion'=> trim(preg_replace('/telf?\.?\s*[0-9\-\s\/]+/i', '', $resto)),
            'telefono' => isset($m[1]) ? trim($m[1]) : null,
        ];
    }
}

echo json_encode(compact('categorias', 'sucursales'), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), PHP_EOL;
```

**Normalización necesaria:** convertir a UTF-8 válido (el sitio devuelve mojibake), colapsar espacios, quitar puntos finales de direcciones y separar teléfonos múltiples.

---

## 7. Mapeo al esquema de Patuju

### `categorias`
| Campo Patuju | Valor desde Wistupiku |
|---|---|
| `nombre` | Nombre de sección (ej. "Empanadas al Horno") |
| `icono` | Emoji sugerido (🥟 empanadas, 🍟 fritas, 🥐 salteñas, 🍦 helados, ☕ bebidas, 🥤 jugos) |
| `orden` | 1..6 según el menú |
| `activo` | `1` |

### `productos`
| Campo Patuju | Valor desde Wistupiku |
|---|---|
| `nombre` | Nombre del producto |
| `precio` | **No disponible** → placeholder `0.00` y completar manualmente |
| `categoria_id` | FK según categoría mapeada |
| `tipo_rotacion` | Sugerido: `diaria` para empanadas/salteñas/pasteles/humintas/pan; `lenta` para helados y bebidas |
| `imagen` | `default.png` (no hay imágenes de producto) |
| `descripcion` | `NULL` (no hay descripciones) |
| `activo` | `1` |

### `sucursales`
| Campo Patuju | Valor desde Wistupiku |
|---|---|
| `codigo` | Generar `CBB-CATOLICA`, `LPZ-MIRAFLORES`, `SCZ-IRALA`… |
| `nombre` | Nombre de sucursal |
| `direccion` | Dirección extraída |
| `telefono` | Teléfono extraído (normalizar a 7-8 dígitos) |
| `responsable` | `NULL` |
| `horario` | Default del esquema (`07:00 - 14:00`) |
| `latitud`/`longitud` | `NULL` (requiere Google Maps API) |
| `activo` | `1` |
| `es_interna` | `0` |

**Nota:** el esquema comenta "15 sedes", pero Wistupiku publica 34. Decidir si se importan todas o solo las de la ciudad objetivo del negocio.

---

## 8. Limitaciones y consideraciones

1. **Sin precios ni stock:** el sitio no los publica; cualquier precio en Patuju debe venir de otra fuente.
2. **Datos potencialmente desactualizados:** el contenido visible es de 2019 y las fichas de producto están rotas; validar teléfonos y sucursales vigentes antes de importar.
3. **Sin imágenes de producto:** solo existen banners de categoría; Patuju usaría `default.png`.
4. **Google My Maps:** las coordenadas están en el mapa embebido, no en el HTML; extraerlas requeriría API de Google Maps o geocodificación posterior.
5. **Legalidad:** `robots.txt` solo bloquea `/wp-admin/`, pero el contenido es propiedad de Wistupiku. Recomendación: importación única de datos factuales (nombres, direcciones, teléfonos), sin copiar textos ni imágenes, y respetar límites de tasa (1 req/s).
6. **Mantenimiento:** si Wistupiku restaura WooCommerce, la vía preferente pasaría a ser `/wp-json/wc/store/v1/products` (JSON estructurado con precios). Conviene dejar el parser abstraído para cambiar de fuente.

---

## 9. Siguientes pasos sugeridos

1. Validar con el negocio si se importan las 34 sucursales o solo una ciudad.
2. Definir precios iniciales (no existen en la fuente) y `tipo_rotacion` por producto.
3. Crear un seeder `database/seed_wistupiku.sql` (o script CLI) con las 6 categorías, 38 productos y sucursales seleccionadas.
4. Geocodificar direcciones si se quieren mapas en Patuju.
5. Programar una revisión semestral de la fuente (precios/sucursales) o un `firecrawl monitor` si el sitio se reactiva.

---

## Anexo — Archivos de evidencia

| Archivo | Contenido |
|---|---|
| `docs/wistupiku-dataset.json` | Dataset normalizado importable (6 categorías, 38 productos, 34 sucursales) |
| `.firecrawl/wistupiku-home.md` | Home renderizado |
| `.firecrawl/wistupiku-map.json` | 33 URLs descubiertas |
| `.firecrawl/wistupiku-menu.md` / `.html` | Catálogo (38 productos) |
| `.firecrawl/wistupiku-sucursales.md` / `.html` | 34 sucursales |
| `.firecrawl/wistupiku-tiendas.md` | Mapa de tiendas |
| `.firecrawl/wistupiku-wpjson.json` | Namespaces REST (sin WooCommerce) |
| `.firecrawl/wistupiku-wpsitemap.xml` | Sitemap WP (sin productos) |
| `.firecrawl/wistupiku-producto-status.json` | Evidencia de ficha que sirve el home |
| `.firecrawl/wistupiku-pedido.md` / `.html` | Formulario de pedido vacío |
| `.firecrawl/wistupiku-robots.txt` | Reglas de robots |
