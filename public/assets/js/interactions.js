let extraRecipients = [];
let lastSuggestedNumber = '';
let letterNumberTouched = false;
let letterSuggestionToken = 0;

function openReferenceForm(category = '', index = null) {
    const categories = Object.keys(store.references);
    const selectedCategory = category || categories[0] || '';
    editingReference = index === null ? null : { category, index, oldValue: store.references[category][index] };
    const current = index === null ? '' : store.references[category][index];
    const noun = selectedCategory === 'Bidang tujuan' ? 'bidang tujuan' : 'referensi';
    openModal(`${index === null ? 'Tambah' : 'Ubah'} ${noun}`, `<div class="field"><label for="refCategory">Kategori referensi</label><select id="refCategory" name="category">${categories.map(value => `<option ${value === selectedCategory ? 'selected' : ''}>${esc(value)}</option>`).join('')}</select></div>
        <div class="field"><label for="refValue">Nama ${noun}</label><input id="refValue" name="value" placeholder="Masukkan nama" value="${esc(current)}" required maxlength="180"></div>`, 'Data referensi');
    document.getElementById('recordForm').dataset.kind = 'reference';
}

async function deleteReference(category, index) {
    if (!confirm(`Hapus "${store.references[category][index]}" dari ${category}?`)) return;
    try {
        await apiRequest('references', 'DELETE', { category, value: store.references[category][index] });
        await loadState();
        refreshNav();
        render();
        toast('Referensi dihapus.');
    } catch (error) {
        toast(error.message);
    }
}

function openForm(kind, id = null, presetLetterId = null) {
    editingId = id;
    const incoming = kind === 'incoming';
    const outgoing = kind === 'outgoing';
    const disp = kind === 'disposition';
    const record = id ? (incoming ? store.incoming : store.outgoing).find(r => r.id === id) || {} : {};
    const title = disp ? 'Catat disposisi' : `${id ? 'Ubah' : 'Tambah'} surat ${incoming ? 'masuk' : 'keluar'}`;
    let form = '';

    if (incoming) {
        form = `<div class="form-grid">
            <div class="field"><label for="letterNumber">Nomor surat</label><input id="letterNumber" name="number" value="${esc(record.number || '')}" required maxlength="120" placeholder="005/UND/IV/2026"></div>
            ${dateFieldHtml('letterDate', 'date', 'Tanggal surat', record.date || todayIso(), true)}
            ${dateFieldHtml('letterReceived', 'received', 'Tanggal diterima', record.received || todayIso(), true)}
            <div class="field"><label for="letterSender">Pengirim</label><input id="letterSender" name="sender" list="recipientOptions" value="${esc(record.sender || '')}" required maxlength="180" placeholder="Nama instansi atau pengirim"><datalist id="recipientOptions">${store.references['Penerima surat'].map(v => `<option value="${esc(v)}">`).join('')}</datalist></div>
            <div class="field full"><label for="letterSubject">Perihal</label><input id="letterSubject" name="subject" value="${esc(record.subject || '')}" required maxlength="255" placeholder="Ringkasan isi surat"></div>
            <div class="field"><label for="letterType">Jenis surat</label><select id="letterType" name="type">${options(store.references['Jenis surat'], record.type)}</select></div>
            <div class="field"><label for="letterClassification">Klasifikasi</label><select id="letterClassification" name="classification">${optionsWithPlaceholder(store.references['Klasifikasi surat'] || [], record.classification, 'Pilih klasifikasi')}</select></div>
            <div class="field"><label for="letterField">Bidang tujuan</label><select id="letterField" name="field" required>${options(store.references['Bidang tujuan'] || [], record.field)}</select></div>
            <div class="field"><label for="letterNote">Keterangan</label><input id="letterNote" name="note" value="${esc(record.note || '')}" maxlength="10000" placeholder="Opsional"></div>
            <label class="check-field field full"><input name="public" type="checkbox" ${record.public ? 'checked' : ''}><span>Tampilkan surat ini di halaman publik</span></label>
        </div>`;
    } else if (outgoing) {
        const replyLetter = record.replyTo ? store.incoming.find(letter => letter.id === record.replyTo) : null;
        const restricted = isRestrictedType(record.type || '');
        const isAdmin = appRoot.dataset.userRole === 'admin';
        const creatorValue = record.creator || currentUserName();
        const creatorChoices = uniqueValues([...(store.references['Pembuat surat'] || []), currentUserName(), creatorValue]).sort((a, b) => a.localeCompare(b));
        form = `<div class="form-grid form-grid-letter">
            <div class="field">
                <label for="letterType">Jenis surat <span class="req" aria-hidden="true">*</span></label>
                <select id="letterType" name="type" required onchange="syncPublicOption();clearFieldError('letterTypeError')">${options(jenisValues(), record.type)}</select>
                <p class="field-error" id="letterTypeError" hidden></p>
            </div>
            <div class="field">
                <label for="letterNumber">Nomor surat <span class="req" aria-hidden="true">*</span></label>
                <input id="letterNumber" name="number" value="${esc(record.number || '')}" required maxlength="120" placeholder="S-044/RA/XII/2026" autocomplete="off" oninput="onLetterNumberInput()" onblur="validateLetterNumber()">
                <p class="field-error" id="letterNumberError" hidden></p>
            </div>
            ${dateFieldHtml('letterDate', 'date', 'Tanggal surat', record.date || todayIso(), true, 'letterDateError')}
            <div class="field span-2">
                <label for="recipientSearch">Tujuan <span class="req" aria-hidden="true">*</span></label>
                <input type="hidden" name="recipient" id="letterRecipient" value="${esc(record.recipient || '')}">
                <div class="combobox" id="recipientCombo">
                    <div class="combobox-input">
                        <span class="combobox-icon" aria-hidden="true">${icon('search')}</span>
                        <input id="recipientSearch" type="text" role="combobox" aria-expanded="false" aria-controls="recipientList" aria-autocomplete="list" aria-required="true" autocomplete="off" placeholder="Cari atau tambah penerima…" value="${esc(record.recipient || '')}" oninput="recipientSearchInput(this.value)" onfocus="renderRecipientOptions(this.value)" onkeydown="recipientKeydown(event)">
                    </div>
                    <ul class="combobox-list" id="recipientList" role="listbox" aria-label="Pilihan penerima surat" hidden></ul>
                </div>
                <p class="field-error" id="letterRecipientError" hidden></p>
            </div>
            <div class="field">
                <label for="letterCreator">Pembuat surat <span class="req" aria-hidden="true">*</span></label>
                ${isAdmin
                    ? `<select id="letterCreator" name="creator" required onchange="clearFieldError('letterCreatorError')">${options(creatorChoices, creatorValue)}</select>`
                    : `<div class="field-static" id="letterCreatorDisplay">${esc(creatorValue)}</div><input type="hidden" name="creator" id="letterCreator" value="${esc(creatorValue)}">`}
                ${isAdmin ? '' : '<p class="field-hint">Tidak dapat diubah oleh operator.</p>'}
                <p class="field-error" id="letterCreatorError" hidden></p>
            </div>
            <div class="field">
                <label for="letterClassification">Klasifikasi</label>
                <select id="letterClassification" name="classification">${optionsWithPlaceholder(classificationValues(), record.classification, 'Pilih klasifikasi')}</select>
            </div>
            <div class="field span-2">
                <label for="replyLetterSearch">Membalas surat masuk <span class="hint-inline">(opsional)</span></label>
                <input type="hidden" name="replyTo" id="replyTo" value="${esc(record.replyTo || '')}">
                <div class="combobox" id="replyLetterCombo">
                    <div class="combobox-input">
                        <span class="combobox-icon" aria-hidden="true">${icon('inbox')}</span>
                        <input id="replyLetterSearch" type="text" role="combobox" aria-expanded="false" aria-controls="replyLetterList" aria-autocomplete="list" autocomplete="off" placeholder="Cari nomor atau perihal surat masuk…" value="${replyLetter ? esc(`${replyLetter.agenda || replyLetter.number} — ${replyLetter.subject}`) : ''}" oninput="replySearchInput(this.value)" onfocus="renderReplyOptions(this.value)" onkeydown="replyKeydown(event)">
                    </div>
                    <ul class="combobox-list" id="replyLetterList" role="listbox" aria-label="Pilihan surat masuk yang dibalas" hidden></ul>
                </div>
            </div>
            <div class="field full">
                <label for="letterSubject">Perihal <span class="req" aria-hidden="true">*</span></label>
                <textarea id="letterSubject" name="subject" class="textarea-short" required maxlength="255" placeholder="Ringkasan isi surat" oninput="clearFieldError('letterSubjectError')">${esc(record.subject || '')}</textarea>
                <p class="field-error" id="letterSubjectError" hidden></p>
            </div>
            <div class="field full">
                <label for="letterFile">Lampiran</label>
                <input type="hidden" name="attachment" id="letterAttachment" value="${esc(record.attachment || '')}">
                <input type="hidden" name="attachmentName" id="letterAttachmentName" value="${esc(record.attachmentName || '')}">
                <div class="dropzone" id="letterDropzone" role="button" tabindex="0" onclick="document.getElementById('letterFile').click()" onkeydown="dropzoneKeydown(event)" ondragover="handleDropzoneOver(event)" ondragleave="handleDropzoneLeave(event)" ondrop="handleDropzoneDrop(event)">
                    <span class="dropzone-icon" aria-hidden="true">${icon('upload')}</span>
                    <span class="dropzone-copy"><strong>Tarik berkas ke sini</strong> atau klik untuk memilih</span>
                    <span class="dropzone-hint">PDF, JPG, atau PNG · maks 10 MB</span>
                </div>
                <input id="letterFile" type="file" accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png" hidden onchange="handleLetterFile(this.files[0])">
                <div class="attachment-chip" id="letterAttachmentPreview" ${record.attachment ? '' : 'hidden'}>
                    ${icon('file')}
                    <span id="letterAttachmentLabel">${esc(record.attachmentName || record.attachment || '')}</span>
                    <button class="attachment-remove" type="button" onclick="removeLetterAttachment(event)" aria-label="Hapus lampiran">×</button>
                </div>
                <p class="field-error" id="letterAttachmentError" hidden></p>
            </div>
            <div class="field full">
                <label for="letterNote">Keterangan</label>
                <textarea id="letterNote" name="note" class="textarea-short" maxlength="10000" placeholder="Catatan tambahan (opsional)">${esc(record.note || '')}</textarea>
            </div>
            <div class="field full public-field">
                <label class="check-field" for="letterPublic">
                    <input id="letterPublic" name="public" type="checkbox" ${record.public && !restricted ? 'checked' : ''} ${restricted ? 'disabled' : ''} onchange="clearFieldError('letterPublicError')">
                    <span>Publik</span>
                </label>
                <p class="field-hint">Surat akan terlihat oleh pengunjung tanpa login.</p>
                <p class="field-warning" id="letterPublicWarning" ${restricted ? '' : 'hidden'}>Jenis surat ini bersifat internal atau rahasia sehingga tidak dapat dipublikasikan.</p>
            </div>
        </div>`;
    } else {
        const targetOptions = store.references['Bidang tujuan'] || [];
        form = `<div class="form-grid form-grid-relaxed">
            <div class="field full">
                <label for="dispLetterSearch">Surat masuk <span class="req" aria-hidden="true">*</span></label>
                <input type="hidden" id="dispLetter" name="letterId" value="${esc(presetLetterId || '')}">
                <div class="combobox" id="dispLetterCombo">
                    <div class="combobox-input">
                        <span class="combobox-icon" aria-hidden="true">${icon('search')}</span>
                        <input id="dispLetterSearch" type="text" role="combobox" aria-expanded="false" aria-controls="dispLetterList" aria-autocomplete="list" aria-required="true" autocomplete="off" placeholder="Cari nomor surat atau perihal…" value="">
                    </div>
                    <ul class="combobox-list" id="dispLetterList" role="listbox" aria-label="Pilihan surat masuk" hidden></ul>
                </div>
                <p class="field-hint" id="dispLetterLockNote" hidden>Surat dipilih dari halaman detail dan tidak dapat diubah.</p>
                <p class="field-error" id="dispLetterError" hidden></p>
                <div class="letter-preview" id="dispLetterPreview" hidden></div>
            </div>
            <div class="field full">
                <label id="dispTargetsLabel">Tujuan disposisi <span class="req" aria-hidden="true">*</span></label>
                <div class="multi-select" id="dispTargets" role="group" aria-labelledby="dispTargetsLabel" aria-required="true">
                    ${targetOptions.length
                        ? targetOptions.map(value => `<label class="multi-option"><input type="checkbox" name="targets" value="${esc(value)}" onchange="clearFieldError('dispTargetsError')"><span>${esc(value)}</span></label>`).join('')
                        : '<p class="hint">Belum ada data Bidang tujuan. Tambahkan dulu melalui menu Bidang tujuan.</p>'}
                </div>
                <p class="field-error" id="dispTargetsError" hidden></p>
            </div>
            <div class="field">
                <label for="dispDate">Tanggal disposisi <span class="req" aria-hidden="true">*</span></label>
                <div class="date-control">
                    <input id="dispDate" name="date" type="text" inputmode="numeric" aria-required="true" autocomplete="off" placeholder="dd/mm/yyyy" value="${isoToDmy(todayIso())}" onchange="validateDeadline()">
                    <button class="date-trigger" type="button" aria-label="Buka kalender tanggal disposisi" onclick="openDatePicker('dispDate','dispDateNative')">${icon('calendar')}</button>
                    <input id="dispDateNative" class="date-native" type="date" tabindex="-1" aria-hidden="true" onchange="syncDateFromPicker(this,'dispDate')">
                </div>
                <p class="field-error" id="dispDateError" hidden></p>
            </div>
            <div class="field">
                <label for="dispDeadline">Batas waktu</label>
                <div class="date-control">
                    <input id="dispDeadline" name="deadline" type="text" inputmode="numeric" autocomplete="off" placeholder="dd/mm/yyyy" onchange="validateDeadline()">
                    <button class="date-trigger" type="button" aria-label="Buka kalender batas waktu" onclick="openDatePicker('dispDeadline','dispDeadlineNative')">${icon('calendar')}</button>
                    <input id="dispDeadlineNative" class="date-native" type="date" tabindex="-1" aria-hidden="true" onchange="syncDateFromPicker(this,'dispDeadline')">
                </div>
                <div class="chip-row" aria-label="Pilihan cepat batas waktu">
                    <button class="chip" type="button" onclick="setDeadlineDays(3)">3 hari</button>
                    <button class="chip" type="button" onclick="setDeadlineDays(7)">1 minggu</button>
                </div>
                <p class="field-error" id="dispDeadlineError" hidden></p>
            </div>
            <div class="field full">
                <label for="dispRecipients">Penerima notifikasi <span class="req" aria-hidden="true">*</span></label>
                <select id="dispRecipients" multiple size="4" required>${(store.activeUsers || []).map(user => `<option value="${user.id}" ${user.id === Number(appRoot.dataset.userId) ? 'selected' : ''}>${esc(user.full_name)} (${esc(user.role)})</option>`).join('')}</select>
                <p class="field-hint">Pilih satu atau beberapa pengguna; notifikasi browser hanya muncul saat mereka membuka aplikasi.</p>
            </div>
            <div class="field full">
                <label for="dispInstruction">Instruksi <span class="req" aria-hidden="true">*</span></label>
                <div class="chip-row chip-row-tight" aria-label="Pilihan cepat instruksi">
                    <button class="chip" type="button" onclick="applyInstructionChip('Untuk diproses')">Untuk diproses</button>
                    <button class="chip" type="button" onclick="applyInstructionChip('Segera tindak lanjuti')">Segera tindak lanjuti</button>
                    <button class="chip" type="button" onclick="applyInstructionChip('Mohon tanggapan')">Mohon tanggapan</button>
                    <button class="chip" type="button" onclick="applyInstructionChip('Arsipkan')">Arsipkan</button>
                </div>
                <textarea id="dispInstruction" name="instruction" maxlength="10000" aria-required="true" placeholder="Tuliskan arahan tindak lanjut" oninput="clearFieldError('dispInstructionError')"></textarea>
                <p class="field-error" id="dispInstructionError" hidden></p>
            </div>
        </div>`;
    }

    openModal(title, form, disp ? 'Tindak lanjut' : '', incoming || outgoing ? 'letter' : '');
    const submit = document.getElementById('submitRecord');
    submit.textContent = id ? 'Simpan perubahan' : disp ? 'Simpan disposisi' : 'Simpan surat';
    const recordForm = document.getElementById('recordForm');
    recordForm.dataset.kind = kind;
    const addAgain = document.getElementById('submitRecordAgain');
    if (disp) {
        recordForm.setAttribute('novalidate', '');
        if (addAgain) {
            addAgain.hidden = false;
            addAgain.onclick = () => {
                recordForm.dataset.addAgain = '1';
                recordForm.requestSubmit();
            };
        }
        initDispositionForm(presetLetterId);
    } else {
        if (outgoing) recordForm.setAttribute('novalidate', '');
        else recordForm.removeAttribute('novalidate');
        if (addAgain) {
            addAgain.hidden = Boolean(id);
            addAgain.onclick = () => {
                recordForm.dataset.addAgain = '1';
                recordForm.requestSubmit();
            };
        }
        if (outgoing) {
            letterNumberTouched = Boolean(id);
            lastSuggestedNumber = '';
            initOutgoingForm(Boolean(id));
        }
    }
}

function options(values, selected) {
    const choices = selected && !values.includes(selected) ? [selected, ...values] : values;
    return choices.map(v => `<option ${v === selected ? 'selected' : ''}>${esc(v)}</option>`).join('');
}

function optionsWithPlaceholder(values, selected, placeholder) {
    const choices = selected && !values.includes(selected) ? [selected, ...values] : values;
    return `<option value="">${esc(placeholder)}</option>`
        + choices.map(v => `<option value="${esc(v)}" ${v === selected ? 'selected' : ''}>${esc(v)}</option>`).join('');
}

function uniqueValues(values) {
    const seen = new Set();
    return values.map(value => String(value || '').trim()).filter(value => {
        if (!value) return false;
        const key = value.toLowerCase();
        if (seen.has(key)) return false;
        seen.add(key);
        return true;
    });
}

function jenisValues() {
    return uniqueValues([
        ...(store.references['Jenis surat'] || []),
        ...store.incoming.map(letter => letter.type),
        ...store.outgoing.map(letter => letter.type),
    ]).sort((a, b) => a.localeCompare(b));
}

function classificationValues() {
    return uniqueValues([
        ...(store.references['Klasifikasi surat'] || []),
        ...store.incoming.map(letter => letter.classification),
        ...store.outgoing.map(letter => letter.classification),
    ]).sort((a, b) => a.localeCompare(b));
}

function recipientSuggestions() {
    return uniqueValues([
        ...extraRecipients,
        ...(store.references['Penerima surat'] || []),
        ...store.outgoing.map(letter => letter.recipient),
        ...store.incoming.map(letter => letter.sender),
    ]).sort((a, b) => a.localeCompare(b));
}

function isRestrictedType(type = '') {
    return /internal|rahasia|confidential|terbatas/i.test(String(type));
}

function syncPublicOption() {
    const type = document.getElementById('letterType')?.value || '';
    const checkbox = document.getElementById('letterPublic');
    const warning = document.getElementById('letterPublicWarning');
    const restricted = isRestrictedType(type);
    if (checkbox) {
        checkbox.disabled = restricted;
        if (restricted) checkbox.checked = false;
    }
    if (warning) warning.hidden = !restricted;
}

function initOutgoingForm(editing = false) {
    const dateInput = document.getElementById('letterDate');
    dateInput?.addEventListener('change', () => suggestLetterNumber());
    syncPublicOption();
    if (!editing) suggestLetterNumber();
}

function onLetterNumberInput() {
    letterNumberTouched = true;
    clearFieldError('letterNumberError');
}

async function suggestLetterNumber() {
    const input = document.getElementById('letterNumber');
    const dateInput = document.getElementById('letterDate');
    if (!input || !dateInput) return;
    const date = dmyToIso(dateInput.value);
    if (!date || letterNumberTouched) return;

    const token = ++letterSuggestionToken;
    try {
        const payload = await apiRequest(`outgoing/next-number?date=${encodeURIComponent(date)}`);
        if (token !== letterSuggestionToken) return;
        applySuggestedNumber(payload?.number || fallbackNextNumber(date));
    } catch (error) {
        if (token !== letterSuggestionToken) return;
        applySuggestedNumber(fallbackNextNumber(date));
    }
}

function applySuggestedNumber(number) {
    const input = document.getElementById('letterNumber');
    if (!input || !number || letterNumberTouched) return;
    input.value = number;
    lastSuggestedNumber = number;
    clearFieldError('letterNumberError');
}

function fallbackNextNumber(date) {
    const year = Number(String(date).slice(0, 4));
    const month = Number(String(date).slice(5, 7));
    const months = ['', 'I', 'II', 'III', 'IV', 'V', 'VI', 'VII', 'VIII', 'IX', 'X', 'XI', 'XII'];
    let highest = 0;
    store.outgoing.forEach(letter => {
        const match = String(letter.number || '').match(/^S-(\d{1,5})\/RA\//i);
        if (match && String(letter.date || '').slice(0, 4) === String(year)) {
            highest = Math.max(highest, Number(match[1]));
        }
    });
    return `S-${String(highest + 1).padStart(3, '0')}/RA/${months[month] || 'I'}/${year}`;
}

function duplicateLetterNumber(value) {
    const needle = String(value || '').trim().toLowerCase();
    return store.outgoing.some(letter => String(letter.id) !== String(editingId)
        && String(letter.number || '').trim().toLowerCase() === needle);
}

function validateLetterNumber() {
    const input = document.getElementById('letterNumber');
    if (!input) return true;
    const value = input.value.trim();
    if (!value) {
        setFieldError('letterNumberError', 'Nomor surat wajib diisi.');
        return false;
    }
    if (duplicateLetterNumber(value)) {
        setFieldError('letterNumberError', 'Nomor surat ini sudah digunakan. Gunakan nomor lain.');
        return false;
    }
    clearFieldError('letterNumberError');
    return true;
}

function recipientSearchInput(value) {
    const hidden = document.getElementById('letterRecipient');
    if (hidden && hidden.value.trim().toLowerCase() !== String(value || '').trim().toLowerCase()) hidden.value = '';
    clearFieldError('letterRecipientError');
    renderRecipientOptions(value);
}

function renderRecipientOptions(query = '') {
    const list = document.getElementById('recipientList');
    const search = document.getElementById('recipientSearch');
    if (!list || !search) return;
    const needle = String(query || '').trim().toLowerCase();
    const suggestions = recipientSuggestions();
    const matches = suggestions.filter(value => !needle || value.toLowerCase().includes(needle)).slice(0, 30);
    const exact = suggestions.some(value => value.toLowerCase() === needle);
    const items = matches.map(value => `<li class="combobox-option" role="option" tabindex="-1" aria-selected="false" onclick="selectRecipient(${jsString(value)})">
            <strong>${esc(value)}</strong><small>Penerima surat</small>
        </li>`);
    if (needle && !exact) {
        items.push(`<li class="combobox-option combobox-add" role="option" tabindex="-1" aria-selected="false" onclick="selectRecipient(${jsString(String(query).trim())})">
                <strong>+ Tambah “${esc(String(query).trim())}”</strong><small>Gunakan penerima baru</small>
            </li>`);
    }
    list.innerHTML = items.length ? items.join('') : '<li class="combobox-empty" role="option" aria-disabled="true">Belum ada penerima yang cocok.</li>';
    list.hidden = false;
    search.setAttribute('aria-expanded', 'true');
}

function selectRecipient(value) {
    const hidden = document.getElementById('letterRecipient');
    const search = document.getElementById('recipientSearch');
    if (!hidden || !search) return;
    const clean = String(value || '').trim();
    if (!clean) return;
    if (!recipientSuggestions().some(item => item.toLowerCase() === clean.toLowerCase())) {
        extraRecipients.push(clean);
    }
    hidden.value = clean;
    search.value = clean;
    clearFieldError('letterRecipientError');
    closeRecipientCombo();
}

function closeRecipientCombo() {
    const list = document.getElementById('recipientList');
    const search = document.getElementById('recipientSearch');
    if (list) list.hidden = true;
    if (search) search.setAttribute('aria-expanded', 'false');
}

function recipientKeydown(event) {
    if (event.key === 'ArrowDown') {
        event.preventDefault();
        const list = document.getElementById('recipientList');
        if (list?.hidden) renderRecipientOptions(event.target.value);
        list?.querySelector('.combobox-option')?.focus();
    } else if (event.key === 'Escape') {
        closeRecipientCombo();
    }
}

function replySearchInput(value) {
    const hidden = document.getElementById('replyTo');
    if (hidden) hidden.value = '';
    renderReplyOptions(value);
}

function renderReplyOptions(query = '') {
    const list = document.getElementById('replyLetterList');
    const search = document.getElementById('replyLetterSearch');
    if (!list || !search) return;
    const needle = String(query || '').trim().toLowerCase();
    const letters = store.incoming.filter(letter => {
        const haystack = [letter.agenda, letter.number, letter.subject, letter.sender].join(' ').toLowerCase();
        return !needle || haystack.includes(needle);
    }).slice(0, 40);
    list.innerHTML = letters.length
        ? letters.map(letter => `<li class="combobox-option" role="option" tabindex="-1" aria-selected="false" onclick="selectReplyLetter(${jsString(letter.id)})">
                <span class="combo-agenda">${esc(letter.agenda || letter.number)}${letter.number && letter.number !== letter.agenda ? ` · ${esc(letter.number)}` : ''}</span>
                <strong>${esc(letter.subject)}</strong>
                <small>${esc(letter.sender)} · diterima ${esc(formatDate(letter.received))}</small>
            </li>`).join('')
        : '<li class="combobox-empty" role="option" aria-disabled="true">Tidak ada surat masuk yang cocok.</li>';
    list.hidden = false;
    search.setAttribute('aria-expanded', 'true');
}

function selectReplyLetter(id) {
    const letter = store.incoming.find(item => String(item.id) === String(id));
    const hidden = document.getElementById('replyTo');
    const search = document.getElementById('replyLetterSearch');
    if (!letter || !hidden || !search) return;
    hidden.value = letter.id;
    search.value = `${letter.agenda || letter.number} — ${letter.subject}`;
    closeReplyCombo();
}

function closeReplyCombo() {
    const list = document.getElementById('replyLetterList');
    const search = document.getElementById('replyLetterSearch');
    if (list) list.hidden = true;
    if (search) search.setAttribute('aria-expanded', 'false');
}

function replyKeydown(event) {
    if (event.key === 'ArrowDown') {
        event.preventDefault();
        const list = document.getElementById('replyLetterList');
        if (list?.hidden) renderReplyOptions(event.target.value);
        list?.querySelector('.combobox-option')?.focus();
    } else if (event.key === 'Escape') {
        closeReplyCombo();
    }
}

function dropzoneKeydown(event) {
    if (event.key === 'Enter' || event.key === ' ') {
        event.preventDefault();
        document.getElementById('letterFile')?.click();
    }
}

function handleDropzoneOver(event) {
    event.preventDefault();
    document.getElementById('letterDropzone')?.classList.add('is-dragging');
}

function handleDropzoneLeave(event) {
    event.preventDefault();
    document.getElementById('letterDropzone')?.classList.remove('is-dragging');
}

function handleDropzoneDrop(event) {
    event.preventDefault();
    document.getElementById('letterDropzone')?.classList.remove('is-dragging');
    const file = event.dataTransfer?.files?.[0];
    if (file) handleLetterFile(file);
}

async function handleLetterFile(file) {
    if (!file) return;
    const errorId = 'letterAttachmentError';
    clearFieldError(errorId);
    const allowed = ['application/pdf', 'image/jpeg', 'image/png'];
    const extension = String(file.name || '').split('.').pop().toLowerCase();
    if (!allowed.includes(file.type) && !['pdf', 'jpg', 'jpeg', 'png'].includes(extension)) {
        setFieldError(errorId, 'Lampiran harus berupa PDF, JPG, atau PNG.');
        return;
    }
    if (file.size > 10 * 1024 * 1024) {
        setFieldError(errorId, 'Ukuran berkas maksimal 10 MB.');
        return;
    }

    const dropzone = document.getElementById('letterDropzone');
    const copy = dropzone?.querySelector('.dropzone-copy');
    const originalCopy = copy ? copy.innerHTML : '';
    dropzone?.classList.add('is-uploading');
    if (copy) copy.textContent = 'Mengunggah berkas…';
    try {
        const payload = await apiUpload('outgoing/attachment', file);
        const pathInput = document.getElementById('letterAttachment');
        const nameInput = document.getElementById('letterAttachmentName');
        const preview = document.getElementById('letterAttachmentPreview');
        const label = document.getElementById('letterAttachmentLabel');
        if (pathInput) pathInput.value = payload?.path || '';
        if (nameInput) nameInput.value = payload?.name || '';
        if (label) label.textContent = payload?.name || payload?.path || file.name;
        if (preview) preview.hidden = false;
        const fileInput = document.getElementById('letterFile');
        if (fileInput) fileInput.value = '';
        dropzone?.classList.add('is-filled');
    } catch (error) {
        setFieldError(errorId, error.message);
    } finally {
        dropzone?.classList.remove('is-uploading');
        if (copy) copy.innerHTML = originalCopy;
    }
}

function removeLetterAttachment(event) {
    event.stopPropagation();
    const pathInput = document.getElementById('letterAttachment');
    const nameInput = document.getElementById('letterAttachmentName');
    const preview = document.getElementById('letterAttachmentPreview');
    const fileInput = document.getElementById('letterFile');
    if (pathInput) pathInput.value = '';
    if (nameInput) nameInput.value = '';
    if (preview) preview.hidden = true;
    if (fileInput) fileInput.value = '';
    document.getElementById('letterDropzone')?.classList.remove('is-filled');
    clearFieldError('letterAttachmentError');
}

function validateLetterForm(form) {
    let valid = true;
    let firstInvalid = null;
    const fail = (errorId, control, message) => {
        setFieldError(errorId, message);
        firstInvalid = firstInvalid || control;
        valid = false;
    };

    const type = form.querySelector('[name="type"]');
    if (!type?.value) fail('letterTypeError', type, 'Pilih jenis surat.');
    else clearFieldError('letterTypeError');

    const number = document.getElementById('letterNumber');
    const numberValue = number?.value.trim() || '';
    if (!numberValue) fail('letterNumberError', number, 'Nomor surat wajib diisi.');
    else if (duplicateLetterNumber(numberValue)) fail('letterNumberError', number, 'Nomor surat ini sudah digunakan. Gunakan nomor lain.');
    else clearFieldError('letterNumberError');

    const dateInput = document.getElementById('letterDate');
    if (!dmyToIso(dateInput?.value)) fail('letterDateError', dateInput, 'Masukkan tanggal yang valid (dd/mm/yyyy).');
    else clearFieldError('letterDateError');

    const recipient = document.getElementById('letterRecipient');
    const recipientSearch = document.getElementById('recipientSearch');
    if (!recipient?.value.trim() && recipientSearch?.value.trim()) {
        const match = recipientSuggestions().find(value => value.toLowerCase() === recipientSearch.value.trim().toLowerCase());
        if (match && recipient) recipient.value = match;
    }
    if (!recipient?.value.trim()) fail('letterRecipientError', recipientSearch, 'Pilih penerima dari daftar atau tambahkan penerima baru.');
    else clearFieldError('letterRecipientError');

    const subject = document.getElementById('letterSubject');
    if (!subject?.value.trim()) fail('letterSubjectError', subject, 'Perihal wajib diisi.');
    else clearFieldError('letterSubjectError');

    const creator = form.querySelector('[name="creator"]');
    if (!creator?.value.trim()) fail('letterCreatorError', creator, 'Pembuat surat wajib diisi.');
    else clearFieldError('letterCreatorError');

    if (firstInvalid) firstInvalid.focus();
    return valid;
}

function editRecord(id, kind) {
    openForm(kind, id);
}

function initDispositionForm(presetLetterId = null) {
    const combo = document.getElementById('dispLetterCombo');
    const search = document.getElementById('dispLetterSearch');
    const list = document.getElementById('dispLetterList');
    const hidden = document.getElementById('dispLetter');
    if (!combo || !search || !list || !hidden) return;

    if (presetLetterId) selectDispositionLetter(presetLetterId, true);

    search.addEventListener('input', () => {
        if (combo.dataset.locked === '1') return;
        hidden.value = '';
        renderLetterPreview(null);
        clearFieldError('dispLetterError');
        renderLetterOptions(search.value);
    });
    search.addEventListener('focus', () => {
        if (combo.dataset.locked !== '1') renderLetterOptions(search.value);
    });
    search.addEventListener('keydown', event => {
        if (event.key === 'ArrowDown') {
            event.preventDefault();
            if (list.hidden) renderLetterOptions(search.value);
            list.querySelector('.combobox-option')?.focus();
        } else if (event.key === 'Escape') {
            closeLetterCombo();
        }
    });
    list.addEventListener('keydown', event => {
        const options = [...list.querySelectorAll('.combobox-option')];
        const index = options.indexOf(document.activeElement);
        if (event.key === 'ArrowDown') {
            event.preventDefault();
            (options[index + 1] || options[0])?.focus();
        } else if (event.key === 'ArrowUp') {
            event.preventDefault();
            (options[index - 1] || options[options.length - 1])?.focus();
        } else if (event.key === 'Enter') {
            event.preventDefault();
            document.activeElement.click();
        } else if (event.key === 'Escape') {
            event.preventDefault();
            closeLetterCombo();
            search.focus();
        }
    });
}

function renderLetterOptions(query = '') {
    const list = document.getElementById('dispLetterList');
    const search = document.getElementById('dispLetterSearch');
    if (!list || !search) return;
    const needle = String(query || '').trim().toLowerCase();
    const letters = store.incoming.filter(letter => {
        const haystack = [letter.agenda, letter.number, letter.subject, letter.sender].join(' ').toLowerCase();
        return !needle || haystack.includes(needle);
    }).slice(0, 40);

    list.innerHTML = letters.length
        ? letters.map(letter => `<li class="combobox-option" role="option" tabindex="-1" aria-selected="false" onclick="selectDispositionLetter(${jsString(letter.id)})">
                <span class="combo-agenda">${esc(letter.agenda || letter.number)}${letter.number && letter.number !== letter.agenda ? ` · ${esc(letter.number)}` : ''}</span>
                <strong>${esc(letter.subject)}</strong>
                <small>${esc(letter.sender)} · diterima ${esc(formatDate(letter.received))}</small>
            </li>`).join('')
        : '<li class="combobox-empty" role="option" aria-disabled="true">Tidak ada surat yang cocok.</li>';
    list.hidden = false;
    search.setAttribute('aria-expanded', 'true');
}

function selectDispositionLetter(id, lock = false) {
    const letter = store.incoming.find(item => item.id === id);
    const combo = document.getElementById('dispLetterCombo');
    const search = document.getElementById('dispLetterSearch');
    const hidden = document.getElementById('dispLetter');
    if (!letter || !combo || !search || !hidden) return;

    hidden.value = letter.id;
    search.value = `${letter.agenda || letter.number} — ${letter.subject}`;
    if (lock) {
        combo.dataset.locked = '1';
        search.readOnly = true;
        search.classList.add('is-locked');
        const note = document.getElementById('dispLetterLockNote');
        if (note) note.hidden = false;
    }
    renderLetterPreview(letter);
    clearFieldError('dispLetterError');
    closeLetterCombo();
}

function renderLetterPreview(letter) {
    const host = document.getElementById('dispLetterPreview');
    if (!host) return;
    if (!letter) {
        host.hidden = true;
        host.innerHTML = '';
        return;
    }
    host.hidden = false;
    host.innerHTML = `<p class="preview-kicker">Surat terpilih</p>
        <strong>${esc(letter.subject)}</strong>
        <span>${esc(letter.number || letter.agenda)} · ${esc(letter.sender || '—')}</span>
        <span>Diterima ${esc(formatDate(letter.received))}</span>`;
}

function closeLetterCombo() {
    const list = document.getElementById('dispLetterList');
    const search = document.getElementById('dispLetterSearch');
    if (list) list.hidden = true;
    if (search) search.setAttribute('aria-expanded', 'false');
}

function applyInstructionChip(text) {
    const textarea = document.getElementById('dispInstruction');
    if (!textarea) return;
    const current = textarea.value.trim();
    if (!current) {
        textarea.value = text;
    } else if (!current.toLowerCase().includes(text.toLowerCase())) {
        textarea.value = `${current.replace(/[.;\s]+$/, '')}. ${text}`;
    }
    textarea.focus();
    clearFieldError('dispInstructionError');
}

function setDeadlineDays(days) {
    const dateInput = document.getElementById('dispDate');
    const deadline = document.getElementById('dispDeadline');
    if (!deadline) return;
    const start = dmyToIso(dateInput?.value) || todayIso();
    deadline.value = isoToDmy(addDaysIso(start, days));
    validateDeadline();
}

function openDatePicker(textId, nativeId) {
    const text = document.getElementById(textId);
    const native = document.getElementById(nativeId);
    if (!text || !native) return;
    native.value = dmyToIso(text.value) || todayIso();
    try {
        if (typeof native.showPicker === 'function') native.showPicker();
        else native.click();
    } catch (error) {
        native.click();
    }
}

function syncDateFromPicker(native, textId) {
    const text = document.getElementById(textId);
    if (!text || !native.value) return;
    text.value = isoToDmy(native.value);
    text.dispatchEvent(new Event('change', { bubbles: true }));
}

function validateDeadline() {
    const deadlineInput = document.getElementById('dispDeadline');
    if (!deadlineInput) return true;
    const raw = deadlineInput.value.trim();
    if (!raw) {
        clearFieldError('dispDeadlineError');
        return true;
    }
    const deadline = dmyToIso(raw);
    if (!deadline) {
        setFieldError('dispDeadlineError', 'Gunakan format dd/mm/yyyy.');
        return false;
    }
    const date = dmyToIso(document.getElementById('dispDate')?.value);
    if (date && deadline < date) {
        setFieldError('dispDeadlineError', 'Batas waktu tidak boleh sebelum tanggal disposisi.');
        return false;
    }
    clearFieldError('dispDeadlineError');
    return true;
}

function setFieldError(id, message) {
    const error = document.getElementById(id);
    if (!error) return;
    error.textContent = message;
    error.hidden = false;
}

function clearFieldError(id) {
    const error = document.getElementById(id);
    if (!error) return;
    error.textContent = '';
    error.hidden = true;
}

function validateDispositionForm(form) {
    let valid = true;
    let firstInvalid = null;

    const letterId = form.querySelector('[name="letterId"]')?.value || '';
    if (!letterId) {
        setFieldError('dispLetterError', 'Pilih surat masuk terlebih dahulu.');
        firstInvalid = firstInvalid || document.getElementById('dispLetterSearch');
        valid = false;
    } else {
        clearFieldError('dispLetterError');
    }

    if (!form.querySelector('[name="targets"]:checked')) {
        setFieldError('dispTargetsError', 'Pilih minimal satu bidang tujuan.');
        firstInvalid = firstInvalid || document.getElementById('dispTargets');
        valid = false;
    } else {
        clearFieldError('dispTargetsError');
    }

    const dateInput = document.getElementById('dispDate');
    if (!dmyToIso(dateInput?.value)) {
        setFieldError('dispDateError', 'Masukkan tanggal yang valid (dd/mm/yyyy).');
        firstInvalid = firstInvalid || dateInput;
        valid = false;
    } else {
        clearFieldError('dispDateError');
    }

    const instruction = document.getElementById('dispInstruction');
    if (!instruction?.value.trim()) {
        setFieldError('dispInstructionError', 'Instruksi disposisi wajib diisi.');
        firstInvalid = firstInvalid || instruction;
        valid = false;
    } else {
        clearFieldError('dispInstructionError');
    }

    if (!validateDeadline()) {
        firstInvalid = firstInvalid || document.getElementById('dispDeadline');
        valid = false;
    }

    if (firstInvalid) firstInvalid.focus();
    return valid;
}

function resetDispositionFormAfterSave() {
    const form = document.getElementById('recordForm');
    if (!form) return;
    form.querySelectorAll('[name="targets"]').forEach(checkbox => { checkbox.checked = false; });
    const instruction = document.getElementById('dispInstruction');
    if (instruction) instruction.value = '';
    const dateInput = document.getElementById('dispDate');
    if (dateInput) dateInput.value = isoToDmy(todayIso());
    const deadline = document.getElementById('dispDeadline');
    if (deadline) deadline.value = '';
    ['dispLetterError', 'dispTargetsError', 'dispDateError', 'dispDeadlineError', 'dispInstructionError'].forEach(clearFieldError);

    if (document.getElementById('dispLetterCombo')?.dataset.locked !== '1') {
        const hidden = document.getElementById('dispLetter');
        const search = document.getElementById('dispLetterSearch');
        if (hidden) hidden.value = '';
        if (search) search.value = '';
        renderLetterPreview(null);
    }
    instruction?.focus();
}

async function saveForm(event) {
    if (event.currentTarget.dataset.kind === 'user') return saveUserForm(event);
    event.preventDefault();
    const form = event.currentTarget;
    const kind = form.dataset.kind;
    const isLetterKind = kind === 'incoming' || kind === 'outgoing';
    const addAgain = (kind === 'disposition' || isLetterKind) && form.dataset.addAgain === '1';
    form.dataset.addAgain = '';
    if (kind === 'disposition' && !validateDispositionForm(form)) {
        toast('Lengkapi isian yang ditandai.');
        return;
    }
    if (kind === 'outgoing' && !validateLetterForm(form)) {
        toast('Lengkapi isian yang ditandai.');
        return;
    }

    const data = Object.fromEntries(new FormData(form).entries());
    const isEditing = Boolean(editingId);
    const wasEditingReference = Boolean(editingReference);
    data.public = form.querySelector('[name="public"]')?.checked || false;

    const letterKind = isLetterKind;
    if (letterKind) {
        for (const key of ['date', 'received']) {
            const input = form.querySelector(`input[name="${key}"]`);
            if (!input) continue;
            if (!dmyToIso(input.value)) {
                input.setCustomValidity('Gunakan format dd/mm/yyyy.');
                input.reportValidity();
                return;
            }
            input.setCustomValidity('');
        }
    }

    let path = kind;
    let method = 'POST';
    let payload = data;
    if (kind === 'reference') {
        path = 'references';
        if (editingReference) {
            method = 'PUT';
            payload = { category: editingReference.category, oldValue: editingReference.oldValue, value: data.value };
        }
    } else if (kind === 'disposition') {
        path = 'dispositions';
        const targets = [...form.querySelectorAll('[name="targets"]:checked')].map(input => input.value);
        payload = {
            letterId: data.letterId,
            target: targets.join(', '),
            instruction: data.instruction,
            date: dmyToIso(data.date),
            deadline: data.deadline ? dmyToIso(data.deadline) : '',
            recipientUserIds: [...form.querySelector('#dispRecipients').selectedOptions].map(option => Number(option.value)),
        };
    } else {
        payload = { ...data };
        if ('date' in payload) payload.date = dmyToIso(payload.date) || '';
        if ('received' in payload) payload.received = dmyToIso(payload.received) || '';
        if (editingId) {
            method = 'PUT';
            path += `/${encodeURIComponent(editingId)}`;
        }
    }

    try {
        await apiRequest(path, method, payload);
        if (addAgain && kind === 'disposition') {
            await loadState();
            updateYearSelect();
            refreshNav();
            render();
            resetDispositionFormAfterSave();
            toast('Disposisi dicatat. Silakan tambah lagi.');
            editingReference = null;
            return;
        }
        if (addAgain && isLetterKind) {
            await loadState();
            updateYearSelect();
            refreshNav();
            render();
            openForm(kind);
            toast('Surat berhasil dicatat. Silakan tambah lagi.');
            editingReference = null;
            return;
        }
        closeModal();
        await loadState();
        updateYearSelect();
        refreshNav();
        render();
        toast(kind === 'reference'
            ? (wasEditingReference ? 'Referensi diperbarui.' : 'Referensi ditambahkan.')
            : kind === 'disposition'
                ? 'Disposisi berhasil dicatat.'
                : isEditing ? 'Perubahan surat disimpan.' : 'Surat berhasil dicatat.');
        editingReference = null;
    } catch (error) {
        if (kind === 'outgoing' && /nomor surat/i.test(error.message || '')) {
            setFieldError('letterNumberError', error.message);
            document.getElementById('letterNumber')?.focus();
        }
        toast(error.message);
    }
}

async function deleteRecord(id, kind) {
    const record = (kind === 'incoming' ? store.incoming : store.outgoing).find(r => r.id === id);
    if (!confirm(`Hapus surat "${record?.subject || id}"? Tindakan ini tidak dapat dibatalkan.`)) return;
    try {
        await apiRequest(`${kind}/${encodeURIComponent(id)}`, 'DELETE', {});
        await loadState();
        updateYearSelect();
        refreshNav();
        render();
        toast('Surat telah dihapus.');
    } catch (error) {
        toast(error.message);
    }
}

function openDetail(id, kind) {
    const record = (kind === 'incoming' ? store.incoming : store.outgoing).find(x => x.id === id);
    if (!record) return;
    detailRecord = { ...record, kind };
    const incoming = kind === 'incoming';
    const disps = store.dispositions.filter(d => d.letterId === id);
    const replyLetter = !incoming && record.replyTo ? store.incoming.find(letter => letter.id === record.replyTo) : null;
    const details = incoming
        ? [['Nomor agenda', record.agenda], ['Nomor surat', record.number], ['Tanggal surat', formatDate(record.date)], ['Tanggal diterima', formatDate(record.received)], ['Pengirim', record.sender], ['Bidang tujuan', record.field], ['Jenis surat', record.type], ['Klasifikasi', record.classification]]
        : [['Nomor surat', record.number], ['Tanggal surat', formatDate(record.date)], ['Tujuan', record.recipient], ['Pembuat', record.creator], ['Jenis surat', record.type], ['Klasifikasi', record.classification]];

    const attachmentUrl = record.attachment
        ? `${API_BASE}/outgoing/${encodeURIComponent(record.id)}/attachment`
        : '';
    const html = `<div class="detail-toolbar">
            <span class="visibility ${record.public ? 'is-public' : ''}">${icon(record.public ? 'globe' : 'lock')} ${record.public ? 'Publik' : 'Internal'}</span>
            <div class="detail-toolbar-actions">
                ${incoming ? `<button class="btn btn-sm" type="button" onclick="openDispositionFromDetail()">${icon('route')} Catat disposisi</button>` : ''}
                <button class="btn btn-sm" type="button" onclick="editFromDetail()">${icon('edit')} Ubah surat</button>
            </div>
        </div>
        <dl class="detail-list">${details.map(([label, value]) => `<div><dt>${esc(label)}</dt><dd>${esc(value || '—')}</dd></div>`).join('')}</dl>
        <section class="detail-section"><h3>Perihal</h3><p class="detail-subject">${esc(record.subject)}</p>${record.note ? `<p class="detail-note">${esc(record.note)}</p>` : ''}</section>
        ${replyLetter ? `<section class="detail-section"><h3>Membalas surat masuk</h3><button class="linked-letter" type="button" onclick="openLinkedIncoming(${jsString(replyLetter.id)})">${icon('inbox')}<span><strong>${esc(replyLetter.subject)}</strong><small>${esc(replyLetter.agenda || replyLetter.number)} · ${esc(replyLetter.sender)}</small></span></button></section>` : ''}
        ${attachmentUrl ? `<section class="detail-section"><h3>Lampiran</h3><a class="attachment-link" href="${esc(attachmentUrl)}" target="_blank" rel="noopener">${icon('file')}<span>${esc(record.attachmentName || record.attachment)}</span>${icon('download')}</a></section>` : ''}
        ${incoming ? `<section class="detail-section"><h3>Riwayat disposisi</h3>${disps.length ? `<ol class="timeline timeline-compact">${disps.map(d => `<li><span class="timeline-date">${esc(formatDate(d.date))}</span><h4>${esc(d.target)} <span class="status ${statusClass(d.status)}">${esc(d.status)}</span></h4><p>${esc(d.instruction)}</p><small>Tenggat ${esc(formatDate(d.deadline))}</small></li>`).join('')}</ol>` : '<p class="empty-note">Belum ada disposisi untuk surat ini.</p>'}</section>` : ''}`;

    openModal('Detail surat', html, incoming ? 'Surat masuk' : 'Surat keluar', 'wide');
    const submit = document.getElementById('submitRecord');
    submit.style.display = 'none';
    const cancel = document.getElementById('cancelRecord');
    if (cancel) cancel.textContent = 'Tutup';
}

function openLinkedIncoming(id) {
    closeModal();
    openDetail(id, 'incoming');
}

function editFromDetail() {
    if (!detailRecord) return;
    const { id, kind } = detailRecord;
    closeModal();
    openForm(kind, id);
}

function openDispositionFromDetail() {
    if (!detailRecord) return;
    const letterId = detailRecord.id;
    closeModal();
    openForm('disposition', null, letterId);
}

let lastFocusedElement = null;

function openModal(title, html, kicker = 'Isian data', size = '') {
    const dialog = document.getElementById('modalBackdrop');
    const body = document.getElementById('modalBody');
    lastFocusedElement = document.activeElement;
    document.getElementById('modalTitle').textContent = title;
    const kickerEl = dialog.querySelector('.modal-kicker');
    if (kickerEl) {
        kickerEl.textContent = kicker;
        kickerEl.hidden = !kicker;
    }
    const modal = dialog.querySelector('.modal');
    if (modal) {
        modal.classList.toggle('modal-wide', size === 'wide' || size === 'letter');
        modal.classList.toggle('modal-letter', size === 'letter');
    }
    body.innerHTML = html;
    associateLabels(body);
    const submit = document.getElementById('submitRecord');
    submit.style.display = '';
    const addAgain = document.getElementById('submitRecordAgain');
    if (addAgain) addAgain.hidden = true;
    const cancel = document.getElementById('cancelRecord');
    if (cancel) {
        cancel.textContent = 'Batal';
        cancel.onclick = closeModal;
    }
    document.getElementById('recordForm').dataset.kind = '';
    document.getElementById('recordForm').dataset.userId = '';
    dialog.addEventListener('close', () => dialog.classList.remove('show'), { once: true });
    if (!dialog.open) dialog.showModal();
    dialog.classList.add('show');
    (body.querySelector('input:not([type="hidden"]),select,textarea,button') || dialog.querySelector('.modal-close'))?.focus();
}

function closeModal() {
    const dialog = document.getElementById('modalBackdrop');
    if (dialog.open) dialog.close();
    dialog.classList.remove('show');
    editingId = null;
    if (lastFocusedElement?.isConnected) lastFocusedElement.focus();
    lastFocusedElement = null;
}

let toastTimer;
function toast(message) {
    const el = document.getElementById('toast');
    el.textContent = message;
    el.classList.add('show');
    clearTimeout(toastTimer);
    toastTimer = setTimeout(() => el.classList.remove('show'), 2600);
}
