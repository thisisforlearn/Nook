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
                $rawTitle = is_string($_POST['title'] ?? null) ? trim($_POST['title']) : '';
                $bookId = book()->upload(auth()->userId(), $file, [
                    'title' => $rawTitle !== '' ? $rawTitle : null,
                    'author' => is_string($_POST['author'] ?? null) ? trim($_POST['author']) : null,
                    'description' => is_string($_POST['description'] ?? null) ? trim($_POST['description']) : null,
                    'cover_theme' => is_string($_POST['cover_theme'] ?? null) ? $_POST['cover_theme'] : 'default',
                    'cover_file' => $_FILES['cover_file'] ?? null,
                ]);
                $earned = badge()->check(auth()->userId());
                flash('message', 'Book uploaded successfully.');
                redirect(BASE_URL . '/book.php?id=' . $bookId);
            } catch (\Throwable $e) {
                error_log('Nook upload error: ' . $e->getMessage());
                $error = 'Upload failed. Please try again.';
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
      <div class="field">
        <label>Cover image (optional)</label>
        <input type="file" name="cover_file" accept=".jpg,.jpeg,.png,.gif,.webp">
        <p style="font-size:12px;color:var(--muted);margin-top:4px;">JPG, PNG, GIF or WebP. Leave blank to use a theme cover.</p>
      </div>
      <div class="field">
        <label>Cover theme</label>
        <select name="cover_theme">
          <option value="default">Default</option>
          <option value="fiction">Fiction (purple)</option>
          <option value="nonfiction">Non-fiction (blue)</option>
          <option value="poetry">Poetry (amber)</option>
          <option value="scifi">Sci‑Fi (cyan)</option>
          <option value="mystery">Mystery (dark)</option>
        </select>
      </div>
      <button type="submit" class="btn-primary">Upload book</button>
    </form>
  </div>
</section>
<?php require __DIR__ . '/layout/footer.php'; ?>
