<?php
// Profile page: shows the signed-in user's own details (picture, full name, username, phone, email). View only;
// changing anything happens on user/privacy.php.
// Access: any logged-in user (Admin/Librarian/User).
// Inputs: none. Tables: users (read only).

// ===== Includes and access check =====
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';
ensureUserProfileColumn($pdo);
ensureUserContactColumns($pdo);
requireLogin();


// ===== Data loading =====
$username = $_SESSION['username'];
$role = $_SESSION['role'];
$stmt = $pdo->prepare("SELECT full_name, phone, email, profile_picture FROM users WHERE username = ?");
$stmt->execute([$username]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);

// Account no longer exists: end the session
if (!$user) {
    redirect('logout.php');
}

// Profile pictures are for Librarian and User accounts only (same rule as the Privacy page)
$picture = in_array($role, ['Librarian', 'User'], true) ? profilePictureUrl($user['profile_picture'] ?? null) : null;
$notSet = '<span class="note-small">Not set</span>';


// ===== Page setup / header =====
$pageTitle = "Profile";
include __DIR__ . '/../includes/header.php';
?>

<!-- ===== HTML output ===== -->
<!-- Top bar: brand, user badge and nav -->
<div class="topbar">
    <div class="brand"><img class="brand-logo" width="34" height="34" src="<?= APP_BASE ?>/assets/img/logo.png" alt="WebShelf logo"> WebShelf <span class="badge"><?= htmlspecialchars($username) ?> · <?= htmlspecialchars(($role === 'User' ? userCode($username) : $role)) ?></span></div>
    <nav>
        <a href="main.php">Catalog</a>
        <a href="shelf.php">My Shelf</a>
        <a href="<?= url('qr_login.php') ?>">Quick Login</a>
        <a href="profile.php">Profile</a>
        <a href="privacy.php">Privacy</a>
        <a href="<?= url('logout.php') ?>">Logout</a>
    </nav>
</div>

<!-- Main content -->
<div class="reader-wrap max-520">
    <p class="m-0-0-16"><a href="main.php">← Back to catalog</a></p>

    <!-- Profile card: avatar and details, read only -->
    <div class="card card-wide-center mb-20">
        <h2 class="mb-4">My Profile</h2>
        <div class="subtitle">Your account details</div>
        <?php if ($picture): ?><img class="profile-avatar profile-avatar-image" src="<?= htmlspecialchars(url($picture)) ?>" alt="Profile picture"><?php else: ?><div class="profile-avatar"><?= htmlspecialchars(defaultProfileInitials((string)$username)) ?></div><?php endif; ?>
        <h3 class="m-0-0-4"><?= htmlspecialchars(($user['full_name'] ?? '') !== '' ? $user['full_name'] : $username) ?></h3>
        <div class="subtitle mb-20"><?= htmlspecialchars($role) ?> account</div>
        <table class="profile-details">
            <tr><th scope="row">Username</th><td><?= htmlspecialchars($username) ?></td></tr>
            <tr><th scope="row">Full name</th><td><?= ($user['full_name'] ?? '') !== '' ? htmlspecialchars($user['full_name']) : $notSet ?></td></tr>
            <tr><th scope="row">Phone</th><td><?= ($user['phone'] ?? '') !== '' ? htmlspecialchars($user['phone']) : $notSet ?></td></tr>
            <tr><th scope="row">Email</th><td><?= ($user['email'] ?? '') !== '' ? htmlspecialchars($user['email']) : $notSet ?></td></tr>
        </table>
        <p class="note-small mt-8">To change any of this, your picture or your password, go to Privacy.</p>
        <a class="btn w-full" href="privacy.php">Go to Privacy</a>
    </div>
</div>
<?php include __DIR__ . '/../includes/footer.php'; ?>
