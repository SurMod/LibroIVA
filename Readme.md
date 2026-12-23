# LibroIVA

Plugin para FacturaScripts 2026.4 o superior orientado a **autónomos y agentes comerciales en España**.

Genera el libro de IVA trimestral con todo lo necesario para presentar los modelos fiscales trimestrales.

## Funcionalidades

- Resumen trimestral de IVA en pantalla (Mod. 303)
- Cálculo de IRPF retenido y rendimiento neto (Mod. 130)
- **El IVA repercutido, el IVA soportado y los gastos deducibles se calculan según la CONTABILIDAD** (cuentas 477, 472 y grupo 6 excepto la 678), no según las facturas: si un asiento ajusta el IVA o el gasto de una factura (p.ej. por prorrata de IVA), el libro refleja el importe real contabilizado. Esto incluye automáticamente gastos que no vienen de una factura de proveedor, como nóminas (640), Seguridad Social a cargo de la empresa (642) o amortizaciones (680, 681...).
- **Varias empresas**: cada libro es de una sola empresa; si tienes más de una, sale un selector.
- No cuenta los asientos de apertura, cierre, regularización de PyG ni **regularización de IVA**, así que el resultado es el mismo antes y después de regularizar el trimestre.
- Compatible con MySQL/MariaDB y PostgreSQL.
- Las facturas de clientes/proveedores se siguen mostrando en detalle (páginas 1 y 2 del PDF) tal cual constan, como listado de referencia.
- Exportación a PDF del libro completo con tres páginas:
  - **Pág. 1** — Facturas emitidas (clientes): base, IVA 21%, IRPF -15%, total
  - **Pág. 2** — Facturas recibidas (proveedores/gastos): base, IVA, total
  - **Pág. 3** — Resumen global para el gestor (Mod. 303 + Mod. 130), según contabilidad
- El PDF usa el motor de **PlantillasPDF** (Dinamic): respeta el template seleccionado, colores, logo y cabecera de cada instalación
- Formato PDF propio **"Libro IVA"** configurable de forma independiente desde Admin > Plantillas PDF
- Selector de año y trimestre (T1–T4)

## Requisitos

- FacturaScripts 2026.4 o superior
- Plugin **PlantillasPDF** 6.81 o superior, instalado y activo
- Módulo de contabilidad activo (tablas `asientos`, `partidas`) y de facturación (`facturascli`, `facturasprov`)

## Instalación

1. Copia la carpeta `LibroIVA` dentro de `Plugins/` de tu instalación de FacturaScripts.
2. Activa el plugin desde **Admin > Plugins**.
3. Al activar, se crea automáticamente un formato PDF llamado **"Libro IVA"** en Admin > Plantillas PDF > Formatos de impresión.
4. Accede desde el menú **Contabilidad > Resumen Trimestral**.

## Uso

1. Selecciona el **año** y el **trimestre**.
2. Revisa el resumen en pantalla.
3. Pulsa **Descargar PDF** para obtener el libro listo para tu gestor.

## Configuración del PDF

El PDF usa el template y los ajustes globales configurados en **Admin > Plantillas PDF > General** (template, posición del logo, colores, fuente, etc.).

Adicionalmente, el plugin crea un formato específico **"Libro IVA"** en la pestaña **Formatos de impresión**, donde puedes personalizar opciones propias del libro (texto final, orientación, serie, etc.) de forma independiente a las facturas.

**Prioridad de búsqueda del formato:**
1. Formato llamado `Libro IVA` (creado automáticamente)
2. Formato con "aplicar automáticamente" para la empresa
3. Primer formato disponible
