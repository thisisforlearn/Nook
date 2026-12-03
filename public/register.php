<?php
// public/register.php - Create an account
require __DIR__ . '/bootstrap.php';
$pageTitle = 'Join';
if (auth()->isLoggedIn()) redirect(BASE_URL . '/index.php');

$error = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf = $_POST['csrf_token'] ?? '';
    if (!csrfCheck($csrf)) {
        $error = 'Invalid request. Please try again.';
    } else {
        try {
            $userId = auth()->register(
                $_POST['username'] ?? '',
                $_POST['email'] ?? '',
                $_POST['password'] ?? ''
            );
            auth()->login($_POST['username'], $_POST['password']);
            redirect(BASE_URL . '/index.php');
        } catch (\Throwable $e) {
            error_log('Nook registration error: ' . $e->getMessage());
            $error = 'Registration failed. Please try again.';
        }
    }
}
require __DIR__ . '/layout/header.php';
?>
<section class="section">
  <div class="form-card">
    <h2>Join Nook</h2>
    <p>Create your account to upload books, track your reading, and earn badges.</p>
    <?php if ($error): ?><div class="flash error"><?= h($error) ?></div><?php endif; ?>
    <form method="post">
      <input type="hidden" name="csrf_token" value="<?= csrfToken() ?>">
      <div class="field">
        <label>Username</label>
        <input type="text" name="username" required autocomplete="username" minlength="3">
      </div>
      <div class="field">
        <label>Email</label>
        <input type="email" name="email" required autocomplete="email">
      </div>
      <div class="field">
        <label>Password</label>
        <input type="password" name="password" required autocomplete="new-password" minlength="8">
      </div>
      <button type="submit" class="btn-primary">Create account</button>
    </form>
    <p style="margin-top:16px;font-size:14px;color:var(--muted);">Already have an account? <a href="<?= BASE_URL ?>/login.php">Sign in</a></p>
  </div>
</section>
<?php require __DIR__ . '/layout/footer.php'; ?>
