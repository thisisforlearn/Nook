<?php
// public/admin.php - Admin dashboard
require __DIR__ . '/bootstrap.php';
$pageTitle = 'Admin';
auth()->requireAdmin();
$users = db()->fetchAll('SELECT id, username, email, role, created_at FROM users ORDER BY created_at DESC LIMIT 20');
$books = db()->fetchAll('SELECT b.*, u.username AS uploader_name FROM books b JOIN users u ON u.id = b.uploader_id ORDER BY b.created_at DESC LIMIT 20');
$totalUsers = (int) db()->fetch('SELECT COUNT(*) AS c FROM users')->fetchColumn();
$totalBooks = (int) db()->fetch('SELECT COUNT(*) AS c FROM books')->fetchColumn();
$totalDownloads = (int) (db()->fetch('SELECT COALESCE(SUM(download_count),0) AS c FROM books')['c'] ?? 0);
require __DIR__ . '/layout/header.php';
?>
<section class="section">
  <h2>Admin dashboard</h2>
  <p style="color:var(--muted);margin-bottom:24px;">Manage your Nook instance.</p>

  <div class="admin-grid">
    <div class="stat-card">
      <div><div class="num"><?= $totalUsers ?></div><div class="lab">Users</div></div>
      <div style="font-family:var(--font-display);font-weight:800;font-size:22px;color:var(--ink);">Nook</div>
    </div>
    <div class="stat-card">
      <div><div class="num"><?= $totalBooks ?></div><div class="lab">Books</div></div>
      <div style="font-family:var(--font-display);font-weight:800;font-size:22px;color:var(--ink);">Library</div>
    </div>
    <div class="stat-card">
      <div><div class="num"><?= $totalDownloads ?></div><div class="lab">Downloads</div></div>
      <div style="font-family:var(--font-display);font-weight:800;font-size:22px;color:var(--ink);">Reads</div>
    </div>
  </div>

  <h3 style="font-family:var(--font-display);font-weight:700;font-size:20px;margin:32px 0 14px;">Recent books</h3>
  <table class="leaderboard-table">
    <thead>
      <tr><th>Title</th><th>Author</th><th>Uploader</th><th>Type</th><th>Downloads</th><th style="text-align:right;">Action</th></tr>
    </thead>
    <tbody>
      <?php foreach ($books as $b): ?>
        <tr>
          <td><?= h($b['title']) ?></td>
          <td><?= h($b['author'] ?? '-') ?></td>
          <td><?= h($b['uploader_name']) ?></td>
          <td><span class="tag"><?= strtoupper(h($b['file_type'])) ?></span></td>
          <td><?= (int) $b['download_count'] ?></td>
          <td style="text-align:right;">
            <a href="<?= BASE_URL ?>/book.php?id=<?= (int) $b['id'] ?>" class="btn-secondary" style="padding:6px 12px;font-size:13px;">View</a>
            <form action="delete.php" method="post" style="display:inline;" onsubmit="return confirm('Delete this book?');">
              <input type="hidden" name="id" value="<?= (int) $b['id'] ?>">
              <input type="hidden" name="csrf_token" value="<?= csrfToken() ?>">
              <button type="submit" class="btn-danger" style="padding:4px 10px;font-size:12px;">Delete</button>
            </form>
          </td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>

  <?php if (empty($books)): ?>
    <div class="empty"><p>No books yet.</p></div>
  <?php endif; ?>

  <h3 style="font-family:var(--font-display);font-weight:700;font-size:20px;margin:32px 0 14px;">Recent users</h3>
  <table class="leaderboard-table">
    <thead>
      <tr><th>Username</th><th>Email</th><th>Role</th><th>Joined</th></tr>
    </thead>
    <tbody>
      <?php foreach ($users as $u): ?>
        <tr>
          <td><?= h($u['username']) ?></td>
          <td><?= h($u['email']) ?></td>
          <td><?= ucfirst(h($u['role'])) ?></td>
          <td><?= h(date('M j, Y', strtotime($u['created_at']))) ?></td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
  <?php if (empty($users)): ?>
    <div class="empty"><p>No users yet.</p></div>
  <?php endif; ?>
</section>
<?php require __DIR__ . '/layout/footer.php'; ?>
