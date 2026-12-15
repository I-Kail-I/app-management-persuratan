<dialog class="modal-backdrop" id="modalBackdrop" aria-labelledby="modalTitle" onclick="if(event.target===this)closeModal()">
    <section class="modal">
        <header class="modal-head">
            <div>
                <p class="modal-kicker">Ruang Arsip</p>
                <h2 id="modalTitle">Tambah surat</h2>
            </div>
            <button class="modal-close" type="button" onclick="closeModal()" aria-label="Tutup dialog">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="m6 6 12 12M18 6 6 18"/></svg>
            </button>
        </header>
        <form id="recordForm">
            <div class="modal-body" id="modalBody"></div>
            <div class="modal-foot">
                <button class="btn" type="button" id="cancelRecord" onclick="closeModal()">Batal</button>
                <button class="btn" type="button" id="submitRecordAgain" hidden>Simpan &amp; tambah lagi</button>
                <button class="btn btn-primary" type="submit" id="submitRecord">Simpan data</button>
            </div>
        </form>
    </section>
</dialog>
