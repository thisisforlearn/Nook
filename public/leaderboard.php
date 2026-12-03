<?php
// public/leaderboard.php - Reading leaderboard
require __DIR__ . '/bootstrap.php';
$pageTitle = 'Leaderboard';
$rows = badge()->leaderboard(50);
require __DIR__ . '/layout/header.php';
?>
<section class="section">
  <h2>Reading leaderboard</h2>
  <p style="color:var(--muted);margin-bottom:24px;">See who&rsquo;s reading the most. Ranked by books finished, then books read.</p>

  <table class="leaderboard-table">
    <thead>
      <tr><th>#</th><th>Reader</th><th>Books read</th><th>Finished</th><th>Badges</th></tr>
    </thead>
    <tbody>
      <?php $rank = 1; foreach ($rows as $r): ?>
        <tr>
          <td><span class="rank"><?= $rank++ ?></span></td>
          <td><?= h($r['username']) ?></td>
          <td><?= (int) ($r['books_read'] ?? 0) ?></td>
          <td><?= (int) ($r['finishes'] ?? 0) ?></td>
          <td><?= count(badge()->userBadges((int) $r['id'])) ?></td>
        </tr>
      <?php endforeach; ?>
      <?php if (empty($rows)): ?>
        <tr><td colspan="5" style="text-align:center;color:var(--muted);">No reading activity yet.</td></tr>
      <?php endif; ?>
    </tbody>
  </table>
</section>
<?php require __DIR__ . '/layout/footer.php'; ?>
