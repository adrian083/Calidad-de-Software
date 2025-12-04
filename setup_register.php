<?php
require_once 'conexion/conexion.php';

echo "<h2>Configuración del Sistema de Registro</h2>";

try {
    // Crear roles por defecto si no existen
    $roles = [
        'Administrador' => 'Acceso completo al sistema',
        'Gerente' => 'Gestión de inventario y reportes',
        'Vendedor' => 'Registro de ventas y clientes',
        'Cajero' => 'Operaciones de caja',
        'Usuario' => 'Acceso básico al sistema'
    ];

    foreach ($roles as $nombre => $descripcion) {
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM Roles WHERE Nombre = ?");
        $stmt->execute([$nombre]);
        
        if ($stmt->fetchColumn() == 0) {
            $stmt = $pdo->prepare("INSERT INTO Roles (Nombre) VALUES (?)");
            $stmt->execute([$nombre]);
            echo "<p>✓ Rol '$nombre' creado</p>";
        } else {
            echo "<p>• Rol '$nombre' ya existe</p>";
        }
    }

    // Crear sucursal por defecto si no existe
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM Sucursales");
    $stmt->execute();
    
    if ($stmt->fetchColumn() == 0) {
        $stmt = $pdo->prepare("INSERT INTO Sucursales (Nombre, Direccion, Telefono, Email) VALUES (?, ?, ?, ?)");
        $stmt->execute([
            'Sucursal Principal',
            'Dirección Principal',
            '123-456-7890',
            'principal@papeleria.com'
        ]);
        echo "<p>✓ Sucursal principal creada</p>";
    } else {
        echo "<p>• Sucursales ya configuradas</p>";
    }

    // Verificar tabla de logs (opcional)
    try {
        $stmt = $pdo->prepare("CREATE TABLE IF NOT EXISTS Logs (
            LogID INT PRIMARY KEY AUTO_INCREMENT,
            Accion VARCHAR(50) NOT NULL,
            Tabla VARCHAR(50) NOT NULL,
            RegistroID INT,
            UsuarioID INT,
            FechaHora DATETIME DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (UsuarioID) REFERENCES Usuarios(UsuarioID)
        ) ENGINE=InnoDB");
        $stmt->execute();
        echo "<p>✓ Tabla de logs verificada</p>";
    } catch (Exception $e) {
        echo "<p>• Tabla de logs: " . $e->getMessage() . "</p>";
    }

    echo "<h3>✅ Configuración completada</h3>";
    echo "<p><a href='register.php'>Ir al formulario de registro</a></p>";
    echo "<p><a href='register_enhanced.php'>Ir al formulario de registro mejorado</a></p>";
    echo "<p><a href='login.php'>Ir al login</a></p>";

} catch (Exception $e) {
    echo "<p style='color: red;'>Error: " . $e->getMessage() . "</p>";
}
?>