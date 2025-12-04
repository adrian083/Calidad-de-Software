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
                obtenerUsuarios();
            } elseif ($action === 'get' && isset($_GET['id'])) {
                obtenerUsuario($_GET['id']);
            } elseif ($action === 'roles') {
                obtenerRoles();
            } elseif ($action === 'sucursales') {
                obtenerSucursales();
            }
            break;
        case 'POST':
            crearUsuario($input);
            break;
        case 'PUT':
            actualizarUsuario($input);
            break;
        case 'DELETE':
            eliminarUsuario($input);
            break;
        default:
            respuestaJson(false, 'Método no permitido', null, 405);
    }
} catch(Exception $e) {
    error_log("Error en usuarios.php: " . $e->getMessage());
    respuestaJson(false, 'Error interno del servidor: ' . $e->getMessage(), null, 500);
}

function obtenerUsuarios() {
    $sql = "SELECT u.UsuarioID, u.NombreUsuario, u.NombreCompleto, u.Email, u.Telefono, u.Activo, u.FechaCreacion,
                   r.Nombre as RolNombre, s.Nombre as SucursalNombre
            FROM Usuarios u
            LEFT JOIN Roles r ON u.RolID = r.RolID
            LEFT JOIN Sucursales s ON u.SucursalID = s.SucursalID
            WHERE u.Activo = 1
            ORDER BY u.NombreCompleto";
    
    $stmt = ejecutarConsulta($sql);
    $usuarios = $stmt->fetchAll();
    respuestaJson(true, 'Usuarios obtenidos exitosamente', $usuarios);
}

function obtenerUsuario($id) {
    $sql = "SELECT u.UsuarioID, u.NombreUsuario, u.NombreCompleto, u.Email, u.Telefono, u.Activo, u.RolID, u.SucursalID,
                   r.Nombre as RolNombre, s.Nombre as SucursalNombre
            FROM Usuarios u
            LEFT JOIN Roles r ON u.RolID = r.RolID
            LEFT JOIN Sucursales s ON u.SucursalID = s.SucursalID
            WHERE u.UsuarioID = ? AND u.Activo = 1";
    
    $stmt = ejecutarConsulta($sql, [$id]);
    $usuario = $stmt->fetch();
    
    if ($usuario) {
        respuestaJson(true, 'Usuario encontrado', $usuario);
    } else {
        respuestaJson(false, 'Usuario no encontrado', null, 404);
    }
}

function obtenerRoles() {
    $sql = "SELECT * FROM Roles ORDER BY Nombre";
    $stmt = ejecutarConsulta($sql);
    $roles = $stmt->fetchAll();
    respuestaJson(true, 'Roles obtenidos exitosamente', $roles);
}

function obtenerSucursales() {
    $sql = "SELECT * FROM Sucursales ORDER BY Nombre";
    $stmt = ejecutarConsulta($sql);
    $sucursales = $stmt->fetchAll();
    respuestaJson(true, 'Sucursales obtenidas exitosamente', $sucursales);
}

function crearUsuario($datos) {
    // Validaciones
    if (empty($datos['nombreUsuario']) || empty($datos['clave']) || empty($datos['nombreCompleto']) || 
        empty($datos['email']) || empty($datos['rolId'])) {
        respuestaJson(false, 'Faltan campos obligatorios', null, 400);
    }
    
    // Validar email
    if (!validarEmail($datos['email'])) {
        respuestaJson(false, 'Email inválido', null, 400);
    }
    
    // Verificar si ya existe el nombre de usuario
    $sql = "SELECT COUNT(*) FROM Usuarios WHERE NombreUsuario = ?";
    $stmt = ejecutarConsulta($sql, [$datos['nombreUsuario']]);
    if ($stmt->fetchColumn() > 0) {
        respuestaJson(false, 'Ya existe un usuario con este nombre de usuario', null, 400);
    }
    
    // Verificar si ya existe el email
    $sql = "SELECT COUNT(*) FROM Usuarios WHERE Email = ?";
    $stmt = ejecutarConsulta($sql, [$datos['email']]);
    if ($stmt->fetchColumn() > 0) {
        respuestaJson(false, 'Ya existe un usuario con este email', null, 400);
    }
    
    $claveHash = hashPassword($datos['clave']);
    
    $sql = "INSERT INTO Usuarios (NombreUsuario, ClaveHash, NombreCompleto, Email, Telefono, RolID, SucursalID) 
            VALUES (?, ?, ?, ?, ?, ?, ?)";
    
    $parametros = [
        limpiarDatos($datos['nombreUsuario']),
        $claveHash,
        limpiarDatos($datos['nombreCompleto']),
        limpiarDatos($datos['email']),
        limpiarDatos($datos['telefono'] ?? ''),
        $datos['rolId'],
        $datos['sucursalId'] ?? null
    ];
    
    ejecutarConsulta($sql, $parametros);
    $usuarioId = obtenerUltimoId();
    
    // Registrar log
    if (isset($_SESSION['usuario_id'])) {
        registrarLog('CREATE', 'Usuarios', $usuarioId, $_SESSION['usuario_id']);
    }
    
    respuestaJson(true, 'Usuario creado exitosamente', ['id' => $usuarioId]);
}

function actualizarUsuario($datos) {
    if (empty($datos['id'])) {
        respuestaJson(false, 'ID del usuario es requerido', null, 400);
    }
    
    // Verificar si el usuario existe
    $sql = "SELECT COUNT(*) FROM Usuarios WHERE UsuarioID = ?";
    $stmt = ejecutarConsulta($sql, [$datos['id']]);
    if ($stmt->fetchColumn() == 0) {
        respuestaJson(false, 'Usuario no encontrado', null, 404);
    }
    
    $sql = "UPDATE Usuarios SET 
            NombreUsuario = ?, 
            NombreCompleto = ?, 
            Email = ?, 
            Telefono = ?, 
            RolID = ?, 
            SucursalID = ?";
    
    $parametros = [
        limpiarDatos($datos['nombreUsuario']),
        limpiarDatos($datos['nombreCompleto']),
        limpiarDatos($datos['email']),
        limpiarDatos($datos['telefono'] ?? ''),
        $datos['rolId'],
        $datos['sucursalId'] ?? null
    ];
    
    // Si se proporciona nueva clave, actualizarla
    if (!empty($datos['clave'])) {
        $sql .= ", ClaveHash = ?";
        $parametros[] = hashPassword($datos['clave']);
    }
    
    $sql .= " WHERE UsuarioID = ?";
    $parametros[] = $datos['id'];
    
    ejecutarConsulta($sql, $parametros);
    
    // Registrar log
    if (isset($_SESSION['usuario_id'])) {
        registrarLog('UPDATE', 'Usuarios', $datos['id'], $_SESSION['usuario_id']);
    }
    
    respuestaJson(true, 'Usuario actualizado exitosamente');
}

function eliminarUsuario($datos) {
    if (empty($datos['id'])) {
        respuestaJson(false, 'ID del usuario es requerido', null, 400);
    }
    
    // No permitir eliminar el propio usuario
    if (isset($_SESSION['usuario_id']) && $_SESSION['usuario_id'] == $datos['id']) {
        respuestaJson(false, 'No puedes eliminar tu propio usuario', null, 400);
    }
    
    $sql = "UPDATE Usuarios SET Activo = 0 WHERE UsuarioID = ?";
    ejecutarConsulta($sql, [$datos['id']]);
    
    // Registrar log
    if (isset($_SESSION['usuario_id'])) {
        registrarLog('DELETE', 'Usuarios', $datos['id'], $_SESSION['usuario_id']);
    }
    
    respuestaJson(true, 'Usuario eliminado exitosamente');
}
?>