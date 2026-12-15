<aside class="sidebar" id="sidebar" aria-label="Navigasi utama">
    <div class="sidebar-head">
        <a class="brand" href="<?= esc(site_url('dashboard'), 'attr') ?>" aria-label="<?= esc($organization['name'], 'attr') ?>, beranda">
            <span class="brand-logo" id="brandLogo" aria-hidden="true">
                <?php if (! empty($organization['logo_url'])): ?>
                    <img src="<?= esc($organization['logo_url'], 'attr') ?>" alt="">
                <?php else: ?>
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"><path d="M4 5h16v4H4zM5 9v10h14V9M9 13h6"/><path d="M9 3h6"/></svg>
                <?php endif; ?>
            </span>
            <span class="brand-copy">
                <strong class="brand-name" id="brandName"><?= esc($organization['name']) ?></strong>
                <small class="brand-sub">Persuratan digital</small>
            </span>
        </a>
        <button class="sidebar-close" type="button" aria-label="Tutup navigasi" onclick="toggleSidebar(false)">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="m6 6 12 12M18 6 6 18"/></svg>
        </button>
    </div>

    <nav class="sidebar-nav" aria-label="Menu utama">
        <p class="nav-label">Ruang kerja</p>
        <div class="nav" id="mainNav"></div>
        <?php $isAdmin = strtolower(trim($currentUser['role'] ?? '')) === 'admin'; ?>
        <p class="nav-label" id="adminNavLabel" <?= $isAdmin ? '' : 'hidden' ?>>Administrasi</p>
        <div class="nav" id="adminNav" <?= $isAdmin ? '' : 'hidden' ?>></div>
    </nav>

    <div class="side-bottom">
        <div class="account-section">
            <p class="nav-label">Akun</p>
            <div class="user-mini">
                <div class="avatar" aria-hidden="true"><?= esc(mb_strtoupper(mb_substr($currentUser['full_name'] ?? 'AD', 0, 2))) ?></div>
                <div class="user-meta">
                    <strong><?= esc($currentUser['full_name'] ?? 'Administrator') ?></strong>
                    <small><?= esc(ucfirst($currentUser['role'] ?? 'operator')) ?></small>
                </div>
                <div class="account-actions" id="accountActions">
                    <button class="icon-btn account-menu-toggle" id="accountMenuToggle" type="button" aria-label="Buka menu akun" aria-controls="accountMenu" aria-expanded="false" title="Menu akun" onclick="toggleAccountMenu()">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><path d="M12 15.5a3.5 3.5 0 1 0 0-7 3.5 3.5 0 0 0 0 7Z"/><path d="M19.4 15a1.7 1.7 0 0 0 .34 1.87l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.7 1.7 0 0 0-1.87-.34 1.7 1.7 0 0 0-1 1.55V21a2 2 0 1 1-4 0v-.09a1.7 1.7 0 0 0-1.11-1.55 1.7 1.7 0 0 0-1.87.34l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06a1.7 1.7 0 0 0 .34-1.87 1.7 1.7 0 0 0-1.55-1H3a2 2 0 1 1 0-4h.09a1.7 1.7 0 0 1 1.55-1.11 1.7 1.7 0 0 0-.34-1.87l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06a1.7 1.7 0 0 0 1.87.34H9a1.7 1.7 0 0 0 1-1.55V3a2 2 0 1 1 4 0v.09a1.7 1.7 0 0 0 1 1.55 1.7 1.7 0 0 0 1.87-.34l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06a1.7 1.7 0 0 0-.34 1.87V9a1.7 1.7 0 0 1 1.55 1H21a2 2 0 1 1 0 4h-.09a1.7 1.7 0 0 1-1.51 1Z"/></svg>
                    </button>
                    <div class="account-popover" id="accountMenu" hidden>
                        <button type="button" onclick="openProfileDialog()">Profil</button>
                        <button type="button" onclick="openPasswordDialog()">Ganti kata sandi</button>
                        <form method="post" action="<?= site_url('logout') ?>">
                            <?= csrf_field() ?>
                            <button type="submit">Keluar</button>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>
</aside>

<dialog class="feature-guide-dialog" id="featureGuideDialog" aria-labelledby="featureGuideTitle" onclick="if(event.target===this)closeFeatureGuide()">
    <section class="feature-guide-panel">
        <header class="feature-guide-header">
            <div>
                <div class="eyebrow">Panduan</div>
                <h2 id="featureGuideTitle">Panduan penggunaan</h2>
            </div>
            <button class="feature-guide-close" type="button" aria-label="Tutup panduan" onclick="closeFeatureGuide()">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="m6 6 12 12M18 6 6 18"/></svg>
            </button>
        </header>
        <div class="feature-guide-body" id="featureGuideBody"></div>
        <footer class="feature-guide-footer">
            <button class="btn btn-primary" type="button" onclick="closeFeatureGuide()">Tutup</button>
        </footer>
    </section>
</dialog>

<dialog class="feature-guide-dialog account-dialog" id="profileDialog" aria-labelledby="profileDialogTitle">
    <section class="feature-guide-panel">
        <header class="feature-guide-header">
            <div><div class="eyebrow">Akun</div><h2 id="profileDialogTitle">Profil</h2></div>
            <button class="feature-guide-close" type="button" aria-label="Tutup profil" onclick="closeAccountDialog('profileDialog')"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="m6 6 12 12M18 6 6 18"/></svg></button>
        </header>
        <dl class="profile-details">
            <div><dt>Nama</dt><dd><?= esc($currentUser['full_name'] ?? '') ?></dd></div>
            <div><dt>Username</dt><dd><?= esc($currentUser['username'] ?? '') ?></dd></div>
            <div><dt>Peran</dt><dd><?= esc(ucfirst($currentUser['role'] ?? 'operator')) ?></dd></div>
        </dl>
    </section>
</dialog>

<dialog class="feature-guide-dialog account-dialog" id="passwordDialog" aria-labelledby="passwordDialogTitle">
    <section class="feature-guide-panel">
        <header class="feature-guide-header">
            <div><div class="eyebrow">Keamanan akun</div><h2 id="passwordDialogTitle">Ganti kata sandi</h2></div>
            <button class="feature-guide-close" type="button" aria-label="Tutup ganti kata sandi" onclick="closeAccountDialog('passwordDialog')"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="m6 6 12 12M18 6 6 18"/></svg></button>
        </header>
        <form class="account-password-form" id="passwordForm" onsubmit="changeAccountPassword(event)">
            <label class="field"><span>Kata sandi saat ini</span><input name="current_password" type="password" autocomplete="current-password" required></label>
            <label class="field"><span>Kata sandi baru</span><input name="new_password" type="password" autocomplete="new-password" minlength="14" maxlength="72" required><small>Gunakan 14–72 karakter.</small></label>
            <label class="field"><span>Ulangi kata sandi baru</span><input name="password_confirmation" type="password" autocomplete="new-password" minlength="14" maxlength="72" required></label>
            <p class="account-password-error" id="passwordError" role="alert" hidden></p>
            <div class="feature-guide-footer"><button class="btn" type="button" onclick="closeAccountDialog('passwordDialog')">Batal</button><button class="btn btn-primary" type="submit">Simpan kata sandi</button></div>
        </form>
    </section>
</dialog>
