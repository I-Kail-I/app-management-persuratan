<?php

namespace App\Controllers;

use App\Libraries\Organization;
use CodeIgniter\HTTP\ResponseInterface;

class CorrespondenceApi extends BaseController
{
    private const REFERENCE_CATEGORIES = [
        'Penerima surat',
        'Pembuat surat',
        'Bidang tujuan',
        'Jenis surat',
        'Klasifikasi surat',
    ];

    public function csrf(): ResponseInterface
    {
        return $this->response->setJSON(['token' => csrf_hash()]);
    }

    public function setWorkYear(): ResponseInterface
    {
        $input = $this->request->getJSON(true) ?? [];
        $year = filter_var($input['work_year'] ?? null, FILTER_VALIDATE_INT);
        if ($year === false || $year < 1900 || $year > 2200) {
            return $this->error('Tahun kerja tidak valid.', 422);
        }

        session()->set('work_year', $year);

        return $this->response->setJSON(['work_year' => $year]);
    }

    public function state(): ResponseInterface
    {
        $db = db_connect();
        $incomingRows = $db->table('incoming_letters')->orderBy('received_date', 'DESC')->get()->getResultArray();
        $outgoingRows = $db->table('outgoing_letters')->orderBy('letter_date', 'DESC')->get()->getResultArray();
        $dispositionRows = $db->table('dispositions d')
            ->select('d.record_key, i.record_key AS letter_key, d.target, d.instruction, d.disposition_date, d.deadline, d.status')
            ->join('incoming_letters i', 'i.id = d.incoming_letter_id')
            ->orderBy('d.disposition_date', 'DESC')
            ->get()
            ->getResultArray();
        $referenceRows = $db->table('letter_references')->orderBy('category')->orderBy('value')->get()->getResultArray();
        $references = array_fill_keys(self::REFERENCE_CATEGORIES, []);
        foreach ($referenceRows as $reference) {
            $references[$reference['category']][] = $reference['value'];
        }
        $incomingKeys = array_column($incomingRows, 'record_key', 'id');

        return $this->response->setJSON([
            'incoming' => array_map(static fn (array $row): array => [
                'id' => $row['record_key'],
                'agenda' => $row['agenda_number'],
                'number' => $row['letter_number'],
                'date' => $row['letter_date'],
                'received' => $row['received_date'],
                'sender' => $row['sender'],
                'subject' => $row['subject'],
                'type' => $row['letter_type'],
                'classification' => $row['classification'] ?? '',
                'field' => $row['destination_field'],
                'note' => $row['note'] ?? '',
                'public' => (bool) $row['is_public'],
            ], $incomingRows),
            'outgoing' => array_map(static fn (array $row): array => [
                'id' => $row['record_key'],
                'number' => $row['letter_number'],
                'date' => $row['letter_date'],
                'recipient' => $row['recipient'],
                'subject' => $row['subject'],
                'creator' => $row['creator'],
                'type' => $row['letter_type'],
                'classification' => $row['classification'] ?? '',
                'note' => $row['note'] ?? '',
                'public' => (bool) $row['is_public'],
                'attachment' => $row['attachment_path'] ?? null,
                'attachmentName' => $row['attachment_name'] ?? null,
                'replyTo' => $row['reply_to_incoming_id'] ? ($incomingKeys[$row['reply_to_incoming_id']] ?? null) : null,
            ], $outgoingRows),
            'dispositions' => array_map(static fn (array $row): array => [
                'id' => $row['record_key'],
                'letterId' => $row['letter_key'],
                'target' => $row['target'],
                'instruction' => $row['instruction'],
                'date' => $row['disposition_date'],
                'deadline' => $row['deadline'] ?? '',
                'status' => $row['status'],
            ], $dispositionRows),
            'references' => $references,
            'settings' => $this->settings(),
        ]);
    }

    public function createIncoming(): ResponseInterface
    {
        return $this->saveIncoming();
    }

    public function updateIncoming(string $recordKey): ResponseInterface
    {
        return $this->saveIncoming($recordKey);
    }

    private function saveIncoming(?string $recordKey = null): ResponseInterface
    {
        $input = $this->jsonInput();
        $fields = $this->validateLetter($input, true, $recordKey);
        if ($fields instanceof ResponseInterface) {
            return $fields;
        }

        $db = db_connect();
        $db->transBegin();
        try {
            $existing = $recordKey ? $db->table('incoming_letters')->where('record_key', $recordKey)->get()->getRowArray() : null;
            if ($recordKey && ! $existing) {
                $db->transRollback();
                return $this->error('Surat masuk tidak ditemukan.', 404);
            }

            $workYear = (int) substr($fields['received_date'], 0, 4);
            if (! $existing || (int) $existing['work_year'] !== $workYear) {
                $sequence = $this->nextSequence('incoming', $workYear);
                $fields['record_key'] = sprintf('MI-%d-%04d', $workYear, $sequence);
                $fields['agenda_number'] = sprintf('%03d/MI/%d', $sequence, $workYear);
                $fields['work_year'] = $workYear;
            }
            $fields['created_by'] = (int) session()->get('auth_user')['id'];

            if ($existing) {
                $db->table('incoming_letters')->where('id', $existing['id'])->update($fields);
                $id = $fields['record_key'] ?? $existing['record_key'];
            } else {
                $db->table('incoming_letters')->insert($fields);
                $id = $fields['record_key'];
            }

            if (! $db->transStatus()) {
                $db->transRollback();
                return $this->error('Nomor agenda bertabrakan. Silakan simpan kembali.', 409);
            }
            $db->transCommit();

            return $this->response->setStatusCode($existing ? 200 : 201)->setJSON(['id' => $id]);
        } catch (\Throwable $exception) {
            $db->transRollback();
            log_message('error', 'Saving incoming letter failed: {message}', ['message' => $exception->getMessage()]);
            return $this->error('Surat tidak dapat disimpan. Periksa nomor surat dan data yang diisi.', 409);
        }
    }

    public function deleteIncoming(string $recordKey): ResponseInterface
    {
        $db = db_connect();
        $db->table('incoming_letters')->where('record_key', $recordKey)->delete();

        return $db->affectedRows() ? $this->response->setStatusCode(204) : $this->error('Surat masuk tidak ditemukan.', 404);
    }

    public function createOutgoing(): ResponseInterface
    {
        return $this->saveOutgoing();
    }

    public function updateOutgoing(string $recordKey): ResponseInterface
    {
        return $this->saveOutgoing($recordKey);
    }

    private function saveOutgoing(?string $recordKey = null): ResponseInterface
    {
        $input = $this->jsonInput();
        $fields = $this->validateLetter($input, false);
        if ($fields instanceof ResponseInterface) {
            return $fields;
        }

        $db = db_connect();
        $db->transBegin();
        try {
            $existing = $recordKey ? $db->table('outgoing_letters')->where('record_key', $recordKey)->get()->getRowArray() : null;
            if ($recordKey && ! $existing) {
                $db->transRollback();
                return $this->error('Surat keluar tidak ditemukan.', 404);
            }

            $duplicate = $db->table('outgoing_letters')->where('letter_number', $fields['letter_number']);
            if ($recordKey) {
                $duplicate->where('record_key !=', $recordKey);
            }
            if ($duplicate->countAllResults() > 0) {
                $db->transRollback();
                return $this->error('Nomor surat sudah digunakan. Gunakan nomor lain.', 409);
            }

            $workYear = (int) substr($fields['letter_date'], 0, 4);
            if (! $existing || (int) $existing['work_year'] !== $workYear) {
                $sequence = $this->nextSequence('outgoing', $workYear);
                $fields['record_key'] = sprintf('SK-%d-%04d', $workYear, $sequence);
                $fields['work_year'] = $workYear;
            }
            $fields['created_by'] = (int) session()->get('auth_user')['id'];

            if ($existing) {
                $db->table('outgoing_letters')->where('id', $existing['id'])->update($fields);
                $id = $fields['record_key'] ?? $existing['record_key'];
            } else {
                $db->table('outgoing_letters')->insert($fields);
                $id = $fields['record_key'];
            }

            if (! $db->transStatus()) {
                $db->transRollback();
                return $this->error('Surat gagal disimpan.', 409);
            }
            $db->transCommit();

            if ($existing && ! empty($existing['attachment_path']) && $existing['attachment_path'] !== ($fields['attachment_path'] ?? null)) {
                $this->deleteAttachmentFile($existing['attachment_path']);
            }

            return $this->response->setStatusCode($existing ? 200 : 201)->setJSON(['id' => $id]);
        } catch (\Throwable $exception) {
            $db->transRollback();
            log_message('error', 'Saving outgoing letter failed: {message}', ['message' => $exception->getMessage()]);
            return $this->error('Surat tidak dapat disimpan. Periksa nomor surat dan data yang diisi.', 409);
        }
    }

    public function deleteOutgoing(string $recordKey): ResponseInterface
    {
        $db = db_connect();
        $existing = $db->table('outgoing_letters')->where('record_key', $recordKey)->get()->getRowArray();
        $db->table('outgoing_letters')->where('record_key', $recordKey)->delete();
        if (! $db->affectedRows()) {
            return $this->error('Surat keluar tidak ditemukan.', 404);
        }
        if (! empty($existing['attachment_path'])) {
            $this->deleteAttachmentFile($existing['attachment_path']);
        }

        return $this->response->setStatusCode(204);
    }

    public function nextOutgoingNumber(): ResponseInterface
    {
        $date = $this->validDate($this->request->getGet('date')) ?? date('Y-m-d');
        $year = (int) substr($date, 0, 4);

        $counterRow = db_connect()->table('letter_counters')
            ->select('last_number')
            ->where(['direction' => 'outgoing', 'work_year' => $year])
            ->get()
            ->getRowArray();
        $lastCounter = (int) ($counterRow['last_number'] ?? 0);

        $numbers = db_connect()->table('outgoing_letters')
            ->select('letter_number')
            ->where('work_year', $year)
            ->get()
            ->getResultArray();
        $lastNumber = 0;
        foreach ($numbers as $number) {
            if (preg_match('#^S-(\d{1,5})/RA/#i', (string) $number['letter_number'], $matches)) {
                $lastNumber = max($lastNumber, (int) $matches[1]);
            }
        }

        $next = max($lastCounter, $lastNumber) + 1;
        $months = [1 => 'I', 'II', 'III', 'IV', 'V', 'VI', 'VII', 'VIII', 'IX', 'X', 'XI', 'XII'];
        $month = $months[(int) substr($date, 5, 2)] ?? 'I';

        return $this->response->setJSON([
            'number' => sprintf('S-%03d/RA/%s/%d', $next, $month, $year),
            'sequence' => $next,
        ]);
    }

    public function uploadOutgoingAttachment(): ResponseInterface
    {
        $file = $this->request->getFile('file');
        if (! $file || ! $file->isValid() || $file->hasMoved()) {
            return $this->error('Tidak ada berkas yang dapat diunggah.', 422);
        }

        if ($file->getSize() > 10 * 1024 * 1024) {
            return $this->error('Ukuran berkas maksimal 10 MB.', 422);
        }

        $allowed = ['application/pdf' => 'pdf', 'image/jpeg' => 'jpg', 'image/png' => 'png'];
        $mime = $file->getMimeType();
        if (! isset($allowed[$mime])) {
            return $this->error('Lampiran harus berupa PDF, JPG, atau PNG.', 422);
        }

        $directory = $this->attachmentDirectory();
        if (! is_dir($directory) && ! mkdir($directory, 0775, true) && ! is_dir($directory)) {
            return $this->error('Folder lampiran tidak dapat dibuat.', 500);
        }

        $storedName = bin2hex(random_bytes(16)) . '.' . $allowed[$mime];
        try {
            if (! $file->move($directory, $storedName)) {
                return $this->error('Berkas lampiran gagal disimpan.', 500);
            }
        } catch (\Throwable $exception) {
            log_message('error', 'Uploading letter attachment failed: {message}', ['message' => $exception->getMessage()]);

            return $this->error('Berkas lampiran gagal disimpan.', 500);
        }

        $originalName = mb_substr(basename($file->getClientName()), 0, 255);

        return $this->response->setStatusCode(201)->setJSON([
            'path' => $storedName,
            'name' => $originalName !== '' ? $originalName : $storedName,
        ]);
    }

    public function downloadOutgoingAttachment(string $recordKey): ResponseInterface
    {
        $row = db_connect()->table('outgoing_letters')
            ->select('attachment_path, attachment_name')
            ->where('record_key', $recordKey)
            ->get()
            ->getRowArray();
        $storedName = basename((string) ($row['attachment_path'] ?? ''));
        $path = $this->attachmentDirectory() . DIRECTORY_SEPARATOR . $storedName;
        if ($storedName === '' || ! is_file($path)) {
            return $this->error('Lampiran tidak ditemukan.', 404);
        }

        return $this->response->download($path, $row['attachment_name'] ?: $storedName);
    }

    private function attachmentDirectory(): string
    {
        return WRITEPATH . 'uploads' . DIRECTORY_SEPARATOR . 'letters';
    }

    private function deleteAttachmentFile(?string $storedName): void
    {
        $storedName = basename((string) $storedName);
        if ($storedName === '') {
            return;
        }
        $path = $this->attachmentDirectory() . DIRECTORY_SEPARATOR . $storedName;
        if (is_file($path)) {
            @unlink($path);
        }
    }

    public function createDisposition(): ResponseInterface
    {
        $input = $this->jsonInput();
        $letterKey = trim((string) ($input['letterId'] ?? ''));
        $target = $this->text($input, 'target', 500);
        $instruction = $this->text($input, 'instruction', 10000);
        $date = $this->validDate($input['date'] ?? null);
        $deadline = empty($input['deadline']) ? null : $this->validDate($input['deadline']);
        $status = (string) ($input['status'] ?? 'Menunggu');

        if ($letterKey === '' || $target === '' || $instruction === '' || $date === null || (! empty($input['deadline']) && $deadline === null) || ! in_array($status, ['Menunggu', 'Dalam proses', 'Selesai'], true)) {
            return $this->error('Lengkapi surat, tujuan, instruksi, dan tanggal disposisi.', 422);
        }

        if ($deadline !== null && $deadline < $date) {
            return $this->error('Batas waktu tidak boleh sebelum tanggal disposisi.', 422);
        }

        $db = db_connect();
        $letter = $db->table('incoming_letters')->where('record_key', $letterKey)->get()->getRowArray();
        if (! $letter) {
            return $this->error('Surat masuk yang dipilih tidak ditemukan.', 404);
        }

        $recordKey = 'D-' . bin2hex(random_bytes(8));
        $inserted = $db->table('dispositions')->insert([
            'record_key' => $recordKey,
            'incoming_letter_id' => $letter['id'],
            'target' => $target,
            'instruction' => $instruction,
            'disposition_date' => $date,
            'deadline' => $deadline,
            'status' => $status,
            'created_by' => (int) session()->get('auth_user')['id'],
        ]);

        return $inserted
            ? $this->response->setStatusCode(201)->setJSON(['id' => $recordKey])
            : $this->error('Disposisi tidak dapat disimpan.', 500);
    }

    public function updateDisposition(string $recordKey): ResponseInterface
    {
        $status = (string) ($this->jsonInput()['status'] ?? '');
        if (! in_array($status, ['Menunggu', 'Dalam proses', 'Selesai'], true)) {
            return $this->error('Status disposisi tidak valid.', 422);
        }

        $db = db_connect();
        $exists = $db->table('dispositions')->where('record_key', $recordKey)->countAllResults() > 0;
        if (! $exists) {
            return $this->error('Disposisi tidak ditemukan.', 404);
        }
        $db->table('dispositions')->where('record_key', $recordKey)->update(['status' => $status]);

        return $this->response->setJSON(['status' => $status]);
    }

    public function createReference(): ResponseInterface
    {
        if ($error = $this->requireAdmin()) {
            return $error;
        }

        $input = $this->jsonInput();
        $category = trim((string) ($input['category'] ?? ''));
        $value = $this->text($input, 'value', 180);
        if (! in_array($category, self::REFERENCE_CATEGORIES, true) || $value === '') {
            return $this->error('Kategori atau nilai referensi tidak valid.', 422);
        }

        try {
            db_connect()->table('letter_references')->insert(['category' => $category, 'value' => $value]);
        } catch (\Throwable $exception) {
            return $this->error('Referensi sudah ada atau tidak dapat disimpan.', 409);
        }

        return $this->response->setStatusCode(201)->setJSON(['category' => $category, 'value' => $value]);
    }

    public function updateReference(): ResponseInterface
    {
        if ($error = $this->requireAdmin()) {
            return $error;
        }

        $input = $this->jsonInput();
        $category = trim((string) ($input['category'] ?? ''));
        $oldValue = trim((string) ($input['oldValue'] ?? ''));
        $value = $this->text($input, 'value', 180);
        if (! in_array($category, self::REFERENCE_CATEGORIES, true) || $oldValue === '' || $value === '') {
            return $this->error('Kategori atau nilai referensi tidak valid.', 422);
        }

        $db = db_connect();
        $exists = $db->table('letter_references')->where(['category' => $category, 'value' => $oldValue])->countAllResults() > 0;
        if (! $exists) {
            return $this->error('Referensi tidak ditemukan.', 404);
        }
        try {
            $db->table('letter_references')->where(['category' => $category, 'value' => $oldValue])->update(['value' => $value]);
        } catch (\Throwable $exception) {
            return $this->error('Referensi tersebut sudah ada.', 409);
        }

        return $this->response->setJSON(['category' => $category, 'value' => $value]);
    }

    public function deleteReference(): ResponseInterface
    {
        if ($error = $this->requireAdmin()) {
            return $error;
        }

        $input = $this->jsonInput();
        $category = trim((string) ($input['category'] ?? ''));
        $value = trim((string) ($input['value'] ?? ''));
        if (! in_array($category, self::REFERENCE_CATEGORIES, true) || $value === '') {
            return $this->error('Kategori atau nilai referensi tidak valid.', 422);
        }
        $db = db_connect();
        $db->table('letter_references')->where(['category' => $category, 'value' => $value])->delete();

        return $db->affectedRows() ? $this->response->setStatusCode(204) : $this->error('Referensi tidak ditemukan.', 404);
    }

    private function validateLetter(array $input, bool $incoming, ?string $recordKey = null): array|ResponseInterface
    {
        $required = $incoming
            ? ['letter_number' => 120, 'sender' => 180, 'subject' => 255, 'letter_type' => 100, 'destination_field' => 180]
            : ['letter_number' => 120, 'recipient' => 180, 'subject' => 255, 'creator' => 180, 'letter_type' => 100];
        $inputKeys = [
            'letter_number' => 'number',
            'letter_type' => 'type',
            'destination_field' => 'field',
        ];
        $fields = [];
        foreach ($required as $key => $maxLength) {
            $value = $this->text($input, $inputKeys[$key] ?? $key, $maxLength);
            if ($value === '') {
                return $this->error('Lengkapi semua kolom wajib dengan panjang yang valid.', 422);
            }
            $fields[$key] = $value;
        }

        if ($incoming) {
            $db = db_connect();
            $fieldExists = $db->table('letter_references')
                ->where(['category' => 'Bidang tujuan', 'value' => $fields['destination_field']])
                ->countAllResults() > 0;
            $existingField = null;
            if ($recordKey !== null) {
                $existingRow = $db->table('incoming_letters')
                    ->select('destination_field')
                    ->where('record_key', $recordKey)
                    ->get()
                    ->getRowArray();
                $existingField = $existingRow['destination_field'] ?? null;
            }
            if (! $fieldExists && $existingField !== $fields['destination_field']) {
                return $this->error('Pilih bidang tujuan dari daftar referensi.', 422);
            }
        }

        $letterDate = $this->validDate($input['date'] ?? null);
        $receivedDate = $incoming ? $this->validDate($input['received'] ?? null) : null;
        if ($letterDate === null || ($incoming && $receivedDate === null)) {
            return $this->error('Tanggal surat atau tanggal diterima tidak valid.', 422);
        }

        $fields['letter_date'] = $letterDate;
        if ($incoming) {
            $fields['received_date'] = $receivedDate;
        }
        $fields['classification'] = $this->text($input, 'classification', 100) ?: null;
        $fields['note'] = $this->text($input, 'note', 10000) ?: null;
        $fields['is_public'] = filter_var($input['public'] ?? false, FILTER_VALIDATE_BOOLEAN) ? 1 : 0;
        if ($this->isRestrictedType($fields['letter_type'])) {
            $fields['is_public'] = 0;
        }

        if (! $incoming) {
            $attachment = basename(trim((string) ($input['attachment'] ?? '')));
            if ($attachment !== '' && ! preg_match('/^[a-f0-9]{32}\.(pdf|jpg|png)$/', $attachment)) {
                return $this->error('Lampiran tidak valid. Unggah ulang berkas.', 422);
            }
            if ($attachment !== '' && ! is_file($this->attachmentDirectory() . DIRECTORY_SEPARATOR . $attachment)) {
                return $this->error('Lampiran tidak ditemukan. Unggah ulang berkas.', 422);
            }
            $fields['attachment_path'] = $attachment !== '' ? $attachment : null;
            $fields['attachment_name'] = $attachment !== ''
                ? ($this->text($input, 'attachmentName', 255) ?: $attachment)
                : null;

            $replyKey = trim((string) ($input['replyTo'] ?? ''));
            if ($replyKey !== '') {
                $incomingLetter = db_connect()->table('incoming_letters')
                    ->select('id')
                    ->where('record_key', $replyKey)
                    ->get()
                    ->getRowArray();
                if (! $incomingLetter) {
                    return $this->error('Surat masuk yang dibalas tidak ditemukan.', 422);
                }
                $fields['reply_to_incoming_id'] = (int) $incomingLetter['id'];
            } else {
                $fields['reply_to_incoming_id'] = null;
            }
        }

        return $fields;
    }

    private function isRestrictedType(string $type): bool
    {
        return (bool) preg_match('/internal|rahasia|confidential|terbatas/i', $type);
    }

    private function nextSequence(string $direction, int $year): int
    {
        $db = db_connect();
        $db->query(
            'INSERT INTO letter_counters (direction, work_year, last_number) VALUES (?, ?, 1) ON DUPLICATE KEY UPDATE last_number = last_number + 1',
            [$direction, $year],
        );
        $row = $db->table('letter_counters')->select('last_number')->where(['direction' => $direction, 'work_year' => $year])->get()->getRowArray();

        return (int) ($row['last_number'] ?? 0);
    }

    private function jsonInput(): array
    {
        $input = $this->request->getJSON(true);

        return is_array($input) ? $input : [];
    }

    private function text(array $input, string $key, int $maxLength): string
    {
        $value = trim((string) ($input[$key] ?? ''));

        $length = preg_match_all('/./us', $value);

        return $length !== false && $length <= $maxLength ? $value : '';
    }

    private function validDate(mixed $value): ?string
    {
        if (! is_string($value) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return null;
        }

        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        $errors = \DateTimeImmutable::getLastErrors();
        if ($date === false || ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0)) || $date->format('Y-m-d') !== $value) {
            return null;
        }

        return $value;
    }

    private function settings(): array
    {
        return (new Organization())->settings();
    }

    private function requireAdmin(): ?ResponseInterface
    {
        if ((session()->get('auth_user')['role'] ?? '') !== 'admin') {
            return $this->error('Akses hanya untuk administrator.', 403);
        }

        return null;
    }

    private function error(string $message, int $status = 422): ResponseInterface
    {
        return $this->response->setStatusCode($status)->setJSON(['error' => $message]);
    }
}
