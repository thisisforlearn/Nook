<?php
// public/layout/header.php
require_once __DIR__ . '/../../public/bootstrap.php';
$flash = flash();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=5.0, user-scalable=yes">
<meta name="theme-color" content="#c2410c">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
<meta name="apple-mobile-web-app-title" content="Nook">
<link rel="stylesheet" href="<?= asset('css/app.css') ?>">
<link rel="icon" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 32 32' fill='%23c2410c'%3E%3Cpath d='M16 2l4 4h6l-4 4 4 4-6 6-6-6 4-4H8l-4-4 4-4z'/%3E%3C/svg%3E">
<link rel="apple-touch-icon" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 32 32' fill='%23c2410c'%3E%3Cpath d='M16 2l4 4h6l-4 4 4 4-6 6-6-6 4-4H8l-4-4 4-4z'/%3E%3C/svg%3E">
<title><?= h($pageTitle ?? APP_NAME) ?> · <?= h(APP_NAME) ?></title>
<?php
$csp = "default-src 'self'; "
    . "img-src 'self' data: https:; "
    . "style-src 'self' 'unsafe-inline'; "
    . "script-src 'self' https://cdnjs.cloudflare.com; "
    . "frame-ancestors 'none'; "
    . "base-uri 'self';";
header("Content-Security-Policy: " . $csp);
?>
</head>
<body class="<?= h($bodyClass ?? '') ?>">
<div class="site">
  <header class="site-header">
    <div class="header-inner">
      <a href="<?= url('') ?>" class="wordmark">Nook<span class="mark">.</span></a>
      <button class="nav-toggle" id="nav-toggle" aria-label="Menu" aria-expanded="false">
        <span></span><span></span><span></span>
      </button>
      <nav class="nav" id="main-nav">
        <?php if (auth()->isLoggedIn()): ?>
          <a href="<?= BASE_URL ?>/index.php">Library</a>
          <a href="<?= BASE_URL ?>/leaderboard.php">Leaderboard</a>
          <a href="<?= BASE_URL ?>/profile.php">Profile</a>
          <?php if (auth()->isAdmin()): ?>
            <a href="<?= BASE_URL ?>/admin.php">Admin</a>
          <?php endif; ?>
          <a href="<?= BASE_URL ?>/upload.php" class="btn">Upload</a>
          <form action="<?= BASE_URL ?>/logout.php" method="post" style="display:inline;">
            <input type="hidden" name="csrf_token" value="<?= csrfToken() ?>">
            <button type="submit" class="btn btn-secondary" style="padding:7px 14px;background:none;border:none;cursor:pointer;font:inherit;color:inherit;">Sign out</button>
          </form>
        <?php else: ?>
          <a href="<?= BASE_URL ?>/login.php">Sign in</a>
          <a href="<?= BASE_URL ?>/register.php" class="btn">Join</a>
        <?php endif; ?>
      </nav>
    </div>
  </header>

  <main class="site-main container">
    <?php if ($flash): ?>
      <div class="flash info"><?= h($flash) ?></div>
    <?php endif; ?>
