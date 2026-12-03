<?php
// public/login.php - Sign in
require __DIR__ . '/bootstrap.php';
$pageTitle = 'Sign in';
if (auth()->isLoggedIn()) redirect(BASE_URL . '/index.php');

$error = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf = is_string($_POST['csrf_token'] ?? null) ? $_POST['csrf_token'] : '';
    $username = is_string($_POST['username'] ?? null) ? $_POST['username'] : '';
    $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
    if (!csrfCheck($csrf)) {
        $error = 'Invalid request. Please try again.';
    } else {
        try {
            auth()->login($username, $password);
            // Only allow same-origin relative redirects (prevent open redirect).
            $target = is_string($_POST['redirect'] ?? null) ? $_POST['redirect'] : '';
            if ($target === '' || !str_starts_with($target, '/') || str_starts_with($target, '//')
                || preg_match('/[\r\n]/', $target)) {
                $target = BASE_URL . '/index.php';
            }
            redirect($target);
        } catch (\Throwable $e) {
            error_log('Login error: ' . $e->getMessage());
            $error = 'Invalid username or password.';
        }
    }
}
require __DIR__ . '/layout/header.php';
?>
<section class="section">
  <div class="form-card">
    <h2>Sign in to Nook</h2>
    <p>Welcome back. Sign in to your library.</p>
    <?php if ($error): ?><div class="flash error"><?= h($error) ?></div><?php endif; ?>
    <form method="post">
      <input type="hidden" name="csrf_token" value="<?= csrfToken() ?>">
      <input type="hidden" name="redirect" value="<?= h($_GET['redirect'] ?? BASE_URL . '/index.php') ?>">
      <div class="field">
        <label>Username</label>
        <input type="text" name="username" required autocomplete="username">
      </div>
      <div class="field">
        <label>Password</label>
        <input type="password" name="password" required autocomplete="current-password">
      </div>
      <button type="submit" class="btn-primary">Sign in</button>
    </form>
    <p style="margin-top:16px;font-size:14px;color:var(--muted);">Don&rsquo;t have an account? <a href="<?= BASE_URL ?>/register.php">Join Nook</a></p>
  </div>
</section>
<?php require __DIR__ . '/layout/footer.php'; ?>
