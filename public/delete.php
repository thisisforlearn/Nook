<?php
// public/delete.php - Delete a book (owner or admin)
require __DIR__ . '/bootstrap.php';
auth()->requireAuth();

$id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
$csrf = $_POST['csrf_token'] ?? '';
if (!$id || !csrfCheck($csrf)) {
    http_response_code(400);
    exit('Bad request.');
}

$ok = book()->delete($id, auth()->userId(), auth()->isAdmin());
if ($ok) {
    flash('message', 'Book deleted.');
    redirect(BASE_URL . '/index.php');
} else {
    http_response_code(403);
    require __DIR__ . '/layout/header.php';
    echo '<div class="form-card"><h2>Not allowed</h2><p>You cannot delete this book.</p><p><a href="' . BASE_URL . '/index.php">Return to library</a></p></div>';
    require __DIR__ . '/layout/footer.php';
}
