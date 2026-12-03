  </main>

  <footer class="site-footer">
    <div class="footer-inner">
      <div>
        <h4><?= h(APP_NAME) ?></h4>
        <p style="margin:0;color:var(--muted);font-size:12.5px;">A self-hosted book library for Termux on Android. Read, share, and collect badges.</p>
      </div>
      <div>
        <h4>Community</h4>
        <ul>
          <li><a href="<?= BASE_URL ?>/leaderboard.php">Leaderboard</a></li>
          <li><a href="<?= BASE_URL ?>/upload.php">Upload a book</a></li>
          <li><a href="https://github.com/thisisforlearn" target="_blank" rel="noopener">GitHub</a></li>
        </ul>
      </div>
    </div>
    <div class="footer-copy">
      &copy; <?= date('Y') ?> Vaibhav. Nook is free software licensed under the <a href="https://www.gnu.org/licenses/gpl-3.0.en.html">GNU GPL v3</a>.
      Source: <a href="https://github.com/thisisforlearn/nook" target="_blank" rel="noopener">github.com/thisisforlearn/nook</a> ·
      Mirror: <a href="https://gitlab.com/neko-meow/nook" target="_blank" rel="noopener">gitlab.com/neko-meow/nook</a>
    </div>
  </footer>
</div>
<script src="<?= asset('js/app.js') ?>"></script>
</body>
</html>
