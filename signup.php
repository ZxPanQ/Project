<?php
session_start();
require_once 'db_connect.php';
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['signup'])) {
    $full_name = trim($_POST['full_name'] ?? '');
    $email     = trim($_POST['email'] ?? '');
    $password  = $_POST['password'] ?? '';
    $confirm   = $_POST['confirm_password'] ?? '';

    if ($full_name === '') $errors[] = "Full name is required.";
    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = "Please enter a valid email address.";
    if (strlen($password) < 6) $errors[] = "Password must be at least 6 characters.";
    if ($password !== $confirm) $errors[] = "Passwords do not match.";

    if (empty($errors)) {
        $email_esc = mysqli_real_escape_string($conn, $email);
        if (mysqli_num_rows(mysqli_query($conn, "SELECT user_id FROM user WHERE email = '$email_esc'")) > 0) {
            $errors[] = "This email is already registered.";
        }
    }

    if (empty($errors)) {
        $full_esc  = mysqli_real_escape_string($conn, $full_name);
        $email_esc = mysqli_real_escape_string($conn, $email);
        $hash      = mysqli_real_escape_string($conn, password_hash($password, PASSWORD_DEFAULT));
        if (mysqli_query($conn, "INSERT INTO user (full_name, email, password, role) VALUES ('$full_esc', '$email_esc', '$hash', 'staff')")) {
            header("Location: login.php?signup=success");
            exit();
        } else {
            $errors[] = "Could not create account: " . mysqli_error($conn);
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head><meta charset="UTF-8"><title>Sign Up - Shop System</title><link rel="stylesheet" href="style.css"></head>
<body>
<div class="auth-card">
    <h2>Create Your Account</h2>
    <?php foreach ($errors as $err): ?><div class="alert"><?php echo htmlspecialchars($err); ?></div><?php endforeach; ?>
    <form method="POST" action="signup.php">
        <div class="form-group"><label>Full Name</label><input type="text" name="full_name" required placeholder="e.g. Ram Sharma" value="<?php echo htmlspecialchars($_POST['full_name'] ?? ''); ?>"></div>
        <div class="form-group"><label>Email Address</label><input type="email" name="email" required placeholder="e.g. ram@shop.com" value="<?php echo htmlspecialchars($_POST['email'] ?? ''); ?>"></div>
        <div class="form-group"><label>Password</label><input type="password" name="password" required minlength="6" placeholder="Minimum 6 characters"></div>
        <div class="form-group"><label>Confirm Password</label><input type="password" name="confirm_password" required minlength="6" placeholder="Re-enter password"></div>
        <button type="submit" name="signup" class="btn" style="width:100%;">Sign Up</button>
    </form>
    <p style="margin-top:15px; font-size:0.9rem; text-align:center;">Already have an account? <a href="login.php">Log in</a></p>
</div>
</body>
</html>