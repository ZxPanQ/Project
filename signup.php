<?php
session_start();
require_once 'db_connect.php';
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;
require 'vendor/autoload.php';
$message = '';
if (isset($_COOKIE['remember_user']) && !isset($_SESSION['user_id'])) {
    $remember_token = mysqli_real_escape_string($conn, $_COOKIE['remember_user']);
    $user_res = mysqli_query($conn, "SELECT * FROM user WHERE user_id = '$remember_token'");
    if ($user_res && $u_data = mysqli_fetch_assoc($user_res)) {
        $_SESSION['user_id'] = $u_data['user_id'];
        $_SESSION['full_name'] = $u_data['full_name'];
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
function sendVerificationMail($recipient_email, $recipient_name, $code)
{
    $mail = new PHPMailer(true);
    try {
        $mail->isSMTP();
        $mail->Host = 'smtp.gmail.com';
        $mail->SMTPAuth = true;
        $mail->Username = 'rijansinghmaharjan@gmail.com';
        $mail->Password = 'hgoe aoyt sajt vduj';
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port = 587;
        $mail->setFrom('rijansinghmaharjan@gmail.com', 'Shop System');
        $mail->addAddress($recipient_email, $recipient_name);
        $mail->isHTML(true);
        $mail->Subject = 'Shop System - Email Verification Code';
        $mail->Body = "
            <h2>Email Verification</h2>
            <p>Hello <b>" . htmlspecialchars($recipient_name) . "</b>,</p>
            <p>Your verification code is:</p>
            <h1>" . $code . "</h1>
            <p>Please enter this code on the registration page.</p>
            <p>Thank you.</p>
        ";
        $mail->AltBody = "Your Shop System verification code is: " . $code;
        $mail->send();
        return true;
    } catch (Exception $e) {
        return false;
    }
}
if (isset($_POST['send_code'])) {
    $full_name = trim($_POST['full_name']);
    $email = trim($_POST['email']);
    $password = $_POST['password'];
    $confirm_password = $_POST['confirm_password'];
    $remember = isset($_POST['remember_me']) ? 1 : 0;
    if ($password !== $confirm_password) {
        $message = "Password and Confirm Password do not match!";
    } else {
        $full_name_db = mysqli_real_escape_string($conn, $full_name);
        $email_db = mysqli_real_escape_string($conn, $email);
        $check_user = mysqli_query($conn, "SELECT user_id FROM user WHERE email = '$email_db'");
        if ($check_user && mysqli_num_rows($check_user) > 0) {
            $message = "Email address is already registered!";
        } else {
            $verification_code = random_int(100000, 999999);
            $_SESSION['signup_data'] = [
                'full_name' => $full_name,
                'email' => $email,
                'password' => password_hash($password, PASSWORD_DEFAULT),
                'code' => (string)$verification_code,
                'remember' => $remember
            ];
            if (sendVerificationMail($email, $full_name, $verification_code)) {
                $_SESSION['step'] = 'verify';
                $message = "Verification code sent to your email!";
            } else {
                unset($_SESSION['signup_data']);
                unset($_SESSION['step']);
                $message = "Failed to send verification email. Please check your Gmail SMTP settings.";
            }
        }
    }
}
if (isset($_POST['resend_code'])) {
    if (isset($_SESSION['signup_data'])) {
        $verification_code = random_int(100000, 999999);
        $_SESSION['signup_data']['code'] = (string)$verification_code;
        $email = $_SESSION['signup_data']['email'];
        $full_name = $_SESSION['signup_data']['full_name'];
        if (sendVerificationMail($email, $full_name, $verification_code)) {
            $message = "A new verification code has been sent to your email!";
        } else {
            $message = "Failed to resend email. Please try again.";
        }
    } else {
        $message = "Please register again.";
    }
}
if (isset($_POST['verify_signup'])) {
    $entered_code = trim($_POST['verification_code']);
    if (isset($_SESSION['signup_data'])) {
        $signup_data = $_SESSION['signup_data'];
        if (hash_equals((string)$signup_data['code'], (string)$entered_code)) {
            $full_name = mysqli_real_escape_string($conn, $signup_data['full_name']);
            $email = mysqli_real_escape_string($conn, $signup_data['email']);
            $hashed_password = mysqli_real_escape_string($conn, $signup_data['password']);
            $role = 'staff';
            $sql = "INSERT INTO user (email, password, full_name, role) VALUES ('$email', '$hashed_password', '$full_name', '$role')";
            if (mysqli_query($conn, $sql)) {
                $new_user_id = mysqli_insert_id($conn);
                if ($signup_data['remember']) {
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
    } else {
        $message = "Verification session expired. Please register again.";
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
        .alert {
            padding: 10px;
            margin-bottom: 15px;
            border-radius: 4px;
            border: 1px solid #c3e6cb;
            background-color: #d4edda;
            color: #155724;
        }
    </style>
</head>
<body>
<div class="auth-card">
<a href="index.php" class="back-home">Back to Home</a>
<h2>Create Staff Account</h2>
<?php if (!empty($message)): ?>
    <div class="alert">
        <?php echo htmlspecialchars($message); ?>
    </div>
<?php endif; ?>
<?php if (!isset($_SESSION['step']) || $_SESSION['step'] !== 'verify'): ?>
    <form method="POST" action="signup.php">
        <div class="form-group">
            <label>Full Name</label>
            <input type="text" name="full_name" required>
        </div>
        <div class="form-group">
            <label>Email</label>
            <input type="email" name="email" required>
        </div>
        <div class="form-group">
            <label>Password</label>
            <input type="password" name="password" required>
        </div>
        <div class="form-group">
            <label>Confirm Password</label>
            <input type="password" name="confirm_password" required>
        </div>
        <div class="remember-group">
            <input type="checkbox" name="remember_me" id="remember_me">
            <label for="remember_me" style="cursor:pointer;">Remember me</label>
        </div>
        <button type="submit" name="send_code" class="btn" style="width:100%;">
            Send Code
        </button>
    </form>
<?php else: ?>
    <p style="margin:15px 0; font-size:0.9rem; color:#555;">
        Enter the 6-digit verification code sent to
        <strong><?php echo htmlspecialchars($_SESSION['signup_data']['email']); ?></strong>
    </p>
    <form method="POST" action="signup.php">
        <div class="form-group">
            <label>Verification Code</label>
            <input type="text" name="verification_code" required maxlength="6" pattern="[0-9]{6}" placeholder="Enter 6-digit code">
        </div>
        <button type="submit" name="verify_signup" class="btn" style="width:100%;">
            Verify & Complete Registration
        </button>
    </form>
    <div class="action-row">
        <form method="POST" action="signup.php">
            <button type="submit" name="resend_code" class="link-btn">
                Resend Code
            </button>
        </form>
        <form method="POST" action="signup.php">
            <button type="submit" name="reset_signup" class="link-btn" style="color:#e74c3c;">
                Change Email / Go Back
            </button>
        </form>
    </div>
<?php endif; ?>
<p style="margin:15px 0; font-size:0.9rem;">
    Already have an account? <a href="login.php">Login here</a>
</p>
</div>
</body>
</html>
