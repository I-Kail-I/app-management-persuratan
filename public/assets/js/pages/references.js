function referenceIcon(category) {
    if (category === 'Penerima surat') return 'inbox';
    if (category === 'Pembuat surat') return 'users';
    if (category === 'Bidang tujuan') return 'departments';
    if (category === 'Jenis surat') return 'file';
    if (category === 'Klasifikasi surat') return 'tag';
    return 'archive';
}

function referenceView() {
    const categories = Object.entries(store.references);
    const total = categories.reduce((sum, [, items]) => sum + items.length, 0);
    return `<div class="page-head">
        <div>
            <p class="eyebrow">Pilihan pada formulir surat</p>
            <h1>Data referensi</h1>
            <p class="lede">${categories.length} kategori · ${total} pilihan aktif. Kelola daftar pilihan agar pencatatan surat konsisten dan mudah dicari.</p>
        </div>
        <div class="page-actions">
            <button class="btn btn-primary" type="button" onclick="openReferenceForm()">${icon('plus')} Tambah referensi</button>
        </div>
    </div>

    <div class="reference-grid">
        ${categories.map(([title, items]) => `<section class="panel ref-panel" aria-labelledby="ref-${esc(title.replace(/\s+/g, '-'))}">
            <div class="ref-head">
                <span class="ref-icon" aria-hidden="true">${icon(referenceIcon(title))}</span>
                <div class="ref-head-copy">
                    <h2 class="panel-title" id="ref-${esc(title.replace(/\s+/g, '-'))}">${esc(title)}</h2>
                    <p class="panel-sub">${items.length} pilihan aktif</p>
                </div>
                <button class="link-button" type="button" onclick="openReferenceForm(${jsString(title)})">${icon('plus')} Tambah</button>
            </div>
            <div class="ref-list">
                ${items.length ? items.map((item, index) => `<div class="ref-row">
                    <span class="ref-value">${esc(item)}</span>
                    <div class="ref-actions">
                        <button type="button" aria-label="Ubah ${esc(title)}: ${esc(item)}" onclick="openReferenceForm(${jsString(title)},${index})">${icon('edit')}<span>Ubah</span></button>
                        <button type="button" class="is-danger" aria-label="Hapus ${esc(title)}: ${esc(item)}" onclick="deleteReference(${jsString(title)},${index})">${icon('trash')}<span>Hapus</span></button>
                    </div>
                </div>`).join('') : `<div class="empty-note ref-empty">Belum ada pilihan pada kategori ini.
                    <button class="link-button" type="button" onclick="openReferenceForm(${jsString(title)})">${icon('plus')} Tambah</button>
                </div>`}
            </div>
        </section>`).join('')}
    </div>`;
}
