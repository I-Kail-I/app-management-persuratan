function initSidebarControls() {
    const accountMenu = document.getElementById('accountMenu');
    const guide = document.getElementById('featureGuideDialog');
    try { document.body.classList.toggle('sidebar-collapsed', localStorage.getItem('ruang-arsip:sidebar-collapsed') === 'true'); } catch (error) { }
    updateSidebarCollapseButton();

    document.addEventListener('pointerdown', event => {
        const accountActions = document.getElementById('accountActions');
        if (accountActions && !accountActions.contains(event.target)) closeAccountMenu();
    });
    document.addEventListener('keydown', event => {
        if (event.key === 'Escape' && accountMenu && !accountMenu.hidden) closeAccountMenu(true);
    });
    guide?.addEventListener('close', () => document.getElementById('helpButton')?.focus());
    document.getElementById('profileDialog')?.addEventListener('click', event => {
        if (event.target === event.currentTarget) closeAccountDialog('profileDialog');
    });
    document.getElementById('passwordDialog')?.addEventListener('click', event => {
        if (event.target === event.currentTarget) closeAccountDialog('passwordDialog');
    });
    document.querySelectorAll('.account-dialog').forEach(dialog => {
        dialog.addEventListener('close', () => document.getElementById('accountMenuToggle')?.focus());
    });
}

function toggleSidebarCollapse() {
    document.body.classList.toggle('sidebar-collapsed');
    try { localStorage.setItem('ruang-arsip:sidebar-collapsed', String(document.body.classList.contains('sidebar-collapsed'))); } catch (error) { }
    updateSidebarCollapseButton();
}

function updateSidebarCollapseButton() {
    const collapsed = document.body.classList.contains('sidebar-collapsed');
    const button = document.getElementById('sidebarCollapse');
    if (!button) return;
    button.setAttribute('aria-label', collapsed ? 'Perluas navigasi' : 'Ciutkan navigasi');
    button.setAttribute('aria-expanded', String(!collapsed));
    button.title = collapsed ? 'Perluas navigasi' : 'Ciutkan navigasi';
    button.querySelector('svg').innerHTML = collapsed ? '<path d="m9 18 6-6-6-6"/>' : '<path d="m15 18-6-6 6-6"/>';
    button.classList.toggle('is-collapsed', collapsed);
}

function toggleAccountMenu() {
    const menu = document.getElementById('accountMenu');
    const toggle = document.getElementById('accountMenuToggle');
    const opening = menu.hidden;
    menu.hidden = !opening;
    toggle.setAttribute('aria-expanded', String(opening));
    if (opening) menu.querySelector('button')?.focus();
}

function closeAccountMenu(restoreFocus = false) {
    const menu = document.getElementById('accountMenu');
    const toggle = document.getElementById('accountMenuToggle');
    if (!menu || menu.hidden) return;
    menu.hidden = true;
    toggle.setAttribute('aria-expanded', 'false');
    if (restoreFocus) toggle.focus();
}

function openProfileDialog() {
    closeAccountMenu();
    document.getElementById('profileDialog').showModal();
    document.querySelector('#profileDialog .feature-guide-close')?.focus();
}

function openPasswordDialog() {
    closeAccountMenu();
    document.getElementById('passwordError').hidden = true;
    document.getElementById('passwordDialog').showModal();
    document.querySelector('#passwordDialog input')?.focus();
}

function closeAccountDialog(id) {
    const dialog = document.getElementById(id);
    if (dialog?.open) dialog.close();
    document.getElementById('accountMenuToggle')?.focus();
}

async function changeAccountPassword(event) {
    event.preventDefault();
    const form = event.currentTarget;
    const errorNode = document.getElementById('passwordError');
    const button = form.querySelector('button[type="submit"]');
    const values = Object.fromEntries(new FormData(form));
    errorNode.hidden = true;
    button.disabled = true;
    try {
        await apiRequest('account/password', 'PUT', values);
        form.reset();
        closeAccountDialog('passwordDialog');
        toast('Kata sandi berhasil diperbarui.');
    } catch (error) {
        errorNode.textContent = error.message;
        errorNode.hidden = false;
    } finally {
        button.disabled = false;
    }
}

function openFeatureGuide() {
    const isAdmin = appRoot.dataset.userRole === 'admin';
    const body = document.getElementById('featureGuideBody');
    const dialog = document.getElementById('featureGuideDialog');
    document.getElementById('featureGuideTitle').textContent = isAdmin ? 'Panduan administrator' : 'Panduan operator';
    body.innerHTML = `<div class="guide-intro">
            <p>${isAdmin ? 'Kelola pencatatan surat sekaligus identitas instansi dari menu yang tersedia.' : 'Gunakan menu kerja untuk mencatat surat, memantau disposisi, dan melihat rekap.'}</p>
            <span class="guide-role">Peran: ${isAdmin ? 'Administrator' : 'Operator'}</span>
        </div>
        <section class="guide-section">
            <h3>Alur kerja harian</h3>
            <ul class="guide-feature-list">
                <li><strong>Ringkasan</strong><span>Statistik surat dan disposisi aktif pada tahun kerja yang dipilih.</span></li>
                <li><strong>Surat masuk</strong><span>Catat surat diterima, tentukan bidang tujuan, lalu tandai bila boleh tampil di publik.</span></li>
                <li><strong>Surat keluar</strong><span>Catat surat yang dikirim beserta pembuat dan klasifikasinya.</span></li>
                <li><strong>Disposisi</strong><span>Tetapkan tujuan, instruksi, tenggat, dan status tindak lanjut surat masuk.</span></li>
                <li><strong>Rekap &amp; laporan</strong><span>Pilih rentang tanggal, tinjau rekap, lalu unduh CSV.</span></li>
            </ul>
        </section>
        <section class="guide-section guide-admin-section">
            <h3>Fitur administrator</h3>
            <p>${isAdmin ? 'Fitur berikut tersedia untuk peran administrator.' : 'Fitur berikut hanya dapat dikelola administrator, namun hasilnya terlihat pada formulir surat.'}</p>
            <ul class="guide-feature-list">
                <li><strong>Pengaturan</strong><span>Ubah nama, alamat, kontak, logo instansi, status halaman publik, dan unduh cadangan database.</span></li>
                <li><strong>Logo instansi</strong><span>Logo yang diunggah langsung dipakai di sidebar, halaman masuk, dan halaman publik.</span></li>
                <li><strong>Bidang tujuan &amp; referensi</strong><span>Atur pilihan yang muncul pada formulir surat.</span></li>
                <li><strong>Manajemen akun</strong><span>Buat akun, ubah peran, reset kata sandi, atau nonaktifkan akses.</span></li>
            </ul>
        </section>`;
    if (!dialog.open) dialog.showModal();
    dialog.querySelector('.feature-guide-close')?.focus();
}

function closeFeatureGuide() {
    const dialog = document.getElementById('featureGuideDialog');
    if (dialog.open) dialog.close();
}
