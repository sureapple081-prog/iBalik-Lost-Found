<?php
require_once '../config/database.php';
session_start();

$error = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $username = sanitize($_POST['username']);
    $password = $_POST['password'];
    
    if (empty($username) || empty($password)) {
        $error = "Username and password are required!";
    } else {
        $query = "SELECT id, username, password, role, status FROM users WHERE username='$username'";
        $result = $conn->query($query);
        
        if ($result->num_rows === 1) {
            $user = $result->fetch_assoc();
            
            if ($user['status'] !== 'active') {
                $error = "Your account has been deactivated!";
            } elseif (password_verify($password, $user['password'])) {
                // Login successful
                $_SESSION['user_id'] = $user['id'];
                $_SESSION['username'] = $user['username'];
                $_SESSION['user_role'] = $user['role'];
                
                logActivity($user['id'], 'User Login', null, "Logged in successfully");
                
                // Redirect to appropriate dashboard
                $redirect = isset($_GET['redirect']) ? $_GET['redirect'] : '';
                if ($user['role'] === 'admin') {
                    header("Location: " . ($redirect ?: '../pages/admin_dashboard.php'));
                } else {
                    header("Location: " . ($redirect ?: '../pages/user_dashboard.php'));
                }
                exit();
            } else {
                $error = "Invalid password!";
            }
        } else {
            $error = "Username not found!";
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - iBaLikPH Lost and Found</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Inter', sans-serif;
            background: linear-gradient(135deg, #0f172a 0%, #1a2847 100%);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            color: #cbd5e1;
        }

        .login-container {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 0;
            width: 90%;
            max-width: 1000px;
            background: #1a2847;
            border-radius: 16px;
            overflow: hidden;
            box-shadow: 0 20px 60px rgba(0, 0, 0, 0.4);
            border: 1px solid #334155;
        }

        .login-left {
            padding: 60px;
            display: flex;
            flex-direction: column;
            justify-content: center;
        }

        .login-right {
            background: linear-gradient(135deg, #0ea5e9 0%, #14b8a6 100%);
            padding: 60px;
            display: flex;
            flex-direction: column;
            justify-content: center;
            align-items: center;
            color: white;
            text-align: center;
        }

        .login-right h2 {
            font-size: 36px;
            font-weight: 800;
            margin-bottom: 20px;
        }

        .login-right p {
            font-size: 16px;
            opacity: 0.9;
            line-height: 1.6;
            margin-bottom: 30px;
        }

        .login-right-icon {
            font-size: 100px;
            margin-bottom: 30px;
            opacity: 0.8;
        }

        .login-header h2 {
            font-size: 32px;
            font-weight: 800;
            margin-bottom: 10px;
            color: #ffffff;
        }

        .login-header p {
            font-size: 14px;
            color: #94a3b8;
            margin-bottom: 40px;
        }

        .form-group {
            margin-bottom: 24px;
        }

        .form-label {
            display: block;
            font-weight: 600;
            margin-bottom: 10px;
            font-size: 14px;
            color: #e0e1dd;
        }

        /* Input wrapper for centered icon */
        .input-icon-wrapper {
            position: relative;
            width: 100%;
        }

        .input-icon-wrapper i {
            position: absolute;
            left: 16px;
            top: 50%;
            transform: translateY(-50%);
            color: #0ea5e9;
            font-size: 16px;
            z-index: 1;
            pointer-events: none;
        }

        .form-control {
            width: 100%;
            padding: 14px 16px;
            padding-left: 45px;
            background: #0f172a;
            border: 1.5px solid #334155;
            border-radius: 8px;
            color: #e0e1dd;
            font-size: 14px;
            transition: all 0.3s ease;
            font-family: inherit;
        }

        .form-control::placeholder {
            color: #64748b;
        }

        .form-control:focus {
            outline: none;
            border-color: #0ea5e9;
            background: #1a2847;
            box-shadow: 0 0 0 3px rgba(14, 165, 233, 0.1);
            color: #e0e1dd;
        }

        .btn-login {
            width: 100%;
            padding: 14px;
            background: linear-gradient(135deg, #0ea5e9, #14b8a6);
            border: none;
            border-radius: 8px;
            color: white;
            font-weight: 700;
            font-size: 16px;
            cursor: pointer;
            transition: all 0.3s ease;
            margin-top: 10px;
        }

        .btn-login:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 30px rgba(14, 165, 233, 0.4);
        }

        .login-footer {
            text-align: center;
            margin-top: 24px;
            font-size: 14px;
            color: #94a3b8;
        }

        .login-footer a {
            color: #0ea5e9;
            text-decoration: none;
            font-weight: 600;
            transition: all 0.3s ease;
        }

        .login-footer a:hover {
            color: #14b8a6;
        }

        .alert {
            padding: 16px;
            background: rgba(239, 68, 68, 0.1);
            border-left: 4px solid #ef4444;
            border-radius: 8px;
            color: #fca5a5;
            margin-bottom: 20px;
            font-size: 14px;
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .alert i {
            font-size: 18px;
            color: #ef4444;
        }

        @media (max-width: 768px) {
            .login-container {
                grid-template-columns: 1fr;
                width: 95%;
            }

            .login-left, .login-right {
                padding: 40px;
            }

            .login-right {
                display: none;
            }
        }
    </style>
</head>
<body>
    <div class="login-container">
        <!-- Left Section -->
        <div class="login-left">
            <div class="login-header">
                <h2>Welcome <span style="background: linear-gradient(135deg, #0ea5e9, #14b8a6); -webkit-background-clip: text; -webkit-text-fill-color: transparent; background-clip: text;"></span></h2>
                <p>Login to access your dashboard and manage your items</p>
            </div>

            <?php if ($error): ?>
                <div class="alert">
                    <i class="fas fa-exclamation-circle"></i>
                    <span><?php echo $error; ?></span>
                </div>
            <?php endif; ?>

            <form method="POST">
                <div class="form-group">
                    <label for="username" class="form-label">Username</label>
                    <div class="input-icon-wrapper">
                        <i class="fas fa-user"></i>
                        <input type="text" class="form-control" id="username" name="username" placeholder="Enter your username" required autofocus>
                    </div>
                </div>

                <div class="form-group">
                    <label for="password" class="form-label">Password</label>
                    <div class="input-icon-wrapper">
                        <i class="fas fa-lock"></i>
                        <input type="password" class="form-control" id="password" name="password" placeholder="Enter your password" required>
                    </div>
                </div>

                <button type="submit" class="btn-login">
                    <i class="fas fa-sign-in-alt" style="margin-right: 8px;"></i>Login
                </button>

                <div class="login-footer">
                    <p style="margin-bottom: 0;">Don't have an account? <a href="register.php">Create one here</a></p>
                </div>
            </form>
        </div>

        <!-- Right Section -->
        <div class="login-right">
            <div class="login-right-icon">
                <i class="fas fa-lock"></i>
            </div>
            <h2>Secure Access</h2>
            <p>Your account is protected with enterprise-grade security. Login to your dashboard and manage your lost and found items.</p>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>