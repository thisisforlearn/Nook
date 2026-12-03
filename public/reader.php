<?php
// public/reader.php - Book reader entry point
require __DIR__ . '/bootstrap.php';
$pageTitle = 'Reader';
$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$id) {
    http_response_code(404);
    require __DIR__ . '/layout/header.php';
    echo '<div class="form-card"><h2>Book not found</h2><p><a href="' . BASE_URL . '/index.php">Return to library</a></p></div>';
    require __DIR__ . '/layout/footer.php';
    return;
}
$book = book()->find($id);
if (!$book) {
    http_response_code(404);
    require __DIR__ . '/layout/header.php';
    echo '<div class="form-card"><h2>Book not found</h2><p><a href="' . BASE_URL . '/index.php">Return to library</a></p></div>';
    require __DIR__ . '/layout/footer.php';
    return;
}

// Authorization: public books are open; others require ownership or admin.
$isPublic = (int) $book['is_public'] === 1;
$isOwner = auth()->isLoggedIn() && (int) $book['uploader_id'] === auth()->userId();
$isAdmin = auth()->isLoggedIn() && auth()->isAdmin();
if (!$isPublic && !$isOwner && !$isAdmin) {
    http_response_code(403);
    require __DIR__ . '/layout/header.php';
    echo '<div class="form-card"><h2>Access denied</h2><p>You do not have access to this book.</p><p><a href="' . BASE_URL . '/index.php">Return to library</a></p></div>';
    require __DIR__ . '/layout/footer.php';
    return;
}

$progress = null;
if (auth()->isLoggedIn()) {
    $progress = badge()->progress(auth()->userId(), (int) $book['id']);
    badge()->recordRead(auth()->userId(), (int) $book['id']);
    badge()->check(auth()->userId());
}
require __DIR__ . '/layout/header.php';
?>
<section class="section" style="padding:0;">
  <div class="reader-shell">
    <div class="reader-toolbar">
      <div class="reader-title"><?= h($book['title']) ?></div>
      <div class="reader-controls">
        <a href="<?= BASE_URL ?>/book.php?id=<?= (int) $book['id'] ?>" class="btn-secondary" style="padding:6px 14px;font-size:14px;">Back to book</a>
        <a href="<?= BASE_URL ?>/download.php?id=<?= (int) $book['id'] ?>" class="btn-primary" style="padding:6px 14px;font-size:14px;">Download</a>
      </div>
    </div>

    <?php if ($book['file_type'] === 'pdf'): ?>
      <div class="reader-content">
        <iframe class="pdf-frame" src="<?= BASE_URL ?>/reader/pdf.php?book=<?= (int) $book['id'] ?>" title="PDF reader"></iframe>
      </div>
    <?php elseif ($book['file_type'] === 'epub'): ?>
      <?php
      $chapters = [];
      try {
          $chapters = \Nook\Reader::epubChapters(\Nook\Book::resolveFilePath($book['file_path']));
      } catch (\Throwable $e) {
          $chapters = [];
      }
      $chapter = filter_input(INPUT_GET, 'c', FILTER_VALIDATE_INT);
      $chapter = $chapter !== false ? max(0, min($chapter, count($chapters) - 1)) : 0;
      $current = $chapters[$chapter] ?? null;
      ?>
      <div class="reader-content">
        <?php if ($current): ?>
          <div class="reader-page">
            <h1><?= h($current['title']) ?></h1>
            <?= \Nook\Reader::sanitizeChapter($current['body']) ?>
          </div>
          <div class="reader-footer">
            <div>
              <strong>Reading progress:</strong>
              <?php if ($progress): ?>
                <?= (float) $progress['percent'] ?>%
              <?php else: ?>
                0%
              <?php endif; ?>
            </div>
            <div style="display:flex;gap:8px;">
              <?php if ($chapter > 0): ?>
                <a href="?id=<?= (int) $book['id'] ?>&amp;c=<?= ($chapter - 1) ?>" class="btn-secondary" style="padding:6px 12px;font-size:14px;">&#x25C4; Previous</a>
              <?php endif; ?>
              <?php if ($chapter < count($chapters) - 1): ?>
                <a href="?id=<?= (int) $book['id'] ?>&amp;c=<?= ($chapter + 1) ?>" class="btn-primary" style="padding:6px 12px;font-size:14px;">Next &#x25BA;</a>
              <?php endif; ?>
            </div>
          </div>
        <?php else: ?>
          <div class="reader-page"><p style="color:#999;">No readable chapters found in this EPUB.</p></div>
        <?php endif; ?>
      </div>
    <?php else: // txt ?>
      <?php
      $text = '';
      $txtPath = \Nook\Book::resolveFilePath($book['file_path']);
      if ($book['file_path'] && file_exists($txtPath)
          && str_starts_with(str_replace('\\', '/', realpath($txtPath) ?: $txtPath),
              rtrim(str_replace('\\', '/', \Nook\Book::uploadDir()), '/') . '/')) {
          // Stream at most 1 MB into memory to avoid OOM on large books.
          $handle = fopen($txtPath, 'r');
          if ($handle) {
              $text = stream_get_contents($handle, 1024 * 1024);
              fclose($handle);
          }
      }
      $paragraphs = preg_split('/\n\s*\n/', trim($text) ?: '', -1, PREG_SPLIT_NO_EMPTY);
      ?>
      <div class="reader-content">
        <div class="reader-page">
          <?php foreach ($paragraphs as $p): ?>
            <p><?= h($p) ?></p>
          <?php endforeach; ?>
          <?php if (empty($paragraphs)): ?>
            <p style="color:#999;">This file is empty or could not be read.</p>
          <?php endif; ?>
        </div>
        <div class="reader-footer">
          <div><strong>Plain text</strong> &middot; <?= number_format(strlen($text), 0) ?> characters</div>
          <a href="<?= BASE_URL ?>/book.php?id=<?= (int) $book['id'] ?>" class="btn-secondary" style="padding:6px 12px;font-size:14px;">Back to book</a>
        </div>
      </div>
    <?php endif; ?>
  </div>
</section>

<?php require __DIR__ . '/layout/footer.php'; ?>
