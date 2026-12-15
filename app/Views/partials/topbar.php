<header class="topbar">
    <div class="topbar-inner">
        <div class="topbar-start">
            <button class="icon-btn mobile-menu" type="button" onclick="toggleSidebar()" aria-label="Buka menu navigasi" aria-controls="sidebar" aria-expanded="false" id="menuToggle">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M4 6h16M4 12h16M4 18h16"/></svg>
            </button>
            <nav class="crumb" aria-label="Lokasi halaman">
                <span>Ruang kerja</span>
                <span class="crumb-divider" aria-hidden="true">/</span>
                <b id="crumbTitle">Ringkasan</b>
            </nav>
        </div>
        <div class="top-actions">
            <label class="year-select" for="yearSelect">
                <span>Tahun kerja</span>
                <select id="yearSelect" aria-label="Pilih tahun kerja"></select>
            </label>
            <button class="icon-btn" type="button" aria-label="Buka panduan penggunaan" title="Panduan penggunaan" onclick="openFeatureGuide()">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M9.8 9.2a2.3 2.3 0 1 1 3.5 2c-.8.5-1.3 1-1.3 1.8"/><path d="M12 16.6h.01"/></svg>
            </button>
            <button class="user-chip" type="button" onclick="navigate('settings')" aria-label="Buka pengaturan akun" title="Pengaturan akun">
                <span class="avatar" aria-hidden="true"><?= esc(mb_strtoupper(mb_substr($currentUser['full_name'] ?? 'AD', 0, 2))) ?></span>
                <span class="user-chip-copy">
                    <strong><?= esc($currentUser['full_name'] ?? 'Administrator') ?></strong>
                    <small><?= esc(ucfirst($currentUser['role'] ?? 'operator')) ?></small>
                </span>
            </button>
        </div>
    </div>
</header>
