<?php
if (!isset($conn)) {
    require_once 'db_connect.php';
}

$user_id = $_SESSION['user_id'];
$message = '';
$error = '';

// Handle Password Change Form Submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_password'])) {
    $current_password = $_POST['current_password'];
    $new_password = $_POST['new_password'];
    $confirm_password = $_POST['confirm_password'];

    if (empty($current_password) || empty($new_password) || empty($confirm_password)) {
        $error = "All fields are required.";
    } elseif ($new_password !== $confirm_password) {
        $error = "New passwords do not match.";
    } else {
        // Updated column name from 'id' to 'user_id'
        $stmt = mysqli_prepare($conn, "SELECT password FROM user WHERE user_id = ?");
        mysqli_stmt_bind_param($stmt, "i", $user_id);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        $user = mysqli_fetch_assoc($result);

        if ($user && password_verify($current_password, $user['password'])) {
            $new_hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
            // Updated column name from 'id' to 'user_id'
            $update_stmt = mysqli_prepare($conn, "UPDATE user SET password = ? WHERE user_id = ?");
            mysqli_stmt_bind_param($update_stmt, "si", $new_hashed_password, $user_id);

            if (mysqli_stmt_execute($update_stmt)) {
                $message = "Password updated successfully.";
            } else {
                $error = "Failed to update password. Try again.";
            }
        } else {
            $error = "Incorrect current password.";
        }
    }
}

// Updated column name from 'id' to 'user_id'
$stmt = mysqli_prepare($conn, "SELECT full_name, email, role FROM user WHERE user_id = ?");
mysqli_stmt_bind_param($stmt, "i", $user_id);
mysqli_stmt_execute($stmt);
$user_info = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
?>

<div class="content-box">
    <h2>My Profile</h2>

    <?php if ($message): ?>
        <div style="background-color: #d4edda; color: #155724; padding: 10px; border-radius: 5px; margin-bottom: 15px;">
            <?php echo htmlspecialchars($message); ?>
        </div>
    <?php endif; ?>

    <?php if ($error): ?>
        <div style="background-color: #f8d7da; color: #721c24; padding: 10px; border-radius: 5px; margin-bottom: 15px;">
            <?php echo htmlspecialchars($error); ?>
        </div>
    <?php endif; ?>

    <div style="margin-bottom: 25px;">
        <h3>Account Details</h3>
        <p><strong>Full Name:</strong> <?php echo htmlspecialchars($user_info['full_name'] ?? ''); ?></p>
        <p><strong>Email:</strong> <?php echo htmlspecialchars($user_info['email'] ?? ''); ?></p>
        <p><strong>Role:</strong> <?php echo htmlspecialchars(strtoupper($user_info['role'] ?? '')); ?></p>
    </div>

    <hr style="margin: 20px 0; border: 0; border-top: 1px solid #ccc;">

    <div style="margin-bottom: 25px;">
        <h3>Change Password</h3>
        <form action="dashboard.php?page=profile" method="POST" style="display: flex; flex-direction: column; gap: 10px; max-width: 400px;">
            <div>
                <label style="display: block; margin-bottom: 5px;">Current Password</label>
                <input type="password" name="current_password" required style="width: 100%; padding: 8px; box-sizing: border-box;">
            </div>
            <div>
                <label style="display: block; margin-bottom: 5px;">New Password</label>
                <input type="password" name="new_password" required style="width: 100%; padding: 8px; box-sizing: border-box;">
            </div>
            <div>
                <label style="display: block; margin-bottom: 5px;">Confirm New Password</label>
                <input type="password" name="confirm_password" required style="width: 100%; padding: 8px; box-sizing: border-box;">
            </div>
            <button type="submit" name="update_password" style="background: #3498db; color: #fff; padding: 10px; border: none; border-radius: 4px; cursor: pointer; font-weight: bold;">Update Password</button>
        </form>
    </div>

    <hr style="margin: 20px 0; border: 0; border-top: 1px solid #ccc;">

    <div>
        <h3>Session Control</h3>
        <a href="logout.php" onclick="return confirm('Are you sure you want to log out?');" style="display: inline-block; background: #e74c3c; color: #fff; padding: 10px 20px; text-decoration: none; border-radius: 4px; font-weight: bold;">Logout</a>
    </div>
</div>