<?php
session_start();
require_once 'db_connect.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

$page = isset($_GET['page']) ? $_GET['page'] : 'home';
$user_role = isset($_SESSION['role']) ? $_SESSION['role'] : 'staff';
$admin_only_pages = ['products', 'suppliers', 'users'];

if (in_array($page, $admin_only_pages) && $user_role !== 'admin') {
    $page = 'access_denied';
}

// Handle Password Change Processing
$password_msg = '';
$password_err = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_password_modal'])) {
    $user_id = $_SESSION['user_id'];
    $current_password = $_POST['current_password'];
    $new_password = $_POST['new_password'];
    $confirm_password = $_POST['confirm_password'];

    if (empty($current_password) || empty($new_password) || empty($confirm_password)) {
        $password_err = "All fields are required.";
    } elseif ($new_password !== $confirm_password) {
        $password_err = "New passwords do not match.";
    } else {
        $stmt = mysqli_prepare($conn, "SELECT password FROM user WHERE user_id = ?");
        mysqli_stmt_bind_param($stmt, "i", $user_id);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        $user = mysqli_fetch_assoc($result);

        if ($user && password_verify($current_password, $user['password'])) {
            $new_hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
            $update_stmt = mysqli_prepare($conn, "UPDATE user SET password = ? WHERE user_id = ?");
            mysqli_stmt_bind_param($update_stmt, "si", $new_hashed_password, $user_id);

            if (mysqli_stmt_execute($update_stmt)) {
                $password_msg = "Password updated successfully.";
            } else {
                $password_err = "Failed to update password. Try again.";
            }
        } else {
            $password_err = "Incorrect current password.";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Dashboard - Shop System</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
    <div class="dashboard-layout">
        <?php include 'sidebar.php'; ?>
        <div class="main-content">
            <header style="margin-bottom: 20px; display: flex; justify-content: space-between; align-items: center;">
                <h1>Welcome, <?php echo htmlspecialchars($_SESSION['full_name']); ?></h1>
                
                <!-- Profile Dropdown Menu -->
                <div class="user-dropdown" style="position: relative; display: inline-block;">
                    <button type="button" onclick="toggleProfileDropdown()" style="background: #e2e8f0; color: #333; padding: 8px 14px; border: none; border-radius: 15px; font-size: 0.85rem; font-weight: bold; text-transform: uppercase; cursor: pointer; display: inline-flex; align-items: center; gap: 6px;">
                        Profile (<?php echo htmlspecialchars($user_role); ?>) ▼
                    </button>
                    <div id="profileDropdown" style="display: none; position: absolute; right: 0; top: 110%; background-color: #ffffff; min-width: 180px; box-shadow: 0px 8px 16px rgba(0,0,0,0.15); border-radius: 6px; z-index: 1000; overflow: hidden; border: 1px solid #e2e8f0;">
                        <a href="javascript:void(0)" onclick="openPasswordModal()" style="color: #333; padding: 10px 15px; text-decoration: none; display: block; border-bottom: 1px solid #f1f5f9; font-size: 0.9rem;">🔑 Change Password</a>
                        <a href="logout.php" onclick="return confirm('Are you sure you want to log out?');" style="color: #e74c3c; padding: 10px 15px; text-decoration: none; display: block; font-weight: bold; font-size: 0.9rem;">🚪 Logout</a>
                    </div>
                </div>
            </header>

            <?php
            // Updated allowed_pages list without separate 'profile' page required
            $allowed_pages = ['home', 'products', 'inventory', 'sales', 'suppliers', 'purchases', 'records', 'users'];
            if ($page === 'access_denied') {
                echo "<div class='content-box' style='color: #721c24; background-color: #f8d7da; border-color: #f5c6cb;'>
                        <h3>Access Denied</h3>
                        <p>You do not have permission to access this module.</p>
                      </div>";
            } elseif (in_array($page, $allowed_pages)) {
                $file = "{$page}.php";
                if (file_exists($file)) {
                    include $file;
                } else {
                    echo "<div class='content-box'><h3>Module file missing: {$file}</h3></div>";
                }
            } else {
                echo "<div class='content-box'><h3>Page not found!</h3></div>";
            }
            ?>
        </div>
    </div>

    <!-- Change Password Modal -->
    <div id="passwordModal" style="display: <?php echo (!empty($password_msg) || !empty($password_err)) ? 'flex' : 'none'; ?>; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.5); justify-content: center; align-items: center; z-index: 2000;">
        <div style="background: #fff; padding: 25px; border-radius: 8px; width: 100%; max-width: 400px; box-shadow: 0 4px 10px rgba(0,0,0,0.3); position: relative;">
            <span onclick="closePasswordModal()" style="position: absolute; top: 12px; right: 15px; font-size: 20px; cursor: pointer; color: #888;">&times;</span>
            <h3 style="margin-top: 0; margin-bottom: 15px;">Change Password</h3>

            <?php if ($password_msg): ?>
                <div style="background-color: #d4edda; color: #155724; padding: 10px; border-radius: 4px; margin-bottom: 12px; font-size: 14px;">
                    <?php echo htmlspecialchars($password_msg); ?>
                </div>
            <?php endif; ?>

            <?php if ($password_err): ?>
                <div style="background-color: #f8d7da; color: #721c24; padding: 10px; border-radius: 4px; margin-bottom: 12px; font-size: 14px;">
                    <?php echo htmlspecialchars($password_err); ?>
                </div>
            <?php endif; ?>

            <form method="POST" style="display: flex; flex-direction: column; gap: 12px;">
                <div>
                    <label style="display: block; margin-bottom: 4px; font-size: 14px;">Current Password</label>
                    <input type="password" name="current_password" required style="width: 100%; padding: 8px; box-sizing: border-box; border: 1px solid #ccc; border-radius: 4px;">
                </div>
                <div>
                    <label style="display: block; margin-bottom: 4px; font-size: 14px;">New Password</label>
                    <input type="password" name="new_password" required style="width: 100%; padding: 8px; box-sizing: border-box; border: 1px solid #ccc; border-radius: 4px;">
                </div>
                <div>
                    <label style="display: block; margin-bottom: 4px; font-size: 14px;">Confirm New Password</label>
                    <input type="password" name="confirm_password" required style="width: 100%; padding: 8px; box-sizing: border-box; border: 1px solid #ccc; border-radius: 4px;">
                </div>
                <div style="display: flex; justify-content: flex-end; gap: 10px; margin-top: 8px;">
                    <button type="button" onclick="closePasswordModal()" style="background: #ccc; border: none; padding: 8px 15px; border-radius: 4px; cursor: pointer;">Cancel</button>
                    <button type="submit" name="update_password_modal" style="background: #3498db; color: #fff; border: none; padding: 8px 15px; border-radius: 4px; cursor: pointer; font-weight: bold;">Update</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Dropdown and Modal Toggle Scripts -->
    <script>
    function toggleProfileDropdown() {
        const dropdown = document.getElementById('profileDropdown');
        dropdown.style.display = (dropdown.style.display === 'block') ? 'none' : 'block';
    }

    function openPasswordModal() {
        document.getElementById('profileDropdown').style.display = 'none';
        document.getElementById('passwordModal').style.display = 'flex';
    }

    function closePasswordModal() {
        document.getElementById('passwordModal').style.display = 'none';
    }

    // Close menu when clicking outside
    window.onclick = function(event) {
        if (!event.target.closest('.user-dropdown')) {
            const dropdown = document.getElementById('profileDropdown');
            if (dropdown) dropdown.style.display = 'none';
        }
    }
    </script>
</body>
</html>