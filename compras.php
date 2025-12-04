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
                obtenerCompras();
            } elseif ($action === 'get' && isset($_GET['id'])) {
                obtenerCompra($_GET['id']);
            } elseif ($action === 'detalle' && isset($_GET['id'])) {
                obtenerDetalleCompra($_GET['id']);
            }
            break;
        case 'POST':
            crearCompra($input);
            break;
        case 'PUT':
            actualizarCompra($input);
            break;
        case 'DELETE':
            eliminarCompra($input);
            break;
        default:
            respuestaJson(false, 'Método no permitido', null, 405);
    }
} catch(Exception $e) {
    error_log("Error en compras.php: " . $e->getMessage());
    respuestaJson(false, 'Error interno del servidor: ' . $e->getMessage(), null, 500);
}

function obtenerCompras() {
    $sql = "SELECT c.*, p.RazonSocial as ProveedorNombre, u.NombreCompleto as UsuarioNombre, s.Nombre as SucursalNombre
            FROM Compras c
            LEFT JOIN Proveedores p ON c.ProveedorID = p.ProveedorID
            LEFT JOIN Usuarios u ON c.UsuarioID = u.UsuarioID
            LEFT JOIN Sucursales s ON c.SucursalID = s.SucursalID
            ORDER BY c.FechaHora DESC";
    
    $stmt = ejecutarConsulta($sql);
    $compras = $stmt->fetchAll();
    respuestaJson(true, 'Compras obtenidas exitosamente', $compras);
}

function obtenerCompra($id) {
    $sql = "SELECT c.*, p.RazonSocial as ProveedorNombre, u.NombreCompleto as UsuarioNombre, s.Nombre as SucursalNombre
            FROM Compras c
            LEFT JOIN Proveedores p ON c.ProveedorID = p.ProveedorID
            LEFT JOIN Usuarios u ON c.UsuarioID = u.UsuarioID
            LEFT JOIN Sucursales s ON c.SucursalID = s.SucursalID
            WHERE c.CompraID = ?";
    
    $stmt = ejecutarConsulta($sql, [$id]);
    $compra = $stmt->fetch();
    
    if ($compra) {
        respuestaJson(true, 'Compra encontrada', $compra);
    } else {
        respuestaJson(false, 'Compra no encontrada', null, 404);
    }
}

function obtenerDetalleCompra($id) {
    $sql = "SELECT dc.*, p.Nombre as ProductoNombre, p.CodigoSKU, i.Nombre as ImpuestoNombre
            FROM DetalleCompra dc
            LEFT JOIN Productos p ON dc.ProductoID = p.ProductoID
            LEFT JOIN Impuestos i ON dc.ImpuestoAplicadoID = i.ImpuestoID
            WHERE dc.CompraID = ?";
    
    $stmt = ejecutarConsulta($sql, [$id]);
    $detalle = $stmt->fetchAll();
    respuestaJson(true, 'Detalle de compra obtenido', $detalle);
}

function crearCompra($datos) {
    global $pdo;
    
    // Validaciones
    if (empty($datos['proveedorId']) || empty($datos['usuarioId']) || empty($datos['sucursalId']) || empty($datos['detalles'])) {
        respuestaJson(false, 'Faltan campos obligatorios', null, 400);
    }
    
    try {
        $pdo->beginTransaction();
        
        // Calcular totales
        $totalNeto = 0;
        $totalImpuestos = 0;
        
        foreach ($datos['detalles'] as $detalle) {
            $subtotal = $detalle['cantidad'] * $detalle['precio'];
            
            // Obtener porcentaje de impuesto
            $sql = "SELECT Porcentaje FROM Impuestos WHERE ImpuestoID = ?";
            $stmt = ejecutarConsulta($sql, [$detalle['impuestoId']]);
            $impuesto = $stmt->fetch();
            $porcentajeImpuesto = $impuesto ? $impuesto['Porcentaje'] : 0;
            
            $impuestoLinea = $subtotal * $porcentajeImpuesto / 100;
            
            $totalNeto += $subtotal;
            $totalImpuestos += $impuestoLinea;
        }
        
        $totalPagado = $totalNeto + $totalImpuestos;
        
        // Insertar compra
        $sql = "INSERT INTO Compras (ProveedorID, UsuarioID, SucursalID, TotalNeto, TotalImpuestos, TotalPagado, Estado) 
                VALUES (?, ?, ?, ?, ?, ?, ?)";
        
        $parametros = [
            $datos['proveedorId'],
            $datos['usuarioId'],
            $datos['sucursalId'],
            $totalNeto,
            $totalImpuestos,
            $totalPagado,
            'Completada'
        ];
        
        ejecutarConsulta($sql, $parametros);
        $compraId = obtenerUltimoId();
        
        // Insertar detalles de compra
        foreach ($datos['detalles'] as $detalle) {
            $subtotal = $detalle['cantidad'] * $detalle['precio'];
            
            $sqlDetalle = "INSERT INTO DetalleCompra (CompraID, ProductoID, Cantidad, PrecioUnitarioCompra, ImpuestoAplicadoID, SubtotalLinea) 
                          VALUES (?, ?, ?, ?, ?, ?)";
            
            $parametrosDetalle = [
                $compraId,
                $detalle['productoId'],
                $detalle['cantidad'],
                $detalle['precio'],
                $detalle['impuestoId'],
                $subtotal
            ];
            
            ejecutarConsulta($sqlDetalle, $parametrosDetalle);
            
            // Actualizar stock (aumentar)
            $sqlStock = "INSERT INTO Stock (ProductoID, SucursalID, Cantidad, StockMinimo) 
                        VALUES (?, ?, ?, 5)
                        ON DUPLICATE KEY UPDATE Cantidad = Cantidad + ?";
            ejecutarConsulta($sqlStock, [
                $detalle['productoId'],
                $datos['sucursalId'],
                $detalle['cantidad'],
                $detalle['cantidad']
            ]);
        }
        
        $pdo->commit();
        
        // Registrar log
        if (isset($_SESSION['usuario_id'])) {
            registrarLog('CREATE', 'Compras', $compraId, $_SESSION['usuario_id']);
        }
        
        respuestaJson(true, 'Compra creada exitosamente', ['id' => $compraId, 'total' => $totalPagado]);
        
    } catch (Exception $e) {
        $pdo->rollBack();
        throw $e;
    }
}

function actualizarCompra($datos) {
    if (empty($datos['id'])) {
        respuestaJson(false, 'ID de la compra es requerido', null, 400);
    }
    
    $sql = "UPDATE Compras SET Estado = ? WHERE CompraID = ?";
    
    $parametros = [
        $datos['estado'],
        $datos['id']
    ];
    
    ejecutarConsulta($sql, $parametros);
    
    // Registrar log
    if (isset($_SESSION['usuario_id'])) {
        registrarLog('UPDATE', 'Compras', $datos['id'], $_SESSION['usuario_id']);
    }
    
    respuestaJson(true, 'Compra actualizada exitosamente');
}

function eliminarCompra($datos) {
    if (empty($datos['id'])) {
        respuestaJson(false, 'ID de la compra es requerido', null, 400);
    }
    
    $sql = "UPDATE Compras SET Estado = 'Cancelada' WHERE CompraID = ?";
    ejecutarConsulta($sql, [$datos['id']]);
    
    // Registrar log
    if (isset($_SESSION['usuario_id'])) {
        registrarLog('CANCEL', 'Compras', $datos['id'], $_SESSION['usuario_id']);
    }
    
    respuestaJson(true, 'Compra cancelada exitosamente');
}
?>