<?php
/**
 * Registration page: creates a new account with a hashed password.
 * Who: public.
 * Input: POST username, full_name, phone, email, password, confirm_password, csrf token.
 * Tables: users (read for duplicate check, insert), audit log via helper.
 */


// ===== Requires & CSRF check =====
require_once __DIR__ . '/includes/security.php';
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/functions.php';
// Reject any POST with an invalid CSRF token
enforceCsrfOnPost();
ensureUserContactColumns($pdo);


// ===== Handle registration form submit =====
$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Read submitted fields
    $username = trim($_POST['username'] ?? '');
    $fullName = trim(preg_replace('/\s+/', ' ', (string)($_POST['full_name'] ?? '')));
    $phone = trim($_POST['phone'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirmPassword = $_POST['confirm_password'] ?? '';

    // Validate input in order: username, email, lengths, password match
    if (!isValidUsername($username)) {
        $error = "Username must be 3-100 characters and may contain letters, numbers, spaces, dots, underscores, or hyphens.";
    } elseif (($fullNameErr = fullNameError($fullName, true)) !== '') {
        $error = $fullNameErr;
    } elseif (($phoneErr = phoneError($phone, true)) !== '') {
        $error = $phoneErr;
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190) {
        $error = "Please enter a valid email address.";
    } elseif (strlen($username) > 100 || strlen($password) > 255) {
        $error = "Input is too long.";
    } elseif ($password === '') {
        $error = "Password cannot be empty.";
    } elseif ($password !== $confirmPassword) {
        $error = "Passwords do not match!";
    } else {
        // Check the username is not already taken
        // Equivalent of RegisterController.userExists()
        $stmt = $pdo->prepare("SELECT * FROM users WHERE username = ?");
        $stmt->execute([$username]);

        if ($stmt->fetch()) {
            $error = "Username already exists!";
        } else {
            // Create the account; password is stored hashed, never plaintext
            $stmt = $pdo->prepare("INSERT INTO users (username, full_name, phone, email, password) VALUES (?, ?, ?, ?, ?)");
            $passwordHash = password_hash($password, PASSWORD_DEFAULT);
            $stmt->execute([$username, $fullName, $phone, $email, $passwordHash]);
            auditLog($pdo, 'account_registered', $username);
            $success = "Registration successful! You can now log in.";
        }
    }
}


// ===== Page setup =====
$pageTitle = "Register - WebShelf";
include __DIR__ . '/includes/header.php';
?>
<!-- ===== HTML output: registration page (illustration + form) ===== -->
<div class="auth-split">
    <!-- Left panel: brand, illustration, tagline -->
    <div class="auth-illustration-panel">
        <div class="auth-brand-lockup">
            <img class="logo-mark" width="56" height="56" src="<?= APP_BASE ?>/assets/img/logo.png" alt=""> WebShelf
        </div>
        <?php include __DIR__ . '/includes/library_illustration.svg'; ?>
        <div class="auth-tagline">
            Create an account to start browsing, saving books to your shelf, and picking up where you left off.
        </div>
    </div>
    <!-- Right panel: registration card -->
    <div class="auth-form-panel">
        <div class="card">
            <h2>Create an account</h2>
            <div class="subtitle">Choose any unique username. Use your active email address. </div>
            <!-- Registration form (includes CSRF field; entered values are re-shown escaped) -->
            <form method="post">
                <?= csrf_field() ?>
                <label>Username</label>
                <input type="text" name="username" placeholder="Enter your username" required value="<?= htmlspecialchars($_POST['username'] ?? '') ?>">
                <label>Full name</label>
                <input type="text" name="full_name" placeholder="First and last name" required maxlength="100" value="<?= htmlspecialchars($_POST['full_name'] ?? '') ?>">
                <label>Phone number</label>
                <input type="tel" name="phone" placeholder="e.g. 0917 123 4567" required maxlength="20" value="<?= htmlspecialchars($_POST['phone'] ?? '') ?>">
                <label>Email</label>
                <input type="text" name="email" required value="<?= htmlspecialchars($_POST['email'] ?? '') ?>">
                <label>Password</label>
                <input type="password" name="password" required>
                <label>Confirm Password</label>
                <input type="password" name="confirm_password" required>
                <?php if ($error): ?><div class="error"><?= htmlspecialchars($error) ?></div><?php endif; ?>
                <?php if ($success): ?><div class="success"><?= htmlspecialchars($success) ?></div><?php endif; ?>
                <button class="w-full" type="submit">Register</button>
            </form>
            <p class="footer-link">
                Already have an account? <a href="login.php">Back to Login</a>
            </p>
        </div>
    </div>
</div>
<!-- Shared page footer -->
<?php include __DIR__ . '/includes/footer.php'; ?>
