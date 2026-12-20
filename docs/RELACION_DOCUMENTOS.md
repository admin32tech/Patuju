# 🗺️ Mapa Relacional de Documentación — PATUJU POS

Índice estructurado y mapa relacional del repositorio de documentación del sistema PATUJU POS en `patuju1000/docs/`.

---

## 📌 Mapa Jerárquico de Documentación (Diagrama Mermaid)

```mermaid
graph TD
    MAESTRO["📌 ROADMAP.md<br/>(Roadmap Estratégico Maestro)"]

    subgraph ANEXOS["Anexos Técnicos del Roadmap"]
        A1["📄 1procesocorregir.md<br/>(Ajustes Localhost)"]
        A2["📄 Fase_3.md<br/>(Arquitectura Analítica Chart.js)"]
        A3["📄 IT_PWA.md<br/>(Resiliencia Offline & PWA)"]
    end

    subgraph SISTEMA["Documentación del Sistema Implementado (Fases 1, 2 y 3 al 100%)"]
        DOC1["📘 ARQUITECTURA.md<br/>(Modelo BD, Capas & Seguridad)"]
        DOC2["📋 AFLUJO.md<br/>(Flujos de Uso Cajero/Encargado/Admin)"]
        DOC3["📊 estado_en_desarrollo.md<br/>(Estado del Proyecto - Fases 1, 2 & 3 100%)"]
        DOC4["🚀 README.md<br/>(Guía de Despliegue Local)"]
        DOC5["🔑 ACTUALIZACION.md<br/>(Credenciales y Pruebas)"]
        DOC6["⚡ GUIA_DESPLIEGUE_Y_PRUEBAS.md<br/>(Tailscale, Multi-dispositivo y Vistas)"]
    end

    MAESTRO -->|Define alcance Fase 1| A1
    MAESTRO -->|Define arquitectura Fase 3| A2
    MAESTRO -->|Define resiliencia Fase 4| A3

    SISTEMA -->|Valida ejecución de| MAESTRO
    DOC3 -->|Sincronizado con| SISTEMA
```

---

## 📁 Catálogo y Clasificación de Documentos

El repositorio de documentación consta de **documentos organizados en 2 categorías**:

### Categoría 1: Estrategia y Hojas de Ruta (Roadmap & Anexos)

| Documento | Clasificación | Propósito y Contenido |
|-----------|---------------|-----------------------|
| 📌 [ROADMAP.md](file:///home/vboxuser/Documents/adwn1/adown/patuju1000/docs/ROADMAP.md) | **Roadmap Maestro** | **Fuente Única de Verdad** de las 5 Fases del proyecto, integrando seguridad, multi-sucursal, analítica, PWA y Cloud. |
| 📄 [1procesocorregir.md](file:///home/vboxuser/Documents/adwn1/adown/patuju1000/docs/1procesocorregir.md) | **Anexo Técnico 1** | Aclaraciones y adaptaciones para desarrollo local en localhost vs entorno de producción (HTTPS, Mail, Cookies `secure`). |
| 📄 [Fase_3.md](file:///home/vboxuser/Documents/adwn1/adown/patuju1000/docs/Fase_3.md) | **Anexo Técnico 2** | Especificación técnica de analítica e integridad de datos en tiempo real (polling 30s, control de errores, Chart.js). |
| 📄 [IT_PWA.md](file:///home/vboxuser/Documents/adwn1/adown/patuju1000/docs/IT_PWA.md) | **Anexo Técnico 3** | Justificación e infraestructura técnica de Progressive Web App (PWA), Service Workers e IndexedDB para ventas offline. |

---

### Categoría 2: Documentación del Sistema Implementado (Fases 1, 2 y 3 al 100%)

| Documento | Propósito | Audiencia Principal |
|-----------|-----------|---------------------|
| ⚡ [GUIA_DESPLIEGUE_Y_PRUEBAS.md](file:///home/vboxuser/Documents/adwn1/adown/patuju1000/docs/GUIA_DESPLIEGUE_Y_PRUEBAS.md) | **Guía Maestra de Conexión Tailscale (Red Malla), Servidor Local y Suite de Pruebas de Vistas.** | Testers / Operadores / Admins |
| 📘 [ARQUITECTURA.md](file:///home/vboxuser/Documents/adwn1/adown/patuju1000/docs/ARQUITECTURA.md) | Modelo ER completo, arquitectura de 3 niveles, endpoints AJAX protegidos y mecanismos de seguridad. | Desarrolladores / Arquitectos |
| 📋 [AFLUJO.md](file:///home/vboxuser/Documents/adwn1/adown/patuju1000/docs/AFLUJO.md) | Diagramas de proceso y flujo de trabajo operativo para Cajero, Encargado y Administrador. | Operaciones / Capacitadores |
| 📊 [estado_en_desarrollo.md](file:///home/vboxuser/Documents/adwn1/adown/patuju1000/docs/estado_en_desarrollo.md) | Estado actual de desarrollo al 100% de las Fases 1, 2 y 3, y estado de la carpeta `database/`. | Gerencia / Project Managers |
| 🚀 [README.md](file:///home/vboxuser/Documents/adwn1/adown/patuju1000/docs/README.md) | Instrucciones de instalación local (Laragon/XAMPP/PHP CLI) y mapa de la carpeta `patuju1000/`. | Desarrolladores / SysAdmins |
| 🔑 [ACTUALIZACION.md](file:///home/vboxuser/Documents/adwn1/adown/patuju1000/docs/ACTUALIZACION.md) | Resumen de cambios recientes, matriz de accesos y credenciales de prueba (`patuju2024` con auto-rehash). | QA / Testers / Administradores |

---

### Categoría 3: Proyecto de Marketing Web (independiente del POS)

| Documento | Propósito | Audiencia Principal |
|-----------|-----------|---------------------|
| 🌐 [marketing/README.md](marketing/README.md) | Alcance, decisiones base y estructura del sitio público de marketing (landing, menú, packs, catering y sucursales). | Producto / Marketing / Desarrollo |
| 🔎 [marketing/01-investigacion-wistupiku.md](marketing/01-investigacion-wistupiku.md) | Qué estructura se toma de Wistupiku y qué no (datos, marca, WordPress). | Desarrollo / Producto |
| 🧱 [marketing/02-arquitectura-y-vistas.md](marketing/02-arquitectura-y-vistas.md) | Sitemap, vistas, secciones, wireframes, responsive y accesibilidad. | Diseño / Desarrollo |
| 🗺️ [marketing/03-store-locator-google-maps.md](marketing/03-store-locator-google-maps.md) | Store Locator con Google Maps: lista sincronizada, geolocalización, fallback y criterios de aceptación. | Desarrollo |
| 📝 [marketing/04-datos-contenido-y-copy.md](marketing/04-datos-contenido-y-copy.md) | Modelo de datos, menú, packs, catering, copy aprobado y SEO. | Marketing / Desarrollo |
| ⚙️ [marketing/05-funciones-flujos-y-seo.md](marketing/05-funciones-flujos-y-seo.md) | Matriz de funciones, flujos WhatsApp/catering, analítica, rendimiento y seguridad. | Desarrollo / Marketing |
| 🚀 [marketing/06-plan-implementacion.md](marketing/06-plan-implementacion.md) | Fases, tareas, dependencias, riesgos y preguntas abiertas. | Gerencia / Desarrollo |

> Contexto de la fuente: [INVESTIGACION_WISTUPIKU_SCRAPING.md](INVESTIGACION_WISTUPIKU_SCRAPING.md) y dataset de referencia [wistupiku-dataset.json](wistupiku-dataset.json).

---

## 🎯 Guía de Ruta Sugerida según Rol

- **👨‍💻 Nuevo Desarrollador:**
  1. Leer [README.md](file:///home/vboxuser/Documents/adwn1/adown/patuju1000/docs/README.md) para desplegar localmente.
  2. Revisar [ARQUITECTURA.md](file:///home/vboxuser/Documents/adwn1/adown/patuju1000/docs/ARQUITECTURA.md) para comprender la base de datos y endpoints.
  3. Revisar [ROADMAP.md](file:///home/vboxuser/Documents/adwn1/adown/patuju1000/docs/ROADMAP.md) para la hoja de ruta de futuras fases.

- **🕵️ Auditor / Tester / Operador:**
  1. Consultar [GUIA_DESPLIEGUE_Y_PRUEBAS.md](file:///home/vboxuser/Documents/adwn1/adown/patuju1000/docs/GUIA_DESPLIEGUE_Y_PRUEBAS.md) para configurar el acceso por Tailscale desde celulares/tablets y probar las 3 vistas.
  2. Consultar [ACTUALIZACION.md](file:///home/vboxuser/Documents/adwn1/adown/patuju1000/docs/ACTUALIZACION.md) para obtener la matriz completa de usuarios.
  3. Consultar [AFLUJO.md](file:///home/vboxuser/Documents/adwn1/adown/patuju1000/docs/AFLUJO.md) para validar la operativa de las vistas.

- **💼 Gerente / Líder de Proyecto:**
  1. Revisar [estado_en_desarrollo.md](file:///home/vboxuser/Documents/adwn1/adown/patuju1000/docs/estado_en_desarrollo.md) para ver el nivel de avance.
  2. Consultar [ROADMAP.md](file:///home/vboxuser/Documents/adwn1/adown/patuju1000/docs/ROADMAP.md) y sus anexos ([Fase_3.md](file:///home/vboxuser/Documents/adwn1/adown/patuju1000/docs/Fase_3.md), [IT_PWA.md](file:///home/vboxuser/Documents/adwn1/adown/patuju1000/docs/IT_PWA.md)) para planificar las siguientes entregas.
