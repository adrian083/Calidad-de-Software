<?php
require_once '../conexion/conexion.php';

setApiHeaders();

$metodo = $_SERVER['REQUEST_METHOD'];

try {
    if ($metodo === 'GET') {
        $tipo = $_GET['tipo'] ?? '';
        switch($tipo) {
            case 'ventas-periodo':
                reporteVentasPeriodo($_GET);
                break;
            case 'productos-vendidos':
                reporteProductosVendidos($_GET);
                break;
            case 'stock-bajo':
                reporteStockBajo();
                break;
            case 'clientes-frecuentes':
                reporteClientesFrecuentes($_GET);
                break;
            case 'resumen-financiero':
                reporteResumenFinanciero($_GET);
                break;
            case 'movimientos-stock':
                reporteMovimientosStock($_GET);
                break;
            default:
                respuestaJson(false, 'Tipo de reporte no válido', null, 400);
        }
    } else {
        respuestaJson(false, 'Método no permitido', null, 405);
    }
} catch(Exception $e) {
    error_log("Error en reportes.php: " . $e->getMessage());
    respuestaJson(false, 'Error interno del servidor: ' . $e->getMessage(), null, 500);
}

function reporteVentasPeriodo($parametros) {
    $fechaInicio = $parametros['fecha_inicio'] ?? date('Y-m-01');
    $fechaFin = $parametros['fecha_fin'] ?? date('Y-m-d');
    
    $sql = "SELECT 
                DATE(v.FechaHora) as Fecha,
                COUNT(*) as TotalVentas,
                SUM(v.TotalNeto) as TotalNeto,
                SUM(v.TotalImpuestos) as TotalImpuestos,
                SUM(v.TotalDescuento) as TotalDescuento,
                SUM(v.TotalPagado) as TotalPagado,
                AVG(v.TotalPagado) as PromedioVenta
            FROM Ventas v
            WHERE DATE(v.FechaHora) BETWEEN ? AND ?
            AND v.Estado = 'Completada'
            GROUP BY DATE(v.FechaHora)
            ORDER BY Fecha DESC";
    
    $stmt = ejecutarConsulta($sql, [$fechaInicio, $fechaFin]);
    $datos = $stmt->fetchAll();
    
    // Calcular totales generales
    $totalGeneral = [
        'totalVentas' => array_sum(array_column($datos, 'TotalVentas')),
        'totalNeto' => array_sum(array_column($datos, 'TotalNeto')),
        'totalImpuestos' => array_sum(array_column($datos, 'TotalImpuestos')),
        'totalDescuento' => array_sum(array_column($datos, 'TotalDescuento')),
        'totalPagado' => array_sum(array_column($datos, 'TotalPagado')),
        'promedioVenta' => count($datos) > 0 ? array_sum(array_column($datos, 'TotalPagado')) / array_sum(array_column($datos, 'TotalVentas')) : 0
    ];
    
    respuestaJson(true, 'Reporte de ventas por período generado', [
        'datos' => $datos,
        'resumen' => $totalGeneral,
        'periodo' => ['inicio' => $fechaInicio, 'fin' => $fechaFin]
    ]);
}

function reporteProductosVendidos($parametros) {
    $fechaInicio = $parametros['fecha_inicio'] ?? date('Y-m-01');
    $fechaFin = $parametros['fecha_fin'] ?? date('Y-m-d');
    $limite = $parametros['limite'] ?? 20;
    
    $sql = "SELECT 
                p.Nombre as Producto,
                p.CodigoSKU,
                c.Nombre as Categoria,
                SUM(dv.Cantidad) as CantidadVendida,
                SUM(dv.SubtotalLinea) as TotalVentas,
                AVG(dv.PrecioUnitarioVenta) as PrecioPromedio,
                COUNT(DISTINCT v.VentaID) as NumeroVentas,
                (SUM(dv.SubtotalLinea) / SUM(dv.Cantidad)) as PrecioPromedioReal
            FROM DetalleVenta dv
            JOIN Ventas v ON dv.VentaID = v.VentaID
            JOIN Productos p ON dv.ProductoID = p.ProductoID
            LEFT JOIN Categorias c ON p.CategoriaID = c.CategoriaID
            WHERE DATE(v.FechaHora) BETWEEN ? AND ?
            AND v.Estado = 'Completada'
            GROUP BY dv.ProductoID
            ORDER BY CantidadVendida DESC
            LIMIT ?";
    
    $stmt = ejecutarConsulta($sql, [$fechaInicio, $fechaFin, (int)$limite]);
    $datos = $stmt->fetchAll();
    
    respuestaJson(true, 'Reporte de productos más vendidos generado', $datos);
}

function reporteStockBajo() {
    $sql = "SELECT 
                p.Nombre as Producto,
                p.CodigoSKU,
                c.Nombre as Categoria,
                s.Cantidad,
                s.StockMinimo,
                su.Nombre as Sucursal,
                (s.StockMinimo - s.Cantidad) as DeficitStock,
                p.PrecioVenta,
                (s.StockMinimo * p.PrecioVenta) as ValorReposicion
            FROM Stock s
            JOIN Productos p ON s.ProductoID = p.ProductoID
            LEFT JOIN Categorias c ON p.CategoriaID = c.CategoriaID
            JOIN Sucursales su ON s.SucursalID = su.SucursalID
            WHERE s.Cantidad <= s.StockMinimo
            AND p.Activo = 1
            ORDER BY DeficitStock DESC";
    
    $stmt = ejecutarConsulta($sql);
    $datos = $stmt->fetchAll();
    
    // Calcular valor total de reposición
    $valorTotalReposicion = array_sum(array_column($datos, 'ValorReposicion'));
    
    respuestaJson(true, 'Reporte de stock bajo generado', [
        'datos' => $datos,
        'resumen' => [
            'totalProductos' => count($datos),
            'valorTotalReposicion' => $valorTotalReposicion
        ]
    ]);
}

function reporteClientesFrecuentes($parametros) {
    $fechaInicio = $parametros['fecha_inicio'] ?? date('Y-m-01');
    $fechaFin = $parametros['fecha_fin'] ?? date('Y-m-d');
    $limite = $parametros['limite'] ?? 20;
    
    $sql = "SELECT 
                c.NombreFiscal as Cliente,
                c.NumeroIdentificacion,
                c.Email,
                c.Telefono,
                COUNT(v.VentaID) as TotalCompras,
                SUM(v.TotalPagado) as TotalGastado,
                AVG(v.TotalPagado) as PromedioCompra,
                MAX(v.FechaHora) as UltimaCompra,
                MIN(v.FechaHora) as PrimeraCompra,
                DATEDIFF(MAX(v.FechaHora), MIN(v.FechaHora)) as DiasComoCliente
            FROM Ventas v
            JOIN Clientes c ON v.ClienteID = c.ClienteID
            WHERE DATE(v.FechaHora) BETWEEN ? AND ?
            AND v.Estado = 'Completada'
            GROUP BY v.ClienteID
            ORDER BY TotalGastado DESC
            LIMIT ?";
    
    $stmt = ejecutarConsulta($sql, [$fechaInicio, $fechaFin, (int)$limite]);
    $datos = $stmt->fetchAll();
    
    respuestaJson(true, 'Reporte de clientes frecuentes generado', $datos);
}

function reporteResumenFinanciero($parametros) {
    $fechaInicio = $parametros['fecha_inicio'] ?? date('Y-m-01');
    $fechaFin = $parametros['fecha_fin'] ?? date('Y-m-d');
    
    // Resumen de ventas
    $sqlVentas = "SELECT 
                    COUNT(*) as TotalVentas,
                    SUM(TotalNeto) as TotalNeto,
                    SUM(TotalImpuestos) as TotalImpuestos,
                    SUM(TotalDescuento) as TotalDescuento,
                    SUM(TotalPagado) as TotalIngresos
                  FROM Ventas 
                  WHERE DATE(FechaHora) BETWEEN ? AND ? AND Estado = 'Completada'";
    
    $stmt = ejecutarConsulta($sqlVentas, [$fechaInicio, $fechaFin]);
    $resumenVentas = $stmt->fetch();
    
    // Resumen de compras
    $sqlCompras = "SELECT 
                     COUNT(*) as TotalCompras,
                     SUM(TotalNeto) as TotalNeto,
                     SUM(TotalImpuestos) as TotalImpuestos,
                     SUM(TotalPagado) as TotalGastos
                   FROM Compras 
                   WHERE DATE(FechaHora) BETWEEN ? AND ? AND Estado = 'Completada'";
    
    $stmt = ejecutarConsulta($sqlCompras, [$fechaInicio, $fechaFin]);
    $resumenCompras = $stmt->fetch();
    
    // Métodos de pago más utilizados
    $sqlMetodosPago = "SELECT 
                         mp.Nombre as MetodoPago,
                         COUNT(*) as Cantidad,
                         SUM(pv.Monto) as TotalMonto
                       FROM PagosVenta pv
                       JOIN MetodosPago mp ON pv.MetodoPagoID = mp.MetodoPagoID
                       JOIN Ventas v ON pv.VentaID = v.VentaID
                       WHERE DATE(v.FechaHora) BETWEEN ? AND ?
                       GROUP BY pv.MetodoPagoID
                       ORDER BY TotalMonto DESC";
    
    $stmt = ejecutarConsulta($sqlMetodosPago, [$fechaInicio, $fechaFin]);
    $metodosPago = $stmt->fetchAll();
    
    $utilidad = ($resumenVentas['TotalIngresos'] ?? 0) - ($resumenCompras['TotalGastos'] ?? 0);
    $margenUtilidad = $resumenVentas['TotalIngresos'] > 0 ? ($utilidad / $resumenVentas['TotalIngresos']) * 100 : 0;
    
    respuestaJson(true, 'Resumen financiero generado', [
        'ventas' => $resumenVentas,
        'compras' => $resumenCompras,
        'metodosPago' => $metodosPago,
        'utilidad' => $utilidad,
        'margenUtilidad' => $margenUtilidad,
        'periodo' => ['inicio' => $fechaInicio, 'fin' => $fechaFin]
    ]);
}

function reporteMovimientosStock($parametros) {
    $fechaInicio = $parametros['fecha_inicio'] ?? date('Y-m-01');
    $fechaFin = $parametros['fecha_fin'] ?? date('Y-m-d');
    $productoId = $parametros['producto_id'] ?? null;
    
    $sql = "SELECT 
                'Venta' as TipoMovimiento,
                v.FechaHora,
                p.Nombre as Producto,
                p.CodigoSKU,
                dv.Cantidad * -1 as Cantidad,
                'Salida por venta' as Descripcion,
                u.NombreCompleto as Usuario
            FROM DetalleVenta dv
            JOIN Ventas v ON dv.VentaID = v.VentaID
            JOIN Productos p ON dv.ProductoID = p.ProductoID
            JOIN Usuarios u ON v.UsuarioID = u.UsuarioID
            WHERE DATE(v.FechaHora) BETWEEN ? AND ?
            AND v.Estado = 'Completada'";
    
    $parametros_sql = [$fechaInicio, $fechaFin];
    
    if ($productoId) {
        $sql .= " AND p.ProductoID = ?";
        $parametros_sql[] = $productoId;
    }
    
    $sql .= " UNION ALL
            SELECT 
                'Compra' as TipoMovimiento,
                c.FechaHora,
                p.Nombre as Producto,
                p.CodigoSKU,
                dc.Cantidad as Cantidad,
                'Entrada por compra' as Descripcion,
                u.NombreCompleto as Usuario
            FROM DetalleCompra dc
            JOIN Compras c ON dc.CompraID = c.CompraID
            JOIN Productos p ON dc.ProductoID = p.ProductoID
            JOIN Usuarios u ON c.UsuarioID = u.UsuarioID
            WHERE DATE(c.FechaHora) BETWEEN ? AND ?
            AND c.Estado = 'Completada'";
    
    $parametros_sql = array_merge($parametros_sql, [$fechaInicio, $fechaFin]);
    
    if ($productoId) {
        $sql .= " AND p.ProductoID = ?";
        $parametros_sql[] = $productoId;
    }
    
    $sql .= " ORDER BY FechaHora DESC";
    
    $stmt = ejecutarConsulta($sql, $parametros_sql);
    $movimientos = $stmt->fetchAll();
    
    respuestaJson(true, 'Reporte de movimientos de stock generado', $movimientos);
}
?>