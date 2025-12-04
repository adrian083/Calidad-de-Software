<?php
session_start();
require_once 'conexion/conexion.php';

$error = '';
$success = '';

// Si ya está logueado, redirigir al dashboard
if (isset($_SESSION['usuario_id'])) {
    header('Location: index.php');
    exit();
}

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $usuario = limpiarDatos($_POST['usuario']);
    $email = limpiarDatos($_POST['email']);
    $nombre_completo = limpiarDatos($_POST['nombre_completo']);
    $telefono = limpiarDatos($_POST['telefono']);
    $direccion = limpiarDatos($_POST['direccion']);
    $password = $_POST['password'];
    $confirm_password = $_POST['confirm_password'];
    
    // Validaciones
    if (empty($usuario) || empty($email) || empty($nombre_completo) || empty($password) || empty($direccion)) {
        $error = 'Por favor complete todos los campos obligatorios';
    } elseif ($password !== $confirm_password) {
        $error = 'Las contraseñas no coinciden';
    } elseif (strlen($password) < 6) {
        $error = 'La contraseña debe tener al menos 6 caracteres';
    } else {
        try {
            // Verificar si el usuario ya existe
            $stmt = $pdo->prepare("SELECT UsuarioID FROM Usuarios WHERE NombreUsuario = ? OR Email = ?");
            $stmt->execute([$usuario, $email]);
            
            if ($stmt->fetch()) {
                $error = 'El usuario o email ya existe';
            } else {
                // Obtener rol por defecto (asumiendo que existe un rol "Usuario")
                $stmt = $pdo->prepare("SELECT RolID FROM Roles WHERE Nombre = 'Usuario' LIMIT 1");
                $stmt->execute();
                $rol = $stmt->fetch();
                
                if (!$rol) {
                    // Crear rol por defecto si no existe
                    $stmt = $pdo->prepare("INSERT INTO Roles (Nombre) VALUES ('Usuario')");
                    $stmt->execute();
                    $rol_id = $pdo->lastInsertId();
                } else {
                    $rol_id = $rol['RolID'];
                }
                
                // Crear el usuario con dirección
                $password_hash = hashPassword($password);
                
                // Primero verificar si la tabla Usuarios tiene el campo Direccion
                try {
                    $stmt = $pdo->prepare("INSERT INTO Usuarios (NombreUsuario, ClaveHash, NombreCompleto, Email, Telefono, Direccion, RolID, Activo) 
                                         VALUES (?, ?, ?, ?, ?, ?, ?, 1)");
                    $stmt->execute([$usuario, $password_hash, $nombre_completo, $email, $telefono, $direccion, $rol_id]);
                } catch(PDOException $e) {
                    // Si falla, intentar sin el campo Direccion (por compatibilidad)
                    $stmt = $pdo->prepare("INSERT INTO Usuarios (NombreUsuario, ClaveHash, NombreCompleto, Email, Telefono, RolID, Activo) 
                                         VALUES (?, ?, ?, ?, ?, ?, 1)");
                    $stmt->execute([$usuario, $password_hash, $nombre_completo, $email, $telefono, $rol_id]);
                    
                    // Crear un registro de cliente con la dirección
                    $usuario_id = $pdo->lastInsertId();
                    try {
                        $stmt = $pdo->prepare("INSERT INTO Clientes (TipoIdentificacion, NumeroIdentificacion, NombreFiscal, Direccion, Telefono, Email, Activo) 
                                             VALUES (?, ?, ?, ?, ?, ?, 1)");
                        $stmt->execute(['CC', $usuario_id, $nombre_completo, $direccion, $telefono, $email]);
                    } catch(PDOException $e) {
                        // Si también falla, continuar sin crear el cliente
                    }
                }
                
                $success = 'Usuario registrado exitosamente. Puede iniciar sesión.';
            }
        } catch(PDOException $e) {
            $error = 'Error en el sistema. Intente nuevamente.';
        }
    }
}
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Registro - Sistema Papelería</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <link rel="stylesheet" href="css/style.css">
    <style>
        .login-container {
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            padding: 20px;
        }
        
        .login-card {
            background: white;
            padding: 40px;
            border-radius: 15px;
            box-shadow: 0 15px 35px rgba(0,0,0,0.1);
            width: 100%;
            max-width: 600px;
        }
        
        .login-header {
            text-align: center;
            margin-bottom: 30px;
        }
        
        .login-header h1 {
            color: #333;
            margin-bottom: 10px;
        }
        
        .login-header p {
            color: #666;
            margin: 0;
        }
        
        .form-group {
            margin-bottom: 20px;
        }
        
        .form-row {
            display: flex;
            gap: 15px;
        }
        
        .form-row .form-group {
            flex: 1;
        }
        
        .form-group label {
            display: block;
            margin-bottom: 8px;
            color: #333;
            font-weight: 500;
        }
        
        .form-group input,
        .form-group textarea {
            width: 100%;
            padding: 12px;
            border: 2px solid #e1e5e9;
            border-radius: 8px;
            font-size: 16px;
            transition: border-color 0.3s;
            box-sizing: border-box;
            font-family: inherit;
        }
        
        .form-group textarea {
            resize: vertical;
            min-height: 80px;
        }
        
        .form-group input:focus,
        .form-group textarea:focus {
            outline: none;
            border-color: #667eea;
        }
        
        .btn-login {
            width: 100%;
            padding: 12px;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border: none;
            border-radius: 8px;
            font-size: 16px;
            font-weight: 600;
            cursor: pointer;
            transition: transform 0.2s;
        }
        
        .btn-login:hover {
            transform: translateY(-2px);
        }
        
        .alert {
            padding: 12px;
            border-radius: 8px;
            margin-bottom: 20px;
        }
        
        .alert-error {
            background: #fee;
            color: #c33;
            border: 1px solid #fcc;
        }
        
        .alert-success {
            background: #efe;
            color: #363;
            border: 1px solid #cfc;
        }
        
        .login-links {
            text-align: center;
            margin-top: 20px;
        }
        
        .login-links a {
            color: #667eea;
            text-decoration: none;
        }
        
        .login-links a:hover {
            text-decoration: underline;
        }

        @media (max-width: 768px) {
            .form-row {
                flex-direction: column;
                gap: 0;
            }
            
            .login-card {
                padding: 30px 20px;
            }
        }
    </style>
</head>
<body>
    <div class="login-container">
        <div class="login-card">
            <div class="login-header">
                <i class="fas fa-user-plus" style="font-size: 48px; color: #667eea; margin-bottom: 15px;"></i>
                <h1>Crear Cuenta</h1>
                <p>Complete el formulario para registrarse</p>
            </div>
            
            <?php if ($error): ?>
                <div class="alert alert-error">
                    <i class="fas fa-exclamation-circle"></i> <?php echo $error; ?>
                </div>
            <?php endif; ?>
            
            <?php if ($success): ?>
                <div class="alert alert-success">
                    <i class="fas fa-check-circle"></i> <?php echo $success; ?>
                </div>
            <?php endif; ?>
            
            <form method="POST">
                <div class="form-group">
                    <label for="nombre_completo">Nombre Completo *</label>
                    <input type="text" id="nombre_completo" name="nombre_completo" required 
                           value="<?php echo isset($_POST['nombre_completo']) ? htmlspecialchars($_POST['nombre_completo']) : ''; ?>"
                           placeholder="Ingrese su nombre completo">
                </div>
                
                <div class="form-row">
                    <div class="form-group">
                        <label for="usuario">Usuario *</label>
                        <input type="text" id="usuario" name="usuario" required 
                               value="<?php echo isset($_POST['usuario']) ? htmlspecialchars($_POST['usuario']) : ''; ?>"
                               placeholder="Nombre de usuario">
                    </div>
                    
                    <div class="form-group">
                        <label for="email">Email *</label>
                        <input type="email" id="email" name="email" required 
                               value="<?php echo isset($_POST['email']) ? htmlspecialchars($_POST['email']) : ''; ?>"
                               placeholder="correo@ejemplo.com">
                    </div>
                </div>
                
                <div class="form-group">
                    <label for="direccion">Dirección *</label>
                    <textarea id="direccion" name="direccion" required 
                              placeholder="Ingrese su dirección completa (calle, número, ciudad, código postal)"><?php echo isset($_POST['direccion']) ? htmlspecialchars($_POST['direccion']) : ''; ?></textarea>
                </div>
                
                <div class="form-group">
                    <label for="telefono">Teléfono</label>
                    <input type="tel" id="telefono" name="telefono" 
                           value="<?php echo isset($_POST['telefono']) ? htmlspecialchars($_POST['telefono']) : ''; ?>"
                           placeholder="Número de teléfono">
                </div>
                
                <div class="form-row">
                    <div class="form-group">
                        <label for="password">Contraseña *</label>
                        <input type="password" id="password" name="password" required
                               placeholder="Mínimo 6 caracteres">
                    </div>
                    
                    <div class="form-group">
                        <label for="confirm_password">Confirmar Contraseña *</label>
                        <input type="password" id="confirm_password" name="confirm_password" required
                               placeholder="Confirme su contraseña">
                    </div>
                </div>
                
                <button type="submit" class="btn-login">
                    <i class="fas fa-user-plus"></i> Registrarse
                </button>
            </form>
            
            <div class="login-links">
                <a href="login.php">¿Ya tienes cuenta? Inicia sesión aquí</a>
            </div>
        </div>
    </div>

    <script>
        // Validación de coincidencia de contraseñas en tiempo real
        document.getElementById('confirm_password').addEventListener('input', function() {
            const password = document.getElementById('password').value;
            const confirmPassword = this.value;
            
            if (confirmPassword && password !== confirmPassword) {
                this.setCustomValidity('Las contraseñas no coinciden');
                this.style.borderColor = '#ef4444';
            } else {
                this.setCustomValidity('');
                this.style.borderColor = '#e1e5e9';
            }
        });

        // Validación de longitud de contraseña
        document.getElementById('password').addEventListener('input', function() {
            const password = this.value;
            
            if (password.length > 0 && password.length < 6) {
                this.setCustomValidity('La contraseña debe tener al menos 6 caracteres');
                this.style.borderColor = '#ef4444';
            } else {
                this.setCustomValidity('');
                this.style.borderColor = '#e1e5e9';
            }
            
            // Revalidar confirmación de contraseña
            const confirmPassword = document.getElementById('confirm_password');
            if (confirmPassword.value) {
                confirmPassword.dispatchEvent(new Event('input'));
            }
        });
    </script>
</body>
</html>