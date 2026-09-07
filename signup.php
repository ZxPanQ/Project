<?php
session_start();
require_once 'db_connect.php';
$message = '';

if (isset($_COOKIE['remember_user']) && !isset($_SESSION['user_id'])) {
    $remember_token = mysqli_real_escape_string($conn, $_COOKIE['remember_user']);
    $user_res = mysqli_query($conn, "SELECT * FROM user WHERE user_id = '$remember_token'");
    if ($user_res && $u_data = mysqli_fetch_assoc($user_res)) {
        $_SESSION['user_id'] = $u_data['user_id'];
        $_SESSION['username'] = $u_data['username'];
        $_SESSION['role'] = $u_data['role'];
        header("Location: dashboard.php");
        exit();
    }
}

if (isset($_POST['reset_signup'])) {
    unset($_SESSION['signup_data']);
    unset($_SESSION['step']);
    header("Location: signup.php");
    exit();
}

if (isset($_POST['send_code']) || isset($_POST['resend_code'])) {
    if (isset($_POST['send_code'])) {
        $full_name = mysqli_real_escape_string($conn, trim($_POST['full_name']));
        $username  = mysqli_real_escape_string($conn, trim($_POST['username']));
        $email     = mysqli_real_escape_string($conn, trim($_POST['email']));
        $password  = $_POST['password'];
        $remember  = isset($_POST['remember_me']) ? 1 : 0;
        
        $check_user = mysqli_query($conn, "SELECT user_id FROM user WHERE username = '$username' OR email = '$email'");
        if ($check_user && mysqli_num_rows($check_user) > 0) {
            $message = "Username or Email address is already registered!";
        } else {
            $verification_code = rand(100000, 999999);
            $_SESSION['signup_data'] = [
                'full_name' => $full_name,
                'username'  => $username,
                'email'     => $email,
                'password'  => password_hash($password, PASSWORD_DEFAULT),
                'code'      => $verification_code,
                'remember'  => $remember
            ];
            $_SESSION['step'] = 'verify';
            
            $subject = "Your Verification Code";
            $body = "Your verification code is: " . $verification_code;
            $headers = "From: no-reply@shopsystem.com\r\nReply-To: no-reply@shopsystem.com\r\nX-Mailer: PHP/" . phpversion();
            @mail($email, $subject, $body, $headers);
            
            $message = "Verification code: <strong>{$verification_code}</strong> (Simulated email for localhost)";
        }
    } else if (isset($_POST['resend_code']) && isset($_SESSION['signup_data'])) {
        $verification_code = rand(100000, 999999);
        $_SESSION['signup_data']['code'] = $verification_code;
        $email = $_SESSION['signup_data']['email'];
        
        $subject = "Your Resent Verification Code";
        $body = "Your new verification code is: " . $verification_code;
        $headers = "From: no-reply@shopsystem.com\r\nReply-To: no-reply@shopsystem.com\r\nX-Mailer: PHP/" . phpversion();
        @mail($email, $subject, $body, $headers);
        
        $message = "New verification code sent: <strong>{$verification_code}</strong>";
    }
}

if (isset($_POST['verify_signup'])) {
    $entered_code = trim($_POST['verification_code']);
    if (isset($_SESSION['signup_data']) && $entered_code == $_SESSION['signup_data']['code']) {
        $full_name = $_SESSION['signup_data']['full_name'];
        $username  = $_SESSION['signup_data']['username'];
        $email     = $_SESSION['signup_data']['email'];
        $hashed_password = $_SESSION['signup_data']['password'];
        $remember  = $_SESSION['signup_data']['remember'];
        
        $sql = "INSERT INTO user (username, email, password, full_name, role) 
                VALUES ('$username', '$email', '$hashed_password', '$full_name', 'staff')";
        if (mysqli_query($conn, $sql)) {
            $new_user_id = mysqli_insert_id($conn);
            if ($remember) {
                setcookie('remember_user', $new_user_id, time() + (86400 * 30), "/");
            }
            unset($_SESSION['signup_data']);
            unset($_SESSION['step']);
            header("Location: login.php?signup=success");
            exit();
        } else {
            $message = "Error creating account: " . mysqli_error($conn);
        }
    } else {
        $message = "Invalid verification code!";
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Sign Up - Shop System</title>
    <link rel="stylesheet" href="style.css">
    <style>
        .back-home {
            display: inline-block;
            margin-bottom: 15px;
            color: #666;
            text-decoration: none;
            font-size: 0.9rem;
            transition: color 0.2s;
        }
        .back-home:hover {
            color: #2ecc71;
        }
        .remember-group {
            display: flex;
            align-items: center;
            gap: 8px;
            margin-bottom: 15px;
            font-size: 0.9rem;
        }
        .remember-group input {
            width: auto;
            margin: 0;
            cursor: pointer;
        }
        .action-row {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-top: 10px;
        }
        .link-btn {
            background: none;
            border: none;
            color: #3498db;
            text-decoration: underline;
            cursor: pointer;
            font-size: 0.85rem;
            padding: 0;
        }
    </style>
</head>
<body>
    <div class="auth-card">
        <a href="landing.php" class="back-home">&larr; Back to Home</a>
        <h2>Create Staff Account</h2>
        <?php if (!empty($message)): ?>
            <div class="alert" style="background-color:#d4edda; color:#155724; padding:10px; margin-bottom:15px; border-radius:4px; border:1px solid #c3e6cb;"><?php echo $message; ?></div>
        <?php endif; ?>
        <?php if (!isset($_SESSION['step']) || $_SESSION['step'] !== 'verify'): ?>
        <form method="POST" action="signup.php">
            <div class="form-group">
                <label>Full Name</label>
                <input type="text" name="full_name" required>
            </div>
            <div class="form-group">
                <label>Username</label>
                <input type="text" name="username" required>
            </div>
            <div class="form-group">
                <label>Email</label>
                <input type="email" name="email" required>
            </div>
            <div class="form-group">
                <label>Password</label>
                <input type="password" name="password" required>
            </div>
            <div class="remember-group">
                <input type="checkbox" name="remember_me" id="remember_me">
                <label for="remember_me" style="margin:0; cursor:pointer;">Remember me</label>
            </div>
            <button type="submit" name="send_code" class="btn" style="width:100%;">Sign Up</button>
        </form>
        <?php else: ?>
        <p style="margin-bottom:15px; font-size:0.9rem; color:#555;">
            Enter the 6-digit verification code sent to <strong><?php echo htmlspecialchars($_SESSION['signup_data']['email']); ?></strong>
        </p>
        <form method="POST" action="signup.php">
            <div class="form-group">
                <label>Verification Code</label>
                <input type="text" name="verification_code" required placeholder="6-digit code">
            </div>
            <button type="submit" name="verify_signup" class="btn" style="width:100%;">Verify & Complete Registration</button>
        </form>
        <div class="action-row">
            <form method="POST" action="signup.php">
                <button type="submit" name="resend_code" class="link-btn">Resend Code</button>
            </form>
            <form method="POST" action="signup.php">
                <button type="submit" name="reset_signup" class="link-btn" style="color:#e74c3c;">Change Email / Go Back</button>
            </form>
        </div>
        <?php endif; ?>
        <p style="margin-top:15px; font-size:0.9rem;">Already have an account? <a href="login.php">Login here</a></p>
    </div>
</body>
</html>