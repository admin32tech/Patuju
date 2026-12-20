<?php
/**
 * PATUJU POS - Endpoint: Obtener productos
 * GET  → Lista todos los productos activos agrupados por categoría
 */
require_once __DIR__ . '/../config/auth.php';
verificarSesionAjax();
// BUG-04 FIX: El header Content-Type ya lo establece jsonResponse() en database.php.
// No se repite aquí para evitar "headers already sent" con output_buffering desactivado.

try {
    $db = getDB();

    // Obtener categorías activas
    $categorias = $db->query("
        SELECT id, nombre, icono 
        FROM categorias 
        WHERE activo = 1 
        ORDER BY orden ASC
    ")->fetchAll();

    if (empty($_SESSION['sucursal_id'])) {
        jsonResponse(['success' => false, 'error' => 'Sin sucursal asociada'], 403);
    }

    $sucursal_id = (int) $_SESSION['sucursal_id'];

    // Obtener productos activos Y habilitados en la sucursal con su stock y precio específico
    $stmtProductos = $db->prepare("
        SELECT p.id, p.nombre, 
               COALESCE(ss.precio_sucursal, p.precio) AS precio,
               p.precio AS precio_base,
               ss.precio_sucursal,
               p.categoria_id, p.tipo_rotacion, p.imagen, p.descripcion,
               COALESCE(ss.cantidad_disponible, 0) AS cantidad_disponible,
               COALESCE(ss.alerta_minima, 10) AS alerta_minima
        FROM productos p
        JOIN stock_sucursal ss ON ss.producto_id = p.id
        WHERE p.activo = 1 AND ss.sucursal_id = ? AND COALESCE(ss.disponible_venta, 1) = 1
        ORDER BY p.categoria_id ASC, p.nombre ASC
    ");
    $stmtProductos->execute([$sucursal_id]);
    $productos = $stmtProductos->fetchAll();

    $imagenesBase = [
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
    $imgDir = __DIR__ . '/../assets/img/';
    foreach ($productos as &$prod) {
        $pid = (int) ($prod['id'] ?? 0);
        $img = trim((string) ($prod['imagen'] ?? ''));
        if (($img === '' || $img === 'default.png' || !is_file($imgDir . $img)) && isset($imagenesBase[$pid])) {
            $prod['imagen'] = $imagenesBase[$pid];
        }
    }
    unset($prod);

    // Agrupar productos por categoría
    $resultado = [];
    foreach ($categorias as $cat) {
        $cat['productos'] = array_values(array_filter($productos, function($p) use ($cat) {
            return $p['categoria_id'] == $cat['id'];
        }));
        if (count($cat['productos']) > 0) {
            $resultado[] = $cat;
        }
    }

    jsonResponse(['success' => true, 'data' => $resultado]);

} catch (Exception $e) {
    jsonResponse(['success' => false, 'error' => 'Error al cargar productos'], 500);
}
