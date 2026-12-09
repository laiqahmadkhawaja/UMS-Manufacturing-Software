<?php
/**
 * Shared Footer Layout
 */
?>
    </main>
    <footer style="padding: 1rem 1.5rem; font-size: 0.75rem; color: var(--text-muted); border-top: 1px solid var(--border-color); background: #ffffff; text-align: center;">
      <span><?= e(APP_NAME) ?> v<?= e(APP_VERSION) ?> &copy; <?= date('Y') ?> &bull; All Rights Reserved</span>
    </footer>
  </div>
</div>

<script src="<?= APP_URL ?>/assets/js/app.js?v=<?= filemtime(__DIR__ . '/../assets/js/app.js') ?>"></script>
</body>
</html>
