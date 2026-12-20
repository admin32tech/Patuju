# Plan obligatorio de backup, limpieza y restauración de stock

**Proyecto:** Patuju POS
**Base de datos:** `patuju_pos` (MySQL/MariaDB, InnoDB, utf8mb4)
**Entorno de referencia:** XAMPP en Windows, MariaDB 10.11, PHP 8.4
**Última actualización:** 2026-11-16

> Este documento es normativo. Un agente de IA o un operador DEBE leerlo completo antes de ejecutar cualquier acción sobre la base de datos. Si una precondición no se cumple, DEBE detenerse y pedir confirmación.

---

## 1. Objetivo

Dejar el inventario en cero para iniciar operación real, conservando tablas, columnas, catálogo, usuarios, precios y configuración, y poder volver atrás con un backup verificado.

El resultado esperado es:

- `stock_sucursal.cantidad_disponible = 0` en todas las filas.
- `stock_sucursal.stock_predeterminado = 0` en todas las filas.
- `stock_movimientos` sin filas.
- Productos, categorías, sucursales, usuarios, ventas y turnos intactos.

---

## 2. Alcance y límites

### 2.1 Tablas que SÍ se modifican

| Tabla | Operación permitida | Condición |
|---|---|---|
| `stock_sucursal` | `UPDATE` de `cantidad_disponible` y `stock_predeterminado` a `0` | No borrar filas, no tocar otras columnas |
| `stock_movimientos` | `DELETE` de todas las filas | Solo dentro de la transacción de limpieza |

### 2.2 Tablas que NO se deben modificar

`categorias`, `sucursales`, `productos`, `usuarios`, `usuario_sucursales`, `turnos_caja`, `egresos_caja`, `ventas`, `detalle_ventas`, `login_intentos`.

### 2.3 Columnas de `stock_sucursal` que NO se deben modificar

`alerta_minima`, `disponible_venta`, `precio_sucursal`, `updated_at`.

### 2.4 Archivos que NO se deben modificar

- `database/schema.sql`
- `database/init_usuarios.php`
- `config/database.php`
- `.env`
- Código de la aplicación

`database/schema.sql` contiene datos de demostración y es la fuente de los tests. No se debe editar para esta limpieza. Si se reimporta, el stock vuelve a los valores de ejemplo y hay que ejecutar de nuevo la limpieza.

---

## 3. Definiciones

| Término | Significado |
|---|---|
| Backup full | Estructura + datos de todas las tablas |
| Backup data-only | Solo sentencias `INSERT`, sin `CREATE TABLE` |
| Backup structure-only | Solo `CREATE TABLE`, sin datos |
| Snapshot pre-limpieza | Backup full tomado inmediatamente antes de limpiar |
| Baseline | Métricas registradas antes de limpiar para comparar después |
| BD scratch | Base de datos de ensayo, por ejemplo `patuju_pos_restore` |

---

## 4. Reglas duras

1. **Nunca** ejecutar la limpieza sin un backup full verificado.
2. **Nunca** ejecutar `DROP DATABASE`, `DROP TABLE`, `TRUNCATE` o `ALTER TABLE ... DROP COLUMN` sin autorización explícita del responsable.
3. **Nunca** borrar filas de `productos`, `usuarios`, `sucursales`, `ventas` o `turnos_caja` en este procedimiento.
4. **Nunca** modificar `database/schema.sql` ni `database/init_usuarios.php` para lograr la limpieza.
5. **Nunca** ejecutar `init_usuarios.php` durante la limpieza: restablece contraseñas.
6. **Nunca** usar `TRUNCATE` en `stock_movimientos` si no existe un backup verificado; `TRUNCATE` no se puede deshacer.
7. **Nunca** restaurar en producción sin probar primero el mismo dump en una BD scratch.
8. **Nunca** sobrescribir un backup existente ni borrar backups antes de validar la restauración.
9. **Nunca** guardar dumps dentro de `htdocs`, del repositorio Git o de una carpeta pública.
10. **Nunca** usar `root` sin contraseña en producción.
11. **Siempre** ejecutar la limpieza en ventana de mantenimiento, con turnos cerrados y sin ventas en curso.
12. **Siempre** registrar fecha, operador, entorno, rutas de backup, hash y métricas antes/después.
13. **Siempre** usar una transacción para la limpieza y abortar ante cualquier error.
14. **Siempre** verificar los conteos después de limpiar y después de restaurar.

Si el agente detecta que el entorno es producción y no hay autorización escrita, DEBE detenerse.

---

## 5. Precondiciones

Antes de empezar, confirmar y registrar:

- [ ] Entorno identificado: local, pruebas o producción.
- [ ] Base de datos destino confirmada: `patuju_pos`.
- [ ] Servidor MariaDB/MySQL encendido y accesible.
- [ ] Aplicación detenida o en mantenimiento; sin ventas ni turnos abiertos.
- [ ] Espacio libre suficiente para al menos dos backups.
- [ ] Carpeta de backups fuera del proyecto, por ejemplo `D:\backups\patuju`.
- [ ] Credenciales disponibles sin exponerlas en el chat ni en el repositorio.
- [ ] Baseline capturado con las consultas de la sección 8.1.
- [ ] Responsable informado del alcance y de la ventana de mantenimiento.

Si falta cualquier punto, DETENERSE.

---

## 6. Procedimiento

### Fase 0: variables de trabajo

Ajustar las rutas según la máquina. En el entorno de referencia:

```powershell
$MYSQL       = 'C:\xampp\mysql\bin\mysql.exe'
$MYSQLDUMP   = 'C:\xampp\mysql\bin\mysqldump.exe'
$MYSQLADMIN  = 'C:\xampp\mysql\bin\mysqladmin.exe'
$DB          = 'patuju_pos'
$BACKUP_ROOT = 'D:\backups\patuju'
$STAMP       = Get-Date -Format 'yyyy-MM-dd_HHmm'
$ENTORNO     = 'prod'   # local | test | prod

New-Item -ItemType Directory -Force `
  "$BACKUP_ROOT\full", "$BACKUP_ROOT\data", "$BACKUP_ROOT\structure" | Out-Null
```

Convención de nombres:

```text
patuju_full_<entorno>_antes_limpiar_stock_<fecha_hora>.sql
patuju_datos_<entorno>_antes_limpiar_stock_<fecha_hora>.sql
patuju_estructura_<entorno>_<fecha_hora>.sql
```

### Fase 1: backup obligatorio

1. Backup full:

```powershell
& $MYSQLDUMP -u root --default-character-set=utf8mb4 `
  --single-transaction --routines --triggers --events --no-tablespaces `
  --result-file="$BACKUP_ROOT\full\patuju_full_${ENTORNO}_antes_limpiar_stock_$STAMP.sql" `
  $DB
```

2. Backup data-only:

```powershell
& $MYSQLDUMP -u root --default-character-set=utf8mb4 `
  --no-create-info --complete-insert --single-transaction --skip-triggers `
  --skip-add-locks --no-tablespaces `
  --result-file="$BACKUP_ROOT\data\patuju_datos_${ENTORNO}_antes_limpiar_stock_$STAMP.sql" `
  $DB
```

3. Backup structure-only, útil para una restauración limpia:

```powershell
& $MYSQLDUMP -u root --default-character-set=utf8mb4 `
  --no-data --no-tablespaces `
  --result-file="$BACKUP_ROOT\structure\patuju_estructura_${ENTORNO}_$STAMP.sql" `
  $DB
```

`--result-file` es obligatorio en PowerShell 5.1. Usar `>` puede generar UTF-16 y corromper el SQL.

### Fase 2: verificación del backup

No continuar si falla cualquier comprobación.

```powershell
$full = "$BACKUP_ROOT\full\patuju_full_${ENTORNO}_antes_limpiar_stock_$STAMP.sql"
$data = "$BACKUP_ROOT\data\patuju_datos_${ENTORNO}_antes_limpiar_stock_$STAMP.sql"

if (-not (Test-Path -LiteralPath $full)) { throw 'No existe el backup full' }
if (-not (Test-Path -LiteralPath $data)) { throw 'No existe el backup data-only' }
if ((Get-Item -LiteralPath $full).Length -le 0) { throw 'Backup full vacío' }
if ((Get-Item -LiteralPath $data).Length -le 0) { throw 'Backup data-only vacío' }
if (-not (Select-String -LiteralPath $full -Pattern 'Dump completed' -Quiet)) {
  throw 'Backup full incompleto: falta el marcador Dump completed'
}
if (-not (Select-String -LiteralPath $data -Pattern 'Dump completed' -Quiet)) {
  throw 'Backup data-only incompleto: falta el marcador Dump completed'
}

Get-FileHash -LiteralPath $full -Algorithm SHA256
Get-FileHash -LiteralPath $data -Algorithm SHA256
```

Registrar ambos hashes. Después, restaurar el full en una BD scratch (sección 9.2) y comparar el baseline. Solo si la restauración de ensayo es correcta se puede limpiar.

### Fase 3: limpieza de stock

Crear un archivo temporal `limpiar_stock.sql` fuera del repositorio, o ejecutar el bloque directamente en phpMyAdmin. El bloque es:

```sql
USE patuju_pos;
SET SQL_SAFE_UPDATES = 0;

START TRANSACTION;

DELETE FROM stock_movimientos;

UPDATE stock_sucursal
SET cantidad_disponible = 0,
    stock_predeterminado = 0;

COMMIT;

ALTER TABLE stock_movimientos AUTO_INCREMENT = 1;
```

Notas obligatorias:

- `DELETE` se usa en lugar de `TRUNCATE` para poder revertir con `ROLLBACK` dentro de la transacción.
- No usar `--force` en el cliente MySQL: un error debe abortar el script y cerrar la conexión, lo que revierte la transacción.
- Si el historial es enorme y se autoriza `TRUNCATE`, hacerlo solo con backup verificado y asumir que no se puede deshacer.
- `ALTER TABLE ... AUTO_INCREMENT = 1` va después del `COMMIT` porque es DDL y provoca commit implícito.
- No tocar `alerta_minima`, `disponible_venta`, `precio_sucursal` ni `updated_at`.

Ejecución por consola:

```powershell
& $MYSQL -u root --default-character-set=utf8mb4 $DB -e "SOURCE C:/ruta/limpiar_stock.sql"
```

Si se usa phpMyAdmin: pestaña SQL, pegar el bloque y ejecutar. No usar la interfaz de “Vaciar” sobre tablas que no sean `stock_movimientos`.

### Fase 4: verificación de la limpieza

Ejecutar y comparar contra el baseline:

```sql
SELECT COUNT(*) AS filas_stock,
       COALESCE(SUM(cantidad_disponible), 0) AS unidades_totales,
       COALESCE(SUM(stock_predeterminado), 0) AS plantilla_total
FROM stock_sucursal;

SELECT COUNT(*) AS movimientos FROM stock_movimientos;
SELECT COUNT(*) AS productos FROM productos;
SELECT COUNT(*) AS categorias FROM categorias;
SELECT COUNT(*) AS sucursales FROM sucursales;
SELECT COUNT(*) AS usuarios FROM usuarios;
SELECT COUNT(*) AS ventas FROM ventas;
SELECT COUNT(*) AS turnos FROM turnos_caja;
```

Resultado esperado después de la limpieza:

- `unidades_totales = 0`
- `plantilla_total = 0`
- `movimientos = 0`
- `filas_stock` igual que en el baseline (no se borraron filas).
- `productos`, `categorias`, `sucursales`, `usuarios`, `ventas` y `turnos` iguales al baseline.

Si alguna métrica no coincide, DETENERSE. Si la limpieza ya se confirmó y hay pérdida de datos, restaurar el backup full.

### Fase 5: carga inicial de stock

Después de validar los ceros:

1. Entrar como admin o encargado.
2. Ir a Inventario/Stock.
3. Cargar stock con “Ingresar stock” por sucursal, o configurar primero `stock_predeterminado` si se usará la carga diaria automática.
4. Verificar que los productos aparezcan en caja y que una venta de prueba descuente stock en la BD scratch, no en producción.

`stock_predeterminado = 0` es intencional: evita que “cargar predeterminado diario” reponga cantidades viejas.

---

## 7. Restauración

### 7.1 Regla general

Primero restaurar en una BD scratch y verificar. Solo después, con autorización y aplicación detenida, restaurar en la BD real.

### 7.2 Restauración completa en scratch

El dump full no incluye `CREATE DATABASE` si no se usó `--databases`. Por eso hay que crear la BD destino y seleccionarla.

```powershell
& $MYSQL -u root --default-character-set=utf8mb4 -e `
  "DROP DATABASE IF EXISTS ${DB}_restore; CREATE DATABASE ${DB}_restore CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"

& $MYSQL -u root --default-character-set=utf8mb4 ${DB}_restore -e `
  "SOURCE D:/backups/patuju/full/patuju_full_prod_antes_limpiar_stock_2026-11-16_2200.sql"
```

Verificar en `${DB}_restore` con las consultas de la sección 8.1 y comparar con el baseline.

Error común: `ERROR 1046 (3D000): No database selected`. Ocurre al importar un dump sin `USE` sin seleccionar la BD. Solución: pasar la BD como argumento o agregar `USE patuju_pos;` al inicio del SQL.

### 7.3 Restauración completa en la BD real

Solo con autorización y aplicación detenida:

```powershell
& $MYSQL -u root --default-character-set=utf8mb4 $DB -e `
  "SOURCE D:/backups/patuju/full/patuju_full_prod_antes_limpiar_stock_2026-11-16_2200.sql"
```

El dump full contiene `DROP TABLE IF EXISTS` y `CREATE TABLE`. Restaura el estado exacto del momento del backup. Después, repetir las verificaciones y una prueba funcional: login, apertura de turno y venta en staging.

### 7.4 Restauración data-only

Un dump data-only no crea tablas. Opciones válidas:

1. Crear una BD vacía con el structure-only y luego importar el data-only.
2. Restaurar sobre tablas existentes previamente vaciadas.
3. Generar el dump con `--insert-ignore` si se restaurará sobre filas existentes, aceptando que se omitirán duplicados.

Nunca restaurar data-only sobre tablas con datos sin vaciarlas primero: provocará `Duplicate entry`.

### 7.5 Plan de reversión

| Situación | Acción |
|---|---|
| Falla antes del `COMMIT` | `ROLLBACK` y revisar el error |
| Falla después del `COMMIT` | Detener la aplicación y restaurar el full pre-limpieza |
| Backup full corrupto | Usar el backup anterior y no continuar |
| Restauración de ensayo falla | No tocar producción; corregir el dump primero |
| Datos duplicados al restaurar data-only | Vaciar tablas destino o usar `--insert-ignore` |
| No hay seguro de la restauración | No ejecutar la limpieza |

---

## 8. Consultas de verificación

### 8.1 Baseline y comparación

```sql
SELECT COUNT(*) AS filas_stock,
       COALESCE(SUM(cantidad_disponible), 0) AS unidades_totales,
       COALESCE(SUM(stock_predeterminado), 0) AS plantilla_total
FROM stock_sucursal;

SELECT COUNT(*) AS movimientos FROM stock_movimientos;
SELECT COUNT(*) AS productos FROM productos;
SELECT COUNT(*) AS categorias FROM categorias;
SELECT COUNT(*) AS sucursales FROM sucursales;
SELECT COUNT(*) AS usuarios FROM usuarios;
SELECT COUNT(*) AS ventas FROM ventas;
SELECT COUNT(*) AS turnos FROM turnos_caja;
```

### 8.2 Baseline de referencia de este proyecto

Valores observados el 2026-11-16 antes de la limpieza. No son valores universales: capturar siempre el baseline propio.

| Métrica | Valor |
|---|---:|
| Filas en `stock_sucursal` | 256 |
| Suma de `cantidad_disponible` | 12670 |
| Suma de `stock_predeterminado` | 3750 |
| Filas en `stock_movimientos` | 80 |
| Productos | 16 |
| Categorías | 4 |
| Sucursales | 16 |
| Usuarios | 19 |
| Ventas | 12 |
| Turnos | 11 |

---

## 9. Formato de reporte obligatorio

El agente DEBE entregar este resumen al terminar:

```text
Entorno:
Base de datos:
Backup full:
Backup data-only:
SHA256 full:
SHA256 data-only:
Baseline (antes):
Limpieza ejecutada: sí/no
Métricas después:
Restauración de ensayo: sí/no
Restauración en producción: sí/no
Incidencias:
```

Sin este reporte, la tarea no se considera terminada.

---

## 10. Automatización y mantenimiento

- Programar un backup full diario al cierre con el Programador de tareas de Windows.
- Retención sugerida: 7 diarios, 4 semanales y 12 mensuales.
- Guardar un snapshot pre-limpieza hasta validar el arranque y durante al menos 7 días.
- Cifrar los dumps con 7-Zip AES o GPG.
- Mantener los backups en otro disco o en la nube, fuera del servidor de la aplicación.
- Probar una restauración al mes en una BD scratch.
- Crear un usuario de aplicación con permisos mínimos y un usuario de backup con `SELECT`, `LOCK TABLES`, `SHOW VIEW`, `TRIGGER` y `EVENT`.
- No usar `root` sin contraseña en producción.

---

## 11. Prohibiciones explícitas para agentes de IA

- No ejecutar la limpieza si no se verificó el backup.
- No ejecutar `DROP DATABASE`, `DROP TABLE`, `TRUNCATE` o `ALTER TABLE ... DROP COLUMN` sin autorización escrita.
- No borrar ni modificar `productos`, `usuarios`, `sucursales`, `ventas`, `turnos_caja`, `egresos_caja`, `detalle_ventas`, `login_intentos`.
- No modificar `database/schema.sql`, `database/init_usuarios.php`, `config/database.php` ni `.env`.
- No reimportar `schema.sql` como si fuera una limpieza: vuelve a sembrar stock.
- No ejecutar `init_usuarios.php` durante este procedimiento.
- No restaurar en producción sin probar el dump en scratch.
- No inventar credenciales ni imprimirlas en la salida.
- No confirmar la tarea sin las métricas antes/después y la ruta del backup.
