<?php
/**
 * PATUJU POS - Endpoint: Comparativo de Sucursales (Hoy vs. Ayer)
 * GET → Devuelve ventas totales hoy vs ayer, ticket promedio y desglose Efectivo vs QR
 *       para las sucursales asignadas al encargado (o todas si es admin).
 */
require_once __DIR__ . '/../config/auth.php';
verificarSesionAjax('encargado');

$db  = getDB();
$rol = $_SESSION['usuario_rol'] ?? 'encargado';

try {
    $whereSuc = "s.activa = 1";
    $params   = [];

    if ($rol !== 'admin') {
        $asignadas = obtenerSucursalesAsignadas();
        if (empty($asignadas)) {
            jsonResponse(['success' => true, 'data' => []]);
        }
        $placeholders = implode(',', array_fill(0, count($asignadas), '?'));
        $whereSuc .= " AND s.id IN ({$placeholders})";
        $params = $asignadas;
    }

    $sql = "
        SELECT
            s.id,
            s.nombre,
            COALESCE(SUM(CASE WHEN DATE(v.fecha) = CURDATE() THEN v.total ELSE 0 END), 0) AS total_hoy,
            COUNT(CASE WHEN DATE(v.fecha) = CURDATE() THEN 1 END) AS num_hoy,
            COALESCE(SUM(CASE WHEN DATE(v.fecha) = CURDATE() AND v.metodo_pago = 'efectivo' THEN v.total ELSE 0 END), 0) AS efectivo_hoy,
            COALESCE(SUM(CASE WHEN DATE(v.fecha) = CURDATE() AND v.metodo_pago = 'qr' THEN v.total ELSE 0 END), 0) AS qr_hoy,
            COALESCE(SUM(CASE WHEN DATE(v.fecha) = DATE_SUB(CURDATE(), INTERVAL 1 DAY) THEN v.total ELSE 0 END), 0) AS total_ayer,
            COUNT(CASE WHEN DATE(v.fecha) = DATE_SUB(CURDATE(), INTERVAL 1 DAY) THEN 1 END) AS num_ayer
        FROM sucursales s
        LEFT JOIN ventas v ON v.sucursal_id = s.id
            AND v.fecha >= DATE_SUB(CURDATE(), INTERVAL 1 DAY)
        WHERE {$whereSuc}
        GROUP BY s.id, s.nombre
        ORDER BY s.nombre ASC
    ";

    $stmt = $db->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll();

    $data = array_map(function ($r) {
        $hoy  = round(floatval($r['total_hoy']), 2);
        $ayer = round(floatval($r['total_ayer']), 2);
        $numHoy = (int) $r['num_hoy'];
        $ticketProm = $numHoy > 0 ? round($hoy / $numHoy, 2) : 0.00;
        $variacion = $ayer > 0 ? round((($hoy - $ayer) / $ayer) * 100, 1) : ($hoy > 0 ? 100.0 : 0.0);

        return [
            'id'                  => (int) $r['id'],
            'nombre'              => $r['nombre'],
            'total_hoy'           => $hoy,
            'total_ayer'          => $ayer,
            'num_hoy'             => $numHoy,
            'variacion_pct'       => $variacion,
            'ticket_promedio_hoy' => $ticketProm,
            'efectivo_hoy'        => round(floatval($r['efectivo_hoy']), 2),
            'qr_hoy'              => round(floatval($r['qr_hoy']), 2),
        ];
    }, $rows);

    jsonResponse(['success' => true, 'data' => $data]);
} catch (Exception $e) {
    jsonResponse(['success' => false, 'error' => 'Error al calcular comparativo'], 500);
}
