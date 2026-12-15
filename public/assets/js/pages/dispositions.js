let dispositionFilter = '';

function dispositionView() {
    dispositionFilter = '';
    const rows = store.dispositions;
    const count = status => rows.filter(d => d.status === status).length;
    const overdue = rows.filter(d => isDispositionOverdue(d)).length;
    const hasRows = rows.length > 0;
    return `<div class="page-head">
        <div>
            <p class="eyebrow">Tindak lanjut surat masuk</p>
            <h1>Disposisi</h1>
            <p class="lede">Pantau instruksi, penerima, dan tenggat tindak lanjut dari setiap surat masuk.</p>
        </div>
        <div class="page-actions">
            ${hasRows ? `<button class="btn btn-primary" type="button" onclick="openForm('disposition')">${icon('plus')} Catat disposisi</button>` : ''}
        </div>
    </div>

    <div class="summary-row" role="group" aria-label="Ringkasan disposisi, klik untuk memfilter">
        ${summaryItem('Menunggu', count('Menunggu'))}
        ${summaryItem('Dalam proses', count('Dalam proses'))}
        ${summaryItem('Selesai', count('Selesai'))}
        ${summaryItem('Terlambat', overdue, overdue > 0 ? 'is-late' : '')}
    </div>

    <section class="panel table-panel" aria-labelledby="dispTitle">
        <div class="table-toolbar">
            <div class="table-toolbar-title">
                <h2 class="panel-title" id="dispTitle">Riwayat disposisi</h2>
                <p class="panel-sub" id="dispCount">${rows.length} instruksi tercatat</p>
            </div>
            ${hasRows ? `<div class="segmented" role="group" aria-label="Filter berdasarkan status disposisi">
                <button type="button" class="is-active" aria-pressed="true" data-disp-filter="" onclick="filterDisposition('')">Semua</button>
                <button type="button" aria-pressed="false" data-disp-filter="Menunggu" onclick="filterDisposition('Menunggu')">Menunggu</button>
                <button type="button" aria-pressed="false" data-disp-filter="Dalam proses" onclick="filterDisposition('Dalam proses')">Dalam proses</button>
                <button type="button" aria-pressed="false" data-disp-filter="Selesai" onclick="filterDisposition('Selesai')">Selesai</button>
                <button type="button" aria-pressed="false" data-disp-filter="Terlambat" onclick="filterDisposition('Terlambat')">Terlambat</button>
            </div>` : ''}
        </div>
        ${hasRows ? `<div class="table-filterbar">
            <div class="search-box">
                ${icon('search')}
                <input id="dispSearch" type="search" aria-label="Cari disposisi" placeholder="Cari surat, tujuan, atau instruksi…" oninput="applyDispositionFilters()">
            </div>
            <label class="filter-field" for="dispFrom">Dari
                <input id="dispFrom" type="text" inputmode="numeric" aria-label="Tanggal disposisi dari" placeholder="dd/mm/yyyy" autocomplete="off" oninput="applyDispositionFilters()">
            </label>
            <label class="filter-field" for="dispTo">Sampai
                <input id="dispTo" type="text" inputmode="numeric" aria-label="Tanggal disposisi sampai" placeholder="dd/mm/yyyy" autocomplete="off" oninput="applyDispositionFilters()">
            </label>
            <label class="filter-field" for="dispSort">Urutkan
                <select id="dispSort" class="select" onchange="applyDispositionFilters()">
                    <option value="deadline-asc">Batas waktu terdekat</option>
                    <option value="deadline-desc">Batas waktu terjauh</option>
                    <option value="date-desc">Tanggal disposisi terbaru</option>
                </select>
            </label>
        </div>` : ''}
        <div class="table-wrap" id="dispTable">${dispTable(dispositionRows())}</div>
    </section>`;
}

function summaryItem(label, value, extraClass = '') {
    return `<button class="summary-item ${extraClass}" type="button" data-disp-filter="${esc(label)}" onclick="filterDisposition(${jsString(label)})" aria-pressed="false">
        <strong>${value}</strong>
        <span>${esc(label)}</span>
    </button>`;
}

function dispTable(rows) {
    if (!rows.length) {
        if (!store.dispositions.length) {
            return `<div class="empty-state">
                <span class="empty-icon" aria-hidden="true">${icon('route')}</span>
                <strong>Belum ada disposisi</strong>
                <span>Disposisi adalah arahan tindak lanjut untuk surat masuk. Catat tujuan, instruksi, dan batas waktunya agar tidak ada surat yang terlewat.</span>
                <button class="btn btn-primary btn-sm" type="button" onclick="openForm('disposition')">${icon('plus')} Catat disposisi</button>
            </div>`;
        }
        return `<div class="empty-state">
            <span class="empty-icon" aria-hidden="true">${icon('search')}</span>
            <strong>Tidak ada disposisi yang cocok</strong>
            <span>Ubah kata kunci, rentang tanggal, atau filter status yang dipilih.</span>
            <button class="btn btn-sm" type="button" onclick="resetDispositionFilters()">Reset filter</button>
        </div>`;
    }
    return `<table>
        <caption class="sr-only">Riwayat disposisi surat masuk</caption>
        <thead><tr><th scope="col">Surat terkait</th><th scope="col">Tujuan</th><th scope="col">Instruksi</th><th scope="col">Tanggal</th><th scope="col">Batas waktu</th><th scope="col">Status</th><th scope="col" class="cell-actions"><span class="sr-only">Aksi</span></th></tr></thead>
        <tbody>${rows.map(d => {
            const r = store.incoming.find(x => x.id === d.letterId) || {};
            const overdue = isDispositionOverdue(d);
            const targets = String(d.target || '').split(',').map(target => target.trim()).filter(Boolean);
            return `<tr class="${overdue ? 'is-overdue-row' : ''}">
                <td class="cell-primary" data-label="Surat terkait"><strong class="cell-strong">${esc(r.agenda || d.letterId)}</strong><small class="cell-subline">${esc(r.subject || 'Surat tidak ditemukan')}</small></td>
                <td data-label="Tujuan"><div class="target-tags">${targets.map(target => `<span class="tag">${esc(target)}</span>`).join('') || '—'}</div></td>
                <td class="cell-wide" data-label="Instruksi"><span class="cell-instruction">${esc(d.instruction)}</span></td>
                <td data-label="Tanggal"><time datetime="${esc(d.date)}">${esc(formatDate(d.date))}</time></td>
                <td data-label="Batas waktu">
                    <time datetime="${esc(d.deadline)}" class="${overdue ? 'date-overdue' : ''}">${esc(formatDate(d.deadline))}</time>
                    ${overdue ? '<span class="status is-late">Terlambat</span>' : ''}
                </td>
                <td data-label="Status">
                    <details class="status-editor">
                        <summary class="status ${statusClass(d.status)}" aria-label="Status disposisi ${esc(r.agenda || d.letterId)}: ${esc(d.status)}. Klik untuk mengubah.">${esc(d.status)}</summary>
                        <div class="status-editor-menu">
                            ${['Menunggu', 'Dalam proses', 'Selesai'].map(s => `<button type="button" class="${s === d.status ? 'is-current' : ''}" onclick="setDispositionStatus(${jsString(d.id)}, '${s}')">${s}</button>`).join('')}
                        </div>
                    </details>
                    ${d.approvals?.length ? `<small class="cell-subline">${d.approvals.map((approval, index) => `${index + 1}. ${esc(approval.approver)} — ${esc(approval.status)}`).join('<br>')}</small>${(() => { const active = d.approvals.find(a => a.status !== 'Disetujui'); return active && Number(active.approverId) === Number(appRoot.dataset.userId) && ['Menunggu', 'Ditolak'].includes(active.status) ? `<button class="btn btn-sm" type="button" onclick="decideDispositionApproval(${jsString(d.id)},'Disetujui')">Setujui</button><button class="btn btn-sm" type="button" onclick="decideDispositionApproval(${jsString(d.id)},'Ditolak')">Tolak</button>` : ''; })()}` : ''}
                </td>
                <td class="cell-actions"><button class="row-action" type="button" onclick="openDetail(${jsString(d.letterId)},'incoming')">Lihat surat</button></td>
            </tr>`;
        }).join('')}</tbody>
    </table>`;
}

function filterDisposition(filter = '') {
    dispositionFilter = filter;
    document.querySelectorAll('[data-disp-filter]').forEach(item => {
        const active = (item.dataset.dispFilter || '') === filter;
        item.classList.toggle('is-active', active);
        item.setAttribute('aria-pressed', String(active));
    });
    applyDispositionFilters();
}

function applyDispositionFilters() {
    const host = document.getElementById('dispTable');
    if (!host) return;
    const rows = dispositionRows();
    host.innerHTML = dispTable(rows);
    const count = document.getElementById('dispCount');
    if (count) {
        const total = store.dispositions.length;
        count.textContent = rows.length === total ? `${total} instruksi tercatat` : `${rows.length} dari ${total} instruksi`;
    }
}

function dispositionRows() {
    const query = (document.getElementById('dispSearch')?.value || '').toLowerCase();
    const from = dmyToIso(document.getElementById('dispFrom')?.value) || '';
    const to = dmyToIso(document.getElementById('dispTo')?.value) || '';
    const sort = document.getElementById('dispSort')?.value || 'deadline-asc';

    const rows = store.dispositions.filter(d => {
        const letter = store.incoming.find(x => x.id === d.letterId) || {};
        const haystack = [d.target, d.instruction, d.status, d.date, d.deadline, letter.agenda, letter.number, letter.subject, letter.sender]
            .join(' ')
            .toLowerCase();
        if (query && !haystack.includes(query)) return false;
        if (dispositionFilter === 'Terlambat') {
            if (!isDispositionOverdue(d)) return false;
        } else if (dispositionFilter && d.status !== dispositionFilter) {
            return false;
        }
        if (from && d.date < from) return false;
        if (to && d.date > to) return false;
        return true;
    });

    return rows.sort((a, b) => {
        if (sort === 'date-desc') return String(b.date).localeCompare(String(a.date));
        if (sort === 'deadline-desc') return String(b.deadline || '').localeCompare(String(a.deadline || ''));
        return String(a.deadline || '9999-12-31').localeCompare(String(b.deadline || '9999-12-31'));
    });
}

function resetDispositionFilters() {
    ['dispSearch', 'dispFrom', 'dispTo'].forEach(id => {
        const input = document.getElementById(id);
        if (input) input.value = '';
    });
    const sort = document.getElementById('dispSort');
    if (sort) sort.value = 'deadline-asc';
    filterDisposition('');
}

async function decideDispositionApproval(id, decision) {
    const comment = decision === 'Ditolak' ? prompt('Alasan penolakan?') : '';
    if (decision === 'Ditolak' && comment === null) return;
    try {
        await apiRequest(`dispositions/${encodeURIComponent(id)}/approval`, 'POST', { decision, comment: comment || '' });
        await loadState();
        render();
        toast(`Tahap persetujuan ${decision.toLowerCase()}.`);
    } catch (error) {
        toast(error.message);
    }
}

async function setDispositionStatus(id, status) {
    try {
        await apiRequest(`dispositions/${encodeURIComponent(id)}`, 'PUT', { status });
        await loadState();
        refreshNav();
        render();
        toast('Status disposisi diperbarui.');
    } catch (error) {
        toast(error.message);
    }
}
