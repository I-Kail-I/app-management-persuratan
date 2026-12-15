function reportView() {
    const year = activeYear();
    return `<div class="page-head">
        <div>
            <p class="eyebrow">Ringkasan dan ekspor</p>
            <h1>Rekap &amp; laporan</h1>
            <p class="lede">Pilih rentang tanggal, tinjau rekapnya, lalu unduh sebagai CSV.</p>
        </div>
        <div class="page-actions">
            <button class="btn" type="button" onclick="downloadCsv()">${icon('download')} Unduh CSV</button>
        </div>
    </div>

    <section class="panel range-panel" aria-labelledby="rangeTitle">
        <div class="panel-head">
            <div>
                <h2 class="panel-title" id="rangeTitle">Rentang laporan</h2>
                <p class="panel-sub">Rekap menghitung surat berdasarkan tanggal terima atau tanggal surat.</p>
            </div>
            <div class="range-presets" role="group" aria-label="Pilihan rentang cepat">
                <button class="chip" type="button" data-preset="month" aria-pressed="false" onclick="setReportRange('month')">Bulan ini</button>
                <button class="chip" type="button" data-preset="quarter" aria-pressed="false" onclick="setReportRange('quarter')">Triwulan ini</button>
                <button class="chip" type="button" data-preset="year" aria-pressed="false" onclick="setReportRange('year')">Tahun ${year}</button>
            </div>
        </div>
        <div class="report-form">
            ${dateFieldHtml('fromDate', 'from', 'Dari tanggal', `${year}-01-01`, true)}
            ${dateFieldHtml('toDate', 'to', 'Sampai tanggal', `${year}-12-31`, true)}
            <button class="btn btn-primary" type="button" onclick="renderReport()">Tampilkan rekap</button>
        </div>
        <p class="field-error" id="reportRangeError" hidden></p>
    </section>

    <section class="ledger" id="reportStats" aria-live="polite" aria-label="Ringkasan laporan"></section>

    <section class="panel table-panel" aria-labelledby="reportTableTitle">
        <div class="table-toolbar">
            <div>
                <h2 class="panel-title" id="reportTableTitle">Rincian surat</h2>
                <p class="panel-sub" id="reportPeriod">Surat dalam periode terpilih</p>
            </div>
        </div>
        <div class="table-wrap" id="reportTable"></div>
    </section>`;
}

function reportRangeIso(period) {
    const now = new Date();
    const year = activeYear();
    let from;
    let to;
    if (period === 'month') {
        from = new Date(now.getFullYear(), now.getMonth(), 1);
        to = new Date(now.getFullYear(), now.getMonth() + 1, 0);
    } else if (period === 'quarter') {
        const quarterStart = Math.floor(now.getMonth() / 3) * 3;
        from = new Date(now.getFullYear(), quarterStart, 1);
        to = new Date(now.getFullYear(), quarterStart + 3, 0);
    } else {
        from = new Date(year, 0, 1);
        to = new Date(year, 11, 31);
    }
    const iso = date => `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`;
    return { from: iso(from), to: iso(to) };
}

function setReportRange(period) {
    const { from, to } = reportRangeIso(period);
    document.getElementById('fromDate').value = isoToDmy(from);
    document.getElementById('toDate').value = isoToDmy(to);
    renderReport();
}

function renderReport() {
    const fromInput = document.getElementById('fromDate');
    const toInput = document.getElementById('toDate');
    if (!fromInput || !toInput) return;
    const from = dmyToIso(fromInput.value);
    const to = dmyToIso(toInput.value);
    const error = document.getElementById('reportRangeError');
    const invalidFormat = !from || !to;
    const reversed = Boolean(from && to && from > to);
    const valid = Boolean(from && to && from <= to);

    if (error) {
        if (invalidFormat) {
            error.textContent = 'Isi tanggal dengan format dd/mm/yyyy.';
            error.hidden = false;
        } else if (reversed) {
            error.textContent = 'Tanggal awal tidak boleh setelah tanggal akhir.';
            error.hidden = false;
        } else {
            error.hidden = true;
        }
    }

    document.querySelectorAll('.range-presets .chip').forEach(chip => {
        const range = reportRangeIso(chip.dataset.preset);
        const active = valid && from === range.from && to === range.to;
        chip.classList.toggle('is-active', active);
        chip.setAttribute('aria-pressed', String(active));
    });

    const rows = valid ? [
        ...store.incoming.map(r => ({ ...r, kind: 'Surat masuk', reportDate: r.received })),
        ...store.outgoing.map(r => ({ ...r, kind: 'Surat keluar', reportDate: r.date }))
    ].filter(r => r.reportDate >= from && r.reportDate <= to).sort((a, b) => b.reportDate.localeCompare(a.reportDate)) : [];

    const stats = document.getElementById('reportStats');
    if (stats) {
        stats.innerHTML = `<article class="ledger-cell"><span class="ledger-label">Total surat</span><strong class="ledger-value">${String(rows.length).padStart(2, '0')}</strong><span class="ledger-note">${valid ? `${esc(formatDate(from))} — ${esc(formatDate(to))}` : 'Rentang tanggal belum valid'}</span></article>
            <article class="ledger-cell"><span class="ledger-label">Surat masuk</span><strong class="ledger-value">${String(rows.filter(r => r.kind === 'Surat masuk').length).padStart(2, '0')}</strong><span class="ledger-note">Pada periode laporan</span></article>
            <article class="ledger-cell"><span class="ledger-label">Surat keluar</span><strong class="ledger-value">${String(rows.filter(r => r.kind === 'Surat keluar').length).padStart(2, '0')}</strong><span class="ledger-note">Pada periode laporan</span></article>
            <article class="ledger-cell"><span class="ledger-label">Disposisi aktif</span><strong class="ledger-value">${String(store.dispositions.filter(d => d.status !== 'Selesai').length).padStart(2, '0')}</strong><span class="ledger-note">Seluruh periode, belum selesai</span></article>`;
    }
    const period = document.getElementById('reportPeriod');
    if (period) {
        period.textContent = valid
            ? `${formatDate(from)} — ${formatDate(to)} · ${rows.length} surat`
            : 'Periksa kembali rentang tanggal yang dipilih';
    }

    const table = document.getElementById('reportTable');
    if (!table) return;
    if (!valid) {
        const title = invalidFormat ? 'Tanggal belum lengkap' : 'Rentang tanggal tidak valid';
        const copy = invalidFormat
            ? 'Isi tanggal awal dan akhir dengan format dd/mm/yyyy.'
            : 'Tanggal awal harus sebelum atau sama dengan tanggal akhir.';
        table.innerHTML = `<div class="empty-state"><span class="empty-icon" aria-hidden="true">${icon('calendar')}</span><strong>${title}</strong><span>${copy}</span></div>`;
        return;
    }
    table.innerHTML = rows.length ? `<table>
        <caption class="sr-only">Rincian surat dalam periode laporan</caption>
        <thead><tr><th scope="col">Jenis</th><th scope="col">Nomor</th><th scope="col">Perihal</th><th scope="col">Asal / tujuan</th><th scope="col">Tanggal</th></tr></thead>
        <tbody>${rows.map(r => `<tr>
            <td data-label="Jenis"><span class="tag">${r.kind === 'Surat masuk' ? 'Masuk' : 'Keluar'}</span></td>
            <td class="cell-number" data-label="Nomor">${esc(r.agenda || r.number)}</td>
            <td class="cell-subject-text cell-primary" data-label="Perihal">${esc(r.subject)}</td>
            <td data-label="Asal / tujuan">${esc(r.sender || r.recipient)}</td>
            <td data-label="Tanggal"><time datetime="${esc(r.reportDate)}">${esc(formatDate(r.reportDate))}</time></td>
        </tr>`).join('')}</tbody>
    </table>` : `<div class="empty-state"><span class="empty-icon" aria-hidden="true">${icon('report')}</span><strong>Tidak ada surat pada rentang ini</strong><span>Ubah tanggal awal dan akhir, lalu tampilkan rekap kembali.</span></div>`;
}

function downloadCsv() {
    const from = dmyToIso(document.getElementById('fromDate').value);
    const to = dmyToIso(document.getElementById('toDate').value);
    if (!from || !to || from > to) {
        toast('Rentang tanggal tidak valid untuk diunduh.');
        return;
    }
    const rows = [['Jenis', 'Nomor', 'Perihal', 'Asal/Tujuan', 'Tanggal']];
    store.incoming.filter(r => r.received >= from && r.received <= to).forEach(r => rows.push(['Surat masuk', r.agenda, r.subject, r.sender, r.received]));
    store.outgoing.filter(r => r.date >= from && r.date <= to).forEach(r => rows.push(['Surat keluar', r.number, r.subject, r.recipient, r.date]));
    const csv = rows.map(row => row.map(value => {
        const cell = String(value ?? '');
        const safe = /^\s*[=+\-@]/.test(cell) ? `'${cell}` : cell;
        return '"' + safe.replaceAll('"', '""') + '"';
    }).join(',')).join('\n');
    downloadBlob(new Blob(['\ufeff' + csv], { type: 'text/csv;charset=utf-8' }), `rekap-surat-${from}-${to}.csv`);
    toast('Rekap CSV berhasil diunduh.');
}

function downloadBlob(blob, name) {
    const a = document.createElement('a');
    a.href = URL.createObjectURL(blob);
    a.download = name;
    a.click();
    URL.revokeObjectURL(a.href);
}
