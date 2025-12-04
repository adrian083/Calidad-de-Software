<?php
require_once 'conexion/conexion.php';
verificarSesion();

$error = '';
$success = '';

// Obtener datos del usuario actual
$stmt = $pdo->prepare("SELECT u.*, r.Nombre as RolNombre, s.Nombre as SucursalNombre 
                      FROM Usuarios u 
                      LEFT JOIN Roles r ON u.RolID = r.RolID 
                      LEFT JOIN Sucursales s ON u.SucursalID = s.SucursalID 
                      WHERE u.UsuarioID = ?");
$stmt->execute([$_SESSION['usuario_id']]);
$usuario = $stmt->fetch();

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $nombre_completo = limpiarDatos($_POST['nombre_completo']);
    $email = limpiarDatos($_POST['email']);
    $telefono = limpiarDatos($_POST['telefono']);
    $password_actual = $_POST['password_actual'];
    $nueva_password = $_POST['nueva_password'];
    $confirmar_password = $_POST['confirmar_password'];
    
    if (empty($nombre_completo) || empty($email)) {
        $error = 'El nombre completo y email son obligatorios';
    } else {
        try {
            // Verificar si el email ya existe en otro usuario
            $stmt = $pdo->prepare("SELECT UsuarioID FROM Usuarios WHERE Email = ? AND UsuarioID != ?");
            $stmt->execute([$email, $_SESSION['usuario_id']]);
            
            if ($stmt->fetch()) {
                $error = 'El email ya está en uso por otro usuario';
            } else {
                // Si se quiere cambiar la contraseña
                if (!empty($nueva_password)) {
                    if (empty($password_actual)) {
                        $error = 'Debe ingresar su contraseña actual';
                    } elseif (!verificarPassword($password_actual, $usuario['ClaveHash'])) {
                        $error = 'La contraseña actual es incorrecta';
                    } elseif ($nueva_password !== $confirmar_password) {
                        $error = 'Las nuevas contraseñas no coinciden';
                    } elseif (strlen($nueva_password) < 6) {
                        $error = 'La nueva contraseña debe tener al menos 6 caracteres';
                    } else {
                        // Actualizar con nueva contraseña
                        $password_hash = hashPassword($nueva_password);
                        $stmt = $pdo->prepare("UPDATE Usuarios SET NombreCompleto = ?, Email = ?, Telefono = ?, ClaveHash = ? WHERE UsuarioID = ?");
                        $stmt->execute([$nombre_completo, $email, $telefono, $password_hash, $_SESSION['usuario_id']]);
                        $success = 'Perfil y contraseña actualizados correctamente';
                    }
                } else {
                    // Actualizar sin cambiar contraseña
                    $stmt = $pdo->prepare("UPDATE Usuarios SET NombreCompleto = ?, Email = ?, Telefono = ? WHERE UsuarioID = ?");
                    $stmt->execute([$nombre_completo, $email, $telefono, $_SESSION['usuario_id']]);
                    $success = 'Perfil actualizado correctamente';
                }
                
                // Actualizar datos en sesión
                if (empty($error)) {
                    $_SESSION['nombre_completo'] = $nombre_completo;
                    $_SESSION['email'] = $email;
                    
                    // Recargar datos del usuario
                    $stmt = $pdo->prepare("SELECT u.*, r.Nombre as RolNombre, s.Nombre as SucursalNombre 
                                          FROM Usuarios u 
                                          LEFT JOIN Roles r ON u.RolID = r.RolID 
                                          LEFT JOIN Sucursales s ON u.SucursalID = s.SucursalID 
                                          WHERE u.UsuarioID = ?");
                    $stmt->execute([$_SESSION['usuario_id']]);
                    $usuario = $stmt->fetch();
                }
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
    <title>Mi Perfil - Sistema Papelería</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <link rel="stylesheet" href="css/style.css">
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
                            <a href="perfil.php">
                                <i class="fas fa-user"></i>
                                <span>Mi Perfil</span>
                            </a>
                        </li>
                    </ul>
                </nav>
            </aside>

            <main class="main-content">
                <section class="content-section active">
                    <div class="section-header">
                        <h1>Mi Perfil</h1>
                        <p>Gestiona tu información personal</p>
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

                    <div class="profile-container">
                        <div class="profile-info">
                            <div class="profile-avatar">
                                <i class="fas fa-user-circle"></i>
                            </div>
                            <div class="profile-details">
                                <h3><?php echo htmlspecialchars($usuario['NombreCompleto']); ?></h3>
                                <p><strong>Usuario:</strong> <?php echo htmlspecialchars($usuario['NombreUsuario']); ?></p>
                                <p><strong>Rol:</strong> <?php echo htmlspecialchars($usuario['RolNombre'] ?? 'Sin rol'); ?></p>
                                <p><strong>Sucursal:</strong> <?php echo htmlspecialchars($usuario['SucursalNombre'] ?? 'Sin sucursal'); ?></p>
                                <p><strong>Fecha de registro:</strong> <?php echo date('d/m/Y', strtotime($usuario['FechaCreacion'])); ?></p>
                            </div>
                        </div>

                        <form method="POST" class="profile-form">
                            <h3>Información Personal</h3>
                            
                            <div class="form-group">
                                <label for="nombre_completo">Nombre Completo *</label>
                                <input type="text" id="nombre_completo" name="nombre_completo" required 
                                       value="<?php echo htmlspecialchars($usuario['NombreCompleto']); ?>">
                            </div>

                            <div class="form-row">
                                <div class="form-group">
                                    <label for="email">Email *</label>
                                    <input type="email" id="email" name="email" required 
                                           value="<?php echo htmlspecialchars($usuario['Email']); ?>">
                                </div>
                                
                                <div class="form-group">
                                    <label for="telefono">Teléfono</label>
                                    <input type="tel" id="telefono" name="telefono" 
                                           value="<?php echo htmlspecialchars($usuario['Telefono'] ?? ''); ?>">
                                </div>
                            </div>

                            <h3>Cambiar Contraseña</h3>
                            <p class="form-note">Deje estos campos vacíos si no desea cambiar su contraseña</p>

                            <div class="form-group">
                                <label for="password_actual">Contraseña Actual</label>
                                <input type="password" id="password_actual" name="password_actual">
                            </div>

                            <div class="form-row">
                                <div class="form-group">
                                    <label for="nueva_password">Nueva Contraseña</label>
                                    <input type="password" id="nueva_password" name="nueva_password">
                                </div>
                                
                                <div class="form-group">
                                    <label for="confirmar_password">Confirmar Nueva Contraseña</label>
                                    <input type="password" id="confirmar_password" name="confirmar_password">
                                </div>
                            </div>

                            <div class="form-actions">
                                <a href="index.php" class="btn btn-secondary">Cancelar</a>
                                <button type="submit" class="btn btn-primary">
                                    <i class="fas fa-save"></i> Guardar Cambios
                                </button>
                            </div>
                        </form>
                    </div>
                </section>
            </main>
        </div>
    </div>

    <style>
        .alert {
            padding: 12px 16px;
            border-radius: 8px;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            gap: 8px;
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

        .profile-container {
            max-width: 800px;
        }

        .profile-info {
            background: white;
            padding: 30px;
            border-radius: 12px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            margin-bottom: 30px;
            display: flex;
            align-items: center;
            gap: 30px;
        }

        .profile-avatar i {
            font-size: 80px;
            color: #667eea;
        }

        .profile-details h3 {
            margin: 0 0 15px 0;
            color: #333;
            font-size: 24px;
        }

        .profile-details p {
            margin: 8px 0;
            color: #666;
        }

        .profile-form {
            background: white;
            padding: 30px;
            border-radius: 12px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }

        .profile-form h3 {
            margin: 0 0 20px 0;
            color: #333;
            border-bottom: 2px solid #f0f0f0;
            padding-bottom: 10px;
        }

        .form-note {
            color: #666;
            font-size: 14px;
            margin-bottom: 20px;
            font-style: italic;
        }

        .form-actions {
            display: flex;
            gap: 15px;
            justify-content: flex-end;
            margin-top: 30px;
            padding-top: 20px;
            border-top: 1px solid #f0f0f0;
        }

        .user-menu {
            position: relative;
            cursor: pointer;
        }

        .user-dropdown {
            position: absolute;
            top: 100%;
            right: 0;
            background: white;
            border-radius: 8px;
            box-shadow: 0 4px 20px rgba(0,0,0,0.1);
            padding: 10px 0;
            min-width: 180px;
            display: none;
            z-index: 1000;
        }

        .user-menu:hover .user-dropdown {
            display: block;
        }

        .user-dropdown a {
            display: block;
            padding: 10px 20px;
            color: #333;
            text-decoration: none;
            transition: background-color 0.2s;
        }

        .user-dropdown a:hover {
            background-color: #f8f9fa;
        }

        .user-dropdown i {
            margin-right: 8px;
            width: 16px;
        }
    </style>

    <script src="js/scrip.js"></script>
</body>
</html>