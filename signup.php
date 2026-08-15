<?php
require_once 'db_connect.php';
$message = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $full_name = mysqli_real_escape_string($conn, trim($_POST['full_name']));
    $username  = mysqli_real_escape_string($conn, trim($_POST['username']));
    $email     = mysqli_real_escape_string($conn, trim($_POST['email']));
    $password  = $_POST['password'];
    $check_user = mysqli_query($conn, "SELECT user_id FROM user WHERE username = '$username' OR email = '$email'");
    if ($check_user && mysqli_num_rows($check_user) > 0) {
        $message = "Username or Email address is already registered!";
    } else {
        $hashed_password = password_hash($password, PASSWORD_DEFAULT);
        $sql = "INSERT INTO user (username, email, password, full_name, role) 
                VALUES ('$username', '$email', '$hashed_password', '$full_name', 'staff')";
        if (mysqli_query($conn, $sql)) {
            header("Location: login.php?signup=success");
            exit();
        } else {
            $message = "Error creating account: " . mysqli_error($conn);
        }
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
    </style>
</head>
<body>
    <div class="auth-card">
        <a href="landing.php" class="back-home">&larr; Back to Home</a>
        <h2>Create Staff Account</h2>
        <?php if (!empty($message)): ?>
            <div class="alert"><?php echo $message; ?></div>
        <?php endif; ?>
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
            <button type="submit" class="btn" style="width:100%;">Sign Up</button>
        </form>
        <p style="margin-top:15px; font-size:0.9rem;">Already have an account? <a href="login.php">Login here</a></p>
    </div>
</body>
</html>