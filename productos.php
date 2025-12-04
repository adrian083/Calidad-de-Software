<?php
// Aseguramos que la sesión se inicie primero y solo una vez
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

// 1. Incluir archivo de conexión y funciones
// NOTA: Verifica que la ruta 'conexion/conexion.php' sea correcta
require_once 'conexion/conexion.php'; 

// 2. VERIFICACIÓN DE SESIÓN (Descomenta la siguiente línea si quieres forzar el login)
// verificarSesion(); 

// 3. INICIALIZACIÓN DE VARIABLES DE USUARIO
// (Hemos reescrito esta sección para eliminar posibles caracteres ocultos)
$usuarioInfo = [
    // Usamos isset() para el ID, que es un poco más compatible y seguro.
    'id' => (isset($_SESSION['usuario_id']) && is_numeric($_SESSION['usuario_id'])) ? $_SESSION['usuario_id'] : 1,
    'nombre' => $_SESSION['usuario_nombre'] ?? 'Admin',
    'rol' => $_SESSION['usuario_rol'] ?? 'Administrador',
    'sucursal' => $_SESSION['usuario_sucursal'] ?? 'Central'
];

// ---------------------------------------------------
// 2. INICIALIZACIÓN DE VARIABLES Y CARGA DE DATOS BASE
// ---------------------------------------------------
$producto = [
    'ProductoID' => null,
    'CodigoSKU' => '',
    'Nombre' => '',
    'Descripcion' => '',
    'PrecioCompra' => '',
    'PrecioVenta' => '',
    'CategoriaID' => '',
    'UnidadMedidaID' => '',
    'ProveedorPrincipalID' => '',
    'Activo' => 1
];
$accion = 'Nuevo';
$mensaje = '';
$productos = [];
$form_visible = false; // Controla si el formulario de agregar/editar debe mostrarse

try {
    // Cargar datos de referencia para SELECTs
    $categorias = ejecutarConsulta("SELECT CategoriaID, Nombre FROM Categorias ORDER BY Nombre")->fetchAll();
    $unidades = ejecutarConsulta("SELECT UnidadMedidaID, Nombre, Abreviatura FROM UnidadesDeMedida ORDER BY Nombre")->fetchAll();
    $proveedores = ejecutarConsulta("SELECT ProveedorID, RazonSocial FROM Proveedores WHERE Activo = 1 ORDER BY RazonSocial")->fetchAll();
    
    // Cargar LISTADO de productos
    $sql_productos = "SELECT p.*, c.Nombre AS Categoria, u.Abreviatura AS Unidad, pr.RazonSocial AS Proveedor 
                      FROM Productos p
                      JOIN Categorias c ON p.CategoriaID = c.CategoriaID
                      JOIN UnidadesDeMedida u ON p.UnidadMedidaID = u.UnidadMedidaID
                      LEFT JOIN Proveedores pr ON p.ProveedorPrincipalID = pr.ProveedorID
                      ORDER BY p.Nombre";
    $productos = ejecutarConsulta($sql_productos)->fetchAll();

} catch (Exception $e) {
    $mensaje = "Error al cargar datos: " . $e->getMessage();
    error_log($mensaje);
}


// ---------------------------------------------------
// 3. LÓGICA CRUD - ELIMINAR
// ---------------------------------------------------
if (isset($_GET['eliminar_id']) && is_numeric($_GET['eliminar_id'])) {
    $id_a_eliminar = limpiarDatos($_GET['eliminar_id']);
    try {
        iniciarTransaccion();
        // NOTA: Se recomienda usar 'Activo = 0' en lugar de DELETE si hay dependencias (ventas, stock).
        // Aquí se usa DELETE para simplicidad, pero podría fallar por FOREIGN KEY.
        ejecutarConsulta("DELETE FROM Productos WHERE ProductoID = ?", [$id_a_eliminar]);
        registrarLog('DELETE', 'Productos', $id_a_eliminar, $usuarioInfo['id']);
        confirmarTransaccion();
        header("Location: productos.php?msg=" . urlencode("Producto con ID: $id_a_eliminar eliminado exitosamente."));
        exit();
    } catch (Exception $e) {
        revertirTransaccion();
        $mensaje = "Error al eliminar el producto: Asegúrese de que no tenga stock o registros de venta asociados. " . $e->getMessage();
    }
}


// ---------------------------------------------------
// 4. LÓGICA CRUD - CARGAR PARA EDICIÓN (GET)
// ---------------------------------------------------
if (isset($_GET['id']) && is_numeric($_GET['id'])) {
    $productoID = limpiarDatos($_GET['id']);
    try {
        $sql = "SELECT * FROM Productos WHERE ProductoID = ?";
        $stmt = ejecutarConsulta($sql, [$productoID]);
        $producto_data = $stmt->fetch();
        
        if ($producto_data) {
            $producto = $producto_data;
            $accion = 'Editar';
            $form_visible = true;
        } else {
            $mensaje = "Error: Producto no encontrado.";
        }
    } catch (Exception $e) {
        $mensaje = "Error al cargar el producto: " . $e->getMessage();
    }
}

// Mostrar mensaje de éxito si viene de una redirección
if (isset($_GET['msg'])) {
    $mensaje = limpiarDatos($_GET['msg']);
}

// ---------------------------------------------------
// 5. LÓGICA CRUD - GUARDAR/ACTUALIZAR (POST) - VERSIÓN DEBUG
// ---------------------------------------------------

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $form_visible = true; // Mantener formulario abierto para ver el error
    try {
        // Limpiar y obtener datos del POST
        $productoID = limpiarDatos($_POST['ProductoID'] ?? null);
        $codigoSKU = limpiarDatos($_POST['CodigoSKU']);
        $nombre = limpiarDatos($_POST['Nombre']);
        $descripcion = limpiarDatos($_POST['Descripcion']);
        $precioCompra = limpiarDatos($_POST['PrecioCompra']);
        $precioVenta = limpiarDatos($_POST['PrecioVenta']);
        $categoriaID = limpiarDatos($_POST['CategoriaID']);
        $unidadMedidaID = limpiarDatos($_POST['UnidadMedidaID']);
        $proveedorID = !empty($_POST['ProveedorPrincipalID']) ? limpiarDatos($_POST['ProveedorPrincipalID']) : null;
        $activo = isset($_POST['Activo']) ? 1 : 0;
        
        // VALIDACIÓN
        if (empty($codigoSKU) || empty($nombre) || !is_numeric($precioCompra) || !is_numeric($precioVenta) || empty($categoriaID) || empty($unidadMedidaID)) {
             throw new Exception("ERROR DE VALIDACIÓN: Por favor, complete todos los campos requeridos y asegure que los precios sean numéricos.");
        }
        
        $usuario_id = $usuarioInfo['id'];

        if ($productoID) {
             // Lógica de UPDATE (si no está insertando, probablemente esto no se ejecuta)
             $sql = "UPDATE Productos SET 
                        CodigoSKU = ?, Nombre = ?, Descripcion = ?, PrecioCompra = ?, PrecioVenta = ?, 
                        CategoriaID = ?, UnidadMedidaID = ?, ProveedorPrincipalID = ?, Activo = ?
                     WHERE ProductoID = ?";
             $parametros = [
                 $codigoSKU, $nombre, $descripcion, $precioCompra, $precioVenta, 
                 $categoriaID, $unidadMedidaID, $proveedorID, $activo, $productoID
             ];
             ejecutarConsulta($sql, $parametros);
             confirmarTransaccion();
             header("Location: " . $_SERVER['PHP_SELF'] . "?id=" . $productoID . "&msg=" . urlencode("Producto actualizado exitosamente."));
             exit();

        } else {
             // Lógica de INSERT (Aquí está el foco del problema)
             $sql = "INSERT INTO Productos 
                         (CodigoSKU, Nombre, Descripcion, PrecioCompra, PrecioVenta, CategoriaID, UnidadMedidaID, ProveedorPrincipalID, Activo)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)";

             $parametros = [
                 $codigoSKU, $nombre, $descripcion, $precioCompra, $precioVenta, 
                 $categoriaID, $unidadMedidaID, $proveedorID, $activo
             ];

             // --- INICIO DEBUG ---
             $mensaje_debug = "DEBUG: Intentando INSERTAR Producto. SQL: " . $sql . "<br>";
             $mensaje_debug .= "DEBUG: Parámetros: " . print_r($parametros, true) . "<br>";
             // Muestra el mensaje de debug y detiene la ejecución.
             // Descomenta la siguiente línea para VER la consulta en pantalla ANTES de ejecutarla
             // die("<pre>" . $mensaje_debug . "</pre>");
             // --- FIN DEBUG ---

             // Iniciar la transacción justo antes de la ejecución real
             iniciarTransaccion(); 
             ejecutarConsulta($sql, $parametros);
             $nuevo_id = obtenerUltimoId(); // Esta función debe devolver el ID insertado
             registrarLog('INSERT', 'Productos', $nuevo_id, $usuario_id);
             $mensaje = "Nuevo producto registrado exitosamente con ID: " . $nuevo_id;

             confirmarTransaccion();
             
             // Redirigir después de la inserción exitosa
             header("Location: " . $_SERVER['PHP_SELF'] . "?id=" . $nuevo_id . "&msg=" . urlencode($mensaje));
             exit();
        }

    } catch (Exception $e) {
        // En caso de error, aseguramos que la transacción se revierta si se inició
        if (function_exists('revertirTransaccion')) { 
            revertirTransaccion();
        }
        
        // Capturar violación de UNIQUE KEY (23000) o cualquier otro error
        if (strpos($e->getMessage(), '23000') !== false) {
             $mensaje = "Error: El Código SKU o el Nombre de Producto ya existe.";
        } else {
             // ¡ESTE ES EL MENSAJE CLAVE! Si esto aparece, te dirá por qué falla la DB.
             $mensaje = "Error al guardar el producto: " . $e->getMessage();
        }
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
    <title>Productos | Sistema de Gestión - Papelería</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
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
        
        input[type="text"], input[type="number"], textarea, select {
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
                        <li class="nav-item active">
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
                <section id="gestion-productos" class="content-section">
                    <div class="section-header">
                        <h1><i class="fas fa-box"></i> Gestión de Productos</h1>
                        <button class="btn btn-success btn-new-product" onclick="toggleForm()">
                            <i class="fas fa-plus"></i> <?php echo $form_visible ? 'Ocultar Formulario' : 'Agregar Producto'; ?>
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
                        <h3><?php echo $accion; ?> Producto</h3>
                        <form method="POST" action="productos.php">
                            
                            <input type="hidden" name="ProductoID" value="<?php echo htmlspecialchars($producto['ProductoID'] ?? ''); ?>">

                            <div class="form-grid">
                                <div class="form-group">
                                    <label for="CodigoSKU">Código **SKU** <span style="color:red;">*</span></label>
                                    <input type="text" id="CodigoSKU" name="CodigoSKU" value="<?php echo htmlspecialchars($producto['CodigoSKU']); ?>" required maxlength="50">
                                </div>

                                <div class="form-group">
                                    <label for="Nombre">Nombre del Producto <span style="color:red;">*</span></label>
                                    <input type="text" id="Nombre" name="Nombre" value="<?php echo htmlspecialchars($producto['Nombre']); ?>" required maxlength="150">
                                </div>
                                
                                <div class="form-group">
                                    <label for="PrecioCompra">Precio de Compra <span style="color:red;">*</span></label>
                                    <input type="number" id="PrecioCompra" name="PrecioCompra" step="0.01" min="0" value="<?php echo htmlspecialchars($producto['PrecioCompra']); ?>" required>
                                </div>

                                <div class="form-group">
                                    <label for="PrecioVenta">Precio de Venta <span style="color:red;">*</span></label>
                                    <input type="number" id="PrecioVenta" name="PrecioVenta" step="0.01" min="0.01" value="<?php echo htmlspecialchars($producto['PrecioVenta']); ?>" required>
                                </div>

                                <div class="form-group">
                                    <label for="CategoriaID">Categoría <span style="color:red;">*</span></label>
                                    <select id="CategoriaID" name="CategoriaID" required>
                                        <option value="">-- Seleccione --</option>
                                        <?php foreach ($categorias as $cat): ?>
                                            <option 
                                                value="<?php echo htmlspecialchars($cat['CategoriaID']); ?>"
                                                <?php echo ($producto['CategoriaID'] == $cat['CategoriaID']) ? 'selected' : ''; ?>
                                            >
                                                <?php echo htmlspecialchars($cat['Nombre']); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>

                                <div class="form-group">
                                    <label for="UnidadMedidaID">Unidad de Medida <span style="color:red;">*</span></label>
                                    <select id="UnidadMedidaID" name="UnidadMedidaID" required>
                                        <option value="">-- Seleccione --</option>
                                        <?php foreach ($unidades as $un): ?>
                                            <option 
                                                value="<?php echo htmlspecialchars($un['UnidadMedidaID']); ?>"
                                                <?php echo ($producto['UnidadMedidaID'] == $un['UnidadMedidaID']) ? 'selected' : ''; ?>
                                            >
                                                <?php echo htmlspecialchars($un['Nombre']) . ' (' . htmlspecialchars($un['Abreviatura']) . ')'; ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>

                                <div class="form-group">
                                    <label for="ProveedorPrincipalID">Proveedor Principal (Opcional)</label>
                                    <select id="ProveedorPrincipalID" name="ProveedorPrincipalID">
                                        <option value="">-- Sin Proveedor Principal --</option>
                                        <?php foreach ($proveedores as $prov): ?>
                                            <option 
                                                value="<?php echo htmlspecialchars($prov['ProveedorID']); ?>"
                                                <?php echo ($producto['ProveedorPrincipalID'] == $prov['ProveedorID']) ? 'selected' : ''; ?>
                                            >
                                                <?php echo htmlspecialchars($prov['RazonSocial']); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                
                                <div class="form-group">
                                    <label for="Activo">Estado</label>
                                    <div class="checkbox-group">
                                        <input type="checkbox" id="Activo" name="Activo" value="1" <?php echo ($producto['Activo'] == 1) ? 'checked' : ''; ?>>
                                        <label for="Activo" style="font-weight: normal; margin-bottom: 0;">Producto Activo</label>
                                    </div>
                                </div>

                                <div class="form-group form-full-width">
                                    <label for="Descripcion">Descripción (Opcional)</label>
                                    <textarea id="Descripcion" name="Descripcion" rows="3" maxlength="500"><?php echo htmlspecialchars($producto['Descripcion']); ?></textarea>
                                </div>

                            </div>
                            <div class="form-group form-full-width" style="text-align: right;">
                                <button type="submit" class="btn btn-primary">
                                    <i class="fas fa-save"></i> <?php echo ($accion == 'Nuevo') ? 'Guardar Producto' : 'Actualizar Producto'; ?>
                                </button>
                                <?php if ($accion == 'Editar'): ?>
                                    <a href="productos.php" class="btn btn-secondary" style="margin-left: 10px;">
                                        <i class="fas fa-times"></i> Cancelar Edición
                                    </a>
                                <?php endif; ?>
                            </div>

                        </form>
                    </div>
                    <hr style="margin: 30px 0; border-top: 1px solid #ddd;">
                    
                    <h3>Listado de Productos (<?php echo count($productos); ?>)</h3>
                    
                    <div style="overflow-x: auto;">
                        <?php if (empty($productos)): ?>
                            <p>No hay productos registrados en el sistema.</p>
                        <?php else: ?>
                            <table class="data-table">
                                <thead>
                                    <tr>
                                        <th>ID</th>
                                        <th>SKU / Nombre</th>
                                        <th>Categoría</th>
                                        <th>Precio Venta</th>
                                        <th>Unidad</th>
                                        <th>Estado</th>
                                        <th>Acciones</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($productos as $prod): ?>
                                    <tr>
                                        <td><?php echo htmlspecialchars($prod['ProductoID']); ?></td>
                                        <td>
                                            <strong><?php echo htmlspecialchars($prod['CodigoSKU']); ?></strong><br>
                                            <small><?php echo htmlspecialchars($prod['Nombre']); ?></small>
                                        </td>
                                        <td><?php echo htmlspecialchars($prod['Categoria']); ?></td>
                                        <td>$<?php echo number_format($prod['PrecioVenta'], 2); ?></td>
                                        <td><?php echo htmlspecialchars($prod['Unidad']); ?></td>
                                        <td>
                                            <span class="status-badge status-<?php echo $prod['Activo'] == 1 ? 'active' : 'inactive'; ?>">
                                                <?php echo $prod['Activo'] == 1 ? 'Activo' : 'Inactivo'; ?>
                                            </span>
                                        </td>
                                        <td>
                                            <a href="productos.php?id=<?php echo $prod['ProductoID']; ?>" class="btn btn-primary btn-action" title="Editar">
                                                <i class="fas fa-edit"></i>
                                            </a>
                                            <button 
                                                class="btn btn-danger btn-action" 
                                                onclick="confirmDelete(<?php echo $prod['ProductoID']; ?>, '<?php echo htmlspecialchars($prod['Nombre']); ?>')"
                                                title="Eliminar"
                                            >
                                                <i class="fas fa-trash-alt"></i>
                                            </button>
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
        // Función para alternar el menú de usuario
        function toggleUserMenu() {
            const dropdown = document.getElementById('userDropdown');
            dropdown.style.display = dropdown.style.display === 'block' ? 'none' : 'block';
        }
        
        // Cerrar dropdown al hacer clic fuera
        document.addEventListener('click', function(e) {
            if (!e.target.closest('.user-menu')) {
                const dropdown = document.getElementById('userDropdown');
                if (dropdown) {
                    dropdown.style.display = 'none';
                }
            }
        });
        
        // Función para alternar la visibilidad del formulario de agregar/editar
        const formContainer = document.getElementById('productForm');
        const toggleButton = document.querySelector('.btn-new-product');
        
        function toggleForm() {
            const isVisible = formContainer.style.display === 'block';
            if (isVisible) {
                formContainer.style.display = 'none';
                toggleButton.innerHTML = '<i class="fas fa-plus"></i> Agregar Producto';
            } else {
                formContainer.style.display = 'block';
                toggleButton.innerHTML = '<i class="fas fa-times"></i> Ocultar Formulario';
            }
        }
        
        // Asegurar que el botón muestre el texto correcto al cargar la página si el formulario está abierto (ej. en modo edición o con error)
        if (formContainer.style.display === 'block') {
             toggleButton.innerHTML = '<i class="fas fa-times"></i> Ocultar Formulario';
        }
        
        // Función de confirmación de eliminación
        function confirmDelete(id, nombre) {
            if (confirm(`¿Está seguro de que desea eliminar el producto "${nombre}" (ID: ${id})? Esta acción es irreversible y podría fallar si existen registros de Stock o Venta asociados.`)) {
                window.location.href = `productos.php?eliminar_id=${id}`;
            }
        }
    </script>
    
</body>
</html>