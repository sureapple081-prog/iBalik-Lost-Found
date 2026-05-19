<?php
require_once '../config/database.php';
session_start();

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $username = sanitize($_POST['username']);
    $email = sanitize($_POST['email']);
    $password = $_POST['password'];
    $confirm_password = $_POST['confirm_password'];
    // Role is now forced to 'user' – no longer taken from form
    $role = 'user';
    
    // Validation
    if (empty($username) || empty($email) || empty($password)) {
        $error = "All fields are required!";
    } elseif ($password !== $confirm_password) {
        $error = "Passwords do not match!";
    } elseif (strlen($password) < 6) {
        $error = "Password must be at least 6 characters!";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = "Invalid email format!";
    } else {
        // Check if username or email already exists
        $check_query = "SELECT id FROM users WHERE username='$username' OR email='$email'";
        $result = $conn->query($check_query);
        
        if ($result->num_rows > 0) {
            $error = "Username or email already exists!";
        } else {
            // Hash password
            $hashed_password = password_hash($password, PASSWORD_BCRYPT);
            
            // Insert user (role is always 'user')
            $insert_query = "INSERT INTO users (username, email, password, role, status) 
                            VALUES ('$username', '$email', '$hashed_password', '$role', 'active')";
            
            if ($conn->query($insert_query)) {
                $success = "Account created successfully! Redirecting to login...";
                logActivity(null, 'User Registration', null, "New user account created: $username");
                
                // Redirect after 2 seconds
                header("refresh:2;url=login.php");
            } else {
                $error = "Error creating account: " . $conn->error;
            }
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sign Up - iBaLikPH Lost and Found</title>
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
            padding: 20px;
        }

        .register-container {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 0;
            width: 100%;
            max-width: 1000px;
            background: #1a2847;
            border-radius: 16px;
            overflow: hidden;
            box-shadow: 0 20px 60px rgba(0, 0, 0, 0.4);
            border: 1px solid #334155;
        }

        .register-left {
            padding: 60px;
            display: flex;
            flex-direction: column;
            justify-content: center;
            background: linear-gradient(135deg, #0ea5e9 0%, #14b8a6 100%);
            color: white;
            text-align: center;
        }

        .register-left-icon {
            font-size: 100px;
            margin-bottom: 30px;
            opacity: 0.9;
        }

        .register-left h2 {
            font-size: 36px;
            font-weight: 800;
            margin-bottom: 20px;
        }

        .register-left p {
            font-size: 16px;
            opacity: 0.95;
            line-height: 1.6;
        }

        .register-right {
            padding: 60px;
            display: flex;
            flex-direction: column;
            justify-content: center;
        }

        .register-header h2 {
            font-size: 32px;
            font-weight: 800;
            margin-bottom: 10px;
            color: #ffffff;
        }

        .register-header p {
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

        /* Input wrapper for icon + input */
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

        .btn-register {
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

        .btn-register:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 30px rgba(14, 165, 233, 0.4);
        }

        .register-footer {
            text-align: center;
            margin-top: 24px;
            font-size: 14px;
            color: #94a3b8;
        }

        .register-footer a {
            color: #0ea5e9;
            text-decoration: none;
            font-weight: 600;
            transition: all 0.3s ease;
        }

        .register-footer a:hover {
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

        .alert-success {
            background: rgba(16, 185, 129, 0.1) !important;
            border-left-color: #10b981 !important;
            color: #a7f3d0 !important;
        }

        .alert-success i {
            color: #10b981 !important;
        }

        .form-text {
            font-size: 12px;
            color: #64748b;
            margin-top: 6px;
        }

        @media (max-width: 768px) {
            .register-container {
                grid-template-columns: 1fr;
                width: 95%;
            }

            .register-left {
                display: none;
            }

            .register-right {
                padding: 40px;
            }
        }
    </style>
</head>
<body>
    <div class="register-container">
        <!-- Left Section -->
        <div class="register-left">
            <div class="register-left-icon">
                <i class="fas fa-user-plus"></i>
            </div>
            <h2>Join Our Community</h2>
            <p>Help others find their lost items and reunite valuable belongings with their rightful owners. Start your journey with iBaLikPH today.</p>
        </div>

        <!-- Right Section -->
        <div class="register-right">
            <div class="register-header">
                <h2>Create <span style="background: linear-gradient(135deg, #0ea5e9, #14b8a6); -webkit-background-clip: text; -webkit-text-fill-color: transparent; background-clip: text;">Account</span></h2>
                <p>Join iBaLikPH and start helping your community recover lost items</p>
            </div>

            <?php if ($error): ?>
                <div class="alert">
                    <i class="fas fa-exclamation-circle"></i>
                    <span><?php echo $error; ?></span>
                </div>
            <?php endif; ?>

            <?php if ($success): ?>
                <div class="alert alert-success">
                    <i class="fas fa-check-circle"></i>
                    <span><?php echo $success; ?></span>
                </div>
            <?php endif; ?>

            <form method="POST">
                <div class="form-group">
                    <label for="username" class="form-label">Username</label>
                    <div class="input-icon-wrapper">
                        <i class="fas fa-user"></i>
                        <input type="text" class="form-control" id="username" name="username" placeholder="Choose a username" required>
                    </div>
                    <small class="form-text">3-20 characters, letters and numbers only</small>
                </div>

                <div class="form-group">
                    <label for="email" class="form-label">Email Address</label>
                    <div class="input-icon-wrapper">
                        <i class="fas fa-envelope"></i>
                        <input type="email" class="form-control" id="email" name="email" placeholder="Enter your email" required>
                    </div>
                </div>

                <div class="form-group">
                    <label for="password" class="form-label">Password</label>
                    <div class="input-icon-wrapper">
                        <i class="fas fa-lock"></i>
                        <input type="password" class="form-control" id="password" name="password" placeholder="Create a strong password" required>
                    </div>
                    <small class="form-text">Minimum 6 characters</small>
                </div>

                <div class="form-group">
                    <label for="confirm_password" class="form-label">Confirm Password</label>
                    <div class="input-icon-wrapper">
                        <i class="fas fa-lock"></i>
                        <input type="password" class="form-control" id="confirm_password" name="confirm_password" placeholder="Confirm your password" required>
                    </div>
                </div>

                <button type="submit" class="btn-register">
                    <i class="fas fa-user-check" style="margin-right: 8px;"></i>Create Account
                </button>

                <div class="register-footer">
                    <p style="margin-bottom: 0;">Already have an account? <a href="login.php">Login here</a></p>
                </div>
            </form>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>