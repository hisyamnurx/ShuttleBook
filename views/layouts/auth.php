<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e($pageTitle ?? 'ShuttleBook') ?></title>
  <link rel="icon" type="image/png" href="/assets/img/shuttlebook-logo.png">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Manrope:wght@600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="/assets/css/tokens.css">
  <link rel="stylesheet" href="/assets/css/base.css">
  <link rel="stylesheet" href="/assets/css/layout.css">
  <link rel="stylesheet" href="/assets/css/components.css?v=20261210-password">
  <link rel="stylesheet" href="/assets/css/pages.css">
</head>
<body>
  <div class="sb-toast-stack" id="sb-toast-stack" aria-live="polite"></div>
  <script type="application/json" id="sb-flash-json"><?= json_encode($flashes ?? [], JSON_UNESCAPED_UNICODE) ?></script>

  <main class="sb-auth-page">
    <div class="sb-auth-shell">
      <?php if (!empty($flashes)): ?>
        <div style="display:flex;flex-direction:column;gap:10px" class="sb-animate-in">
          <?php foreach ($flashes as $fl): ?>
            <div class="sb-alert sb-alert--<?= e($fl['type'] === 'error' ? 'error' : ($fl['type'] === 'success' ? 'success' : ($fl['type'] === 'warning' ? 'warning' : 'info'))) ?>">
              <span><?= e($fl['message']) ?></span>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
      <?= $content ?>
    </div>
  </main>

  <script src="/assets/js/app.js?v=20261210"></script>
</body>
</html>
