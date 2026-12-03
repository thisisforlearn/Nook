<?php
// public/login.php - Sign in
require __DIR__ . '/bootstrap.php';
$pageTitle = 'Sign in';
if (auth()->isLoggedIn()) redirect(BASE_URL . '/index.php');

$error = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf = $_POST['csrf_token'] ?? '';
    if (!csrfCheck($csrf)) {
        $error = 'Invalid request. Please try again.';
    } else {
        try {
            auth()->login($_POST['username'] ?? '', $_POST['password'] ?? '');
            $redirect = $_POST['redirect'] ?? BASE_URL . '/index.php';
            redirect($redirect);
        } catch (\Throwable $e) {
            $error = $e->getMessage();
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
    <p style="font-size:12.5px;color:var(--muted);">Admin demo: username <strong>vaibhav</strong> · password <strong>thisisforbooks1234db</strong></p>
  </div>
</section>
<?php require __DIR__ . '/layout/footer.php'; ?>
