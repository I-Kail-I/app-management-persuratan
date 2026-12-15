<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#0c2452">
    <title><?= esc($organization['name']) ?> — Ruang kerja persuratan</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Bricolage+Grotesque:opsz,wght@12..96,500;12..96,600;12..96,700&family=Inter:wght@400;500;600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= asset_url('assets/css/app.css') ?>">
</head>
<body id="appRoot"
      data-api-base="<?= esc(site_url('api'), 'attr') ?>"
      data-current-page="<?= esc($currentPage ?? 'dashboard', 'attr') ?>"
      data-page-routes="<?= esc(json_encode([
          'dashboard'        => site_url('dashboard'),
          'incoming'         => site_url('incoming'),
          'outgoing'         => site_url('outgoing'),
          'dispositions'     => site_url('dispositions'),
          'reports'          => site_url('reports'),
          'references'       => site_url('references'),
          'settings'         => site_url('settings'),
          'users'            => site_url('users'),
      ], JSON_UNESCAPED_SLASHES), 'attr') ?>"
      data-csrf-header="<?= esc(config('Security')->headerName, 'attr') ?>"
      data-csrf-token="<?= esc(csrf_hash(), 'attr') ?>"
      data-user-name="<?= esc($currentUser['full_name'] ?? 'Admin', 'attr') ?>"
      data-user-role="<?= esc($currentUser['role'] ?? 'operator', 'attr') ?>"
      data-user-id="<?= esc((string) ($currentUser['id'] ?? 0), 'attr') ?>"
      data-work-year="<?= esc((string) $workYear, 'attr') ?>"
      data-org-name="<?= esc($organization['name'], 'attr') ?>"
      data-logo-url="<?= esc($organization['logo_url'] ?? '', 'attr') ?>"
      data-public-url="<?= esc(site_url('public'), 'attr') ?>"
      data-backup-url="<?= esc(site_url('admin/backup.sql'), 'attr') ?>"
      data-backup-zip-url="<?= esc(site_url('admin/backup.zip'), 'attr') ?>">
<div class="app">
    <?= $this->include('partials/sidebar') ?>
    <button class="sidebar-collapse" id="sidebarCollapse" type="button" aria-label="Ciutkan navigasi" aria-controls="sidebar" aria-expanded="true" title="Ciutkan navigasi" onclick="toggleSidebarCollapse()">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="m15 18-6-6 6-6"/></svg>
    </button>
    <button class="sidebar-scrim" id="sidebarScrim" type="button" aria-label="Tutup menu navigasi" tabindex="-1" hidden onclick="toggleSidebar(false)"></button>
    <main class="main">
        <?= $this->include('partials/topbar') ?>
        <section class="content" id="content" aria-busy="false"></section>
        <footer class="app-footer">
            <span><?= esc($organization['name']) ?></span>
            <span>Manajemen persuratan internal · <?= esc(date('Y')) ?></span>
        </footer>
    </main>
</div>
<?= $this->include('partials/modal') ?>
<div class="toast" id="toast" role="status" aria-live="polite"></div>
<script src="<?= asset_url('assets/js/app.js') ?>" defer></script>
<script src="<?= asset_url('assets/js/pages/dashboard.js') ?>" defer></script>
<script src="<?= asset_url('assets/js/pages/letters.js') ?>" defer></script>
<script src="<?= asset_url('assets/js/pages/dispositions.js') ?>" defer></script>
<script src="<?= asset_url('assets/js/pages/reports.js') ?>" defer></script>
<script src="<?= asset_url('assets/js/pages/references.js') ?>" defer></script>
<script src="<?= asset_url('assets/js/pages/settings.js') ?>" defer></script>
<script src="<?= asset_url('assets/js/pages/users.js') ?>" defer></script>
<script src="<?= asset_url('assets/js/interactions.js') ?>" defer></script>
<script src="<?= asset_url('assets/js/sidebar.js') ?>" defer></script>
<script src="<?= asset_url('assets/js/boot.js') ?>" defer></script>
</body>
</html>
