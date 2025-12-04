<?php
require_once '../conexion/conexion.php';

setApiHeaders();

$metodo = $_SERVER['REQUEST_METHOD'];
$input = json_decode(file_get_contents('php://input'), true);

try {
    switch($metodo) {
        case 'GET':
            $action = $_GET['action'] ?? 'list';
            if ($action === 'list') {
                obtenerVentas();
            } elseif ($action === 'get' && isset($_GET['id'])) {
                obtenerVenta($_GET['id']);
            } elseif ($action === 'detalle' && isset($_GET['id'])) {
                obtenerDetalleVenta($_GET['id']);
            }
            break;
        case 'POST':
            crearVenta($input);
            break;
        case 'PUT':
            actualizarVenta($input);
            break;
        case 'DELETE':
            eliminarVenta($input);
            break;
        default:
            respuestaJson(false, 'Método no permitido', null, 405);
    }
} catch(Exception $e) {
    error_log("Error en ventas.php: " . $e->getMessage());
    respuestaJson(false, 'Error interno del servidor: ' . $e->getMessage(), null, 500);
}

function obtenerVentas() {
    $sql = "SELECT v.*, c.NombreFiscal as ClienteNombre, u.NombreCompleto as UsuarioNombre, s.Nombre as SucursalNombre
            FROM Ventas v
            LEFT JOIN Clientes c ON v.ClienteID = c.ClienteID
            LEFT JOIN Usuarios u ON v.UsuarioID = u.UsuarioID
            LEFT JOIN Sucursales s ON v.SucursalID = s.SucursalID
            ORDER BY v.FechaHora DESC";
    
    $stmt = ejecutarConsulta($sql);
    $ventas = $stmt->fetchAll();
    respuestaJson(true, 'Ventas obtenidas exitosamente', $ventas);
}

function obtenerVenta($id) {
    $sql = "SELECT v.*, c.NombreFiscal as ClienteNombre, u.NombreCompleto as UsuarioNombre, s.Nombre as SucursalNombre
            FROM Ventas v
            LEFT JOIN Clientes c ON v.ClienteID = c.ClienteID
            LEFT JOIN Usuarios u ON v.UsuarioID = u.UsuarioID
            LEFT JOIN Sucursales s ON v.SucursalID = s.SucursalID
            WHERE v.VentaID = ?";
    
    $stmt = ejecutarConsulta($sql, [$id]);
    $venta = $stmt->fetch();
    
    if ($venta) {
        respuestaJson(true, 'Venta encontrada', $venta);
    } else {
        respuestaJson(false, 'Venta no encontrada', null, 404);
    }
}

function obtenerDetalleVenta($id) {
    $sql = "SELECT dv.*, p.Nombre as ProductoNombre, p.CodigoSKU, i.Nombre as ImpuestoNombre
            FROM DetalleVenta dv
            LEFT JOIN Productos p ON dv.ProductoID = p.ProductoID
            LEFT JOIN Impuestos i ON dv.ImpuestoAplicadoID = i.ImpuestoID
            WHERE dv.VentaID = ?";
    
    $stmt = ejecutarConsulta($sql, [$id]);
    $detalle = $stmt->fetchAll();
    respuestaJson(true, 'Detalle de venta obtenido', $detalle);
}

function crearVenta($datos) {
    global $pdo;
    
    // Validaciones
    if (empty($datos['sucursalId']) || empty($datos['usuarioId']) || empty($datos['detalles'])) {
        respuestaJson(false, 'Faltan campos obligatorios', null, 400);
    }
    
    try {
        $pdo->beginTransaction();
        
        // Verificar stock disponible para todos los productos
        foreach ($datos['detalles'] as $detalle) {
            $sql = "SELECT Cantidad FROM Stock WHERE ProductoID = ? AND SucursalID = ?";
            $stmt = ejecutarConsulta($sql, [$detalle['productoId'], $datos['sucursalId']]);
            $stock = $stmt->fetch();
            
            if (!$stock || $stock['Cantidad'] < $detalle['cantidad']) {
                $pdo->rollBack();
                respuestaJson(false, 'Stock insuficiente para el producto ID: ' . $detalle['productoId'], null, 400);
            }
        }
        
        // Calcular totales
        $totalNeto = 0;
        $totalImpuestos = 0;
        $totalDescuento = 0;
        
        foreach ($datos['detalles'] as $detalle) {
            $subtotal = $detalle['cantidad'] * $detalle['precio'];
            $descuento = $subtotal * ($detalle['descuento'] ?? 0) / 100;
            $subtotalConDescuento = $subtotal - $descuento;
            
            // Obtener porcentaje de impuesto
            $sql = "SELECT Porcentaje FROM Impuestos WHERE ImpuestoID = ?";
            $stmt = ejecutarConsulta($sql, [$detalle['impuestoId']]);
            $impuesto = $stmt->fetch();
            $porcentajeImpuesto = $impuesto ? $impuesto['Porcentaje'] : 0;
            
            $impuestoLinea = $subtotalConDescuento * $porcentajeImpuesto / 100;
            
            $totalNeto += $subtotalConDescuento;
            $totalImpuestos += $impuestoLinea;
            $totalDescuento += $descuento;
        }
        
        $totalPagado = $totalNeto + $totalImpuestos;
        
        // Insertar venta
        $sql = "INSERT INTO Ventas (SucursalID, ClienteID, UsuarioID, TotalNeto, TotalImpuestos, TotalDescuento, TotalPagado, Estado) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?)";
        
        $parametros = [
            $datos['sucursalId'],
            $datos['clienteId'] ?? null,
            $datos['usuarioId'],
            $totalNeto,
            $totalImpuestos,
            $totalDescuento,
            $totalPagado,
            'Completada'
        ];
        
        ejecutarConsulta($sql, $parametros);
        $ventaId = obtenerUltimoId();
        
        // Insertar detalles de venta
        foreach ($datos['detalles'] as $detalle) {
            $subtotal = $detalle['cantidad'] * $detalle['precio'];
            $descuento = $subtotal * ($detalle['descuento'] ?? 0) / 100;
            $subtotalLinea = $subtotal - $descuento;
            
            $sqlDetalle = "INSERT INTO DetalleVenta (VentaID, ProductoID, Cantidad, PrecioUnitarioVenta, ImpuestoAplicadoID, PorcentajeDescuento, SubtotalLinea) 
                          VALUES (?, ?, ?, ?, ?, ?, ?)";
            
            $parametrosDetalle = [
                $ventaId,
                $detalle['productoId'],
                $detalle['cantidad'],
                $detalle['precio'],
                $detalle['impuestoId'],
                $detalle['descuento'] ?? 0,
                $subtotalLinea
            ];
            
            ejecutarConsulta($sqlDetalle, $parametrosDetalle);
            
            // Actualizar stock
            $sqlStock = "UPDATE Stock SET Cantidad = Cantidad - ? 
                        WHERE ProductoID = ? AND SucursalID = ?";
            ejecutarConsulta($sqlStock, [
                $detalle['cantidad'],
                $detalle['productoId'],
                $datos['sucursalId']
            ]);
        }
        
        // Insertar pagos si se proporcionan
        if (isset($datos['pagos']) && is_array($datos['pagos'])) {
            foreach ($datos['pagos'] as $pago) {
                $sqlPago = "INSERT INTO PagosVenta (VentaID, MetodoPagoID, Monto, Referencia) 
                           VALUES (?, ?, ?, ?)";
                
                $parametrosPago = [
                    $ventaId,
                    $pago['metodoPagoId'],
                    $pago['monto'],
                    $pago['referencia'] ?? ''
                ];
                
                ejecutarConsulta($sqlPago, $parametrosPago);
            }
        }
        
        $pdo->commit();
        
        // Registrar log
        if (isset($_SESSION['usuario_id'])) {
            registrarLog('CREATE', 'Ventas', $ventaId, $_SESSION['usuario_id']);
        }
        
        respuestaJson(true, 'Venta creada exitosamente', ['id' => $ventaId, 'total' => $totalPagado]);
        
    } catch (Exception $e) {
        $pdo->rollBack();
        throw $e;
    }
}

function actualizarVenta($datos) {
    if (empty($datos['id'])) {
        respuestaJson(false, 'ID de la venta es requerido', null, 400);
    }
    
    $sql = "UPDATE Ventas SET Estado = ? WHERE VentaID = ?";
    
    $parametros = [
        $datos['estado'],
        $datos['id']
    ];
    
    ejecutarConsulta($sql, $parametros);
    
    // Registrar log
    if (isset($_SESSION['usuario_id'])) {
        registrarLog('UPDATE', 'Ventas', $datos['id'], $_SESSION['usuario_id']);
    }
    
    respuestaJson(true, 'Venta actualizada exitosamente');
}

function eliminarVenta($datos) {
    if (empty($datos['id'])) {
        respuestaJson(false, 'ID de la venta es requerido', null, 400);
    }
    
    // En lugar de eliminar, cambiar estado a "Cancelada"
    $sql = "UPDATE Ventas SET Estado = 'Cancelada' WHERE VentaID = ?";
    ejecutarConsulta($sql, [$datos['id']]);
    
    // Registrar log
    if (isset($_SESSION['usuario_id'])) {
        registrarLog('CANCEL', 'Ventas', $datos['id'], $_SESSION['usuario_id']);
    }
    
    respuestaJson(true, 'Venta cancelada exitosamente');
}
?>