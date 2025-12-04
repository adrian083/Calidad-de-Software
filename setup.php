<?php
require_once 'conexion/conexion.php';

// Función para crear las tablas de la base de datos
function crearTablas() {
    global $pdo;
    
    try {
        // Leer el archivo SQL
        $sqlFile = 'BD.sql';
        if (!file_exists($sqlFile)) {
            throw new Exception("Archivo BD.sql no encontrado");
        }
        
        $sql = file_get_contents($sqlFile);
        
        // Ejecutar cada sentencia SQL
        $statements = explode(';', $sql);
        
        foreach ($statements as $statement) {
            $statement = trim($statement);
            if (!empty($statement)) {
                $pdo->exec($statement);
            }
        }
        
        return true;
    } catch (Exception $e) {
        throw new Exception("Error creando tablas: " . $e->getMessage());
    }
}

// Función para insertar datos iniciales
function insertarDatosIniciales() {
    global $pdo;
    
    try {
        // Insertar roles
        $roles = [
            ['Administrador'],
            ['Vendedor'],
            ['Cajero']
        ];
        
        $stmt = $pdo->prepare("INSERT INTO Roles (Nombre) VALUES (?) ON DUPLICATE KEY UPDATE Nombre=VALUES(Nombre)");
        foreach ($roles as $rol) {
            $stmt->execute($rol);
        }
        
        // Insertar sucursal principal
        $stmt = $pdo->prepare("INSERT INTO Sucursales (Nombre, Direccion, Telefono, Email) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE Nombre=VALUES(Nombre)");
        $stmt->execute(['Principal', 'Calle Principal #123', '555-0000', 'info@papeleria.com']);
        
        // Insertar categorías
        $categorias = [
            ['Papelería', 'Artículos de papelería en general'],
            ['Oficina', 'Artículos para oficina'],
            ['Escolar', 'Artículos escolares'],
            ['Arte', 'Materiales de arte y manualidades']
        ];
        
        $stmt = $pdo->prepare("INSERT INTO Categorias (Nombre, Descripcion) VALUES (?, ?) ON DUPLICATE KEY UPDATE Nombre=VALUES(Nombre)");
        foreach ($categorias as $categoria) {
            $stmt->execute($categoria);
        }
        
        // Insertar unidades de medida
        $unidades = [
            ['Unidad', 'Und'],
            ['Paquete', 'Pqt'],
            ['Caja', 'Cja'],
            ['Resma', 'Rsm'],
            ['Docena', 'Doc']
        ];
        
        $stmt = $pdo->prepare("INSERT INTO UnidadesDeMedida (Nombre, Abreviatura) VALUES (?, ?) ON DUPLICATE KEY UPDATE Nombre=VALUES(Nombre)");
        foreach ($unidades as $unidad) {
            $stmt->execute($unidad);
        }
        
        // Insertar impuestos
        $impuestos = [
            ['IVA 19%', 19.00],
            ['IVA 5%', 5.00],
            ['Exento', 0.00]
        ];
        
        $stmt = $pdo->prepare("INSERT INTO Impuestos (Nombre, Porcentaje) VALUES (?, ?) ON DUPLICATE KEY UPDATE Nombre=VALUES(Nombre)");
        foreach ($impuestos as $impuesto) {
            $stmt->execute($impuesto);
        }
        
        // Insertar métodos de pago
        $metodosPago = [
            ['Efectivo', 0],
            ['Tarjeta Débito', 1],
            ['Tarjeta Crédito', 1],
            ['Transferencia', 1],
            ['Nequi', 1],
            ['Daviplata', 1]
        ];
        
        $stmt = $pdo->prepare("INSERT INTO MetodosPago (Nombre, RequiereConfirmacion) VALUES (?, ?) ON DUPLICATE KEY UPDATE Nombre=VALUES(Nombre)");
        foreach ($metodosPago as $metodo) {
            $stmt->execute($metodo);
        }
        
        // Insertar usuarios por defecto
        $usuarios = [
            ['admin', 'admin123', 'Administrador del Sistema', 'admin@papeleria.com', '555-0001', 1, 1],
            ['vendedor', 'vendedor123', 'Vendedor Principal', 'vendedor@papeleria.com', '555-0002', 2, 1],
            ['cajero', 'cajero123', 'Cajero Principal', 'cajero@papeleria.com', '555-0003', 3, 1]
        ];
        
        $stmt = $pdo->prepare("INSERT INTO Usuarios (NombreUsuario, ClaveHash, NombreCompleto, Email, Telefono, RolID, SucursalID) VALUES (?, ?, ?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE NombreUsuario=VALUES(NombreUsuario)");
        foreach ($usuarios as $usuario) {
            $usuario[1] = hashPassword($usuario[1]); // Hash de la contraseña
            $stmt->execute($usuario);
        }
        
        // Insertar productos de ejemplo
        $productos = [
            ['SKU001', 'Cuaderno Universitario', 'Cuaderno de 100 hojas rayado', 2500, 4000, 1, 1],
            ['SKU002', 'Bolígrafo Azul', 'Bolígrafo de tinta azul', 300, 750, 2, 1],
            ['SKU003', 'Lápiz #2', 'Lápiz de grafito #2', 500, 1000, 3, 1],
            ['SKU004', 'Borrador Blanco', 'Borrador de nata blanco', 400, 800, 3, 1],
            ['SKU005', 'Papel Bond A4', 'Resma de papel bond A4', 12000, 18000, 2, 4]
        ];
        
        $stmt = $pdo->prepare("INSERT INTO Productos (CodigoSKU, Nombre, Descripcion, PrecioCompra, PrecioVenta, CategoriaID, UnidadMedidaID) VALUES (?, ?, ?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE CodigoSKU=VALUES(CodigoSKU)");
        foreach ($productos as $producto) {
            $stmt->execute($producto);
        }
        
        // Insertar stock inicial
        $stockInicial = [
            [1, 1, 150, 20],
            [2, 1, 500, 50],
            [3, 1, 200, 30],
            [4, 1, 100, 15],
            [5, 1, 50, 10]
        ];
        
        $stmt = $pdo->prepare("INSERT INTO Stock (ProductoID, SucursalID, Cantidad, StockMinimo) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE Cantidad=VALUES(Cantidad)");
        foreach ($stockInicial as $stock) {
            $stmt->execute($stock);
        }
        
        // Crear tabla de logs si no existe
        $pdo->exec("CREATE TABLE IF NOT EXISTS Logs (
            LogID INT PRIMARY KEY AUTO_INCREMENT,
            Accion VARCHAR(50) NOT NULL,
            Tabla VARCHAR(50) NOT NULL,
            RegistroID INT,
            UsuarioID INT,
            FechaHora DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (UsuarioID) REFERENCES Usuarios(UsuarioID)
        ) ENGINE=InnoDB");
        
        return true;
    } catch (Exception $e) {
        throw new Exception("Error insertando datos iniciales: " . $e->getMessage());
    }
}

// Procesar la instalación
$mensaje = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        // Crear tablas
        crearTablas();
        
        // Insertar datos iniciales
        insertarDatosIniciales();
        
        $mensaje = 'Sistema instalado correctamente. Puede proceder a hacer login.';
    } catch (Exception $e) {
        $error = $e->getMessage();
    }
}
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Instalación - Sistema de Gestión Papelería</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Inter', sans-serif;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
        }

        .setup-container {
            background: white;
            border-radius: 20px;
            box-shadow: 0 20px 40px rgba(0,0,0,0.1);
            padding: 40px;
            width: 100%;
            max-width: 600px;
            text-align: center;
        }

        .setup-icon {
            font-size: 4rem;
            color: #667eea;
            margin-bottom: 20px;
        }

        h1 {
            font-size: 2rem;
            margin-bottom: 10px;
            color: #333;
        }

        p {
            color: #666;
            margin-bottom: 30px;
            line-height: 1.6;
        }

        .btn {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border: none;
            padding: 15px 30px;
            border-radius: 10px;
            font-size: 16px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            text-decoration: none;
            display: inline-block;
        }

        .btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 20px rgba(102, 126, 234, 0.3);
        }

        .success-message {
            background: #d4edda;
            color: #155724;
            padding: 15px;
            border-radius: 10px;
            margin-bottom: 20px;
            border-left: 4px solid #28a745;
        }

        .error-message {
            background: #f8d7da;
            color: #721c24;
            padding: 15px;
            border-radius: 10px;
            margin-bottom: 20px;
            border-left: 4px solid #dc3545;
        }

        .credentials-info {
            background: #f0f8ff;
            border: 1px solid #b3d9ff;
            border-radius: 10px;
            padding: 20px;
            margin-top: 20px;
            text-align: left;
        }

        .credentials-info h3 {
            color: #0066cc;
            margin-bottom: 15px;
        }

        .cred-item {
            margin-bottom: 10px;
            font-family: monospace;
            background: #fff;
            padding: 8px;
            border-radius: 5px;
            border: 1px solid #ddd;
        }
    </style>
</head>
<body>
    <div class="setup-container">
        <div class="setup-icon">
            <i class="fas fa-cog"></i>
        </div>
        
        <h1>Instalación del Sistema</h1>
        <p>Configure la base de datos y los datos iniciales para comenzar a usar el sistema de gestión de papelería.</p>
        
        <?php if ($mensaje): ?>
            <div class="success-message">
                <i class="fas fa-check-circle"></i>
                <?php echo $mensaje; ?>
            </div>
            
            <div class="credentials-info">
                <h3><i class="fas fa-key"></i> Credenciales de Acceso</h3>
                <div class="cred-item">
                    <strong>Administrador:</strong> admin / admin123
                </div>
                <div class="cred-item">
                    <strong>Vendedor:</strong> vendedor / vendedor123
                </div>
                <div class="cred-item">
                    <strong>Cajero:</strong> cajero / cajero123
                </div>
            </div>
            
            <a href="login.php" class="btn">
                <i class="fas fa-sign-in-alt"></i> Ir al Login
            </a>
        <?php elseif ($error): ?>
            <div class="error-message">
                <i class="fas fa-exclamation-triangle"></i>
                <?php echo $error; ?>
            </div>
            
            <form method="POST">
                <button type="submit" class="btn">
                    <i class="fas fa-redo"></i> Reintentar Instalación
                </button>
            </form>
        <?php else: ?>
            <form method="POST">
                <button type="submit" class="btn">
                    <i class="fas fa-play"></i> Iniciar Instalación
                </button>
            </form>
        <?php endif; ?>
    </div>
</body>
</html>