<?php
/*
 * Shared helpers: roles and access guards, username check, redirect, genre display,
 * profile picture support, admin notifications and password-recovery utilities.
 * Access: public include (no page output). Inputs: $_SESSION, global $pdo.
 * Tables: users, admin_notifications, password_reset_tokens.
 */


// ===== Roles and username validation =====


/** Thin reading-progress bar with a label ("40% read"); empty string when the book was not started. */
function progressBar(int $percent): string {
    if ($percent < 1) return '';
    $percent = min(100, $percent);
    return '<div class="progress"><div class="progress-fill" style="width:' . $percent . '%"></div></div>'
         . '<div class="progress-label">' . ($percent >= 100 ? 'Finished' : $percent . '% read') . '</div>';
}


/** Numeric users.id of the logged-in user (0 if the account no longer exists). */
function currentUserId(PDO $pdo): int {
    $stmt = $pdo->prepare("SELECT id FROM users WHERE username = ? LIMIT 1");
    $stmt->execute([$_SESSION['username'] ?? '']);
    return (int)$stmt->fetchColumn();
}


/** Display code for an account, e.g. USR-00001 (users.id padded to 5 digits); '' if not found. */
function userCode($username, ?PDO $pdo = null) {
    $pdo = $pdo ?: ($GLOBALS['pdo'] ?? null);
    if (!($pdo instanceof PDO)) return '';
    $stmt = $pdo->prepare("SELECT id FROM users WHERE username = ? LIMIT 1");
    $stmt->execute([$username]);
    $id = $stmt->fetchColumn();
    return $id === false ? '' : 'USR-' . str_pad((string)$id, 5, '0', STR_PAD_LEFT);
}


/** Look up a user's role in the database. Username text never grants elevated privileges. */
function getUserRole($username, ?PDO $pdo = null) {
    $pdo = $pdo ?: ($GLOBALS['pdo'] ?? null);
    if ($pdo instanceof PDO) {
        try {
            // Read the stored role for this username
            $stmt = $pdo->prepare("SELECT role FROM users WHERE username = ? LIMIT 1");
            $stmt->execute([$username]);
            $role = $stmt->fetchColumn();
            if (in_array($role, ['Admin', 'Librarian', 'User'], true)) return $role;
        } catch (Throwable $e) {
            // Older installations may not have the role column yet; use legacy prefixes below.
        }
    }
    // Fail closed: if the role column/migration is unavailable, users are treated as User.
    // Never infer Admin or Librarian privileges from a username prefix.
    return "User";
}


/**
 * Check username format (3-100 chars, letters/digits/._- and spaces).
 * Usernames no longer need an AM./TC./SD. prefix.
 * Role elevation must be handled by a protected administrator workflow, never by user input.
 */
function isValidUsername($username) {
    return preg_match('/^[A-Za-z0-9][A-Za-z0-9._ -]{2,99}$/', $username) === 1;
}


// ===== Profile initials and redirects =====


/** Build a default avatar from the user's name without showing legacy role prefixes. */
function defaultProfileInitials(string $username): string {
    // Legacy account prefixes such as SD. and TC. identify roles, not name initials.
    $displayName = preg_replace('/^(?:SD|TC)(?:[._-]|\s)+/i', '', trim($username)) ?? trim($username);
    $parts = preg_split('/[^a-zA-Z0-9]+/', trim($displayName), -1, PREG_SPLIT_NO_EMPTY);
    $initials = '';
    foreach ($parts as $part) {
        $initials .= strtoupper(substr($part, 0, 1));
        if (strlen($initials) >= 2) break;
    }
    return $initials !== '' ? $initials : 'U';
}


/** Simple flash-message style redirect (keeps pages() thin, like the JOptionPane dialogs). */
function redirect($url) {
    header('Location: ' . (preg_match('#^(https?:)?//#', $url) ? $url : url($url)));
    exit;
}


// ===== Access control guards =====


/** Require a valid logged-in session and re-sync the session role with the database. */
function requireLogin() {
    if (empty($_SESSION['username']) || !isValidUsername((string)$_SESSION['username'])) {
        auditLog($GLOBALS['pdo'] ?? null, 'unauthorized_access');
        redirect('login.php');
    }
    // Idle too long: logout.php records it, ends the session and shows the login page with a notice
    if (sessionIsIdle()) {
        redirect('logout.php?timeout=1');
    }
    $_SESSION['last_activity'] = time();
    $expectedRole = getUserRole((string)$_SESSION['username']);
    if (($_SESSION['role'] ?? '') !== $expectedRole) {
        // Role changed in the database: new session id so old privileges are not kept
        session_regenerate_id(true);
        $_SESSION['role'] = $expectedRole;
    }
}


/** True when the signed-in user's last activity is older than SESSION_IDLE_SECONDS (background polls call this without refreshing it). */
function sessionIsIdle(): bool {
    return isset($_SESSION['last_activity']) && time() - (int)$_SESSION['last_activity'] > SESSION_IDLE_SECONDS;
}


/** Allow Admin only; others go back to main.php. */
function requireAdmin() {
    requireLogin();
    if (($_SESSION['role'] ?? '') !== 'Admin') {
        redirect('user/main.php');
    }
}


/** Allow Librarian only; others go back to main.php. */
function requireLibrarian() {
    requireLogin();
    if (($_SESSION['role'] ?? '') !== 'Librarian') {
        redirect('user/main.php');
    }
}


// ===== Catalog display helpers =====


/** Small touch to make the catalog feel less flat: map a genre to an emoji icon. */
function genreIcon($genre) {
    $map = [
        'fantasy' => '🐉', 'science fiction' => '🚀', 'romance' => '💌',
        'dystopian' => '🏙️', 'classic' => '🏛️', 'mystery' => '🔍',
        'computer science' => '💻', 'science' => '🔬', 'biography' => '📖',
        'history' => '🗺️', 'adventure' => '🧭', 'horror' => '🕯️',
        'poetry' => '🖋️', 'thriller' => '🔪', 'comedy' => '🎭',
    ];
    $key = strtolower(trim($genre));
    return $map[$key] ?? '📘';
}


/** URL of the genre picture (assets/img/genres/<genre>.png), or the default stack of books when the genre has none. */
function genreImage($genre) {
    $slug = trim(preg_replace('/[^a-z0-9]+/', '-', strtolower($genre)), '-');
    if (!is_file(__DIR__ . '/../assets/img/genres/' . $slug . '.png')) $slug = 'default';
    return APP_BASE . '/assets/img/genres/' . $slug . '.png';
}

/** Generated cover (title + author on a genre-colored background) for books without a cover image. */
function textCover($book) {
    $hue = crc32(strtolower(trim($book['genre'] ?? ''))) % 360;
    return '<div class="book-cover text-cover" style="--c1:hsl(' . $hue . ' 38% 30%);--c2:hsl(' . (($hue + 30) % 360) . ' 42% 20%)">'
         . '<span class="tc-title">' . htmlspecialchars($book['title'] ?? '') . '</span>'
         . '<span class="tc-author">' . htmlspecialchars($book['author'] ?? '') . '</span></div>';
}

/** Book cover: own image in assets/covers/<book id>.*, else a real cover (Open Library, then Project Gutenberg), else a generated title cover. */
function bookCover($book) {
    foreach (['jpg', 'jpeg', 'png', 'webp'] as $ext) {
        if (is_file(__DIR__ . '/../assets/covers/' . (int)$book['book_id'] . '.' . $ext)) {
            return '<img class="book-cover" loading="lazy" alt="" src="' . APP_BASE . '/assets/covers/' . (int)$book['book_id'] . '.' . $ext . '">';
        }
    }
    // Real cover from Open Library / Project Gutenberg (cached by user/cover.php); falls back to the title cover if none is found
    return '<img class="book-cover" loading="lazy" alt="" data-fallback="' . htmlspecialchars(textCover($book)) . '"'
         . ' src="' . APP_BASE . '/user/cover.php?book=' . (int)$book['book_id'] . '"'
         . ' onerror="this.outerHTML=this.dataset.fallback">';
}


/** Pick a stable accent color for a genre (same genre always gets the same color). */
function genreColor($genre) {
    $palette = ['#5b8cff', '#7c6bff', '#34d399', '#f59e0b', '#f87171', '#22d3ee', '#e879f9', '#a3e635'];
    $index = crc32(strtolower(trim($genre))) % count($palette);
    return $palette[$index];
}


// ===== Profile picture support =====


/** Create the rating table if this database was set up before ratings existed (no manual SQL import needed). */
function ensureRatingTable(PDO $pdo): bool {
    static $ready = false;
    if ($ready) return true;
    try {
        $pdo->exec("CREATE TABLE IF NOT EXISTS rating (
            user_id INT NOT NULL,
            book_id INT NOT NULL,
            stars TINYINT NOT NULL CHECK (stars BETWEEN 1 AND 5),
            PRIMARY KEY (user_id, book_id),
            CONSTRAINT fk_rating_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
            CONSTRAINT fk_rating_book FOREIGN KEY (book_id) REFERENCES book(book_id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $ready = true;
        return true;
    } catch (Throwable $e) {
        error_log('WebShelf rating table setup failed: ' . $e->getMessage());
        return false;
    }
}


/** Add users.full_name and users.phone if they are missing (older databases). */
function ensureUserContactColumns(PDO $pdo): bool {
    static $ready = false;
    if ($ready) return true;
    try {
        // Add full_name and phone to users if they are missing (older databases)
        foreach (['full_name' => 'VARCHAR(100)', 'phone' => 'VARCHAR(20)'] as $column => $type) {
            if (!$pdo->query("SHOW COLUMNS FROM users LIKE '$column'")->fetchAll(PDO::FETCH_ASSOC)) {
                $pdo->exec("ALTER TABLE users ADD COLUMN $column $type NULL");
            }
        }
        $ready = true;
        return true;
    } catch (Throwable $e) {
        error_log('WebShelf contact column setup failed: ' . $e->getMessage());
        return false;
    }
}


/** Error text for a full name ('' when valid): 2-100 characters, letters, spaces and . ' - only. Empty is fine unless required. */
function fullNameError(string $name, bool $required): string {
    if ($name === '') return $required ? 'Please enter your full name.' : '';
    if (!preg_match("/^[\\p{L}][\\p{L} .'-]{1,99}$/u", $name)) return 'Full name must be 2-100 characters: letters, spaces, dots, apostrophes or hyphens.';
    return '';
}


/** Error text for a phone number ('' when valid): optional +, then 7-15 digits (spaces and dashes allowed). Empty is fine unless required. */
function phoneError(string $phone, bool $required): string {
    if ($phone === '') return $required ? 'Please enter your phone number.' : '';
    if (!preg_match('/^\+?[0-9][0-9 -]*$/', $phone) || strlen($phone) > 20 || strlen(preg_replace('/\D/', '', $phone)) < 7 || strlen(preg_replace('/\D/', '', $phone)) > 15) {
        return 'Phone number must have 7-15 digits (a leading + , spaces and dashes are allowed).';
    }
    return '';
}


/** Ensure user profile picture support exists without requiring a manual SQL import. */
function ensureUserProfileColumn(PDO $pdo): bool {
    static $ready = false;
    if ($ready) return true;
    try {
        // Add the profile_picture column if it is missing
        $columns = $pdo->query("SHOW COLUMNS FROM users LIKE 'profile_picture'")->fetchAll(PDO::FETCH_ASSOC);
        if (!$columns) {
            $pdo->exec("ALTER TABLE users ADD COLUMN profile_picture VARCHAR(255) NULL AFTER email");
        }
        $ready = true;
        return true;
    } catch (Throwable $e) {
        error_log('WebShelf profile column setup failed: ' . $e->getMessage());
        return false;
    }
}


/** Return the picture path only if it is a safe uploads/profiles/ file name, else null (blocks path tricks). */
function profilePictureUrl(?string $path): ?string {
    $path = trim((string)$path);
    if ($path === '' || !preg_match('#^uploads/profiles/[A-Za-z0-9._-]+$#', $path)) return null;
    return $path;
}


/** Delete a profile picture file from disk, only if its path passes the safety check. */
function removeProfilePictureFile(?string $path): void {
    $safePath = profilePictureUrl($path);
    if (!$safePath) return;
    $absolute = dirname(__DIR__) . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $safePath);
    if (is_file($absolute)) @unlink($absolute);
}


// ===== Admin notifications (shelf events) =====


/** Ensure the real-time admin notification table exists and upgrade legacy schemas. */
function ensureAdminNotificationsTable(PDO $pdo): bool {
    static $ready = false;
    if ($ready) return true;
    try {
        $pdo->exec("CREATE TABLE IF NOT EXISTS admin_notifications (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            event_type VARCHAR(20) NOT NULL DEFAULT 'shelf',
            username VARCHAR(100) NOT NULL,
            book_id INT NOT NULL DEFAULT 0,
            book_title VARCHAR(255) NOT NULL DEFAULT '',
            message VARCHAR(500) NOT NULL DEFAULT '',
            is_read TINYINT(1) NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_admin_notifications_id (id),
            INDEX idx_admin_notifications_created (created_at),
            INDEX idx_admin_notifications_type (event_type)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        // Upgrade older schemas: rename legacy TYPE column, then add any missing columns
        $columns = $pdo->query("SHOW COLUMNS FROM admin_notifications")->fetchAll(PDO::FETCH_COLUMN);
        if (in_array('TYPE', $columns, true) && !in_array('event_type', $columns, true)) {
            $pdo->exec("ALTER TABLE admin_notifications CHANGE COLUMN `TYPE` event_type VARCHAR(20) NOT NULL DEFAULT 'shelf'");
            $columns = $pdo->query("SHOW COLUMNS FROM admin_notifications")->fetchAll(PDO::FETCH_COLUMN);
        }
        $required = [
            'event_type' => "ALTER TABLE admin_notifications ADD COLUMN event_type VARCHAR(20) NOT NULL DEFAULT 'shelf' AFTER id",
            'username' => "ALTER TABLE admin_notifications ADD COLUMN username VARCHAR(100) NOT NULL DEFAULT '' AFTER event_type",
            'book_id' => "ALTER TABLE admin_notifications ADD COLUMN book_id INT NOT NULL DEFAULT 0 AFTER username",
            'book_title' => "ALTER TABLE admin_notifications ADD COLUMN book_title VARCHAR(255) NOT NULL DEFAULT '' AFTER book_id",
            'message' => "ALTER TABLE admin_notifications ADD COLUMN message VARCHAR(500) NOT NULL DEFAULT '' AFTER book_title",
            'is_read' => "ALTER TABLE admin_notifications ADD COLUMN is_read TINYINT(1) NOT NULL DEFAULT 0 AFTER message",
            'created_at' => "ALTER TABLE admin_notifications ADD COLUMN created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP AFTER is_read"
        ];
        foreach ($required as $column => $alterSql) {
            if (!in_array($column, $columns, true)) {
                $pdo->exec($alterSql);
                $columns[] = $column;
            }
        }
        $ready = true;
        return true;
    } catch (Throwable $e) {
        error_log('WebShelf admin notification table setup failed: ' . $e->getMessage());
        return false;
    }
}


/** Save a "user added a book to their shelf" notice for admins and write an audit entry. */
function createAdminNotification(PDO $pdo, string $eventType, string $username, int $bookId, string $bookTitle): bool {
    if (!ensureAdminNotificationsTable($pdo) || $eventType !== 'shelf') return false;
    $message = "$username added \"$bookTitle\" to their shelf.";
    try {
        // Write the notification row
        $stmt = $pdo->prepare("INSERT INTO admin_notifications (event_type, username, book_id, book_title, message, created_at) VALUES (?, ?, ?, ?, ?, NOW())");
        $stmt->execute([$eventType, $username, $bookId, $bookTitle, $message]);
        auditLog($pdo, 'notification_created', $username, ['event_type' => $eventType, 'book_id' => $bookId]);
        return true;
    } catch (Throwable $e) {
        error_log('WebShelf admin notification failed: ' . $e->getMessage());
        return false;
    }
}


// ===== Password recovery helpers =====


/** Create password_reset_tokens if missing (stores only token hashes, with expiry and used flag). */
function ensureRecoveryTables(PDO $pdo): void {
    $pdo->exec("CREATE TABLE IF NOT EXISTS password_reset_tokens (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        token_hash CHAR(64) NOT NULL UNIQUE,
        expires_at DATETIME NOT NULL,
        used_at DATETIME NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_password_reset_user (user_id),
        INDEX idx_password_reset_expiry (expires_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}


/** Build this site's base URL for reset links, sanitizing the Host header. */
function recoveryBaseUrl(): string {
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
    $scheme = $https ? 'https' : 'http';
    $host = preg_replace('/[^A-Za-z0-9.:-]/', '', (string)($_SERVER['HTTP_HOST'] ?? 'localhost'));
    return $scheme . '://' . ($host ?: 'localhost') . rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
}


/** Hide most of an email (j***@example.com) for display; output is HTML-escaped. */
function maskEmailAddress(string $email): string {
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) return 'your registered email';
    [$local, $domain] = explode('@', $email, 2);
    $first = function_exists('mb_substr') ? mb_substr($local, 0, 1) : substr($local, 0, 1);
    return htmlspecialchars($first, ENT_QUOTES, 'UTF-8') . '***@' . htmlspecialchars($domain, ENT_QUOTES, 'UTF-8');
}