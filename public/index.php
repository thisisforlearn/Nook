<?php
// public/index.php - Library home
require __DIR__ . '/bootstrap.php';
$pageTitle = 'Library';
$bodyClass = 'home';
$search = $_GET['q'] ?? '';
$type = $_GET['type'] ?? '';
$books = book()->all($type ?: null, $search ?: null);
$myProgress = [];
if (auth()->isLoggedIn()) {
    foreach (book()->myBooks(auth()->userId()) as $b) {
        // placeholder; progress fetched per-book in reader
    }
}
require __DIR__ . '/layout/header.php';
?>
<section class="hero">
  <div class="hero-inner">
    <div>
      <h1>Your bookshelf,<br>self-hosted.</h1>
      <p>Upload PDF, EPUB and TXT books, read them in the built-in reader, track your progress, and earn badges. Everything runs on your phone.</p>
      <div class="hero-actions">
        <?php if (auth()->isLoggedIn()): ?>
          <a href="<?= BASE_URL ?>/upload.php" class="btn-primary">Upload a book</a>
          <a href="<?= BASE_URL ?>/leaderboard.php" class="btn-secondary">See the leaderboard</a>
        <?php else: ?>
          <a href="<?= BASE_URL ?>/register.php" class="btn-primary">Join Nook</a>
          <a href="<?= BASE_URL ?>/login.php" class="btn-secondary">Sign in</a>
        <?php endif; ?>
      </div>
    </div>
    <div class="hero-image">
      <img src="https://images.unsplash.com/photo-1507842217121-3e137d29f845?w=800&q=80&fm=jpg&crop=entropy&cs=tinysrgb" alt="Books on a shelf" loading="lazy" style="display:none;">
      <div class="book-cover" style="font-family:var(--font-display);font-weight:800;font-size:42px;color:var(--accent);">N.</div>
    </div>
  </div>
</section>

<section class="section">
  <div class="search-wrap">
    <span class="search-icon">&#x1F50D;</span>
    <form action="index.php" method="get" role="search">
      <input type="search" name="q" placeholder="Search books by title, author or description" value="<?= h($search) ?>" aria-label="Search books">
      <input type="hidden" name="type" value="<?= h($type) ?>">
    </form>
  </div>

  <div class="section-head">
    <h2><?= $search ? 'Search results' : 'Library' ?></h2>
    <span class="tag"><?= count($books ?? []) ?> book<?= count($books ?? []) !== 1 ? 's' : '' ?></span>
  </div>

  <?php if (empty($books)): ?>
    <div class="empty"><p><?= $search ? 'No books match your search.' : 'Your library is empty. Upload your first book to get started.' ?></p></div>
  <?php else: ?>
    <div class="book-grid">
      <?php foreach ($books as $b): ?>
        <a href="<?= BASE_URL ?>/book.php?id=<?= (int) $b['id'] ?>" class="book-card">
          <div class="book-cover">
            <?php if ($b['cover'] && file_exists($b['cover'])): ?>
              <img src="<?= BASE_URL . '/' . ltrim($b['cover'], '/') ?>" alt="Cover">
            <?php else: ?>
              N.
            <?php endif; ?>
          </div>
          <h3 class="book-title"><?= h($b['title']) ?></h3>
          <div class="book-meta">
            <?php if ($b['author']): ?><span><?= h($b['author']) ?></span><?php endif; ?>
            <span class="tag"><?= strtoupper(h($b['file_type'])) ?></span>
          </div>
        </a>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</section>

<?php require __DIR__ . '/layout/footer.php'; ?>
