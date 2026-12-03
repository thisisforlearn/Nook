<?php
// public/book.php - Book detail page
require __DIR__ . '/bootstrap.php';
$pageTitle = 'Book';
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
$canRead = false;
if (auth()->isLoggedIn()) {
    $progress = badge()->progress(auth()->userId(), (int) $book['id']);
    $canRead = true;
    badge()->recordRead(auth()->userId(), (int) $book['id']);
    badge()->check(auth()->userId());
}
require __DIR__ . '/layout/header.php';
?>
<section class="section">
  <div class="section-head">
    <h2><?= h($book['title']) ?></h2>
    <span class="tag"><?= strtoupper(h($book['file_type'])) ?></span>
  </div>

  <div style="display:grid;grid-template-columns: 340px 1fr; gap: 32px; align-items: start;">
    <div class="book-cover" style="width:260px;height:390px;">
      <?php if ($book['cover'] && \Nook\Book::coverExists($book['cover'])): ?>
        <img src="<?= h(BASE_URL . '/' . ltrim(\Nook\Book::coverUrl($book['cover']), '/'), true) ?>" alt="Cover">
      <?php else: ?>
        <div style="font-family:var(--font-display);font-weight:800;font-size:40px;color:var(--accent);height:100%;display:flex;align-items:center;justify-content:center;">N.</div>
      <?php endif; ?>
    </div>
    <div>
      <?php if ($book['author']): ?><p style="font-size:14px;color:var(--muted);margin:0 0 12px;">By <?= h($book['author']) ?></p><?php endif; ?>
      <?php if ($book['description']): ?><p style="color:var(--ink);margin:0 0 18px;white-space:pre-wrap;line-height:1.7;"><?= h($book['description']) ?></p><?php endif; ?>
      <div style="display:flex;gap:10px;flex-wrap:wrap;">
        <span class="tag"><?= strtoupper(h($book['file_type'])) ?></span>
        <span class="tag"><?= number_format((float) $book['file_size'] / 1024 / 1024, 2) ?> MB</span>
        <span class="tag"><?= h($book['uploader_name']) ?></span>
      </div>
      <div style="margin-top:26px;display:flex;gap:10px;flex-wrap:wrap;">
        <?php if ($canRead): ?>
          <a href="<?= BASE_URL ?>/reader.php?id=<?= (int) $book['id'] ?>" class="btn-primary">Read book</a>
        <?php endif; ?>
        <a href="<?= BASE_URL ?>/download.php?id=<?= (int) $book['id'] ?>" class="btn-secondary">Download</a>
      </div>
      <?php if ($progress): ?>
        <div style="margin-top:14px;">
          <div style="display:flex;justify-content:space-between;font-size:12px;color:var(--muted);margin-bottom:6px;">
            <span>Progress</span>
            <span><?= (float) $progress['percent'] ?>%</span>
          </div>
          <div style="background:var(--muted-bg);height:6px;border-radius:3px;overflow:hidden;">
            <div style="background:var(--accent);width:<?= (float) $progress['percent'] ?>%;height:100%;"></div>
          </div>
          <p style="font-size:12.5px;color:var(--muted);margin:6px 0 0;">Chapter <?= (int) $progress['chapter_index'] + 1 ?> · position <?= (int) $progress['position'] ?></p>
        </div>
      <?php endif; ?>
    </div>
  </div>

  <?php if (auth()->isLoggedIn() && ((int) $book['uploader_id'] === auth()->userId() || auth()->isAdmin())): ?>
    <div style="margin-top:30px;border-top:1px solid var(--border);padding-top:20px;">
      <form action="delete.php" method="post" onsubmit="return confirm('Delete this book?');" style="display:inline;">
        <input type="hidden" name="id" value="<?= (int) $book['id'] ?>">
        <input type="hidden" name="csrf_token" value="<?= csrfToken() ?>">
        <button type="submit" class="btn-danger" style="padding:8px 16px;font-size:14px;">Delete book</button>
      </form>
    </div>
  <?php endif; ?>
</section>

<?php require __DIR__ . '/layout/footer.php'; ?>
