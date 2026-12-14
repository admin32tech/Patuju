# Plan Maestro de Escalamiento y Consolidación — Patujú (Santa Cruz de la Sierra)

**Rama de trabajo:** `feat/escala-santa-cruz`  
**Fecha:** 2026-12-13  
**Origen:** Consolidación unificada de los dos frentes estratégicos trabajados en paralelo:
1. **Escalamiento Operativo, Comercial y Técnico (Top Santa Cruz)** — cumplimiento Bolivia, planta central/costos, multicanal, combos, nube y analítica de expansión.
2. **Ecosistema Meta Apps & Omnicanalidad** — WhatsApp Cloud API + Flows con stock vivo, Meta CAPI (`ctwa_clid` + `physical_store`), Meta Store Locations con *Sold-Out Inteligente*, señal de horneada en vivo, Google Business Profile API y fidelización sin app (*Pasaporte Salteñero*).

**Documentos base relacionados en el repositorio:**
- Hoja de ruta técnica actual: [ROADMAP.md](ROADMAP.md) · [estado_en_desarrollo.md](estado_en_desarrollo.md)
- Arquitectura y esquema actual: [ARQUITECTURA.md](ARQUITECTURA.md) · [../database/schema.sql](../database/schema.sql)
- Resiliencia de caja sin internet (Fase 4): [PLAN_FASE_4_PWA_OFFLINE.md](PLAN_FASE_4_PWA_OFFLINE.md)
- Web de marketing desacoplada: [marketing/README.md](marketing/README.md) · [../planlanding.md](../planlanding.md)
- Benchmarking competitivo: [INVESTIGACION_WISTUPIKU_SCRAPING.md](INVESTIGACION_WISTUPIKU_SCRAPING.md)
- Resguardo de datos: [db/PLAN_BACKUP_LIMPIEZA_RESTAURACION_STOCK.md](db/PLAN_BACKUP_LIMPIEZA_RESTAURACION_STOCK.md)

---

## 1. Tesis Estratégica: La Ventaja Injusta de Patujú en Santa Cruz

Para consolidarse en el **Top de Santa Cruz** frente a referentes tradicionales (Los Castores, Hamacas, El Horno, Wist'upiku y salteñerías de barrio), Patujú no debe comportarse como *"una salteñería más con fanpage y POS aislado"*. Debe explotar dos ventajas que ya existen juntas en este proyecto:

1. **Posicionamiento híbrido único en Santa Cruz:** Presencia fuerte en zonas masivas de alto volumen (Plan 3000, Av. Luján, Los Chacos, 2 de Agosto, Cañoto) con precios altamente competitivos (Bs 3.50–8.00) **combinada** con presencia en polos corporativos y residenciales (Equipetrol, Centro, Norte). Eso permite capturar volumen masivo y margen B2B/premium bajo un mismo estándar operativo.
2. **Ventaja injusta tecnológica en el backend:** Mientras competidores consolidados tienen webs estáticas o tiendas rotas sin precios ni inventario real (evidenciado en [INVESTIGACION_WISTUPIKU_SCRAPING.md](INVESTIGACION_WISTUPIKU_SCRAPING.md)), Patujú ya cuenta en [schema.sql](../database/schema.sql) con:
   - Inventario atómico por sede (`stock_sucursal` con bloqueo `FOR UPDATE` en [registrar_venta.php](../ajax/registrar_venta.php)).
   - Catálogo de 15 sucursales georreferenciadas (`sucursales` con `latitud`, `longitud`, `horario`).
   - Estado vivo de cajas abiertas y arqueos (`turnos_caja` / Cortes X y Z).
   - Registro en tiempo real de lotes y horneadas (`stock_movimientos` vía [encargado.php](../encargado.php)).
   - Dashboard gerencial con analítica diaria/horaria (Fase 3) y plan completo de caja offline PWA (Fase 4).

**Objetivo de esta rama:** Conectar ese núcleo operativo hacia afuera (Meta, Google Maps, pagos QR reales, SIAT, delivery y oficinas) y endurecerlo hacia adentro (planta central, costos/merma, combos, multi-caja y nube) para escalar sin romperse de 15 a 30–50 sucursales.

---

## 2. Arquitectura Objetivo Unificada

```mermaid
flowchart LR
    subgraph EXT["Canales Externos y Demanda (Santa Cruz)"]
        WA["WhatsApp Cloud API\n+ Flows + Catalog"]
        META["Meta Ads + Store Locations\n(15 Páginas Hijas + CAPI)"]
        GBP["Google Business Profile\n(15 Fichas Maps + Reseñas)"]
        WEB["Patuju Web Pública\n(Store Locator + Pedidos + B2B)"]
        DEL["Apps Delivery\n(PedidosYa / Canal Propio)"]
        WAL["Pasaporte Salteñero\n(Google/Apple Wallet + WA)"]
    end

    subgraph API["Capa de Integración — API REST /api/v1/ + Webhooks (HTTPS Cloud)"]
        GW["Webhooks Meta / QR / Pedidos\n+ Auth Token / Rate Limit"]
    end

    subgraph CORE["Núcleo PATUJU POS (PHP 8.1+ / MySQL + Redis/Backups)"]
        POS["Cajas POS Multi-Caja\n+ PWA Offline (Fase 4)"]
        PROD["Planta Central / Despachos\n+ Escandallo y Merma"]
        B2B["Preventas y Suscripciones\nCorporativas B2B"]
        ANA["Analítica de Expansión\n(Quiebres, Margen, Zonas SCZ)"]
        DB[("MySQL Gestionado\nstock_sucursal · ventas\nturnos_caja · combos · clientes")]
    end

    subgraph BOL["Cumplimiento y Pagos Bolivia"]
        QR["QR Simple Dinámico\n(BNB / BCP / BISA SIP /\nLibélula / PagosNet)"]
        SIAT["Facturación Electrónica\nSIAT — SIN Bolivia\n(CUF / CUFD / PDF+XML)"]
    end

    WA <--> GW
    META <--> GW
    GBP <--> GW
    WEB <--> GW
    DEL --> GW
    WAL <--> GW

    GW <--> CORE
    POS <--> DB
    PROD <--> DB
    B2B <--> DB
    ANA <--> DB

    POS <--> QR
    GW <--> QR
    POS --> SIAT
    B2B --> SIAT
    SIAT -.->|"Factura PDF automática"| WA
```

---

## 3. Los 5 Pilares del Plan Maestro

### Pilar 1 — Cumplimiento Legal Bolivia, Cobro Fricción Cero y Continuidad

En las mañanas de Santa Cruz (07:00–11:00 AM), cada segundo en caja define si el cliente compra o sigue de largo; y sin facturación integrada, las empresas simplemente compran a la competencia.

| Capacidad | Situación Actual | Qué Necesita el Proyecto | Impacto Directo |
|---|---|---|---|
| **Resiliencia Offline (Fase 4 PWA)** | Planificada al detalle ([PLAN_FASE_4_PWA_OFFLINE.md](PLAN_FASE_4_PWA_OFFLINE.md)), aún sin implementar en código. | Implementar Service Worker, IndexedDB, `client_uuid` idempotente y sincronización automática en [index.php](../index.php). | Cero ventas perdidas en hora pico o lluvias fuertes en Plan 3000, Luján, 2 de Agosto y Centro. |
| **QR Simple Dinámico con Webhook** | `metodo_pago = 'qr'` se confirma a ojo revisando captura en el celular del cliente. | Integrar API de **QR Simple Dinámico** (vía banco directo BNB/BCP/BISA-SIP o pasarela unificada como Libélula / PagosNet-Síntesis / Veripagos). Genera QR por monto exacto en caja y en WhatsApp; un **webhook** confirma el abono en 2–3 s y cierra la venta automáticamente. | Elimina fraude de capturas editadas, acelera filas y hace cuadrar al centavo el Corte Z (`turnos_caja`). |
| **Facturación Electrónica SIAT (SIN)** | Solo ticket térmico interno (`window.print()`). | Integrar API REST certificada de **Facturación Computarizada/Electrónica en Línea SIAT** (CUF, CUFD, modalidad contingencia offline, anulación sincronizada con [anular_venta.php](../ajax/anular_venta.php), envío automático del PDF al WhatsApp/email del cliente). | Cumplimiento fiscal para operar 15–50 sedes y requisito obligatorio para facturar a bancos, clínicas, petroleras y oficinas en SCZ. |

---

### Pilar 2 — Ecosistema Meta for Developers & Omnicanalidad Conectada al POS

En lugar de publicar flyers y colapsar chats manuales a las 09:30 AM vendiendo sabores agotados, una **Meta App propia** conecta las APIs de Meta directamente con `stock_sucursal`, `turnos_caja`, `stock_movimientos` y `sucursales`.

1. **WhatsApp Cloud API + WhatsApp Flows + Meta Commerce Catalog (*Autopedido con Stock Real*)**
   - Un **WhatsApp Flow** (pantallas nativas dentro del chat, sin instalar nada ni salir a una web lenta) solicita ubicación GPS o zona del cliente.
   - El webhook PHP cruza las coordenadas contra `sucursales`, verifica turno abierto en `turnos_caja` y despliega **únicamente los productos y sabores con `cantidad_disponible > 0` en esa sucursal específica** (`stock_sucursal`).
   - **Modo *"Pick & Go sin fila"*:** el cliente paga con QR dinámico dentro del chat y el pedido entra a la cola de caja ([index.php](../index.php)) de esa sede con código corto de retiro inmediato (o despacho en moto).
2. **Meta Conversions API (CAPI) con `ctwa_clid` y `physical_store` (*Publicidad que optimiza por venta real*)**
   - Los anuncios *Click-to-WhatsApp* convencionales optimizan por "conversación iniciada" y llenan el chat de curiosos.
   - Al entrar un cliente desde un anuncio de Facebook/Instagram, el webhook captura el parámetro `ctwa_clid` del objeto `referral` y lo asocia al contacto/pedido.
   - Recién cuando el pago se confirma (en WhatsApp o en caja vía [registrar_venta.php](../ajax/registrar_venta.php)), el servidor dispara el evento `Purchase` a **Meta CAPI** con monto real en Bs. (`action_source: "business_messaging"` o `"physical_store"`). El algoritmo de Meta aprende a buscar compradores reales de combos y docenas.
3. **Meta Store Locations (`/{page-id}/locations`) + *"Sold-Out Inteligente"***
   - Estructura profesional en Meta Business Suite: **Página Matriz (Patujú Oficial) + 15 Páginas Hijas por sucursal**, sincronizadas por Graph API con direcciones, teléfonos y horarios de `sucursales`.
   - **Pausa automática de pauta por stock 0 (Marketing API):** anuncios hiperlocales (radio de 1.5 km alrededor de cada sede entre 06:30 y 11:30 AM) se pausan automáticamente para esa sucursal cuando `stock_sucursal` de salteñas llega a `0` o se cierra el turno, evitando quemar presupuesto publicitario en sedes ya agotadas.
4. **Señal en vivo de *"Horneada Recién Salida"***
   - Cada vez que un encargado carga un lote en [encargado.php](../encargado.php), el evento queda en `stock_movimientos` (`tipo_movimiento = 'ingreso_lote'`).
   - Exponer un endpoint público cacheado (`/api/v1/public/horneadas`) para mostrar en [landing.php](../landing.php) / Web comercial y respuestas de WhatsApp/IG DM: *"🔥 Tanda recién salida hace 8 min en Patujú Equipetrol — disponibles"*.

---

### Pilar 3 — Captura de Demanda Local, B2B y Fidelización en Santa Cruz

| Iniciativa | Cómo Funciona | Qué Cambia en el Sistema / Negocio |
|---|---|---|
| **Google Business Profile (15 fichas dominando Maps)** | Facebook despierta el antojo; Google Maps captura al cliente que ya tiene hambre (*"salteñas cerca de mí"*). | Gestión centralizada de las 15 fichas verificadas (vía API o sincronización periódica) con deep link `web/sucursales?branch=SUC-00X`, menú con precios reales, fotos oficiales y monitor central de reseñas en [admin.php](../admin.php) con alerta si una sede baja de **4.7 ⭐**. |
| **Web Comercial + Store Locator real SCZ** | Ejecutar [docs/marketing/README.md](marketing/README.md) desacoplado del POS con SEO local por zona (*Equipetrol, Plan 3000, Cañoto, Av. Luján, 2 de Agosto*). | **Prerrequisito crítico:** sanear `sucursales` en [schema.sql](../database/schema.sql#L257-L273) (hoy varias sedes cruceñas conservan coordenadas y prefijos telefónicos semilla de La Paz/Cochabamba). |
| **Combos y Packs nativos en el POS** | Los packs de [planlanding.md](../planlanding.md) (*Combo Mañanero*, *Caja de Oficina*, *Pack Familiar*) deben poder venderse en 1 toque en caja y WhatsApp. | Tablas `combos` y `combo_items` que descuentan automáticamente el stock de cada producto componente, elevando el ticket promedio entre **20% y 35%**. |
| **Multicanal & Estrategia Delivery (PedidosYa vs. Propio)** | El POS hoy asume que toda venta es mostrador con un único precio. | Agregar `canal_venta` (`mostrador`, `whatsapp`, `web`, `pedidosya`, `catering_b2b`) y listas de precio por canal (absorber 20–30% de comisión de apps). Insertar QR en cada bolsa de PedidosYa para migrar clientes recurrentes al canal propio (*WhatsApp Flow / Web*). |
| **Dominio B2B: *"Viernes Salteñero"* y Preventas** | Capturar el mercado corporativo de Santa Cruz (bancos, clínicas, constructoras, petroleras, UAGRM/UPSA/UTEPSA). | Módulo de **Pedidos Programados y Suscripciones Recurrentes**: ej. *"3 docenas todos los viernes 09:15 AM, factura automática al NIT y cobro QR semanal/mensual"*. Incluye seña/anticipo, asignación a sucursal horneadora y alerta a cocina 2 h antes. |
| **Fidelización sin App: *"Pasaporte Salteñero"*** | Nadie instala una app solo para salteñas; todos usan WhatsApp y billetera móvil. | Tarjeta digital de sellos en **Google Wallet / Apple Wallet** o vinculada al celular en caja/WhatsApp (*"La 10ma salteña gratis"* / *"Beneficio Primera Horneada 07:00–08:00"*). Genera **First-Party Data** (teléfono, sede favorita, sabor preferido, frecuencia) para levantar días/horas valle (mar–mié o 11:30–13:30) y alimentar audiencias de Meta Ads. |
| **Piloto de Extensión Horaria (Tarde)** | Hoy la mayoría de sedes operan `07:00 - 14:00`, dejando el local sin facturar media jornada. | Evaluar en 2–3 sedes de alto alquiler un turno de tarde (`16:00 - 19:30`) con horneada controlada o productos complementarios (empanadas/horneados típicos + café/jugos) medido desde la analítica del POS. |

---

### Pilar 4 — Escala Operativa Interna: Planta Central, Costos y Multi-Caja

Vender mucho con merma descontrolada o quiebres de stock a las 10:00 AM frena la expansión:

1. **Flujo Completo Planta Central → Despacho → Sucursal**
   - **Pronóstico sugerido:** calcular demanda estimada por sucursal y día de la semana usando los datos históricos del POS (Fase 3).
   - **Orden de producción y hoja de ruta:** consolidar cuánto producir en planta central y cuánto despachar en cada camioneta por sede.
   - **Recepción auditada en sucursal:** el encargado confirma lo recibido (detectando diferencias entre lo despachado y lo recibido) y puede registrar **transferencias entre sucursales cercanas** cuando una sede se queda corta y otra tiene sobrante.
2. **Escandallo, Costo Real y Trazabilidad de Merma / Reventadas**
   - Conectar el ciclo real del horno: `crudas recibidas → horneadas óptimas → Salteña Reventadita (Bs 3.50) → descarte/merma`.
   - Registrar costo unitario/receta base (carne, pollo, papa, huevo de codorniz, aceituna, harina, gas) para que gerencia vea **margen neto real** por producto y sucursal, no solo ingresos brutos.
3. **Alertas de Tandas de Horneado y Medición de Quiebre de Stock**
   - Cuando el stock caliente baja del umbral configurado, disparar alerta visual/sonora para meter nueva tanda al horno.
   - Registrar la **hora exacta en que un producto clave llega a `stock = 0`** en cada sucursal para cuantificar *venta perdida por quiebre* y corregir la producción del día siguiente.
4. **Multi-Caja Simultánea por Sucursal**
   - Permitir que sedes top (Equipetrol, Centro, Plan 3000) operen **2 o más cajas abiertas en paralelo** el mismo turno (ej. fines de semana), diferenciando `terminal_id` en `turnos_caja` y `ventas`, manteniendo bloqueo atómico en `stock_sucursal` sin colisiones de arqueo ni de impresión térmica.

---

### Pilar 5 — Infraestructura Cloud, API `/api/v1/` y Analítica de Expansión

Evolución directa de la Fase 5 definida en [ROADMAP.md](ROADMAP.md):

1. **Infraestructura Productiva Seria:** Hosting Cloud / VPS con dominio propio, HTTPS obligatorio, Cloudflare delante, MySQL con **backups automáticos diarios offsite** (ejecutando [PLAN_BACKUP_LIMPIEZA_RESTAURACION_STOCK.md](db/PLAN_BACKUP_LIMPIEZA_RESTAURACION_STOCK.md)), monitoreo de uptime/alertas en WhatsApp o Telegram si el servidor tarda > 2 s, y separación estricta de entornos `dev / staging / prod`.
2. **Migraciones Versionadas + CI Automático:** Sustituir progresivamente la acumulación de pasos en [actualizar_bd.php](../actualizar_bd.php) por migraciones SQL versionadas e idempotentes, ejecutando la suite PHPUnit existente automáticamente antes de desplegar.
3. **API REST Versionada (`/api/v1/`):** Capa de servicios compartida (evitando duplicar lógica de negocio entre `ajax/*.php`, webhooks de Meta, pasarela QR, SIAT y Web pública), con autenticación por token/JWT para clientes externos, verificación de firma HMAC en webhooks y sesiones preparadas para escalar (Redis cuando crezca la concurrencia).
4. **Analítica de Expansión (Fase 3.5):** Evolucionar el dashboard actual de [admin.php](../admin.php) para mostrar:
   - Ticket promedio y mix de combos por sucursal y canal.
   - Porcentaje de quiebre de stock (minutos sin producto estrella en horario comercial).
   - Porcentaje de merma y ratio de reventadas por encargado/horneador.
   - Margen neto estimado por sede y comparativo semana contra semana (WoW) / mes contra mes (MoM).
   - Mapa de calor de demanda (mostrador + pedidos WhatsApp/Web con coordenadas GPS) en Santa Cruz para **decidir con datos dónde abrir la próxima sucursal**.

---

## 4. Evolución Propuesta del Modelo de Datos (Blueprint)

Sobre las 12 tablas actuales de [database/schema.sql](../database/schema.sql), las nuevas capacidades se introducen por fases sin romper el POS actual:

| Etapa | Cambios en Tablas Existentes | Nuevas Tablas Sugeridas |
|---|---|---|
| **E0–E1 (Cimientos y Comercial)** | `sucursales`: limpiar coordenadas reales SCZ, añadir `zona`, `whatsapp_sucursal`, `google_place_id`, `meta_page_id`.<br>`ventas`: añadir `client_uuid` (Fase 4), `canal_venta`, `cliente_id`, `estado_pago`, `qr_referencia`.<br>`turnos_caja`: añadir `terminal_codigo` (multi-caja). | `combos`, `combo_items`, `precios_canal`, `clientes` (teléfono, nombre, NIT/CI, `ctwa_clid`, sucursal favorita), `pagos_qr_log`. |
| **E2–E3 (Meta, B2B y SIAT)** | `ventas`: añadir `factura_cuf`, `factura_numero`, `factura_estado`, `factura_pdf_url`, `pedido_externo_id`. | `pedidos_canales` (WhatsApp Flows / Pick & Go / Web), `pedidos_programados_b2b`, `suscripciones_b2b`, `facturas_siat_log`, `meta_capi_cola` (reintentos server-to-server), `resenas_gbp`. |
| **E4–E5 (Planta, Costos y Lealtad)** | `productos`: añadir `costo_unitario_est`.<br>`stock_movimientos`: añadir tipos `'anulacion'`, `'despacho_planta'`, `'transferencia_salida'`, `'transferencia_entrada'`, `'conversion_reventada'`. | `despachos_planta`, `despacho_detalle`, `recetas_insumos`, `quiebres_stock_log`, `fidelizacion_tarjetas`, `fidelizacion_movimientos`. |

---

## 5. Hoja de Ruta Unificada y Matriz de Priorización

Combina las prioridades de ambos frentes en **6 olas incrementales** (cada ola entrega valor visible en ventas, control o posicionamiento sin bloquear la operación diaria):

| Ola | Nombre | Alcance Concreto | Impacto en Santa Cruz | Esfuerzo sobre PHP/MySQL |
| :---: | :--- | :--- | :---: | :---: |
| **E0** | **Cimientos, Nube y Datos Reales SCZ** | Saneamiento de 15 sucursales reales (coords/teléfonos/zonas SCZ) + Hosting Cloud HTTPS + Backups automáticos + **Fase 4 PWA Offline** (`client_uuid`, IndexedDB, SW). | **Crítico** (cero caídas en hora pico) | Medio (Fase 4 ya especificada) |
| **E1** | **Presencia Local & Ticket Promedio** | **Meta Store Locations (15 páginas hijas)** + **Google Business Profile (15 fichas)** + Web Comercial & Store Locator ([docs/marketing](marketing/README.md)) + **Combos/Packs y `canal_venta`** en el POS + señal en vivo de *"Horneada Recién Salida"*. | **Alto** (visibilidad inmediata + sube ticket 20–35%) | Bajo–Medio |
| **E2** | **Motor Meta App (WhatsApp Flows + Stock Vivo)** | Meta App propia + **WhatsApp Cloud API + WhatsApp Flows + Meta Catalog** leyendo `stock_sucursal` y `turnos_caja` en vivo + flujo *"Pick & Go sin fila"* entrando directo a [index.php](../index.php). | **Muy Alto** (diferenciador único en Bolivia) | Medio |
| **E3** | **Fricción Cero: QR Dinámico, SIAT y B2B** | **QR Simple Dinámico con Webhook** + **Facturación Electrónica SIAT** automática con envío por WhatsApp + Módulo de **Preventas y Suscripciones B2B (*"Viernes Salteñero"*)**. | **Muy Alto** (velocidad en caja + ingresos fijos corporativos) | Medio–Alto (requiere convenios) |
| **E4** | **Planta Central, Margen Real y Multi-Caja** | Flujo **Fábrica → Despacho → Sucursal** + transferencias entre sedes + trazabilidad de **merma/reventadas y escandallo (margen neto)** + alertas de quiebre de stock + **multi-caja** simultánea. | **Muy Alto** (protege rentabilidad al crecer a 25–50 sedes) | Medio–Alto |
| **E5** | **Escala Algorítmica y Retención** | **Meta CAPI (`ctwa_clid` + POS `physical_store`)** + **Pausa de Ads por Stock 0 (*Sold-Out Inteligente*)** + **Pasaporte Salteñero (Wallet + WhatsApp)** + API `/api/v1/` formal + Analítica de expansión por zonas de SCZ. | **Alto** (foso competitivo publicitario y recurrencia) | Medio (apoyado en E2–E4) |

---

## 6. KPIs de Consolidación en el Top de Santa Cruz

Para medir objetivamente que el proyecto está consolidando la marca y no solo acumulando funciones:

- **Operación y Caja:**
  - `0` ventas perdidas por caída de internet (100% capturadas vía PWA Offline).
  - Tiempo promedio de cobro con QR `< 10 segundos` y `0%` descuadre por comprobantes falsos.
  - Quiebre de stock de salteña estrella antes de las 12:30 PM `< 5%` de los días operativos.
  - Merma total no vendible `< 3%` de la producción diaria (recuperando valor con reventaditas y pronóstico).
- **Crecimiento y Marca:**
  - Calificación promedio en Google Maps `≥ 4.7 ⭐` en todas las sedes de Santa Cruz.
  - Ticket promedio `+20%` tras activar Combos/Packs nativos.
  - Al menos `20%–30%` de pedidos digitales/delivery canalizados por **WhatsApp Flows / Web propia** (sin pagar 25–30% de comisión a terceros).
  - Base recurrente B2B (*Viernes Salteñero* / oficinas) cubriendo un piso predecible de producción semanal.
  - ROAS medido sobre ventas reales cobradas vía Meta CAPI (`Purchase`), no sobre costo por mensaje.

---

## 7. Decisiones Abiertas para Arrancar la Implementación en esta Rama

Antes de escribir código sobre `feat/escala-santa-cruz`, conviene definir con negocio/gerencia:

1. **Orden de entrada inmediato:** ¿Arrancamos implementando **E0** (consolidar datos reales de sucursales SCZ + Fase 4 PWA), **E1** (Combos + Canales + señal de Horneada en vivo + Web/Store Locator), o el diseño técnico ejecutable de **E2** (Meta App + WhatsApp Flows)?
2. **Proveedor de QR Simple y Facturación SIAT:** ¿Con qué banco principal opera Patujú en Santa Cruz (BNB, BCP, BISA, Ganadero, Económico) o prefieren pasarela agregadora (Libélula / PagosNet / Veripagos), y si ya cuentan con proveedor SIAT o evaluamos opciones?
3. **Listado real de sucursales Santa Cruz:** Confirmar cuáles de las 15 sedes en `sucursales` son activas en Santa Cruz (con dirección exacta, coordenadas GPS, horario real y número de WhatsApp) para sustituir los datos semilla de otros departamentos.
4. **Política de precios por canal:** Confirmar si los precios en WhatsApp Flow / Pick & Go serán iguales a mostrador y si PedidosYa/delivery llevará recargo diferenciado.
