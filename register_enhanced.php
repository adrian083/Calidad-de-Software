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
    $password = $_POST['password'];
    $confirm_password = $_POST['confirm_password'];
    $sucursal_id = isset($_POST['sucursal_id']) ? (int)$_POST['sucursal_id'] : null;
    
    // Validaciones mejoradas
    if (empty($usuario) || empty($email) || empty($nombre_completo) || empty($password)) {
        $error = 'Por favor complete todos los campos obligatorios';
    } elseif (!validarEmail($email)) {
        $error = 'Por favor ingrese un email válido';
    } elseif (strlen($usuario) < 3) {
        $error = 'El nombre de usuario debe tener al menos 3 caracteres';
    } elseif ($password !== $confirm_password) {
        $error = 'Las contraseñas no coinciden';
    } elseif (strlen($password) < 6) {
        $error = 'La contraseña debe tener al menos 6 caracteres';
    } elseif (!preg_match('/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d)/', $password)) {
        $error = 'La contraseña debe contener al menos una mayúscula, una minúscula y un número';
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
                
                // Crear el usuario
                $password_hash = hashPassword($password);
                $stmt = $pdo->prepare("INSERT INTO Usuarios (NombreUsuario, ClaveHash, NombreCompleto, Email, Telefono, RolID, SucursalID, Activo) 
                                     VALUES (?, ?, ?, ?, ?, ?, ?, 1)");
                $stmt->execute([$usuario, $password_hash, $nombre_completo, $email, $telefono, $rol_id, $sucursal_id]);
                
                // Registrar log de registro
                $nuevo_usuario_id = $pdo->lastInsertId();
                registrarLog('REGISTRO', 'Usuarios', $nuevo_usuario_id, $nuevo_usuario_id);
                
                $success = 'Usuario registrado exitosamente. Puede iniciar sesión.';
                
                // Opcional: Auto-login después del registro
                // $_SESSION['usuario_id'] = $nuevo_usuario_id;
                // header('Location: index.php');
                // exit();
            }
        } catch(PDOException $e) {
            $error = 'Error en el sistema. Intente nuevamente.';
            error_log("Error en registro: " . $e->getMessage());
        }
    }
}

// Obtener sucursales para el select
try {
    $stmt = $pdo->prepare("SELECT SucursalID, Nombre FROM Sucursales ORDER BY Nombre");
    $stmt->execute();
    $sucursales = $stmt->fetchAll();
} catch(PDOException $e) {
    $sucursales = [];
}
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Registro - Sistema Papelería</title>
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

        .register-container {
            background: white;
            border-radius: 20px;
            box-shadow: 0 20px 40px rgba(0,0,0,0.1);
            overflow: hidden;
            width: 100%;
            max-width: 1000px;
            min-height: 600px;
            display: flex;
        }

        .register-left {
            flex: 1;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            padding: 60px 40px;
            display: flex;
            flex-direction: column;
            justify-content: center;
            align-items: center;
            color: white;
            text-align: center;
        }

        .register-left h1 {
            font-size: 2.5rem;
            margin-bottom: 20px;
            font-weight: 700;
        }

        .register-left p {
            font-size: 1.1rem;
            opacity: 0.9;
            line-height: 1.6;
        }

        .register-icon {
            font-size: 4rem;
            margin-bottom: 30px;
            opacity: 0.8;
        }

        .register-right {
            flex: 1.2;
            padding: 40px;
            overflow-y: auto;
            max-height: 600px;
        }

        .register-form h2 {
            font-size: 2rem;
            margin-bottom: 10px;
            color: #333;
            font-weight: 600;
        }

        .register-form p {
            color: #666;
            margin-bottom: 30px;
        }

        .form-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 20px;
            margin-bottom: 20px;
        }

        .form-group {
            margin-bottom: 20px;
        }

        .form-group label {
            display: block;
            margin-bottom: 8px;
            font-weight: 500;
            color: #333;
        }

        .form-input {
            width: 100%;
            padding: 12px 16px;
            border: 2px solid #e1e5e9;
            border-radius: 10px;
            font-size: 16px;
            transition: all 0.3s ease;
            background: #f8f9fa;
        }

        .form-input:focus {
            outline: none;
            border-color: #667eea;
            background: white;
            box-shadow: 0 0 0 3px rgba(102, 126, 234, 0.1);
        }

        .form-input-icon {
            position: relative;
        }

        .form-input-icon i {
            position: absolute;
            left: 15px;
            top: 50%;
            transform: translateY(-50%);
            color: #666;
        }

        .form-input-icon input {
            padding-left: 45px;
        }

        .password-strength {
            margin-top: 8px;
            font-size: 12px;
        }

        .strength-weak { color: #ef4444; }
        .strength-medium { color: #f59e0b; }
        .strength-strong { color: #10b981; }

        .btn-register {
            width: 100%;
            padding: 15px;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border: none;
            border-radius: 10px;
            font-size: 16px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            margin-top: 20px;
        }

        .btn-register:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 20px rgba(102, 126, 234, 0.3);
        }

        .btn-register:disabled {
            opacity: 0.6;
            cursor: not-allowed;
            transform: none;
        }

        .alert {
            padding: 15px;
            border-radius: 10px;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .alert-error {
            background: #fee;
            color: #c33;
            border-left: 4px solid #c33;
        }

        .alert-success {
            background: #efe;
            color: #363;
            border-left: 4px solid #363;
        }

        .login-link {
            text-align: center;
            margin-top: 20px;
            padding-top: 20px;
            border-top: 1px solid #e1e5e9;
        }

        .login-link a {
            color: #667eea;
            text-decoration: none;
            font-weight: 500;
        }

        .login-link a:hover {
            text-decoration: underline;
        }

        .loading {
            display: none;
            align-items: center;
            gap: 10px;
        }

        .loading.show {
            display: flex;
        }

        .spinner {
            width: 20px;
            height: 20px;
            border: 2px solid #ffffff40;
            border-top: 2px solid #ffffff;
            border-radius: 50%;
            animation: spin 1s linear infinite;
        }

        @keyframes spin {
            0% { transform: rotate(0deg); }
            100% { transform: rotate(360deg); }
        }

        @media (max-width: 768px) {
            .register-container {
                flex-direction: column;
                margin: 10px;
                max-width: none;
            }

            .register-left {
                padding: 30px 20px;
            }

            .register-right {
                padding: 30px 20px;
                max-height: none;
            }

            .form-row {
                grid-template-columns: 1fr;
                gap: 0;
            }

            .register-left h1 {
                font-size: 2rem;
            }
        }
    </style>
</head>
<body>
    <div class="register-container">
        <div class="register-left">
            <div class="register-icon">
                <i class="fas fa-user-plus"></i>
            </div>
            <h1>Únete a Nosotros</h1>
            <p>Crea tu cuenta y comienza a gestionar tu papelería de manera profesional y eficiente.</p>
        </div>
        
        <div class="register-right">
            <form class="register-form" method="POST" id="registerForm">
                <h2>Crear Cuenta</h2>
                <p>Complete todos los campos para registrarse</p>
                
                <?php if ($error): ?>
                    <div class="alert alert-error">
                        <i class="fas fa-exclamation-triangle"></i>
                        <?php echo $error; ?>
                    </div>
                <?php endif; ?>
                
                <?php if ($success): ?>
                    <div class="alert alert-success">
                        <i class="fas fa-check-circle"></i>
                        <?php echo $success; ?>
                    </div>
                <?php endif; ?>
                
                <div class="form-group">
                    <label for="nombre_completo">Nombre Completo *</label>
                    <div class="form-input-icon">
                        <i class="fas fa-user"></i>
                        <input type="text" id="nombre_completo" name="nombre_completo" class="form-input" required 
                               value="<?php echo isset($_POST['nombre_completo']) ? htmlspecialchars($_POST['nombre_completo']) : ''; ?>"
                               placeholder="Ingrese su nombre completo">
                    </div>
                </div>
                
                <div class="form-row">
                    <div class="form-group">
                        <label for="usuario">Usuario *</label>
                        <div class="form-input-icon">
                            <i class="fas fa-at"></i>
                            <input type="text" id="usuario" name="usuario" class="form-input" required 
                                   value="<?php echo isset($_POST['usuario']) ? htmlspecialchars($_POST['usuario']) : ''; ?>"
                                   placeholder="Nombre de usuario" minlength="3">
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label for="email">Email *</label>
                        <div class="form-input-icon">
                            <i class="fas fa-envelope"></i>
                            <input type="email" id="email" name="email" class="form-input" required 
                                   value="<?php echo isset($_POST['email']) ? htmlspecialchars($_POST['email']) : ''; ?>"
                                   placeholder="correo@ejemplo.com">
                        </div>
                    </div>
                </div>
                
                <div class="form-row">
                    <div class="form-group">
                        <label for="telefono">Teléfono</label>
                        <div class="form-input-icon">
                            <i class="fas fa-phone"></i>
                            <input type="tel" id="telefono" name="telefono" class="form-input"
                                   value="<?php echo isset($_POST['telefono']) ? htmlspecialchars($_POST['telefono']) : ''; ?>"
                                   placeholder="Número de teléfono">
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label for="sucursal_id">Sucursal</label>
                        <div class="form-input-icon">
                            <i class="fas fa-building"></i>
                            <select id="sucursal_id" name="sucursal_id" class="form-input" style="padding-left: 45px;">
                                <option value="">Seleccionar sucursal</option>
                                <?php foreach ($sucursales as $sucursal): ?>
                                    <option value="<?php echo $sucursal['SucursalID']; ?>" 
                                            <?php echo (isset($_POST['sucursal_id']) && $_POST['sucursal_id'] == $sucursal['SucursalID']) ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($sucursal['Nombre']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                </div>
                
                <div class="form-row">
                    <div class="form-group">
                        <label for="password">Contraseña *</label>
                        <div class="form-input-icon">
                            <i class="fas fa-lock"></i>
                            <input type="password" id="password" name="password" class="form-input" required
                                   placeholder="Contraseña segura" minlength="6">
                        </div>
                        <div id="passwordStrength" class="password-strength"></div>
                    </div>
                    
                    <div class="form-group">
                        <label for="confirm_password">Confirmar Contraseña *</label>
                        <div class="form-input-icon">
                            <i class="fas fa-lock"></i>
                            <input type="password" id="confirm_password" name="confirm_password" class="form-input" required
                                   placeholder="Confirme su contraseña">
                        </div>
                        <div id="passwordMatch" class="password-strength"></div>
                    </div>
                </div>
                
                <button type="submit" class="btn-register" id="registerBtn">
                    <span class="btn-text">
                        <i class="fas fa-user-plus"></i> Crear Cuenta
                    </span>
                    <div class="loading">
                        <div class="spinner"></div>
                        <span>Creando cuenta...</span>
                    </div>
                </button>
            </form>
            
            <div class="login-link">
                <a href="login.php">
                    <i class="fas fa-sign-in-alt"></i> ¿Ya tienes cuenta? Inicia sesión aquí
                </a>
            </div>
        </div>
    </div>

    <script>
        // Validación de fortaleza de contraseña
        document.getElementById('password').addEventListener('input', function() {
            const password = this.value;
            const strengthDiv = document.getElementById('passwordStrength');
            
            if (password.length === 0) {
                strengthDiv.textContent = '';
                return;
            }
            
            let strength = 0;
            let feedback = [];
            
            if (password.length >= 6) strength++;
            else feedback.push('al menos 6 caracteres');
            
            if (/[a-z]/.test(password)) strength++;
            else feedback.push('una minúscula');
            
            if (/[A-Z]/.test(password)) strength++;
            else feedback.push('una mayúscula');
            
            if (/\d/.test(password)) strength++;
            else feedback.push('un número');
            
            if (/[^a-zA-Z\d]/.test(password)) strength++;
            
            if (strength < 2) {
                strengthDiv.textContent = 'Débil - Falta: ' + feedback.join(', ');
                strengthDiv.className = 'password-strength strength-weak';
            } else if (strength < 4) {
                strengthDiv.textContent = 'Media - Falta: ' + feedback.join(', ');
                strengthDiv.className = 'password-strength strength-medium';
            } else {
                strengthDiv.textContent = 'Fuerte ✓';
                strengthDiv.className = 'password-strength strength-strong';
            }
        });

        // Validación de coincidencia de contraseñas
        document.getElementById('confirm_password').addEventListener('input', function() {
            const password = document.getElementById('password').value;
            const confirmPassword = this.value;
            const matchDiv = document.getElementById('passwordMatch');
            
            if (confirmPassword.length === 0) {
                matchDiv.textContent = '';
                return;
            }
            
            if (password === confirmPassword) {
                matchDiv.textContent = 'Las contraseñas coinciden ✓';
                matchDiv.className = 'password-strength strength-strong';
            } else {
                matchDiv.textContent = 'Las contraseñas no coinciden';
                matchDiv.className = 'password-strength strength-weak';
            }
        });

        // Loading state en el formulario
        document.getElementById('registerForm').addEventListener('submit', function(e) {
            const btn = document.getElementById('registerBtn');
            const btnText = btn.querySelector('.btn-text');
            const loading = btn.querySelector('.loading');
            
            btnText.style.display = 'none';
            loading.classList.add('show');
            btn.disabled = true;
        });

        // Validación en tiempo real del nombre de usuario
        document.getElementById('usuario').addEventListener('input', function() {
            const usuario = this.value;
            if (usuario.length > 0 && usuario.length < 3) {
                this.setCustomValidity('El usuario debe tener al menos 3 caracteres');
            } else {
                this.setCustomValidity('');
            }
        });
    </script>
</body>
</html>