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
                obtenerStock();
            } elseif ($action === 'producto' && isset($_GET['id'])) {
                obtenerStockProducto($_GET['id']);
            } elseif ($action === 'bajo-stock') {
                obtenerStockBajo();
            }
            break;
        case 'POST':
            ajustarStock($input);
            break;
        case 'PUT':
            actualizarStock($input);
            break;
        default:
            respuestaJson(false, 'Método no permitido', null, 405);
    }
} catch(Exception $e) {
    error_log("Error en stock.php: " . $e->getMessage());
    respuestaJson(false, 'Error interno del servidor: ' . $e->getMessage(), null, 500);
}

function obtenerStock() {
    $sql = "SELECT s.*, p.Nombre as ProductoNombre, p.CodigoSKU, su.Nombre as SucursalNombre,
            CASE 
                WHEN s.Cantidad <= s.StockMinimo THEN 'Bajo Stock'
                WHEN s.Cantidad = 0 THEN 'Sin Stock'
                ELSE 'Normal'
            END as EstadoStock,
            p.PrecioVenta,
            (s.Cantidad * p.PrecioVenta) as ValorInventario
            FROM Stock s
            LEFT JOIN Productos p ON s.ProductoID = p.ProductoID
            LEFT JOIN Sucursales su ON s.SucursalID = su.SucursalID
            WHERE p.Activo = 1
            ORDER BY s.FechaUltimaActualizacion DESC";
    
    $stmt = ejecutarConsulta($sql);
    $stock = $stmt->fetchAll();
    respuestaJson(true, 'Stock obtenido exitosamente', $stock);
}

function obtenerStockProducto($productoId) {
    $sql = "SELECT s.*, su.Nombre as SucursalNombre,
            CASE 
                WHEN s.Cantidad <= s.StockMinimo THEN 'Bajo Stock'
                WHEN s.Cantidad = 0 THEN 'Sin Stock'
                ELSE 'Normal'
            END as EstadoStock
            FROM Stock s
            LEFT JOIN Sucursales su ON s.SucursalID = su.SucursalID
            WHERE s.ProductoID = ?
            ORDER BY su.Nombre";
    
    $stmt = ejecutarConsulta($sql, [$productoId]);
    $stock = $stmt->fetchAll();
    respuestaJson(true, 'Stock del producto obtenido', $stock);
}

function obtenerStockBajo() {
    $sql = "SELECT s.*, p.Nombre as ProductoNombre, p.CodigoSKU, su.Nombre as SucursalNombre,
            (s.StockMinimo - s.Cantidad) as DeficitStock
            FROM Stock s
            JOIN Productos p ON s.ProductoID = p.ProductoID
            JOIN Sucursales su ON s.SucursalID = su.SucursalID
            WHERE s.Cantidad <= s.StockMinimo AND p.Activo = 1
            ORDER BY DeficitStock DESC";
    
    $stmt = ejecutarConsulta($sql);
    $stock = $stmt->fetchAll();
    respuestaJson(true, 'Productos con stock bajo obtenidos', $stock);
}

function ajustarStock($datos) {
    // Validaciones
    if (empty($datos['productoId']) || empty($datos['sucursalId']) || !isset($datos['cantidad'])) {
        respuestaJson(false, 'Faltan campos obligatorios', null, 400);
    }
    
    if ($datos['cantidad'] < 0) {
        respuestaJson(false, 'La cantidad no puede ser negativa', null, 400);
    }
    
    $sql = "INSERT INTO Stock (ProductoID, SucursalID, Cantidad, StockMinimo) 
            VALUES (?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE 
            Cantidad = ?, 
            StockMinimo = ?,
            FechaUltimaActualizacion = CURRENT_TIMESTAMP";
    
    $stockMinimo = $datos['stockMinimo'] ?? 5;
    
    $parametros = [
        $datos['productoId'],
        $datos['sucursalId'],
        $datos['cantidad'],
        $stockMinimo,
        $datos['cantidad'],
        $stockMinimo
    ];
    
    ejecutarConsulta($sql, $parametros);
    
    // Registrar log
    if (isset($_SESSION['usuario_id'])) {
        registrarLog('ADJUST', 'Stock', $datos['productoId'], $_SESSION['usuario_id']);
    }
    
    respuestaJson(true, 'Stock ajustado exitosamente');
}

function actualizarStock($datos) {
    if (empty($datos['id'])) {
        respuestaJson(false, 'ID del stock es requerido', null, 400);
    }
    
    $sql = "UPDATE Stock SET 
            Cantidad = ?, 
            StockMinimo = ?,
            FechaUltimaActualizacion = CURRENT_TIMESTAMP
            WHERE StockID = ?";
    
    $parametros = [
        $datos['cantidad'],
        $datos['stockMinimo'],
        $datos['id']
    ];
    
    ejecutarConsulta($sql, $parametros);
    
    // Registrar log
    if (isset($_SESSION['usuario_id'])) {
        registrarLog('UPDATE', 'Stock', $datos['id'], $_SESSION['usuario_id']);
    }
    
    respuestaJson(true, 'Stock actualizado exitosamente');
}
?>