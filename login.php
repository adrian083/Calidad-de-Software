<?php
session_start();
require_once 'conexion/conexion.php';

$error = '';
$redirect_message = '';

// Verificar si viene de una redirección por falta de sesión
if (isset($_GET['redirect']) && $_GET['redirect'] == 'no_session') {
    $redirect_message = 'No has iniciado sesión. Por favor, ingresa tus credenciales para acceder al sistema.';
}

// Si ya está logueado, redirigir al dashboard
if (isset($_SESSION['usuario_id'])) {
    header('Location: index.php');
    exit();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nombreUsuario = limpiarDatos($_POST['usuario']);
    $clave = $_POST['clave'];
    
    if (empty($nombreUsuario) || empty($clave)) {
        $error = 'Por favor complete todos los campos';
    } else {
        try {
            $sql = "SELECT u.*, r.Nombre as RolNombre, s.Nombre as SucursalNombre 
                    FROM Usuarios u 
                    LEFT JOIN Roles r ON u.RolID = r.RolID 
                    LEFT JOIN Sucursales s ON u.SucursalID = s.SucursalID 
                    WHERE u.NombreUsuario = ? AND u.Activo = 1";
            
            $stmt = ejecutarConsulta($sql, [$nombreUsuario]);
            $usuario = $stmt->fetch();
            
            if ($usuario && password_verify($clave, $usuario['ClaveHash'])) {                // Login exitoso
                $_SESSION['usuario_id'] = $usuario['UsuarioID'];
                $_SESSION['usuario_nombre'] = $usuario['NombreCompleto'];
                $_SESSION['usuario_rol'] = $usuario['RolNombre'];
                $_SESSION['usuario_sucursal'] = $usuario['SucursalNombre'];
                $_SESSION['usuario_direccion'] = isset($usuario['Direccion']) ? $usuario['Direccion'] : '';
                $_SESSION['login_time'] = time();
                
                // Registrar log de login
                registrarLog('LOGIN', 'Usuarios', $usuario['UsuarioID'], $usuario['UsuarioID']);
                
                // Redirigir a la página solicitada o al dashboard
                $redirect_to = isset($_GET['return']) ? $_GET['return'] : 'index.php';
                header('Location: ' . $redirect_to);
                exit();
            } else {
                $error = 'Usuario o contraseña incorrectos';
            }
        } catch (Exception $e) {
            $error = 'Error en el sistema. Intente nuevamente.';
            error_log("Error en login: " . $e->getMessage());
        }
    }
}
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - Sistema de Gestión Papelería</title>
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
        }

        .login-container {
            background: white;
            border-radius: 20px;
            box-shadow: 0 20px 40px rgba(0,0,0,0.1);
            overflow: hidden;
            width: 100%;
            max-width: 900px;
            min-height: 500px;
            display: flex;
        }

        .login-left {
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

        .login-left h1 {
            font-size: 2.5rem;
            margin-bottom: 20px;
            font-weight: 700;
        }

        .login-left p {
            font-size: 1.1rem;
            opacity: 0.9;
            line-height: 1.6;
        }

        .login-icon {
            font-size: 4rem;
            margin-bottom: 30px;
            opacity: 0.8;
        }

        .login-right {
            flex: 1;
            padding: 60px 40px;
            display: flex;
            flex-direction: column;
            justify-content: center;
        }

        .login-form h2 {
            font-size: 2rem;
            margin-bottom: 10px;
            color: #333;
            font-weight: 600;
        }

        .login-form p {
            color: #666;
            margin-bottom: 40px;
        }

        .form-group {
            margin-bottom: 25px;
        }

        .form-group label {
            display: block;
            margin-bottom: 8px;
            font-weight: 500;
            color: #333;
        }

        .form-input {
            width: 100%;
            padding: 15px 20px;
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
            padding-left: 50px;
        }

        .btn-login {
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

        .btn-login:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 20px rgba(102, 126, 234, 0.3);
        }

        .error-message {
            background: #fee;
            color: #c33;
            padding: 15px;
            border-radius: 10px;
            margin-bottom: 20px;
            border-left: 4px solid #c33;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .redirect-message {
            background: #fff3cd;
            color: #856404;
            padding: 15px;
            border-radius: 10px;
            margin-bottom: 20px;
            border-left: 4px solid #ffc107;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .demo-credentials {
            background: #f0f8ff;
            border: 1px solid #b3d9ff;
            border-radius: 10px;
            padding: 20px;
            margin-top: 30px;
        }

        .demo-credentials h3 {
            color: #0066cc;
            margin-bottom: 15px;
            font-size: 1rem;
        }

        .demo-credentials .cred-item {
            display: flex;
            justify-content: space-between;
            margin-bottom: 8px;
            font-size: 0.9rem;
            cursor: pointer;
            padding: 5px;
            border-radius: 5px;
            transition: background-color 0.2s;
        }

        .demo-credentials .cred-item:hover {
            background-color: rgba(0, 102, 204, 0.1);
        }

        .demo-credentials .cred-item strong {
            color: #333;
        }

        .register-link {
            text-align: center;
            margin-top: 20px;
            padding-top: 20px;
            border-top: 1px solid #e1e5e9;
        }

        .register-link a {
            color: #667eea;
            text-decoration: none;
            font-weight: 500;
        }

        .register-link a:hover {
            text-decoration: underline;
        }

        @media (max-width: 768px) {
            .login-container {
                flex-direction: column;
                margin: 20px;
                max-width: none;
            }

            .login-left {
                padding: 40px 30px;
            }

            .login-right {
                padding: 40px 30px;
            }

            .login-left h1 {
                font-size: 2rem;
            }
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
    </style>
</head>
<body>
    <div class="login-container">
        <div class="login-left">
            <div class="login-icon">
                <i class="fas fa-store"></i>
            </div>
            <h1>Papelería Sistema</h1>
            <p>Sistema integral de gestión para tu negocio. Controla inventarios, ventas, compras y mucho más de manera eficiente y profesional.</p>
        </div>
        
        <div class="login-right">
            <form class="login-form" method="POST" id="loginForm">
                <h2>Iniciar Sesión</h2>
                <p>Ingresa tus credenciales para acceder al sistema</p>
                
                <?php if ($redirect_message): ?>
                    <div class="redirect-message">
                        <i class="fas fa-info-circle"></i>
                        <?php echo $redirect_message; ?>
                    </div>
                <?php endif; ?>
                
                <?php if ($error): ?>
                    <div class="error-message">
                        <i class="fas fa-exclamation-triangle"></i>
                        <?php echo $error; ?>
                    </div>
                <?php endif; ?>
                
                <div class="form-group">
                    <label for="usuario">Usuario</label>
                    <div class="form-input-icon">
                        <i class="fas fa-user"></i>
                        <input type="text" id="usuario" name="usuario" class="form-input" required 
                               value="<?php echo isset($_POST['usuario']) ? htmlspecialchars($_POST['usuario']) : ''; ?>"
                               placeholder="Ingrese su nombre de usuario">
                    </div>
                </div>
                
                <div class="form-group">
                    <label for="clave">Contraseña</label>
                    <div class="form-input-icon">
                        <i class="fas fa-lock"></i>
                        <input type="password" id="clave" name="clave" class="form-input" required
                               placeholder="Ingrese su contraseña">
                    </div>
                </div>
                
                <button type="submit" class="btn-login" id="loginBtn">
                    <span class="btn-text">Iniciar Sesión</span>
                    <div class="loading">
                        <div class="spinner"></div>
                        <span>Verificando...</span>
                    </div>
                </button>
                
                <div class="demo-credentials">
                    <h3><i class="fas fa-info-circle"></i> Credenciales de Demostración</h3>
                    <div class="cred-item">
                        <span><strong>Administrador:</strong></span>
                        <span>admin / admin123</span>
                    </div>
                    <div class="cred-item">
                        <span><strong>Vendedor:</strong></span>
                        <span>vendedor / vendedor123</span>
                    </div>
                    <div class="cred-item">
                        <span><strong>Cajero:</strong></span>
                        <span>cajero / cajero123</span>
                    </div>
                </div>
            </form>
            
            <div class="register-link">
                <a href="register.php">
                    <i class="fas fa-user-plus"></i> ¿No tienes cuenta? Regístrate aquí
                </a>
            </div>
        </div>
    </div>

    <script>
        document.getElementById('loginForm').addEventListener('submit', function(e) {
            const btn = document.getElementById('loginBtn');
            const btnText = btn.querySelector('.btn-text');
            const loading = btn.querySelector('.loading');
            
            btnText.style.display = 'none';
            loading.classList.add('show');
            btn.disabled = true;
        });

        // Auto-completar credenciales demo al hacer clic
        document.querySelectorAll('.cred-item').forEach(item => {
            item.addEventListener('click', function() {
                const text = this.textContent;
                if (text.includes('admin')) {
                    document.getElementById('usuario').value = 'admin';
                    document.getElementById('clave').value = 'admin123';
                } else if (text.includes('vendedor')) {
                    document.getElementById('usuario').value = 'vendedor';
                    document.getElementById('clave').value = 'vendedor123';
                } else if (text.includes('cajero')) {
                    document.getElementById('usuario').value = 'cajero';
                    document.getElementById('clave').value = 'cajero123';
                }
            });
        });
    </script>
</body>
</html>