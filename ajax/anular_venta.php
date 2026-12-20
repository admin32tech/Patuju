<?php
/**
 * PATUJU POS - Endpoint: Anular Venta y Restaurar Stock
 * POST → Recibe JSON { venta_id }, valida permisos y fecha, restaura stock y elimina la venta.
 */
require_once __DIR__ . '/../config/auth.php';
verificarSesionAjax('caja');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(['success' => false, 'error' => 'Método no permitido'], 405);
}

$input = json_decode(file_get_contents('php://input'), true);
$venta_id = isset($input['venta_id']) ? (int) $input['venta_id'] : 0;

if ($venta_id <= 0) {
    jsonResponse(['success' => false, 'error' => 'ID de venta inválido'], 400);
}

$rol = $_SESSION['usuario_rol'] ?? 'caja';
$usuario_id = (int) ($_SESSION['usuario_id'] ?? 0);

try {
    $db = getDB();
    $db->beginTransaction();

    $stmtVenta = $db->prepare("SELECT id, sucursal_id, DATE(fecha) AS fecha_dia FROM ventas WHERE id = ? FOR UPDATE");
    $stmtVenta->execute([$venta_id]);
    $venta = $stmtVenta->fetch();

    if (!$venta) {
        throw new Exception('Venta no encontrada');
    }

    if (sucursalSolicitadaPermitida($venta['sucursal_id']) === null && $rol !== 'admin') {
        throw new Exception('No tienes permiso para anular ventas de esta sucursal');
    }

    if ($rol !== 'admin' && $venta['fecha_dia'] !== date('Y-m-d')) {
        throw new Exception('Solo se pueden anular ventas del día actual');
    }

    $stmtDetalle = $db->prepare("SELECT producto_id, cantidad FROM detalle_ventas WHERE venta_id = ?");
    $stmtDetalle->execute([$venta_id]);
    $detalles = $stmtDetalle->fetchAll();

    $stmtStockSel = $db->prepare("SELECT cantidad_disponible FROM stock_sucursal WHERE sucursal_id = ? AND producto_id = ? FOR UPDATE");
    $stmtStockUpd = $db->prepare("UPDATE stock_sucursal SET cantidad_disponible = cantidad_disponible + ? WHERE sucursal_id = ? AND producto_id = ?");
    $stmtMov = $db->prepare("
        INSERT INTO stock_movimientos (sucursal_id, producto_id, usuario_id, tipo_movimiento, cantidad, stock_anterior, stock_posterior, motivo)
        VALUES (?, ?, ?, 'anulacion', ?, ?, ?, ?)
    ");

    foreach ($detalles as $d) {
        $prodId = (int) $d['producto_id'];
        $cant   = (int) $d['cantidad'];

        $stmtStockSel->execute([$venta['sucursal_id'], $prodId]);
        $row = $stmtStockSel->fetch();
        $stockAnt = $row ? (int) $row['cantidad_disponible'] : 0;
        $stockPost = $stockAnt + $cant;

        $stmtStockUpd->execute([$cant, $venta['sucursal_id'], $prodId]);
        $stmtMov->execute([
            $venta['sucursal_id'],
            $prodId,
            $usuario_id,
            $cant,
            $stockAnt,
            $stockPost,
            "Anulación venta #{$venta_id}"
        ]);
    }

    $db->prepare("DELETE FROM detalle_ventas WHERE venta_id = ?")->execute([$venta_id]);
    $db->prepare("DELETE FROM ventas WHERE id = ?")->execute([$venta_id]);

    $db->commit();
    jsonResponse([
        'success' => true,
        'mensaje' => "Venta #{$venta_id} anulada y stock restaurado"
    ]);
} catch (Exception $e) {
    if (isset($db) && $db->inTransaction()) {
        $db->rollBack();
    }
    jsonResponse(['success' => false, 'error' => $e->getMessage()], 400);
}
