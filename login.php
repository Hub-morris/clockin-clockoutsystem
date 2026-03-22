<?php
session_start();
require 'config.php';

$error = '';

if(isset($_POST['login'])) {
    $email = $_POST['email'];
    $password = $_POST['password'];

    $stmt = $pdo->prepare("SELECT * FROM employees WHERE email=?");
    $stmt->execute([$email]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    if($user) {
        if(password_verify($password, $user['password'])) {
            $_SESSION['user_id'] = $user['id'];
            $_SESSION['role'] = $user['role'];
            header("Location: dashboard.php");
            exit;
        } else {
            $error = "Incorrect password";
        }
    } else {
        $error = "Email not found";
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login</title>
    <link href="https://fonts.googleapis.com/css2?family=Roboto:wght@300;400;500;700&display=swap" rel="stylesheet">
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body {
            font-family: 'Roboto', sans-serif;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: #2d3748;
        }
        .login-wrapper {
            width: min(100%, 420px);
            background: rgba(255,255,255,0.92);
            border-radius: 16px;
            padding: 32px;
            box-shadow: 0 12px 30px rgba(0,0,0,0.18);
            border: 1px solid rgba(226,232,240,0.6);
        }
        .login-wrapper h2 {
            margin-bottom: 20px;
            font-size: 26px;
            color: #2b6cb0;
            text-align: center;
        }
        .form-group {
            margin-bottom: 16px;
            display: flex;
            flex-direction: column;
        }
        .form-group label {
            margin-bottom: 8px;
            font-weight: 500;
        }
        .form-group input {
            padding: 12px 14px;
            border: 1px solid #cbd5e0;
            border-radius: 10px;
            font-size: 16px;
        }
        .form-group input:focus {
            outline: none;
            border-color: #667eea;
            box-shadow: 0 0 0 3px rgba(102, 126, 234, 0.25);
        }
        .btn {
            width: 100%;
            padding: 12px;
            border: none;
            border-radius: 10px;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            font-size: 16px;
            font-weight: 600;
            cursor: pointer;
            transition: transform 0.2s, box-shadow 0.2s;
        }
        .btn:hover { transform: translateY(-1px); box-shadow: 0 8px 20px rgba(102, 126, 234, 0.35); }
        .error-message {
            margin-top: 14px;
            color: #e53e3e;
            text-align: center;
            font-weight: 500;
        }
        .hint-text {
            margin-top: 14px;
            text-align: center;
            color: #718096;
            font-size: 14px;
        }
        @media (max-width: 480px) {
            .login-wrapper { padding: 24px; }
            .login-wrapper h2 { font-size: 22px; }
        }
    </style>
</head>
<body>
    <div class="login-wrapper">
        <h2>Sign in to TimeSheet</h2>
        <form method="post">
            <div class="form-group">
                <label for="email">Email</label>
                <input id="email" type="email" name="email" required>
            </div>
            <div class="form-group">
                <label for="password">Password</label>
                <input id="password" type="password" name="password" required>
            </div>
            <button type="submit" name="login" class="btn">Login</button>
        </form>
        <?php if($error): ?>
            <div class="error-message"><?= htmlspecialchars($error) ?></div>
        <?php endif; ?>
        <div class="hint-text">Use your assigned employee account. Managers have additional approval permissions.</div>
    </div>
</body>
</html>