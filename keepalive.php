<?php
/**
 * Keep-alive: the footer script calls this about once a minute while the user is active
 * (mouse, keys, scroll, touch), so reading a long page without loading a new one does not count as idle.
 * Who: signed-in users (an idle or signed-out user is sent to the login page by requireLogin).
 * Input: none. Output: HTTP 204. Tables: users (read, role check).
 */

require_once __DIR__ . '/includes/security.php';
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/functions.php';
requireLogin();
http_response_code(204);
