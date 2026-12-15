const letterSort = {
    incoming: { key: 'date', dir: 'desc' },
    outgoing: { key: 'date', dir: 'desc' },
};
const letterPage = { incoming: 1, outgoing: 1 };
const letterPerPage = { incoming: 10, outgoing: 10 };

function listView(kind) {
    const incoming = kind === 'incoming';
    const allRows = incoming ? store.incoming : store.outgoing;
    const year = activeYear();
    const yearOf = r => String(incoming ? r.received : r.date).slice(0, 4);
    const title = incoming ? 'Surat masuk' : 'Surat keluar';
    const description = incoming
        ? 'Kelola surat yang diterima, tandai bidang tujuan, lalu teruskan melalui disposisi.'
        : 'Kelola surat yang diterbitkan instansi dan telusuri kembali riwayatnya.';
    const types = jenisValues();
    const hasAny = allRows.length > 0;
    letterPage[kind] = 1;
    const rows = filterLetterRows(kind, { query: '', type: '', from: '', to: '', year });

    return `<div class="page-head">
        <div>
            <p class="eyebrow">Arsip surat · ${year}</p>
            <h1>${title}</h1>
            <p class="lede">${description}</p>
        </div>
        <div class="page-actions">
            <button class="btn" type="button" onclick="downloadImportTemplate('${kind}')">Format CSV</button>
            <label class="btn file-label">Impor CSV/Excel<input class="sr-only" type="file" accept=".csv,.xlsx" onchange="importLetters(event,'${kind}')"></label>
            <button class="btn btn-primary" type="button" onclick="openForm('${kind}')">${icon('plus')} Tambah ${incoming ? 'surat masuk' : 'surat keluar'}</button>
        </div>
    </div>

    <section class="panel table-panel" aria-labelledby="listTitle">
        <div class="table-toolbar">
            <div class="table-toolbar-title">
                <h2 class="panel-title" id="listTitle">Daftar ${title.toLowerCase()}</h2>
                <p class="panel-sub" id="resultCount" aria-live="polite">${rows.length} surat pada tahun ${year}</p>
            </div>
        </div>
        ${hasAny ? `<div class="table-filterbar">
            <div class="search-box">
                ${icon('search')}
                <input id="searchInput" type="search" aria-label="Cari surat" placeholder="Cari nomor, perihal, ${incoming ? 'pengirim' : 'tujuan'}…" oninput="filterList('${kind}')">
            </div>
            <label class="filter-field" for="typeFilter">Jenis
                <select class="select" id="typeFilter" aria-label="Filter berdasarkan jenis surat" onchange="filterList('${kind}')">
                    <option value="">Semua jenis</option>
                    ${types.map(t => `<option value="${esc(t)}">${esc(t)}</option>`).join('')}
                </select>
            </label>
            <label class="filter-field" for="letterFrom">Dari
                <input id="letterFrom" type="text" inputmode="numeric" aria-label="${incoming ? 'Tanggal diterima' : 'Tanggal surat'} dari" placeholder="dd/mm/yyyy" autocomplete="off" oninput="filterList('${kind}')" onblur="normalizeDateInput(this)">
            </label>
            <label class="filter-field" for="letterTo">Sampai
                <input id="letterTo" type="text" inputmode="numeric" aria-label="${incoming ? 'Tanggal diterima' : 'Tanggal surat'} sampai" placeholder="dd/mm/yyyy" autocomplete="off" oninput="filterList('${kind}')" onblur="normalizeDateInput(this)">
            </label>
            <details class="export-menu">
                <summary class="btn btn-sm">${icon('download')} Ekspor</summary>
                <div class="export-menu-list">
                    <button type="button" onclick="exportLetters('${kind}','csv')">CSV (.csv)</button>
                    <button type="button" onclick="exportLetters('${kind}','pdf')">PDF (cetak)</button>
                </div>
            </details>
        </div>` : ''}
        <div id="listTable">${letterTablePage(rows, kind)}</div>
    </section>`;
}

function sortHeader(kind, key, label) {
    const state = letterSort[kind];
    const active = state.key === key;
    const ariaSort = active ? (state.dir === 'asc' ? 'ascending' : 'descending') : 'none';
    return `<th scope="col" aria-sort="${ariaSort}"><button class="sort-button ${active ? 'is-active' : ''}" type="button" onclick="sortLetters('${kind}','${key}')">${label}<span class="sort-caret" aria-hidden="true">${active ? (state.dir === 'asc' ? '↑' : '↓') : '↕'}</span></button></th>`;
}

function letterTable(rows, kind) {
    const incoming = kind === 'incoming';
    return `<table>
        <caption class="sr-only">Daftar ${incoming ? 'surat masuk' : 'surat keluar'} ${incoming ? 'berdasarkan tanggal diterima' : 'berdasarkan tanggal surat'}</caption>
        <thead><tr>
            ${incoming
                ? `${sortHeader(kind, 'number', 'Nomor agenda')}
                   ${sortHeader(kind, 'subject', 'Perihal')}
                   ${sortHeader(kind, 'party', 'Pengirim')}
                   ${sortHeader(kind, 'date', 'Diterima')}
                   ${sortHeader(kind, 'type', 'Jenis')}
                   ${sortHeader(kind, 'public', 'Publik')}`
                : `${sortHeader(kind, 'subject', 'Perihal')}
                   ${sortHeader(kind, 'number', 'Nomor surat')}
                   ${sortHeader(kind, 'party', 'Tujuan')}
                   ${sortHeader(kind, 'date', 'Tanggal')}
                   ${sortHeader(kind, 'type', 'Jenis')}
                   ${sortHeader(kind, 'public', 'Publik')}`}
            <th scope="col" class="cell-actions"><span class="sr-only">Aksi</span></th>
        </tr></thead>
        <tbody>${rows.map(r => incoming ? incomingRow(r, kind) : outgoingRow(r, kind)).join('')}</tbody>
    </table>`;
}

function incomingRow(r, kind) {
    return `<tr class="is-clickable" tabindex="0" onclick="openLetterRow(event,${jsString(r.id)},'${kind}')" onkeydown="openLetterRowKey(event,${jsString(r.id)},'${kind}')">
        <td class="cell-number cell-wide" data-label="Nomor agenda">${esc(r.agenda || r.number)}</td>
        <td class="cell-primary" data-label="Perihal"><button class="subject-button" type="button" onclick="openDetail(${jsString(r.id)},'${kind}')">${esc(r.subject)}</button></td>
        <td data-label="Pengirim">${esc(r.sender || '—')}</td>
        <td data-label="Diterima"><time datetime="${esc(r.received)}">${esc(formatDate(r.received))}</time></td>
        <td data-label="Jenis"><span class="tag jenis-tag ${jenisClass(r.type)}">${esc(r.type)}</span></td>
        <td data-label="Publik">${visibilityBadge(r.public)}</td>
        ${rowActions(r, kind)}
    </tr>`;
}

function outgoingRow(r, kind) {
    const attachment = r.attachment
        ? `<span class="paperclip" title="Lampiran: ${esc(r.attachmentName || r.attachment)}" aria-label="Surat memiliki lampiran">${icon('paperclip')}</span>`
        : '';
    return `<tr class="is-clickable" tabindex="0" onclick="openLetterRow(event,${jsString(r.id)},'${kind}')" onkeydown="openLetterRowKey(event,${jsString(r.id)},'${kind}')">
        <td class="cell-primary" data-label="Perihal">
            <button class="subject-button" type="button" onclick="openDetail(${jsString(r.id)},'${kind}')">${esc(r.subject)}</button>
            <small class="cell-subline">Pembuat: ${esc(r.creator || '—')}</small>
        </td>
        <td class="cell-code" data-label="Nomor surat">${esc(r.number)}${attachment}</td>
        <td data-label="Tujuan">${esc(r.recipient || '—')}</td>
        <td data-label="Tanggal"><time datetime="${esc(r.date)}">${esc(formatDate(r.date))}</time></td>
        <td data-label="Jenis"><span class="tag jenis-tag ${jenisClass(r.type)}">${esc(r.type)}</span></td>
        <td data-label="Publik">${visibilityBadge(r.public)}</td>
        ${rowActions(r, kind)}
    </tr>`;
}

function rowActions(r, kind) {
    return `<td class="cell-actions">
        <details class="row-menu" ontoggle="positionRowMenu(this)">
            <summary aria-label="Aksi untuk ${esc(r.subject)}">${icon('more')}</summary>
            <div class="row-menu-list">
                <button type="button" onclick="editRecord(${jsString(r.id)},'${kind}')">${icon('edit')} Ubah</button>
                <button class="is-danger" type="button" onclick="deleteRecord(${jsString(r.id)},'${kind}')">${icon('trash')} Hapus</button>
            </div>
        </details>
    </td>`;
}

function positionRowMenu(details) {
    const summary = details.querySelector('summary');
    const list = details.querySelector('.row-menu-list');
    if (!summary || !list) return;
    if (!details.open) return;
    const rect = summary.getBoundingClientRect();
    list.style.left = `${Math.max(8, rect.right - list.offsetWidth)}px`;
    list.style.top = `${rect.bottom + 4 + list.offsetHeight > window.innerHeight - 8
        ? Math.max(8, rect.top - list.offsetHeight - 4)
        : rect.bottom + 4}px`;
}

function visibilityBadge(isPublic) {
    return isPublic
        ? `<span class="visibility is-public">${icon('globe')} Publik</span>`
        : `<span class="visibility">${icon('lock')} Internal</span>`;
}

function jenisClass(type = '') {
    let hash = 0;
    for (const character of String(type)) hash = (hash * 31 + character.charCodeAt(0)) % 997;
    return `jenis-${hash % 6}`;
}

function openLetterRow(event, id, kind) {
    if (event.target.closest('button, a, summary, details, input, select, textarea, label')) return;
    openDetail(id, kind);
}

function openLetterRowKey(event, id, kind) {
    if (event.target !== event.currentTarget) return;
    if (event.key === 'Enter' || event.key === ' ') {
        event.preventDefault();
        openDetail(id, kind);
    }
}

function letterTablePage(rows, kind) {
    if (!rows.length) return letterEmptyState(kind);
    const perPage = letterPerPage[kind];
    const pages = Math.max(1, Math.ceil(rows.length / perPage));
    const page = Math.min(letterPage[kind] || 1, pages);
    letterPage[kind] = page;
    const start = (page - 1) * perPage;
    const pageRows = rows.slice(start, start + perPage);
    return `<div class="table-wrap">${letterTable(pageRows, kind)}</div>
        <div class="table-pager">
            <label class="pager-size" for="letterPerPage">Baris per halaman
                <select class="select select-sm" id="letterPerPage" onchange="changeLetterPerPage('${kind}', this.value)">
                    ${[10, 25, 50].map(size => `<option value="${size}" ${size === perPage ? 'selected' : ''}>${size}</option>`).join('')}
                </select>
            </label>
            <div class="pager-nav">
                <span>${start + 1}–${Math.min(start + perPage, rows.length)} dari ${rows.length}</span>
                <button class="btn btn-sm" type="button" onclick="changeLetterPage('${kind}', -1)" ${page <= 1 ? 'disabled' : ''}>Sebelumnya</button>
                <span class="pager-status">Halaman ${page} / ${pages}</span>
                <button class="btn btn-sm" type="button" onclick="changeLetterPage('${kind}', 1)" ${page >= pages ? 'disabled' : ''}>Berikutnya</button>
            </div>
        </div>`;
}

function letterEmptyState(kind) {
    const incoming = kind === 'incoming';
    if (filtersActive(kind)) {
        return `<div class="empty-state">
            <span class="empty-icon" aria-hidden="true">${icon('search')}</span>
            <strong>Tidak ada hasil</strong>
            <span>Tidak ada surat yang cocok dengan kata kunci, jenis, atau rentang tanggal yang dipilih.</span>
            <button class="btn btn-sm" type="button" onclick="resetLetterFilters('${kind}')">Reset filter</button>
        </div>`;
    }
    return `<div class="empty-state">
        <span class="empty-icon" aria-hidden="true">${icon(incoming ? 'inbox' : 'send')}</span>
        <strong>Belum ada surat ${incoming ? 'masuk' : 'keluar'} pada tahun ${activeYear()}</strong>
        <span>${incoming
            ? 'Catat surat yang diterima agar dapat diteruskan melalui disposisi.'
            : 'Catat surat yang diterbitkan instansi agar riwayat dan lampirannya tersimpan.'} Pilih tahun kerja lain di bagian atas untuk melihat arsip sebelumnya.</span>
        <button class="btn btn-primary btn-sm" type="button" onclick="openForm('${kind}')">${icon('plus')} Tambah surat ${incoming ? 'masuk' : 'keluar'}</button>
    </div>`;
}

function filtersActive(kind) {
    return Boolean(
        document.getElementById('searchInput')?.value
        || document.getElementById('typeFilter')?.value
        || document.getElementById('letterFrom')?.value
        || document.getElementById('letterTo')?.value
    );
}

function filterList(kind) {
    refreshLetterTable(kind);
}

function refreshLetterTable(kind) {
    const rows = filterLetterRows(kind);
    const host = document.getElementById('listTable');
    if (host) host.innerHTML = letterTablePage(rows, kind);
    const count = document.getElementById('resultCount');
    if (count) {
        count.textContent = filtersActive(kind)
            ? `${rows.length} surat ditemukan`
            : `${rows.length} surat pada tahun ${activeYear()}`;
    }
}

function filterLetterRows(kind, explicitFilters = null) {
    const incoming = kind === 'incoming';
    const allRows = incoming ? store.incoming : store.outgoing;
    const year = explicitFilters?.year ?? activeYear();
    const query = (explicitFilters?.query ?? document.getElementById('searchInput')?.value ?? '').toLowerCase();
    const type = explicitFilters?.type ?? document.getElementById('typeFilter')?.value ?? '';
    const from = explicitFilters?.from ?? dmyToIso(document.getElementById('letterFrom')?.value) ?? '';
    const to = explicitFilters?.to ?? dmyToIso(document.getElementById('letterTo')?.value) ?? '';

    const rows = allRows.filter(r => {
        const date = String(incoming ? r.received : r.date || '');
        if (date.slice(0, 4) !== String(year)) return false;
        const haystack = [r.number, r.agenda, r.subject, r.sender, r.recipient, r.type, r.classification, r.field, r.note, r.creator, r.attachmentName]
            .join(' ')
            .toLowerCase();
        if (query && !haystack.includes(query)) return false;
        if (type && r.type !== type) return false;
        if (from && date < from) return false;
        if (to && date > to) return false;
        return true;
    });

    return sortLetterRows(rows, kind);
}

function sortLetterRows(rows, kind) {
    const incoming = kind === 'incoming';
    const state = letterSort[kind];
    const factor = state.dir === 'asc' ? 1 : -1;
    const valueOf = r => {
        if (state.key === 'date') return String(incoming ? r.received : r.date || '');
        if (state.key === 'number') return String(incoming ? (r.agenda || r.number) : r.number || '');
        if (state.key === 'subject') return String(r.subject || '');
        if (state.key === 'party') return String(incoming ? r.sender : r.recipient || '');
        if (state.key === 'type') return String(r.type || '');
        if (state.key === 'public') return r.public ? '1' : '0';
        return '';
    };

    return rows.sort((a, b) => valueOf(a).localeCompare(valueOf(b), 'id', { numeric: true, sensitivity: 'base' }) * factor);
}

function sortLetters(kind, key) {
    const state = letterSort[kind];
    if (state.key === key) {
        state.dir = state.dir === 'asc' ? 'desc' : 'asc';
    } else {
        state.key = key;
        state.dir = key === 'date' ? 'desc' : 'asc';
    }
    letterPage[kind] = 1;
    refreshLetterTable(kind);
}

function changeLetterPage(kind, delta) {
    letterPage[kind] = Math.max(1, (letterPage[kind] || 1) + delta);
    refreshLetterTable(kind);
}

function changeLetterPerPage(kind, value) {
    const size = Number(value);
    if (![10, 25, 50].includes(size)) return;
    letterPerPage[kind] = size;
    letterPage[kind] = 1;
    refreshLetterTable(kind);
}

function resetLetterFilters(kind) {
    ['searchInput', 'typeFilter', 'letterFrom', 'letterTo'].forEach(id => {
        const input = document.getElementById(id);
        if (input) input.value = '';
    });
    letterSort[kind] = { key: 'date', dir: 'desc' };
    letterPage[kind] = 1;
    refreshLetterTable(kind);
}

function downloadImportTemplate(kind) {
    const incoming = kind === 'incoming';
    const headers = incoming
        ? ['Nomor surat', 'Tanggal surat', 'Tanggal diterima', 'Pengirim', 'Perihal', 'Jenis surat', 'Bidang tujuan', 'Klasifikasi', 'Keterangan']
        : ['Nomor surat', 'Tanggal surat', 'Tujuan', 'Perihal', 'Pembuat', 'Jenis surat', 'Klasifikasi', 'Keterangan'];
    const csv = '\ufeff' + headers.map(value => `"${value}"`).join(';') + '\r\n';
    const link = document.createElement('a');
    link.href = URL.createObjectURL(new Blob([csv], { type: 'text/csv;charset=utf-8;' }));
    link.download = `format-surat-${kind === 'incoming' ? 'masuk' : 'keluar'}.csv`;
    link.click();
    URL.revokeObjectURL(link.href);
}

async function importLetters(event, kind) {
    const input = event.currentTarget;
    const file = input.files?.[0];
    if (!file) return;
    if (file.size > 5 * 1024 * 1024) {
        toast('Ukuran berkas impor maksimal 5 MB.');
        input.value = '';
        return;
    }
    const form = new FormData();
    form.append('kind', kind);
    form.append('file', file);
    try {
        const response = await fetch(`${API_BASE}/letters/import`, {
            method: 'POST', headers: { Accept: 'application/json', [CSRF_HEADER]: csrfToken }, body: form
        });
        const payload = await response.json().catch(() => ({}));
        await refreshCsrf();
        if (!response.ok) {
            const rows = payload.rows?.map(item => `Baris ${item.row}: ${item.error}`).join('\n');
            throw new Error(rows ? `${payload.error}\n${rows}` : payload.error || 'Impor gagal.');
        }
        await loadState();
        updateYearSelect();
        render();
        toast(`${payload.imported} surat berhasil diimpor.`);
    } catch (error) {
        toast(error.message);
    } finally {
        input.value = '';
    }
}

function exportLetters(kind, format) {
    const rows = filterLetterRows(kind);
    if (!rows.length) {
        toast('Tidak ada surat untuk diekspor.');
        return;
    }
    if (format === 'csv') exportLettersCsv(kind, rows);
    else exportLettersPdf(kind, rows);
}

function exportRows(kind, rows) {
    const incoming = kind === 'incoming';
    const header = incoming
        ? ['Nomor agenda', 'Nomor surat', 'Tanggal surat', 'Tanggal diterima', 'Pengirim', 'Perihal', 'Jenis', 'Klasifikasi', 'Publik']
        : ['Nomor surat', 'Tanggal surat', 'Tujuan', 'Perihal', 'Pembuat', 'Jenis', 'Klasifikasi', 'Publik', 'Lampiran'];
    const body = rows.map(r => incoming
        ? [r.agenda, r.number, formatDate(r.date), formatDate(r.received), r.sender, r.subject, r.type, r.classification, r.public ? 'Publik' : 'Internal']
        : [r.number, formatDate(r.date), r.recipient, r.subject, r.creator, r.type, r.classification, r.public ? 'Publik' : 'Internal', r.attachmentName || '']);
    return { header, body };
}

function exportLettersCsv(kind, rows) {
    const { header, body } = exportRows(kind, rows);
    const csvCell = value => `"${String(value ?? '').replace(/"/g, '""')}"`;
    const csv = [header, ...body].map(line => line.map(csvCell).join(';')).join('\r\n');
    const blob = new Blob(['\ufeff' + csv], { type: 'text/csv;charset=utf-8;' });
    const url = URL.createObjectURL(blob);
    const link = document.createElement('a');
    link.href = url;
    link.download = `surat-${kind === 'incoming' ? 'masuk' : 'keluar'}-${todayIso()}.csv`;
    document.body.appendChild(link);
    link.click();
    link.remove();
    setTimeout(() => URL.revokeObjectURL(url), 1000);
    toast('Ekspor CSV disiapkan.');
}

function exportLettersPdf(kind, rows) {
    const { header, body } = exportRows(kind, rows);
    const title = kind === 'incoming' ? 'Surat masuk' : 'Surat keluar';
    const win = window.open('', '_blank');
    if (!win) {
        toast('Izinkan pop-up untuk mengekspor PDF.');
        return;
    }
    win.document.write(`<!DOCTYPE html><html lang="id"><head><meta charset="UTF-8"><title>${esc(title)} · ${activeYear()}</title>
        <style>
            body{font:12px/1.5 Arial,sans-serif;color:#0c2452;margin:28px}
            h1{font-size:18px;margin:0 0 2px}p{color:#5b6d8c;margin:0 0 16px}
            table{width:100%;border-collapse:collapse}th,td{border-bottom:1px solid #dde7f6;padding:6px 7px;text-align:left;vertical-align:top}
            th{background:#f0f5ff;font-size:10px;text-transform:uppercase;letter-spacing:.5px}
        </style></head><body>
        <h1>${esc(title)} — ${activeYear()}</h1>
        <p>${rows.length} surat · dicetak ${esc(formatLongDate())}</p>
        <table><thead><tr>${header.map(label => `<th>${esc(label)}</th>`).join('')}</tr></thead>
        <tbody>${body.map(line => `<tr>${line.map(value => `<td>${esc(value || '—')}</td>`).join('')}</tr>`).join('')}</tbody></table>
        </body></html>`);
    win.document.close();
    win.focus();
    win.print();
}
