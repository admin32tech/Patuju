<?php
/**
 * Script de Actualización de Base de Datos - PATUJU POS
 * Corrige problemas estructurales en la BD local sin pérdida de datos.
 *
 * Acceso: desde la web solo el admin con sesión iniciada (botón "Actualizar base de
 * datos" del panel de admin). Por consola (php actualizar_bd.php) se permite siempre:
 * quien tiene acceso al servidor ya puede tocar la BD, y es la vía de recuperación si
 * el admin no puede iniciar sesión (p. ej. su hash quedó dañado).
 */
require_once __DIR__ . '/config/database.php';

if (PHP_SAPI !== 'cli') {
    require_once __DIR__ . '/config/auth.php';
    verificarSesion('admin'); // sin sesión → login.php; otro rol → login.php?error=sin_permisos
}

echo "<h1>Actualización de Base de Datos - Patuju POS</h1>";

try {
    $db = getDB();

    // 1. Verificar y agregar 'usuario_id' a la tabla 'ventas'
    echo "<p>Verificando tabla <b>ventas</b>...</p>";
    $stmt = $db->query("SHOW COLUMNS FROM ventas LIKE 'usuario_id'");
    if ($stmt->rowCount() == 0) {
        $db->exec("ALTER TABLE ventas ADD COLUMN usuario_id INT NULL COMMENT 'Cajero que realizó la venta' AFTER sucursal_id");
        echo "<p style='color:green;'>Columna 'usuario_id' agregada a 'ventas'.</p>";

        $db->exec("ALTER TABLE ventas ADD CONSTRAINT fk_ventas_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE SET NULL ON UPDATE CASCADE");
        echo "<p style='color:green;'>Clave foránea 'fk_ventas_usuario' agregada.</p>";
    } else {
        echo "<p style='color:gray;'>La columna 'usuario_id' ya existe.</p>";
    }

    // 2. Fijar contraseña de admin solo si no tiene un hash utilizable
    //    (una clave ya cambiada por el usuario nunca se restablece)
    echo "<p>Verificando usuario <b>admin</b>...</p>";
    $stmt = $db->query("SELECT id, password_hash FROM usuarios WHERE username = 'admin' LIMIT 1");
    $admin = $stmt->fetch();

    if ($admin) {
        $hashActual = (string) ($admin['password_hash'] ?? '');
        if ($hashActual === '' || empty(password_get_info($hashActual)['algo'])) {
            $hashValido = password_hash('patuju2024', PASSWORD_BCRYPT);
            $db->prepare("UPDATE usuarios SET password_hash = ? WHERE id = ?")->execute([$hashValido, $admin['id']]);
            echo "<p style='color:green;'>La contraseña de admin estaba vacía o sin un hash reconocible: se fijó 'patuju2024' (Bcrypt). Cámbiala tras iniciar sesión.</p>";
        } else {
            echo "<p style='color:gray;'>La contraseña de admin ya tiene un hash válido; no se modifica.</p>";
        }
    }

    // 3. Verificar y agregar 'es_interna' a 'sucursales'
    echo "<p>Verificando columna <b>es_interna</b> en 'sucursales'...</p>";
    $stmt = $db->query("SHOW COLUMNS FROM sucursales LIKE 'es_interna'");
    if ($stmt->rowCount() == 0) {
        $db->exec("ALTER TABLE sucursales ADD COLUMN es_interna TINYINT(1) NOT NULL DEFAULT 0 AFTER activo");
        echo "<p style='color:green;'>Columna 'es_interna' agregada a 'sucursales'.</p>";
    } else {
        echo "<p style='color:gray;'>La columna 'es_interna' ya existe en 'sucursales'.</p>";
    }

    // 4. Verificar o crear sucursal interna SUC-000
    echo "<p>Verificando sucursal <b>SUC-000</b>...</p>";
    $stmt = $db->query("SELECT id FROM sucursales WHERE codigo = 'SUC-000' LIMIT 1");
    $suc000 = $stmt->fetch();
    if (!$suc000) {
        $stmtIns = $db->prepare("INSERT INTO sucursales (codigo, nombre, direccion, es_interna, activo) VALUES ('SUC-000', 'Administración', 'Oficina central', 1, 1)");
        $stmtIns->execute();
        $suc000Id = (int)$db->lastInsertId();
        echo "<p style='color:green;'>Sucursal 'SUC-000' creada con ID {$suc000Id}.</p>";
    } else {
        $suc000Id = (int)$suc000['id'];
        echo "<p style='color:gray;'>La sucursal 'SUC-000' ya existe con ID {$suc000Id}.</p>";
    }

    // 5. Sembrar stock para SUC-000
    echo "<p>Sembrando stock para sucursal <b>SUC-000</b>...</p>";
    $sqlStock = "INSERT IGNORE INTO stock_sucursal (sucursal_id, producto_id, cantidad_disponible, alerta_minima, stock_predeterminado, disponible_venta)
                 SELECT ?, id, 50, 10, 0, 1 FROM productos WHERE activo = 1";
    $stmtStock = $db->prepare($sqlStock);
    $stmtStock->execute([$suc000Id]);
    echo "<p style='color:green;'>Stock sembrado/verificado para SUC-000.</p>";

    // 6. Asignar SUC-000 a usuarios admin
    echo "<p>Asignando sucursal SUC-000 a usuarios <b>admin</b>...</p>";
    $stmtAdmin = $db->prepare("UPDATE usuarios SET sucursal_id = ? WHERE rol = 'admin' AND (sucursal_id IS NULL OR sucursal_id <> ?)");
    $stmtAdmin->execute([$suc000Id, $suc000Id]);
    echo "<p style='color:green;'>Usuarios admin actualizados (afectados: " . $stmtAdmin->rowCount() . ").</p>";

    // 7. Verificar y crear tabla 'usuario_sucursales' (N:M para Encargados)
    echo "<p>Verificando tabla <b>usuario_sucursales</b>...</p>";
    $tablaUsExistia = $db->query("SHOW TABLES LIKE 'usuario_sucursales'")->fetchColumn() !== false;
    $db->exec("
        CREATE TABLE IF NOT EXISTS usuario_sucursales (
            id          INT AUTO_INCREMENT PRIMARY KEY,
            usuario_id  INT NOT NULL,
            sucursal_id INT NOT NULL,
            created_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uq_user_suc (usuario_id, sucursal_id),
            FOREIGN KEY (usuario_id)  REFERENCES usuarios(id)   ON DELETE CASCADE ON UPDATE CASCADE,
            FOREIGN KEY (sucursal_id) REFERENCES sucursales(id) ON DELETE CASCADE ON UPDATE CASCADE,
            INDEX idx_us_user (usuario_id),
            INDEX idx_us_suc  (sucursal_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
    echo "<p style='color:green;'>Tabla 'usuario_sucursales' verificada/creada.</p>";

    // 8. Sembrar asignaciones iniciales solo si la tabla se acaba de crear
    //    (si ya existía, aunque esté vacía, se respetan las asignaciones actuales)
    echo "<p>Verificando asignaciones de sucursales para encargados...</p>";
    if (!$tablaUsExistia) {
        $distribucionEncargados = [
            'encargado_encargado_central'    => [1, 2, 3, 4, 5],
            'encargado_encargado_cochabamba'  => [6, 7],
            'encargado_encargado_santa_cruz'  => [8, 9, 10, 11, 12, 13, 14, 15],
        ];

        $stmtInsUS = $db->prepare("INSERT IGNORE INTO usuario_sucursales (usuario_id, sucursal_id) VALUES (?, ?)");
        $totalAsignados = 0;
        foreach ($distribucionEncargados as $uName => $sucList) {
            // Solo usuarios que sigan siendo encargados (la N:M no aplica a caja/admin)
            $uStmt = $db->prepare("SELECT id FROM usuarios WHERE username = ? AND rol = 'encargado' LIMIT 1");
            $uStmt->execute([$uName]);
            $uId = $uStmt->fetchColumn();
            if ($uId) {
                foreach ($sucList as $sId) {
                    $stmtInsUS->execute([$uId, $sId]);
                    $totalAsignados += $stmtInsUS->rowCount();
                }
            }
        }
        echo "<p style='color:green;'>Asignaciones iniciales de encargados sembradas ({$totalAsignados} relaciones).</p>";
    } else {
        $countUs = (int)$db->query("SELECT COUNT(*) FROM usuario_sucursales")->fetchColumn();
        echo "<p style='color:gray;'>La tabla 'usuario_sucursales' ya existía: se respetan las asignaciones actuales ({$countUs} registros).</p>";
    }

    // 9. Reparar textos doblemente codificados ("SalteÃ±a" → "Salteña", "reciÃ©n" → "recién")
    // Pasa cuando schema.sql se importa con el cliente en latin1. Se revierte en MySQL
    // (utf8mb4 → latin1 → bytes) y solo se guarda si esos bytes son UTF-8 válido y la
    // conversión es reversible: un texto bien escrito que contenga "Ã", o uno con
    // caracteres que latin1 no representa (emojis), no se toca. Idempotente.
    echo "<p>Verificando textos con caracteres rotos (ñ, tildes)...</p>";
    $columnasTexto = $db->query("
        SELECT c.TABLE_NAME, c.COLUMN_NAME
        FROM information_schema.COLUMNS c
        JOIN information_schema.TABLES t
          ON t.TABLE_SCHEMA = c.TABLE_SCHEMA AND t.TABLE_NAME = c.TABLE_NAME AND t.TABLE_TYPE = 'BASE TABLE'
        WHERE c.TABLE_SCHEMA = DATABASE()
          AND c.DATA_TYPE IN ('char', 'varchar', 'tinytext', 'text', 'mediumtext', 'longtext')
          AND EXISTS (
              SELECT 1 FROM information_schema.COLUMNS pk
              WHERE pk.TABLE_SCHEMA = c.TABLE_SCHEMA AND pk.TABLE_NAME = c.TABLE_NAME
                AND pk.COLUMN_NAME = 'id' AND pk.COLUMN_KEY = 'PRI'
          )
    ")->fetchAll();

    $textosReparados = [];
    $textosOmitidos  = [];
    $db->beginTransaction();
    foreach ($columnasTexto as $colTexto) {
        $tabla   = '`' . str_replace('`', '``', $colTexto['TABLE_NAME']) . '`';
        $columna = '`' . str_replace('`', '``', $colTexto['COLUMN_NAME']) . '`';
        $bytes   = "CAST(CONVERT({$columna} USING latin1) AS BINARY)";
        $filasRotas = $db->query("
            SELECT id,
                   HEX({$bytes}) AS reparado_hex,
                   CAST(CONVERT(CONVERT({$bytes} USING latin1) USING utf8mb4) AS BINARY) = CAST({$columna} AS BINARY) AS reversible
            FROM {$tabla}
            WHERE {$columna} LIKE BINARY '%Ã%' OR {$columna} LIKE BINARY '%Â%'
        ")->fetchAll();

        $stmtReparar = $db->prepare("UPDATE {$tabla} SET {$columna} = ? WHERE id = ?");
        $n = 0;
        $omitidos = 0;
        foreach ($filasRotas as $fila) {
            $reparado = hex2bin($fila['reparado_hex']);
            if (!(int) $fila['reversible'] || $reparado === false || !mb_check_encoding($reparado, 'UTF-8')) {
                $omitidos++;
                continue;
            }
            $stmtReparar->execute([$reparado, $fila['id']]);
            $n++;
        }
        $nombreCol = htmlspecialchars("{$colTexto['TABLE_NAME']}.{$colTexto['COLUMN_NAME']}");
        if ($n > 0) {
            $textosReparados[] = "{$nombreCol} ({$n})";
        }
        if ($omitidos > 0) {
            $textosOmitidos[] = "{$nombreCol} ({$omitidos})";
        }
    }
    $db->commit();
    if ($textosReparados) {
        echo "<p style='color:green;'>Textos reparados: " . implode(', ', $textosReparados) . ".</p>";
    } else {
        echo "<p style='color:gray;'>No hay textos con caracteres rotos para reparar.</p>";
    }
    if ($textosOmitidos) {
        echo "<p style='color:#b45309;'>Textos con 'Ã' o 'Â' que no se modificaron porque repararlos perdería datos (revísalos a mano): "
           . implode(', ', $textosOmitidos) . ".</p>";
    }

    // 10. Asignar imágenes realistas a los 16 productos base si aún tienen 'default.png' o vacío
    //     (si el admin ya configuró una imagen propia en algún producto, se respeta)
    echo "<p>Verificando imágenes del catálogo base en <b>productos</b>...</p>";
    $imagenesCatalogo = [
        1  => 'saltena_grande.png',
        2  => 'saltena_grande_especial.png',
        3  => 'saltena_pequena.png',
        4  => 'saltena_pequena_especial.png',
        5  => 'saltena_reventadita.png',
        6  => 'soda_pequena.png',
        7  => 'soda_cola_personal.png',
        8  => 'soda_cola_1l.png',
        9  => 'soda_cola_2l.png',
        10 => 'soda_cola_3l.png',
        11 => 'jugo_del_valle_2l.png',
        12 => 'jugo_del_valle_3l.png',
        13 => 'soda_la_cabana_2l.png',
        14 => 'agua_mineral.png',
        15 => 'jugo_guineo.png',
        16 => 'refresco_papaya.png',
    ];
    $stmtImg = $db->prepare("UPDATE productos SET imagen = ? WHERE id = ? AND (imagen IS NULL OR imagen = '' OR imagen = 'default.png')");
    $imgsActualizadas = 0;
    foreach ($imagenesCatalogo as $prodId => $archivoImg) {
        $stmtImg->execute([$archivoImg, $prodId]);
        $imgsActualizadas += $stmtImg->rowCount();
    }
    if ($imgsActualizadas > 0) {
        echo "<p style='color:green;'>Imágenes realistas asignadas a {$imgsActualizadas} productos del catálogo.</p>";
    } else {
        echo "<p style='color:gray;'>Todos los productos ya cuentan con imagen asignada.</p>";
    }

    // 11. Asegurar que stock_movimientos.tipo_movimiento incluya 'anulacion' en el ENUM
    echo "<p>Verificando ENUM <b>tipo_movimiento</b> en 'stock_movimientos'...</p>";
    $colTipoMov = $db->query("SHOW COLUMNS FROM stock_movimientos LIKE 'tipo_movimiento'")->fetch();
    $definicionTipoMov = (string) ($colTipoMov['Type'] ?? '');
    if ($colTipoMov && strpos($definicionTipoMov, "'anulacion'") === false) {
        $db->exec("
            ALTER TABLE stock_movimientos
            MODIFY COLUMN tipo_movimiento ENUM('ingreso_lote', 'ajuste_manual', 'venta', 'merma', 'anulacion') NOT NULL
        ");
        echo "<p style='color:green;'>Valor 'anulacion' agregado al ENUM de stock_movimientos.tipo_movimiento.</p>";
    } else {
        echo "<p style='color:gray;'>El ENUM 'tipo_movimiento' ya incluye 'anulacion'.</p>";
    }

    echo "<h3>¡Actualización completada exitosamente!</h3>";
    echo "<p><a href='admin.php'>Volver al panel de admin</a></p>";

} catch (Exception $e) {
    if (isset($db) && $db->inTransaction()) {
        $db->rollBack(); // la reparación de textos (paso 9) queda completa o sin aplicar
    }
    echo "<h3 style='color:red;'>Error durante la actualización:</h3>";
    echo "<pre>" . $e->getMessage() . "</pre>";
}
