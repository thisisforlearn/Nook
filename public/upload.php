<?php
// public/upload.php - Upload a book
require __DIR__ . '/bootstrap.php';
$pageTitle = 'Upload';
auth()->requireAuth();

$error = null;
$earned = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf = $_POST['csrf_token'] ?? '';
    if (!csrfCheck($csrf)) {
        $error = 'Invalid request. Please try again.';
    } else {
        $file = $_FILES['book_file'] ?? null;
        if (!$file || $file['error'] === UPLOAD_ERR_NO_FILE) {
            $error = 'Please choose a file to upload.';
        } else {
            try {
                $bookId = book()->upload(auth()->userId(), $file, [
                    'title' => $_POST['title'] ?? '',
                    'author' => $_POST['author'] ?? '',
                    'description' => $_POST['description'] ?? '',
                ]);
                $earned = badge()->check(auth()->userId());
                flash('Book uploaded successfully.');
                redirect(BASE_URL . '/book.php?id=' . $bookId);
            } catch (\Throwable $e) {
                $error = $e->getMessage();
            }
        }
    }
}
require __DIR__ . '/layout/header.php';
?>
<section class="section">
  <div class="form-card">
    <h2>Upload a book</h2>
    <p>Share a PDF, EPUB or TXT book with your library. Max 50 MB.</p>
    <?php if ($error): ?><div class="flash error"><?= h($error) ?></div><?php endif; ?>
    <?php if ($earned): ?>
      <div class="flash success">New badge<?= count($earned) > 1 ? 's' : '' ?> earned: <?= implode(', ', array_map(fn($b) => h($b['name']), $earned)) ?></div>
    <?php endif; ?>
    <form method="post" enctype="multipart/form-data">
      <input type="hidden" name="csrf_token" value="<?= csrfToken() ?>">
      <div class="field">
        <label>Title</label>
        <input type="text" name="title" required placeholder="Book title">
      </div>
      <div class="field">
        <label>Author</label>
        <input type="text" name="author" placeholder="Author name">
      </div>
      <div class="field">
        <label>Description</label>
        <textarea name="description" rows="4" placeholder="What is this book about?"></textarea>
      </div>
      <div class="field">
        <label>File</label>
        <input type="file" name="book_file" accept=".pdf,.epub,.txt" required>
      </div>
      <button type="submit" class="btn-primary">Upload book</button>
    </form>
  </div>
</section>
<?php require __DIR__ . '/layout/footer.php'; ?>
