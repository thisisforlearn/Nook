<?php
// public/settings.php - Account settings (change password)
require __DIR__ . '/bootstrap.php';
$pageTitle = 'Settings';
auth()->requireAuth();

$error = null;
$ok = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf = $_POST['csrf_token'] ?? '';
    if (!csrfCheck($csrf)) {
        $error = 'Invalid request. Please try again.';
    } else {
        try {
            auth()->changePassword(auth()->userId(), $_POST['current_password'] ?? '', $_POST['new_password'] ?? '');
            $ok = 'Password changed successfully.';
        } catch (\Throwable $e) {
            error_log('Nook settings error: ' . $e->getMessage());
            $error = 'Password change failed. Please try again.';
        }
    }
}
require __DIR__ . '/layout/header.php';
?>
<section class="section">
  <div class="form-card">
    <h2>Change password</h2>
    <p>Update your account password.</p>
    <?php if ($ok): ?><div class="flash success"><?= h($ok) ?></div><?php endif; ?>
    <?php if ($error): ?><div class="flash error"><?= h($error) ?></div><?php endif; ?>
    <form method="post">
      <input type="hidden" name="csrf_token" value="<?= csrfToken() ?>">
      <div class="field">
        <label>Current password</label>
        <input type="password" name="current_password" required autocomplete="current-password">
      </div>
      <div class="field">
        <label>New password</label>
        <input type="password" name="new_password" required autocomplete="new-password" minlength="8">
      </div>
      <button type="submit" class="btn-primary">Save password</button>
    </form>
    <p style="margin-top:20px;font-size:14px;color:var(--muted);"><a href="<?= BASE_URL ?>/profile.php">&larr; Back to profile</a></p>
  </div>
</section>
<?php require __DIR__ . '/layout/footer.php'; ?>
