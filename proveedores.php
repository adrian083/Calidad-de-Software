<?php
// Aseguramos que la sesión se inicie primero y solo una vez
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

// 1. Incluir archivo de conexión y funciones
// NOTA: Verifica que la ruta 'conexion/conexion.php' sea correcta
require_once 'conexion/conexion.php'; 

// 2. VERIFICACIÓN DE SESIÓN (Descomenta si es necesario)
// verificarSesion(); 

// 3. INICIALIZACIÓN DE VARIABLES DE USUARIO
$usuarioInfo = [
    'id' => (isset($_SESSION['usuario_id']) && is_numeric($_SESSION['usuario_id'])) ? $_SESSION['usuario_id'] : 1,
    'nombre' => $_SESSION['usuario_nombre'] ?? 'Admin',
    'rol' => $_SESSION['usuario_rol'] ?? 'Administrador',
    'sucursal' => $_SESSION['usuario_sucursal'] ?? 'Central'
];

// ---------------------------------------------------
// 4. INICIALIZACIÓN DE VARIABLES Y CARGA DE DATOS BASE
// ---------------------------------------------------
$proveedor = [
    'ProveedorID' => null,
    'NIT' => '',
    'RazonSocial' => '',
    'NombreContacto' => '',
    'Direccion' => '',
    'Telefono' => '',
    'Email' => '',
    'Activo' => 1
];
$accion = 'Nuevo';
$mensaje = '';
$proveedores_list = []; // Lista de todos los proveedores
$form_visible = false; // Controla si el formulario de agregar/editar debe mostrarse

try {
    // Cargar LISTADO de proveedores
    $sql_proveedores = "SELECT * FROM Proveedores ORDER BY RazonSocial";
    $proveedores_list = ejecutarConsulta($sql_proveedores)->fetchAll();

} catch (Exception $e) {
    $mensaje = "Error al cargar datos: " . $e->getMessage();
    error_log($mensaje);
}


// ---------------------------------------------------
// 5. LÓGICA CRUD - ELIMINAR
// ---------------------------------------------------
if (isset($_GET['eliminar_id']) && is_numeric($_GET['eliminar_id'])) {
    $id_a_eliminar = limpiarDatos($_GET['eliminar_id']);
    try {
        iniciarTransaccion();
        // Se usa DELETE. Podría dar error de FK si hay Compras asociadas.
        // La alternativa segura sería: UPDATE Proveedores SET Activo = 0 WHERE ProveedorID = ?
        ejecutarConsulta("DELETE FROM Proveedores WHERE ProveedorID = ?", [$id_a_eliminar]);
        registrarLog('DELETE', 'Proveedores', $id_a_eliminar, $usuarioInfo['id']);
        confirmarTransaccion();
        header("Location: " . $_SERVER['PHP_SELF'] . "?msg=" . urlencode("Proveedor con ID: $id_a_eliminar eliminado exitosamente."));
        exit();
    } catch (Exception $e) {
        revertirTransaccion();
        $mensaje = "Error al eliminar el proveedor: Asegúrese de que no tenga compras asociadas. " . $e->getMessage();
    }
}


// ---------------------------------------------------
// 6. LÓGICA CRUD - CARGAR PARA EDICIÓN (GET)
// ---------------------------------------------------
if (isset($_GET['id']) && is_numeric($_GET['id'])) {
    $proveedorID = limpiarDatos($_GET['id']);
    try {
        $sql = "SELECT * FROM Proveedores WHERE ProveedorID = ?";
        $stmt = ejecutarConsulta($sql, [$proveedorID]);
        $proveedor_data = $stmt->fetch();
        
        if ($proveedor_data) {
            $proveedor = $proveedor_data;
            $accion = 'Editar';
            $form_visible = true;
        } else {
            $mensaje = "Error: Proveedor no encontrado.";
        }
    } catch (Exception $e) {
        $mensaje = "Error al cargar el proveedor: " . $e->getMessage();
    }
}

// Mostrar mensaje de éxito si viene de una redirección
if (isset($_GET['msg'])) {
    $mensaje = limpiarDatos($_GET['msg']);
}

// ---------------------------------------------------
// 7. LÓGICA CRUD - GUARDAR/ACTUALIZAR (POST)
// ---------------------------------------------------

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $form_visible = true; // Mantener formulario abierto para ver el error
    try {
        // Limpiar y obtener datos del POST
        $proveedorID = limpiarDatos($_POST['ProveedorID'] ?? null);
        $nit = limpiarDatos($_POST['NIT']);
        $razonSocial = limpiarDatos($_POST['RazonSocial']);
        $nombreContacto = limpiarDatos($_POST['NombreContacto']);
        $direccion = limpiarDatos($_POST['Direccion']);
        $telefono = limpiarDatos($_POST['Telefono']);
        $email = limpiarDatos($_POST['Email']);
        $activo = isset($_POST['Activo']) ? 1 : 0;
        
        // VALIDACIÓN
        if (empty($nit) || empty($razonSocial)) {
             throw new Exception("ERROR DE VALIDACIÓN: El NIT y la Razón Social son campos obligatorios.");
        }
        
        $usuario_id = $usuarioInfo['id'];

        if ($proveedorID) {
            // Lógica de UPDATE
            $sql = "UPDATE Proveedores SET 
                         NIT = ?, RazonSocial = ?, NombreContacto = ?, Direccion = ?, Telefono = ?, 
                         Email = ?, Activo = ?
                     WHERE ProveedorID = ?";
            $parametros = [
                $nit, $razonSocial, $nombreContacto, $direccion, $telefono, 
                $email, $activo, $proveedorID
            ];
            ejecutarConsulta($sql, $parametros);
            confirmarTransaccion();
            $mensaje_redireccion = "Proveedor actualizado exitosamente.";
            
        } else {
            // Lógica de INSERT
            $sql = "INSERT INTO Proveedores 
                        (NIT, RazonSocial, NombreContacto, Direccion, Telefono, Email, Activo)
                    VALUES (?, ?, ?, ?, ?, ?, ?)";

            $parametros = [
                $nit, $razonSocial, $nombreContacto, $direccion, $telefono, $email, $activo
            ];

            // Ejecución
            iniciarTransaccion(); 
            ejecutarConsulta($sql, $parametros);
            $nuevo_id = obtenerUltimoId(); // Obtiene el ID del proveedor recién insertado
            registrarLog('INSERT', 'Proveedores', $nuevo_id, $usuario_id);
            confirmarTransaccion();
            $proveedorID = $nuevo_id;
            $mensaje_redireccion = "Nuevo proveedor registrado exitosamente con ID: " . $nuevo_id;
        }
        
        // Redirigir después de la operación exitosa
        header("Location: " . $_SERVER['PHP_SELF'] . "?id=" . $proveedorID . "&msg=" . urlencode($mensaje_redireccion));
        exit();

    } catch (Exception $e) {
        // En caso de error, aseguramos que la transacción se revierta si se inició
        if (function_exists('revertirTransaccion')) { 
            revertirTransaccion();
        }
        
        // Capturar violación de UNIQUE KEY (23000) para NIT o Email
        if (strpos($e->getMessage(), '23000') !== false || strpos($e->getMessage(), 'Duplicate entry') !== false) {
             $mensaje = "Error: El **NIT** o el **Email** ingresado ya existe y debe ser único.";
        } else {
            $mensaje = "Error al guardar el proveedor: " . $e->getMessage();
        }
        
        // Cargar los datos del POST de nuevo al array $proveedor para que no se pierdan en el formulario
        $proveedor['ProveedorID'] = $proveedorID;
        $proveedor['NIT'] = $nit;
        $proveedor['RazonSocial'] = $razonSocial;
        $proveedor['NombreContacto'] = $nombreContacto;
        $proveedor['Direccion'] = $direccion;
        $proveedor['Telefono'] = $telefono;
        $proveedor['Email'] = $email;
        $proveedor['Activo'] = $activo;
        
        $form_visible = true; // Mantener formulario abierto en caso de error
    }
}
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" href="https://public-frontend-cos.metadl.com/mgx/img/favicon.png" type="image/png">
    <title>Proveedores | Sistema de Gestión - Papelería</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        /* CSS proporcionado en el código original del usuario */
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
        
        input[type="text"], input[type="number"], input[type="tel"], input[type="email"], textarea, select {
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

        /* TABLA DE PRODUCTOS */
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
                        <li class="nav-item">
                            <a href="clientes.php"> 
                                <i class="fas fa-users"></i>
                                <span>Clientes</span>
                            </a>
                        </li>
                        <li class="nav-item active"> <a href="proveedores.php"> 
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
                <section id="gestion-proveedores" class="content-section">
                    <div class="section-header">
                        <h1><i class="fas fa-truck"></i> Gestión de Proveedores</h1>
                        <button class="btn btn-success btn-new-product" onclick="toggleForm()">
                            <i class="fas fa-plus"></i> <?php echo $form_visible ? 'Ocultar Formulario' : 'Agregar Proveedor'; ?>
                        </button>
                    </div>
                    
                    <?php if ($mensaje): 
                        $clase_alerta = strpos($mensaje, 'Error') === false && strpos($mensaje, '⚠️') === false ? 'alert-success' : 'alert-error';
                    ?>
                        <div class="alert <?php echo $clase_alerta; ?>">
                            <?php echo htmlspecialchars($mensaje); ?>
                        </div>
                    <?php endif; ?>

                    <div class="form-container" id="productForm" style="display: <?php echo $form_visible ? 'block' : 'none'; ?>;">
                        <h3><?php echo $accion; ?> Proveedor</h3>
                        <form method="POST" action="proveedores.php">
                            
                            <input type="hidden" name="ProveedorID" value="<?php echo htmlspecialchars($proveedor['ProveedorID'] ?? ''); ?>">

                            <div class="form-grid">
                                
                                <div class="form-group">
                                    <label for="NIT">NIT / ID Fiscal <span style="color:red;">*</span></label>
                                    <input type="text" id="NIT" name="NIT" value="<?php echo htmlspecialchars($proveedor['NIT']); ?>" required maxlength="50">
                                </div>

                                <div class="form-group">
                                    <label for="RazonSocial">Razón Social / Nombre Legal <span style="color:red;">*</span></label>
                                    <input type="text" id="RazonSocial" name="RazonSocial" value="<?php echo htmlspecialchars($proveedor['RazonSocial']); ?>" required maxlength="150">
                                </div>
                                
                                <div class="form-group">
                                    <label for="NombreContacto">Nombre de Contacto (Opcional)</label>
                                    <input type="text" id="NombreContacto" name="NombreContacto" value="<?php echo htmlspecialchars($proveedor['NombreContacto']); ?>" maxlength="100">
                                </div>

                                <div class="form-group">
                                    <label for="Telefono">Teléfono (Opcional)</label>
                                    <input type="tel" id="Telefono" name="Telefono" value="<?php echo htmlspecialchars($proveedor['Telefono']); ?>" maxlength="20">
                                </div>
                                
                                <div class="form-group">
                                    <label for="Email">Email (Opcional - Único)</label>
                                    <input type="email" id="Email" name="Email" value="<?php echo htmlspecialchars($proveedor['Email']); ?>" maxlength="100">
                                </div>
                                
                                <div class="form-group">
                                    <label for="Activo">Estado</label>
                                    <div class="checkbox-group">
                                        <input type="checkbox" id="Activo" name="Activo" value="1" <?php echo ($proveedor['Activo'] == 1) ? 'checked' : ''; ?>>
                                        <label for="Activo" style="font-weight: normal; margin-bottom: 0;">Proveedor Activo</label>
                                    </div>
                                </div>
                                
                                <div class="form-group form-full-width">
                                    <label for="Direccion">Dirección (Opcional)</label>
                                    <input type="text" id="Direccion" name="Direccion" value="<?php echo htmlspecialchars($proveedor['Direccion']); ?>" maxlength="255">
                                </div>

                            </div>
                            <div class="form-group form-full-width" style="text-align: right;">
                                <button type="submit" class="btn btn-primary">
                                    <i class="fas fa-save"></i> <?php echo ($accion == 'Nuevo') ? 'Guardar Proveedor' : 'Actualizar Proveedor'; ?>
                                </button>
                                <?php if ($accion == 'Editar'): ?>
                                    <a href="proveedores.php" class="btn btn-secondary" style="margin-left: 10px;">
                                        <i class="fas fa-times"></i> Cancelar Edición
                                    </a>
                                <?php endif; ?>
                            </div>

                        </form>
                    </div>
                    <hr style="margin: 30px 0; border-top: 1px solid #ddd;">
                    
                    <h3>Listado de Proveedores (<?php echo count($proveedores_list); ?>)</h3>
                    
                    <div style="overflow-x: auto;">
                        <?php if (empty($proveedores_list)): ?>
                            <p>No hay proveedores registrados en el sistema.</p>
                        <?php else: ?>
                            <table class="data-table">
                                <thead>
                                    <tr>
                                        <th>ID</th>
                                        <th>NIT</th>
                                        <th>Razón Social</th>
                                        <th>Contacto</th>
                                        <th>Teléfono / Email</th>
                                        <th>Estado</th>
                                        <th>Acciones</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($proveedores_list as $prov): ?>
                                    <tr>
                                        <td><?php echo htmlspecialchars($prov['ProveedorID']); ?></td>
                                        <td><?php echo htmlspecialchars($prov['NIT']); ?></td>
                                        <td><strong><?php echo htmlspecialchars($prov['RazonSocial']); ?></strong></td>
                                        <td><?php echo htmlspecialchars($prov['NombreContacto'] ?? '-'); ?></td>
                                        <td>
                                            <?php echo htmlspecialchars($prov['Telefono'] ?? '-'); ?><br>
                                            <small><?php echo htmlspecialchars($prov['Email'] ?? '-'); ?></small>
                                        </td>
                                        <td>
                                            <?php if ($prov['Activo'] == 1): ?>
                                                <span class="status-badge status-active">Activo</span>
                                            <?php else: ?>
                                                <span class="status-badge status-inactive">Inactivo</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <a href="proveedores.php?id=<?php echo htmlspecialchars($prov['ProveedorID']); ?>" class="btn btn-primary btn-action" title="Editar">
                                                <i class="fas fa-edit"></i>
                                            </a>
                                            <a href="javascript:void(0);" onclick="confirmarEliminar('<?php echo htmlspecialchars($prov['ProveedorID']); ?>', '<?php echo htmlspecialchars($prov['RazonSocial']); ?>')" class="btn btn-danger btn-action" title="Eliminar">
                                                <i class="fas fa-trash"></i>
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
            var dropdown = document.getElementById('userDropdown');
            dropdown.style.display = dropdown.style.display === 'block' ? 'none' : 'block';
        }

        function toggleForm() {
            var form = document.getElementById('productForm');
            var button = document.querySelector('.btn-new-product');
            var isVisible = form.style.display === 'block';

            if (isVisible) {
                form.style.display = 'none';
                button.innerHTML = '<i class="fas fa-plus"></i> Agregar Proveedor';
            } else {
                form.style.display = 'block';
                button.innerHTML = '<i class="fas fa-times"></i> Ocultar Formulario';
            }
        }
        
        function confirmarEliminar(id, nombre) {
            if (confirm('¿Está seguro de que desea eliminar al proveedor "' + nombre + '" (ID: ' + id + ')? Esta acción es irreversible y fallará si tiene compras asociadas.')) {
                window.location.href = 'proveedores.php?eliminar_id=' + id;
            }
        }
        
        // Cierra el menú de usuario si se hace clic fuera de él
        window.onclick = function(event) {
            if (!event.target.matches('.user-menu, .user-menu *')) {
                var dropdowns = document.getElementsByClassName("user-dropdown");
                for (var i = 0; i < dropdowns.length; i++) {
                    var openDropdown = dropdowns[i];
                    if (openDropdown.style.display === 'block') {
                        openDropdown.style.display = 'none';
                    }
                }
            }
        }

        // Mantener el formulario visible si está en modo edición al recargar
        <?php if ($form_visible && $accion === 'Editar'): ?>
            document.addEventListener('DOMContentLoaded', function() {
                var button = document.querySelector('.btn-new-product');
                button.innerHTML = '<i class="fas fa-times"></i> Ocultar Formulario';
            });
        <?php endif; ?>

    </script>
</body>
</html>