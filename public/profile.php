<?php
// public/profile.php - User profile: badges, progress, uploads
require __DIR__ . '/bootstrap.php';
$pageTitle = 'Profile';
auth()->requireAuth();
$userId = auth()->userId();
$user = db()->fetch('SELECT username, email, role, avatar, bio, created_at FROM users WHERE id = ?', [$userId]);
$badges = badge()->userBadges($userId);
$stats = badge()->stats($userId);
$uploads = book()->myBooks($userId);
require __DIR__ . '/layout/header.php';
?>
<section class="section">
  <h2><?= h($user['username']) ?>&rsquo;s library</h2>
  <p style="color:var(--muted);margin-bottom:24px;">Member since <?= h(date('M Y', strtotime($user['created_at']))) ?> &middot; Role: <?= ucfirst(h($user['role'])) ?></p>

  <div class="admin-grid" style="margin-bottom:32px;">
    <div class="stat-card">
      <div><div class="num"><?= (int) $stats['uploads'] ?></div><div class="lab">Uploads</div></div>
      <div style="text-align:right;">
        <div style="font-family:var(--font-display);font-weight:800;font-size:22px;color:var(--ink);"><?= (int) $stats['finishes'] ?></div>
        <div class="lab">Finished</div>
      </div>
    </div>
    <div class="stat-card">
      <div><div class="num"><?= (int) $stats['reads'] ?></div><div class="lab">Books read</div></div>
      <div style="text-align:right;">
        <div style="font-family:var(--font-display);font-weight:800;font-size:22px;color:var(--ink);"><?= count($badges) ?></div>
        <div class="lab">Badges</div>
      </div>
    </div>
  </div>

  <h3 style="font-family:var(--font-display);font-weight:700;font-size:20px;margin:0 0 14px;">Your badges</h3>
  <?php if (empty($badges)): ?>
    <div class="empty"><p>No badges yet. Upload and read books to earn them.</p></div>
  <?php else: ?>
    <div class="badge-grid">
      <?php foreach ($badges as $b): ?>
        <div class="badge-card earned">
          <div class="badge-icon"><?= h($b['icon'] ?? '🏅') ?></div>
          <h3 class="badge-name"><?= h($b['name']) ?></h3>
          <p class="badge-desc"><?= h($b['description']) ?></p>
          <p style="font-size:11px;color:var(--muted);margin-top:6px;">Earned <?= h(date('M j, Y', strtotime($b['earned_at']))) ?></p>
        </div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>

  <h3 style="font-family:var(--font-display);font-weight:700;font-size:20px;margin:32px 0 14px;">Your uploads</h3>
  <?php if (empty($uploads)): ?>
    <div class="empty"><p>You haven&rsquo;t uploaded any books yet.</p></div>
  <?php else: ?>
    <div class="book-grid">
      <?php foreach ($uploads as $b): ?>
        <a href="<?= BASE_URL ?>/book.php?id=<?= (int) $b['id'] ?>" class="book-card">
          <div class="book-cover">
            <?php if ($b['cover'] && \Nook\Book::coverExists($b['cover'])): ?>
              <img src="<?= h(BASE_URL . '/' . ltrim(\Nook\Book::coverUrl($b['cover']), '/'), true) ?>" alt="Cover" loading="lazy">
            <?php else: ?>
              N.
            <?php endif; ?>
          </div>
          <h3 class="book-title"><?= h($b['title']) ?></h3>
          <div class="book-meta">
            <span class="tag"><?= strtoupper(h($b['file_type'])) ?></span>
            <span class="tag"><?= number_format((int) $b['download_count']) ?> dl</span>
          </div>
        </a>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</section>
<?php require __DIR__ . '/layout/footer.php'; ?>
