<?php
// Saves one user's 1-5 star rating for a book (one rating per user and book; rating again replaces it).
// Access: any logged-in user. Inputs (POST): book_id, stars (1-5), _csrf. Output: redirect back to the book page.
// Tables: rating (write), users (read).

// ===== Includes and access check =====
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';
enforceCsrfOnPost();
requireLogin();
ensureRatingTable($pdo);


// ===== Validate input =====
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit;
}
$bookId = (int)($_POST['book_id'] ?? 0);
$stars = (int)($_POST['stars'] ?? 0);
$userId = currentUserId($pdo);
if ($bookId < 1 || $userId < 1 || $stars < 1 || $stars > 5) {
    http_response_code(400);
    exit;
}


// ===== Save (one row per user and book) =====
try {
    $stmt = $pdo->prepare(
        "INSERT INTO rating (user_id, book_id, stars) VALUES (?, ?, ?)
         ON DUPLICATE KEY UPDATE stars = VALUES(stars)"
    );
    $stmt->execute([$userId, $bookId, $stars]);
} catch (PDOException $e) {
    // Foreign key error: the book does not exist
    http_response_code(404);
    exit;
}
redirect('user/book.php?id=' . $bookId);
