<?php
// Admin only: read-only view of security_audit_logs (logins, lockouts, changes), with filters.
// Inputs (GET): user = username contains, action = exact action name.
// Tables: security_audit_logs (read only).

// ===== Includes =====
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';


// ===== Access check =====
requireAdmin();


// ===== Data loading =====
// Username shown in the admin top bar
$username = $_SESSION['username'];
// Optional filters from the query string
$userFilter = trim($_GET['user'] ?? '');
$actionFilter = trim($_GET['action'] ?? '');

// Filter values are bound as parameters, never concatenated into the SQL.
$where = [];
$params = [];
if ($userFilter !== '') { $where[] = 'username LIKE ?'; $params[] = '%' . $userFilter . '%'; }
if ($actionFilter !== '') { $where[] = 'action = ?'; $params[] = $actionFilter; }

// Latest 200 events, newest first, optionally filtered
$stmt = $pdo->prepare("SELECT created_at, username, action, ip_address, metadata FROM security_audit_logs"
    . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . " ORDER BY id DESC LIMIT 200");
$stmt->execute($params);
$logs = $stmt->fetchAll(PDO::FETCH_ASSOC);
// Distinct action names for the filter dropdown
$actions = $pdo->query("SELECT DISTINCT action FROM security_audit_logs ORDER BY action")->fetchAll(PDO::FETCH_COLUMN);


// ===== Readable "Details" column =====
// Turns the stored JSON into short text; book ids become titles, empty entries show a dash.
$bookTitles = $pdo->query("SELECT book_id, title FROM book")->fetchAll(PDO::FETCH_KEY_PAIR);
function auditDetails($json, array $bookTitles): string {
    $m = json_decode((string)$json, true);
    if (!is_array($m) || !$m) return '—';
    $labels = ['email_confirmed' => 'Email confirmed', 'target' => 'Account', 'role' => 'New role', 'event_type' => 'Type', 'changed' => 'Changed'];
    $parts = [];
    foreach ($m as $k => $v) {
        if ($k === 'book_id') { $parts[] = 'Book: ' . ($bookTitles[$v] ?? "#$v"); continue; }
        if (is_bool($v)) { $parts[] = $labels[$k] ?? $k; continue; }
        $parts[] = ($labels[$k] ?? $k) . ': ' . (is_scalar($v) ? $v : json_encode($v));
    }
    return implode(' · ', $parts);
}


// Friendly names for action codes (unknown codes fall back to the code with spaces)
function auditActionLabel(string $a): string {
    static $names = [
        'login_success' => 'Logged in',
        'login_success_admin_without_email_confirmation' => 'Admin logged in (no email check)',
        'login_failed' => 'Failed login',
        'login_confirmation_sent' => 'Login confirmation emailed',
        'login_confirmation_failed' => 'Login confirmation failed',
        'login_confirmation_email_failed' => 'Confirmation email failed to send',
        'login_confirmation_blocked_mail_disabled' => 'Confirmation blocked (email disabled)',
        'login_confirmation_blocked_mail_incomplete' => 'Confirmation blocked (email not set up)',
        'logout' => 'Logged out',
        'session_timeout' => 'Signed out (inactive)',
        'qr_login_success' => 'Logged in with Quick Login',
        'account_registered' => 'Account registered',
        'account_created_by_admin' => 'Account created by admin',
        'role_changed' => 'Role changed',
        'profile_updated' => 'Profile details changed',
        'profile_picture_changed' => 'Profile picture changed',
        'profile_picture_removed' => 'Profile picture removed',
        'password_changed' => 'Password changed',
        'book_updated' => 'Book updated',
        'notification_created' => 'Shelf notification',
        'password_recovery_requested' => 'Password recovery requested',
        'password_reset_completed' => 'Password reset',
        'username_recovery_email_sent' => 'Username recovery emailed',
        'legacy_password_migrated' => 'Old password upgraded',
        'unauthorized_access' => 'Unauthorized access blocked',
    ];
    return $names[$a] ?? ucfirst(str_replace('_', ' ', $a));
}


// ===== Page setup / header =====
$pageTitle = "Audit Logs - WebShelf";
include __DIR__ . '/../includes/header.php';
?>

<!-- ===== HTML output ===== -->
<!-- Top bar: brand and admin nav -->
<div class="topbar admin-topbar">
    <div class="brand"><img class="brand-logo" width="34" height="34" src="<?= APP_BASE ?>/assets/img/logo.png" alt="WebShelf logo"> WebShelf <span class="badge">Admin · <?= htmlspecialchars($username) ?></span></div>
    <nav>
        <a href="admin.php">← Dashboard</a>
        <a href="<?= url('user/main.php') ?>">📚 View Catalog</a>
        <a href="<?= url('user/profile.php') ?>">Profile</a>
        <a href="<?= url('logout.php') ?>">Logout</a>
    </nav>
</div>

<!-- Main content -->
<div class="content wrap-1200">
    <div class="page-header">
        <h1 class="page-title">🛡️ Audit Logs</h1>
        <a href="admin.php" class="btn secondary">← Back to Dashboard</a>
    </div>

    <div class="admin-section">
        <div class="sub">The latest 200 recorded events. Filter by user or action.</div>
        <!-- Filter form (GET): username search and action dropdown -->
        <form class="filter-row" method="get">
            <input type="text" name="user" placeholder="Username contains…" value="<?= htmlspecialchars($userFilter) ?>">
            <select name="action">
                <option value="">All actions</option>
                <?php foreach ($actions as $a): ?>
                <option value="<?= htmlspecialchars($a) ?>" <?= $a === $actionFilter ? 'selected' : '' ?>><?= htmlspecialchars(auditActionLabel($a)) ?></option>
                <?php endforeach; ?>
            </select>
            <button type="submit">Filter</button>
            <a href="admin_audit.php" class="btn secondary">Reset</a>
        </form>
        <!-- Audit log table (or empty-state message) -->
        <?php if (empty($logs)): ?>
            <div class="empty-state">No matching events.</div>
        <?php else: ?>
        <table>
            <tr><th>Time</th><th>User</th><th>Action</th><th>IP</th><th>Details</th></tr>
            <!-- One row per event; every value is HTML-escaped -->
            <?php foreach ($logs as $l): ?>
            <tr>
                <td><?= htmlspecialchars($l['created_at']) ?></td>
                <td><?= htmlspecialchars((string)$l['username']) ?></td>
                <td title="<?= htmlspecialchars($l['action']) ?>"><?= htmlspecialchars(auditActionLabel($l['action'])) ?></td>
                <td><?= htmlspecialchars((string)$l['ip_address']) ?></td>
                <td><?= htmlspecialchars(auditDetails($l['metadata'], $bookTitles)) ?></td>
            </tr>
            <?php endforeach; ?>
        </table>
        <?php endif; ?>
    </div>
</div>
<?php include __DIR__ . '/../includes/footer.php'; ?>
