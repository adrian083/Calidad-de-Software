<?php
// Aseguramos que la sesión se inicie primero y solo una vez
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

// 1. Incluir archivo de conexión y funciones
// NOTA: Asegúrate de que 'conexion/conexion.php' contenga las funciones: 
// ejecutarConsulta, iniciarTransaccion, confirmarTransaccion, revertirTransaccion, 
// obtenerUltimoId, limpiarDatos, y registrarLog.
require_once 'conexion/conexion.php'; 

// 3. INICIALIZACIÓN DE VARIABLES DE USUARIO
$usuarioInfo = [
    'id' => (isset($_SESSION['usuario_id']) && is_numeric($_SESSION['usuario_id'])) ? $_SESSION['usuario_id'] : 1,
    'nombre' => $_SESSION['usuario_nombre'] ?? 'Admin',
    'rol' => $_SESSION['usuario_rol'] ?? 'Administrador',
    'sucursal' => $_SESSION['usuario_sucursal'] ?? 'Central'
];

// ---------------------------------------------------
// 2. INICIALIZACIÓN DE VARIABLES Y CARGA DE DATOS BASE
// ---------------------------------------------------
$cliente = [
    'ClienteID' => null,
    'TipoIdentificacion' => 'NIT', // Valor predeterminado para el formulario
    'NumeroIdentificacion' => '',
    'NombreFiscal' => '',
    'NombreComercial' => '',
    'Direccion' => '',
    'Telefono' => '',
    'Email' => '',
    'Activo' => 1
];
$accion = 'Nuevo';
$mensaje = '';
$clientes = [];
$form_visible = false; 
$tipos_identificacion = ['NIT', 'CC', 'CE', 'PAS']; // Opciones comunes

try {
    // Cargar LISTADO de clientes
    $sql_clientes = "SELECT ClienteID, TipoIdentificacion, NumeroIdentificacion, NombreFiscal, NombreComercial, Direccion, Telefono, Email, FechaCreacion, Activo 
                     FROM Clientes
                     ORDER BY ClienteID DESC"; 
    $clientes = ejecutarConsulta($sql_clientes)->fetchAll();

} catch (Exception $e) {
    $mensaje = "Error al cargar datos: " . $e->getMessage();
    error_log($mensaje);
}


// ---------------------------------------------------
// 3. LÓGICA CRUD - ELIMINAR (DELETE)
// ---------------------------------------------------
if (isset($_GET['eliminar_id']) && is_numeric($_GET['eliminar_id'])) {
    $id_a_eliminar = limpiarDatos($_GET['eliminar_id']);
    try {
        iniciarTransaccion();
        // NOTA: Se actualiza a Activo=0 para evitar problemas de Foreign Key con Ventas.
        $sql = "UPDATE Clientes SET Activo = 0 WHERE ClienteID = ?";
        ejecutarConsulta($sql, [$id_a_eliminar]);
        
        registrarLog('UPDATE_ESTADO', 'Clientes', $id_a_eliminar, $usuarioInfo['id']);
        confirmarTransaccion();
        header("Location: clientes.php?msg=" . urlencode("Cliente con ID: $id_a_eliminar inactivado exitosamente."));
        exit();
    } catch (Exception $e) {
        revertirTransaccion();
        $mensaje = "Error al cambiar el estado del cliente: " . $e->getMessage();
    }
}


// ---------------------------------------------------
// 4. LÓGICA CRUD - CARGAR PARA EDICIÓN (GET)
// ---------------------------------------------------
if (isset($_GET['id']) && is_numeric($_GET['id'])) {
    $clienteID = limpiarDatos($_GET['id']);
    try {
        $sql = "SELECT * FROM Clientes WHERE ClienteID = ?";
        $stmt = ejecutarConsulta($sql, [$clienteID]);
        $cliente_data = $stmt->fetch();
        
        if ($cliente_data) {
            $cliente = $cliente_data;
            $accion = 'Editar';
            $form_visible = true;
        } else {
            $mensaje = "Error: Cliente no encontrado.";
        }
    } catch (Exception $e) {
        $mensaje = "Error al cargar el cliente: " . $e->getMessage();
    }
}

// Mostrar mensaje de éxito si viene de una redirección
if (isset($_GET['msg'])) {
    $mensaje = limpiarDatos($_GET['msg']);
}

// ---------------------------------------------------
// 5. LÓGICA CRUD - GUARDAR/ACTUALIZAR (POST)
// ---------------------------------------------------

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $form_visible = true; 
    
    // Limpiar y obtener datos del POST
    $clienteID = limpiarDatos($_POST['ClienteID'] ?? null);
    $tipoIdentificacion = limpiarDatos($_POST['TipoIdentificacion']);
    $numeroIdentificacion = limpiarDatos($_POST['NumeroIdentificacion']);
    $nombreFiscal = limpiarDatos($_POST['NombreFiscal']);
    $nombreComercial = limpiarDatos($_POST['NombreComercial'] ?? null);
    $direccion = limpiarDatos($_POST['Direccion'] ?? null);
    $telefono = limpiarDatos($_POST['Telefono'] ?? null);
    $email = limpiarDatos($_POST['Email'] ?? null);
    $activo = isset($_POST['Activo']) ? 1 : 0;

    try {
        
        // VALIDACIÓN
        if (empty($tipoIdentificacion) || empty($numeroIdentificacion) || empty($nombreFiscal)) {
             throw new Exception("ERROR DE VALIDACIÓN: Por favor, complete los campos de Tipo/Número de Identificación y Nombre Fiscal.");
        }
        
        $usuario_id = $usuarioInfo['id'];

        if ($clienteID) {
             // Lógica de UPDATE
             $sql = "UPDATE Clientes SET 
                        TipoIdentificacion = ?, NumeroIdentificacion = ?, NombreFiscal = ?, NombreComercial = ?, 
                        Direccion = ?, Telefono = ?, Email = ?, Activo = ?
                     WHERE ClienteID = ?";
             $parametros = [
                 $tipoIdentificacion, $numeroIdentificacion, $nombreFiscal, $nombreComercial, 
                 $direccion, $telefono, $email, $activo, $clienteID
             ];
             
             iniciarTransaccion(); 
             ejecutarConsulta($sql, $parametros);
             registrarLog('UPDATE', 'Clientes', $clienteID, $usuario_id);
             confirmarTransaccion();
             
             header("Location: " . $_SERVER['PHP_SELF'] . "?id=" . $clienteID . "&msg=" . urlencode("Cliente actualizado exitosamente."));
             exit();

        } else {
             // Lógica de INSERT
             $sql = "INSERT INTO Clientes 
                         (TipoIdentificacion, NumeroIdentificacion, NombreFiscal, NombreComercial, Direccion, Telefono, Email, Activo)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?)";

             $parametros = [
                 $tipoIdentificacion, $numeroIdentificacion, $nombreFiscal, $nombreComercial, 
                 $direccion, $telefono, $email, $activo
             ];

             iniciarTransaccion(); 
             ejecutarConsulta($sql, $parametros);
             $nuevo_id = obtenerUltimoId(); 
             registrarLog('INSERT', 'Clientes', $nuevo_id, $usuario_id);
             $mensaje = "Nuevo cliente registrado exitosamente con ID: " . $nuevo_id;

             confirmarTransaccion();
             
             header("Location: " . $_SERVER['PHP_SELF'] . "?id=" . $nuevo_id . "&msg=" . urlencode($mensaje));
             exit();
        }

    } catch (Exception $e) {
        if (function_exists('revertirTransaccion')) { 
            revertirTransaccion();
        }
        
        // Capturar violación de UNIQUE KEY (NumeroIdentificacion o Email)
        if (strpos($e->getMessage(), '23000') !== false) {
             $mensaje = "Error: El Número de Identificación o Email ya existe en el sistema.";
        } else {
             $mensaje = "Error al guardar el cliente: " . $e->getMessage();
        }
        $form_visible = true; 
    }
    
    // Rellenar el array $cliente con los datos del POST
    $cliente['ClienteID'] = $clienteID;
    $cliente['TipoIdentificacion'] = $tipoIdentificacion;
    $cliente['NumeroIdentificacion'] = $numeroIdentificacion;
    $cliente['NombreFiscal'] = $nombreFiscal;
    $cliente['NombreComercial'] = $nombreComercial;
    $cliente['Direccion'] = $direccion;
    $cliente['Telefono'] = $telefono;
    $cliente['Email'] = $email;
    $cliente['Activo'] = $activo;
}
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" href="https://public-frontend-cos.metadl.com/mgx/img/favicon.png" type="image/png">
    <title>Clientes | Sistema de Gestión - Papelería</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        /* Estilos copiados del archivo productos.php */
        :root {
            --primary-color: #007bff;
            --secondary-color: #6c757d;
            --success-color: #28a745;
            --danger-color: #dc3545;
            --warning-color: #ffc107;
            --bg-light: #f4f7f6;
            --text-dark: #333;
            --border-color: #dee2e6;
            --header-height: 60px;
        }

        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
            font-family: 'Inter', sans-serif;
        }

        /* LAYOUT */
        .app-container {
            display: flex;
            flex-direction: column;
            min-height: 100vh;
            background-color: var(--bg-light);
        }

        .header {
            height: var(--header-height);
            background-color: #fff;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.1);
            padding: 0 20px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            position: sticky;
            top: 0;
            z-index: 1000;
        }

        .header-content {
            display: flex;
            width: 100%;
            justify-content: space-between;
            align-items: center;
        }

        .logo {
            font-size: 1.5rem;
            font-weight: 700;
            color: var(--primary-color);
        }

        .logo i {
            margin-right: 10px;
        }

        .main-layout {
            display: flex;
            flex-grow: 1;
        }

        .sidebar {
            width: 250px;
            background-color: #343a40;
            color: #fff;
            padding-top: 20px;
            flex-shrink: 0;
        }

        .main-content {
            flex-grow: 1;
            padding: 30px;
        }

        /* SIDEBAR NAV */
        .sidebar-nav ul {
            list-style: none;
        }

        .nav-item a {
            display: flex;
            align-items: center;
            padding: 15px 20px;
            color: #ccc;
            text-decoration: none;
            transition: background-color 0.2s, color 0.2s;
        }

        .nav-item a:hover {
            background-color: #495057;
            color: #fff;
        }

        .nav-item i {
            margin-right: 15px;
            width: 20px;
        }

        .nav-item.active a {
            background-color: var(--primary-color);
            color: #fff;
        }

        /* HEADER USER MENU */
        .user-menu {
            position: relative;
            cursor: pointer;
            padding: 8px 15px;
            border-radius: 4px;
            transition: background-color 0.2s;
        }

        .user-menu:hover {
            background-color: var(--bg-light);
        }

        .user-menu i {
            margin-right: 5px;
        }

        .user-dropdown {
            display: none;
            position: absolute;
            top: 100%;
            right: 0;
            background-color: #fff;
            border: 1px solid var(--border-color);
            box-shadow: 0 4px 8px rgba(0, 0, 0, 0.1);
            border-radius: 4px;
            min-width: 200px;
            z-index: 1001;
            margin-top: 5px;
        }

        .user-info {
            padding: 15px;
            text-align: center;
        }

        .user-info small {
            display: block;
            color: var(--secondary-color);
        }

        .user-dropdown a {
            display: block;
            padding: 10px 15px;
            text-decoration: none;
            color: var(--text-dark);
        }

        .user-dropdown a:hover {
            background-color: var(--bg-light);
            color: var(--primary-color);
        }

        .user-dropdown hr {
            border: 0;
            height: 1px;
            background-color: var(--border-color);
            margin: 0;
        }
        
        /* GENERAL CONTENT */
        .content-section {
            background-color: #fff;
            padding: 25px;
            border-radius: 8px;
            box-shadow: 0 0 10px rgba(0, 0, 0, 0.05);
        }

        .section-header {
            margin-bottom: 25px;
            border-bottom: 1px solid var(--border-color);
            padding-bottom: 15px;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        /* FORMULARIO Y TABLA */
        .form-container {
            margin-bottom: 30px;
            border: 1px solid #e0e0e0;
            padding: 20px;
            border-radius: 6px;
            background-color: #f9f9f9;
        }
        
        .form-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 20px;
        }
        
        .form-full-width {
            grid-column: 1 / -1;
        }
        
        .form-group {
            margin-bottom: 15px;
        }
        
        .form-group label {
            display: block;
            margin-bottom: 5px;
            font-weight: 500;
            color: var(--text-dark);
        }
        
        input[type="text"], input[type="email"], textarea, select {
            width: 100%;
            padding: 10px;
            border: 1px solid #ccc;
            border-radius: 4px;
            box-sizing: border-box;
            transition: border-color 0.2s;
        }
        
        input:focus, textarea:focus, select:focus {
            border-color: var(--primary-color);
            outline: none;
        }
        
        .checkbox-group {
            display: flex;
            align-items: center;
            padding-top: 10px;
        }
        
        .checkbox-group input {
            width: auto;
            margin-right: 10px;
        }

        .btn {
            padding: 10px 15px;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            font-weight: 600;
            transition: opacity 0.2s;
        }

        .btn:hover {
            opacity: 0.9;
        }
        
        .btn-primary {
            background-color: var(--primary-color);
            color: white;
        }

        .btn-success {
            background-color: var(--success-color);
            color: white;
        }
        
        .btn-danger {
            background-color: var(--danger-color);
            color: white;
        }
        
        .btn-action {
            padding: 8px 12px;
            font-size: 14px;
            margin-left: 5px;
        }

        .btn-new-product {
            padding: 12px 20px;
            font-size: 16px;
        }

        /* ALERTS */
        .alert {
            padding: 15px;
            margin-bottom: 20px;
            border: 1px solid transparent;
            border-radius: 4px;
            font-weight: 500;
        }

        .alert-success {
            color: #155724;
            background-color: #d4edda;
            border-color: #c3e6cb;
        }

        .alert-error {
            color: #721c24;
            background-color: #f8d7da;
            border-color: #f5c6cb;
        }

        /* TABLA DE CLIENTES */
        .data-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 20px;
        }

        .data-table th, .data-table td {
            padding: 12px 15px;
            text-align: left;
            border-bottom: 1px solid var(--border-color);
        }

        .data-table th {
            background-color: var(--primary-color);
            color: white;
            font-weight: 600;
        }

        .data-table tr:hover {
            background-color: #f1f1f1;
        }
        
        .status-badge {
            display: inline-block;
            padding: 4px 8px;
            border-radius: 12px;
            font-size: 0.8rem;
            font-weight: 700;
        }

        .status-active {
            background-color: #d4edda;
            color: #155724;
        }

        .status-inactive {
            background-color: #f8d7da;
            color: #721c24;
        }
    </style>
</head>
<body>
    <div class="app-container">
        <header class="header">
            <div class="header-content">
                <div class="logo">
                    <i class="fas fa-store"></i>
                    <span>Papelería Sistema</span>
                </div>
                <div class="header-actions">
                    <div class="user-menu" onclick="toggleUserMenu()">
                        <i class="fas fa-user-circle"></i>
                        <span><?php echo htmlspecialchars($usuarioInfo['nombre']); ?></span>
                        <i class="fas fa-chevron-down"></i>
                        <div class="user-dropdown" id="userDropdown">
                            <div class="user-info">
                                <strong><?php echo htmlspecialchars($usuarioInfo['nombre']); ?></strong>
                                <small><?php echo htmlspecialchars($usuarioInfo['rol']); ?></small>
                                <?php if ($usuarioInfo['sucursal']): ?>
                                    <small><?php echo htmlspecialchars($usuarioInfo['sucursal']); ?></small>
                                <?php endif; ?>
                            </div>
                            <hr>
                            <a href="perfil.php"><i class="fas fa-user"></i> Mi Perfil</a>
                            <a href="logout.php"><i class="fas fa-sign-out-alt"></i> Cerrar Sesión</a>
                        </div>
                    </div>
                </div>
            </div>
        </header>
        <div class="main-layout">
            <aside class="sidebar">
                <nav class="sidebar-nav">
                    <ul>
                        <li class="nav-item">
                            <a href="index.php"> 
                                <i class="fas fa-tachometer-alt"></i>
                                <span>Dashboard</span>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="productos.php"> 
                                <i class="fas fa-box"></i>
                                <span>Productos</span>
                            </a>
                        </li>
                        <li class="nav-item active"> <a href="clientes.php"> 
                                <i class="fas fa-users"></i>
                                <span>Clientes</span>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="proveedores.php"> 
                                <i class="fas fa-truck"></i>
                                <span>Proveedores</span>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="ventas.php"> 
                                <i class="fas fa-shopping-cart"></i>
                                <span>Ventas</span>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="compras.php"> 
                                <i class="fas fa-shopping-bag"></i>
                                <span>Compras</span>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="stock.php"> 
                                <i class="fas fa-warehouse"></i>
                                <span>Stock</span>
                            </a>
                        </li>
                        <?php if ($usuarioInfo['rol'] === 'Administrador'): ?>
                        <li class="nav-item">
                            <a href="usuarios.php"> 
                                <i class="fas fa-user-cog"></i>
                                <span>Usuarios</span>
                            </a>
                        </li>
                        <?php endif; ?>
                        <li class="nav-item">
                            <a href="reportes.php"> 
                                <i class="fas fa-chart-bar"></i>
                                <span>Reportes</span>
                            </a>
                        </li>
                    </ul>
                </nav>
            </aside>
            <main class="main-content">
                <section id="gestion-clientes" class="content-section">
                    <div class="section-header">
                        <h1><i class="fas fa-users"></i> Gestión de Clientes</h1>
                        <button class="btn btn-success btn-new-product" onclick="toggleForm()">
                            <i class="fas fa-plus"></i> <?php echo $form_visible ? 'Ocultar Formulario' : 'Agregar Cliente'; ?>
                        </button>
                    </div>
                    
                    <?php if ($mensaje): 
                        $clase_alerta = strpos($mensaje, 'Error') === false ? 'alert-success' : 'alert-error';
                    ?>
                        <div class="alert <?php echo $clase_alerta; ?>">
                            <?php echo htmlspecialchars($mensaje); ?>
                        </div>
                    <?php endif; ?>

                    <div class="form-container" id="productForm" style="display: <?php echo $form_visible ? 'block' : 'none'; ?>;">
                        <h3><?php echo $accion; ?> Cliente</h3>
                        <form method="POST" action="clientes.php">
                            
                            <input type="hidden" name="ClienteID" value="<?php echo htmlspecialchars($cliente['ClienteID'] ?? ''); ?>">

                            <div class="form-grid">
                                
                                <div class="form-group">
                                    <label for="TipoIdentificacion">Tipo de Identificación <span style="color:red;">*</span></label>
                                    <select id="TipoIdentificacion" name="TipoIdentificacion" required>
                                        <?php foreach ($tipos_identificacion as $tipo): ?>
                                            <option 
                                                value="<?php echo htmlspecialchars($tipo); ?>"
                                                <?php echo ($cliente['TipoIdentificacion'] == $tipo) ? 'selected' : ''; ?>
                                            >
                                                <?php echo htmlspecialchars($tipo); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                
                                <div class="form-group">
                                    <label for="NumeroIdentificacion">Número de Identificación <span style="color:red;">*</span></label>
                                    <input type="text" id="NumeroIdentificacion" name="NumeroIdentificacion" value="<?php echo htmlspecialchars($cliente['NumeroIdentificacion']); ?>" required maxlength="50">
                                </div>

                                <div class="form-group">
                                    <label for="NombreFiscal">Nombre/Razón Social Fiscal <span style="color:red;">*</span></label>
                                    <input type="text" id="NombreFiscal" name="NombreFiscal" value="<?php echo htmlspecialchars($cliente['NombreFiscal']); ?>" required maxlength="150">
                                </div>
                                
                                <div class="form-group">
                                    <label for="NombreComercial">Nombre Comercial (Opcional)</label>
                                    <input type="text" id="NombreComercial" name="NombreComercial" value="<?php echo htmlspecialchars($cliente['NombreComercial']); ?>" maxlength="150">
                                </div>

                                <div class="form-group">
                                    <label for="Email">Email (Único)</label>
                                    <input type="email" id="Email" name="Email" maxlength="100" value="<?php echo htmlspecialchars($cliente['Email']); ?>">
                                </div>

                                <div class="form-group">
                                    <label for="Telefono">Teléfono</label>
                                    <input type="text" id="Telefono" name="Telefono" maxlength="20" value="<?php echo htmlspecialchars($cliente['Telefono']); ?>">
                                </div>

                                <div class="form-group form-full-width">
                                    <label for="Direccion">Dirección</label>
                                    <input type="text" id="Direccion" name="Direccion" maxlength="255" value="<?php echo htmlspecialchars($cliente['Direccion']); ?>">
                                </div>
                                
                                <div class="form-group">
                                    <label for="Activo">Estado</label>
                                    <div class="checkbox-group">
                                        <input type="checkbox" id="Activo" name="Activo" value="1" <?php echo ($cliente['Activo'] == 1) ? 'checked' : ''; ?>>
                                        <label for="Activo" style="font-weight: normal; margin-bottom: 0;">Cliente Activo</label>
                                    </div>
                                </div>

                            </div>
                            <div class="form-group form-full-width" style="text-align: right;">
                                <button type="submit" class="btn btn-primary">
                                    <i class="fas fa-save"></i> <?php echo ($accion == 'Nuevo') ? 'Guardar Cliente' : 'Actualizar Cliente'; ?>
                                </button>
                                <?php if ($accion == 'Editar'): ?>
                                    <a href="clientes.php" class="btn btn-secondary" style="margin-left: 10px;">
                                        <i class="fas fa-times"></i> Cancelar Edición
                                    </a>
                                <?php endif; ?>
                            </div>

                        </form>
                    </div>
                    <hr style="margin: 30px 0; border-top: 1px solid #ddd;">
                    
                    <h3>Listado de Clientes (<?php echo count($clientes); ?>)</h3>
                    
                    <div style="overflow-x: auto;">
                        <?php if (empty($clientes)): ?>
                            <p>No hay clientes registrados en el sistema.</p>
                        <?php else: ?>
                            <table class="data-table">
                                <thead>
                                    <tr>
                                        <th>ID</th>
                                        <th>Identificación</th>
                                        <th>Nombre Fiscal / Comercial</th>
                                        <th>Contacto</th>
                                        <th>Estado</th>
                                        <th>Acciones</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($clientes as $cli): ?>
                                    <tr>
                                        <td><?php echo htmlspecialchars($cli['ClienteID']); ?></td>
                                        <td>
                                            <strong><?php echo htmlspecialchars($cli['NumeroIdentificacion']); ?></strong>
                                            <small>(<?php echo htmlspecialchars($cli['TipoIdentificacion']); ?>)</small>
                                        </td>
                                        <td>
                                            <strong><?php echo htmlspecialchars($cli['NombreFiscal']); ?></strong>
                                            <?php if (!empty($cli['NombreComercial'])): ?>
                                                <br><small>Comercial: <?php echo htmlspecialchars($cli['NombreComercial']); ?></small>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if ($cli['Email']): ?>
                                                <small><i class="fas fa-envelope"></i> <?php echo htmlspecialchars($cli['Email']); ?></small><br>
                                            <?php endif; ?>
                                            <?php if ($cli['Telefono']): ?>
                                                <small><i class="fas fa-phone"></i> <?php echo htmlspecialchars($cli['Telefono']); ?></small>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if ($cli['Activo']): ?>
                                                <span class="status-badge status-active">Activo</span>
                                            <?php else: ?>
                                                <span class="status-badge status-inactive">Inactivo</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <a href="clientes.php?id=<?php echo htmlspecialchars($cli['ClienteID']); ?>" class="btn btn-primary btn-action">
                                                <i class="fas fa-edit"></i> Editar
                                            </a>
                                            <a href="clientes.php?eliminar_id=<?php echo htmlspecialchars($cli['ClienteID']); ?>" 
                                               onclick="return confirm('¿Está seguro de cambiar el estado a INACTIVO para el cliente <?php echo htmlspecialchars($cli['NombreFiscal']); ?>? (Recomendado sobre la eliminación total)');" 
                                               class="btn btn-danger btn-action">
                                                <i class="fas fa-ban"></i> Inactivar
                                            </a>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        <?php endif; ?>
                    </div>
                </section>
            </main>
        </div>
    </div>
    <script>
        function toggleUserMenu() {
            const dropdown = document.getElementById('userDropdown');
            dropdown.style.display = dropdown.style.display === 'block' ? 'none' : 'block';
        }
        
        function toggleForm() {
            const form = document.getElementById('productForm');
            const button = document.querySelector('.btn-new-product');
            const isVisible = form.style.display === 'block';

            if (isVisible) {
                form.style.display = 'none';
                button.innerHTML = '<i class="fas fa-plus"></i> Agregar Cliente';
            } else {
                form.style.display = 'block';
                button.innerHTML = '<i class="fas fa-times"></i> Ocultar Formulario';
            }
        }
        
        // Cierra el menú de usuario si se hace clic fuera
        window.onclick = function(event) {
            if (!event.target.closest('.user-menu')) {
                const dropdowns = document.getElementsByClassName("user-dropdown");
                for (let i = 0; i < dropdowns.length; i++) {
                    const openDropdown = dropdowns[i];
                    if (openDropdown.style.display === 'block') {
                        openDropdown.style.display = 'none';
                    }
                }
            }
        }
    </script>
</body>
</html>