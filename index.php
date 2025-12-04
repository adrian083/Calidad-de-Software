<?php
session_start();
// La ruta es 'conexion/conexion.php'
require_once 'conexion/conexion.php'; // Asegúrate de que esta ruta es correcta y define 'ejecutarConsulta'

// 1. Verificar si está logueado
if (!isset($_SESSION['usuario_id'])) {
    header('Location: login.php');
    exit();
}

// 2. Obtener información del usuario
$usuarioInfo = [
    'id' => $_SESSION['usuario_id'],
    'nombre' => $_SESSION['usuario_nombre'],
    'rol' => $_SESSION['usuario_rol'],
    'sucursal' => $_SESSION['usuario_sucursal'] ?? null
];

// ---------------------------------------------------
// 3. LÓGICA DE DATOS DEL DASHBOARD (Debes usar tu función ejecutarConsulta)
// ---------------------------------------------------
try {
    // ATENCIÓN: Estas llamadas deben ser reemplazadas con tus consultas SQL reales.
    // Ejemplo de consultas reales:
    $totalProductos = ejecutarConsulta("SELECT COUNT(ProductoID) FROM Productos WHERE Activo = 1")->fetchColumn() ?? 0;
    $totalClientes = ejecutarConsulta("SELECT COUNT(ClienteID) FROM Clientes WHERE Activo = 1")->fetchColumn() ?? 0;
    
    // Asumiendo que existe una columna 'FechaHora' en la tabla 'Ventas'
    $ventasHoy = ejecutarConsulta("SELECT COUNT(VentaID) FROM Ventas WHERE DATE(FechaHora) = CURDATE()")->fetchColumn() ?? 0;
    $ingresosMes = ejecutarConsulta("SELECT SUM(TotalPagado) FROM Ventas WHERE MONTH(FechaHora) = MONTH(CURDATE()) AND YEAR(FechaHora) = YEAR(CURDATE())")->fetchColumn() ?? 0.00;
    
} catch (Exception $e) {
    // Si hay un error de conexión o SQL, usar 0 y registrar el error
    error_log("Error al cargar estadísticas del dashboard: " . $e->getMessage());
    $totalProductos = 0;
    $totalClientes = 0;
    $ventasHoy = 0;
    $ingresosMes = 0.00;
}

// Formateo para la vista (moneda)
$ingresosMesFormateado = '$' . number_format($ingresosMes, 2, ',', '.');
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" href="https://public-frontend-cos.metadl.com/mgx/img/favicon.png" type="image/png">
    <title>Dashboard | Sistema de Gestión - Papelería</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    
    <style>
        :root {
            --primary-color: #007bff; /* Azul vibrante */
            --secondary-color: #6c757d;
            --success-color: #28a745; /* Verde */
            --danger-color: #dc3545; /* Rojo */
            --warning-color: #ffc107; /* Amarillo */
            --info-color: #17a2b8; /* Azul claro */
            --bg-light: #f4f7f6; /* Fondo de la página */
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

        /* LAYOUT GENERAL */
        .app-container {
            display: flex;
            flex-direction: column;
            min-height: 100vh;
            background-color: var(--bg-light);
        }

        /* HEADER (Barra superior) */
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

        /* SIDEBAR (Menú lateral) */
        .sidebar {
            width: 250px;
            background-color: #2c3e50; /* Un gris-azul más oscuro */
            color: #fff;
            padding-top: 20px;
            flex-shrink: 0;
            box-shadow: 2px 0 5px rgba(0, 0, 0, 0.1);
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
            color: #ecf0f1; /* Color de texto claro */
            text-decoration: none;
            transition: background-color 0.2s, color 0.2s;
            border-left: 3px solid transparent;
        }

        .nav-item a:hover {
            background-color: #34495e;
            color: #fff;
        }

        .nav-item i {
            margin-right: 15px;
            width: 20px;
        }

        .nav-item.active a {
            background-color: var(--primary-color);
            color: #fff;
            border-left: 3px solid var(--warning-color);
        }

        /* USER MENU */
        .user-menu {
            position: relative;
            cursor: pointer;
            padding: 8px 15px;
            border-radius: 4px;
            transition: background-color 0.2s;
            display: flex;
            align-items: center;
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
            background-color: var(--bg-light);
            border-bottom: 1px solid var(--border-color);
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
            background-color: var(--primary-color);
            color: white;
        }

        .user-dropdown hr {
            border: 0;
            height: 1px;
            background-color: var(--border-color);
            margin: 0;
        }
        
        /* DASHBOARD CONTENT */
        .content-section {
            background-color: #fff;
            padding: 25px;
            border-radius: 8px;
            box-shadow: 0 0 10px rgba(0, 0, 0, 0.05);
        }

        .section-header {
            margin-bottom: 30px;
            border-bottom: 1px solid var(--border-color);
            padding-bottom: 15px;
        }

        .section-header h1 {
            color: var(--text-dark);
            margin-bottom: 5px;
        }
        
        .section-header p {
            color: var(--secondary-color);
            font-size: 1rem;
        }

        /* DASHBOARD STATS (Tarjetas de resumen) */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 30px;
            margin-top: 20px;
        }

        .stat-card {
            background-color: #ffffff;
            border-radius: 10px;
            padding: 25px;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.08);
            display: flex;
            align-items: center;
            transition: transform 0.3s, box-shadow 0.3s;
            border-left: 5px solid var(--primary-color); /* Indicador de color */
        }

        .stat-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 6px 15px rgba(0, 0, 0, 0.15);
        }

        .stat-icon {
            font-size: 2.5rem;
            color: var(--primary-color);
            margin-right: 20px;
            width: 50px;
            height: 50px;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        
        /* Colores específicos para cada tarjeta */
        .stat-card:nth-child(2) { border-left-color: var(--success-color); }
        .stat-card:nth-child(2) .stat-icon { color: var(--success-color); }

        .stat-card:nth-child(3) { border-left-color: var(--warning-color); }
        .stat-card:nth-child(3) .stat-icon { color: var(--warning-color); }

        .stat-card:nth-child(4) { border-left-color: var(--info-color); }
        .stat-card:nth-child(4) .stat-icon { color: var(--info-color); }


        .stat-info h3 {
            margin: 0;
            font-size: 2rem;
            font-weight: 700;
            color: var(--text-dark);
        }

        .stat-info p {
            margin: 0;
            color: var(--secondary-color);
            font-size: 0.9rem;
            text-transform: uppercase;
        }

        /* GRÁFICOS Y OTROS CONTENIDOS (Espacios reservados) */
        .chart-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 30px;
            margin-top: 30px;
        }

        .chart-card {
            background-color: #fff;
            padding: 25px;
            border-radius: 8px;
            box-shadow: 0 0 10px rgba(0, 0, 0, 0.05);
            min-height: 300px; /* Altura de ejemplo para gráficos */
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
                        <li class="nav-item active"> <a href="index.php"> 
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
                <section id="dashboard" class="content-section">
                    <div class="section-header">
                        <h1><i class="fas fa-chart-line"></i> Dashboard Principal</h1>
                        <p>¡Bienvenido, <?php echo htmlspecialchars($usuarioInfo['nombre']); ?>! Resumen general de la sucursal <?php echo htmlspecialchars($usuarioInfo['sucursal'] ?? 'Central'); ?>.</p>
                    </div>
                    
                    <div class="stats-grid">
                        
                        <div class="stat-card">
                            <div class="stat-icon"><i class="fas fa-box"></i></div>
                            <div class="stat-info">
                                <h3><?php echo htmlspecialchars($totalProductos); ?></h3>
                                <p>Productos Activos</p>
                            </div>
                        </div>
                        
                        <div class="stat-card">
                            <div class="stat-icon"><i class="fas fa-users"></i></div>
                            <div class="stat-info">
                                <h3><?php echo htmlspecialchars($totalClientes); ?></h3>
                                <p>Clientes Registrados</p>
                            </div>
                        </div>
                        
                        <div class="stat-card">
                            <div class="stat-icon"><i class="fas fa-shopping-cart"></i></div>
                            <div class="stat-info">
                                <h3><?php echo htmlspecialchars($ventasHoy); ?></h3>
                                <p>Ventas Realizadas Hoy</p>
                            </div>
                        </div>
                        
                        <div class="stat-card">
                            <div class="stat-icon"><i class="fas fa-dollar-sign"></i></div>
                            <div class="stat-info">
                                <h3><?php echo htmlspecialchars($ingresosMesFormateado); ?></h3>
                                <p>Ingresos del Mes (Neto)</p>
                            </div>
                        </div>
                    </div>

                    <div class="chart-grid">
                        <div class="chart-card">
                            <h4>Ventas vs. Compras (Últimos 6 meses)</h4>
                            <p>Aquí se integrará el gráfico de líneas/barras.</p>
                        </div>
                        <div class="chart-card">
                            <h4>Productos con Bajo Stock</h4>
                            <p>Aquí se listarán los productos que requieren reposición.</p>
                        </div>
                    </div>
                    
                </section>
            </main>
        </div>
    </div>

    <div id="producto-modal" class="modal"></div>
    <div id="cliente-modal" class="modal"></div>
    <div id="proveedor-modal" class="modal"></div>

    <script>
        // Función para toggle del menú de usuario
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
    </script>
</body>
</html>