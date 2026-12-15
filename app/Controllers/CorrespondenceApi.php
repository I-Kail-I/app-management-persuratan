<?php

namespace App\Controllers;

use App\Libraries\AuditTrail;
use App\Libraries\Organization;
use App\Libraries\SpreadsheetReader;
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
            ->select('d.id, d.record_key, i.record_key AS letter_key, d.target, d.instruction, d.disposition_date, d.deadline, d.status, d.recipient_user_ids')
            ->join('incoming_letters i', 'i.id = d.incoming_letter_id')
            ->orderBy('d.disposition_date', 'DESC')
            ->get()
            ->getResultArray();
        $approvalRows = $db->table('disposition_approvals a')
            ->select('d.record_key AS disposition_key, a.stage_order, a.status, a.comment, a.decided_at, a.approver_user_id, u.full_name AS approver')
            ->join('dispositions d', 'd.id = a.disposition_id')
            ->join('users u', 'u.id = a.approver_user_id')
            ->orderBy('d.record_key')->orderBy('a.stage_order')
            ->get()->getResultArray();
        $approvals = [];
        foreach ($approvalRows as $approval) {
            $approvals[$approval['disposition_key']][] = [
                'stage' => (int) $approval['stage_order'],
                'status' => $approval['status'],
                'comment' => $approval['comment'] ?? '',
                'decidedAt' => $approval['decided_at'],
                'approver' => $approval['approver'],
                'approverId' => (int) $approval['approver_user_id'],
            ];
        }
        $auditRows = [];
        if ((session()->get('auth_user')['role'] ?? '') === 'admin') {
            $auditRows = $db->table('audit_events a')
                ->select('a.action, a.record_type, a.record_key, a.before_data, a.after_data, a.created_at, u.full_name AS actor')
                ->join('users u', 'u.id = a.actor_user_id', 'left')
                ->orderBy('a.id', 'DESC')->limit(500)->get()->getResultArray();
        }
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
                'recipientUserIds' => json_decode((string) ($row['recipient_user_ids'] ?? ''), true) ?: [],
                'approvals' => $approvals[$row['record_key']] ?? [],
            ], $dispositionRows),
            'audit' => array_map(static fn (array $row): array => [
                'action' => $row['action'],
                'type' => $row['record_type'],
                'id' => $row['record_key'],
                'before' => $row['before_data'] ? json_decode($row['before_data'], true) : null,
                'after' => $row['after_data'] ? json_decode($row['after_data'], true) : null,
                'at' => $row['created_at'],
                'actor' => $row['actor'] ?? 'Pengguna dihapus',
            ], $auditRows),
            'references' => $references,
            'settings' => $this->settings(),
            'activeUsers' => $db->table('users')->select('id, full_name, role')->where('is_active', 1)->orderBy('full_name')->get()->getResultArray(),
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
            if ($existing) {
                unset($fields['created_by']);
                $db->table('incoming_letters')->where('id', $existing['id'])->update($fields);
                $id = $fields['record_key'] ?? $existing['record_key'];
            } else {
                $fields['created_by'] = (int) session()->get('auth_user')['id'];
                $db->table('incoming_letters')->insert($fields);
                $id = $fields['record_key'];
            }
            AuditTrail::record($existing ? 'updated' : 'created', 'incoming', $id, $existing, $fields);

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
        $existing = $db->table('incoming_letters')->where('record_key', $recordKey)->get()->getRowArray();
        if (! $existing) {
            return $this->error('Surat masuk tidak ditemukan.', 404);
        }
        $db->transBegin();
        try {
            AuditTrail::record('deleted', 'incoming', $recordKey, $existing);
            $db->table('incoming_letters')->where('id', $existing['id'])->delete();
            if (! $db->transStatus()) {
                throw new \RuntimeException('Deleting incoming letter failed.');
            }
            $db->transCommit();
            return $this->response->setStatusCode(204);
        } catch (\Throwable $exception) {
            $db->transRollback();
            return $this->error('Surat masuk tidak dapat dihapus.', 500);
        }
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
            if ($existing) {
                unset($fields['created_by']);
                $db->table('outgoing_letters')->where('id', $existing['id'])->update($fields);
                $id = $fields['record_key'] ?? $existing['record_key'];
            } else {
                $fields['created_by'] = (int) session()->get('auth_user')['id'];
                $db->table('outgoing_letters')->insert($fields);
                $id = $fields['record_key'];
            }
            AuditTrail::record($existing ? 'updated' : 'created', 'outgoing', $id, $existing, $fields);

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
        if (! $existing) {
            return $this->error('Surat keluar tidak ditemukan.', 404);
        }
        $db->transBegin();
        try {
            AuditTrail::record('deleted', 'outgoing', $recordKey, $existing);
            $db->table('outgoing_letters')->where('id', $existing['id'])->delete();
            if (! $db->transStatus()) {
                throw new \RuntimeException('Deleting outgoing letter failed.');
            }
            $db->transCommit();
        } catch (\Throwable $exception) {
            $db->transRollback();
            return $this->error('Surat keluar tidak dapat dihapus.', 500);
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
        $recipientIds = array_values(array_unique(array_filter(array_map('intval', $input['recipientUserIds'] ?? []))));

        if ($letterKey === '' || $target === '' || $instruction === '' || $date === null || (! empty($input['deadline']) && $deadline === null) || $recipientIds === []) {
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

        $activeRecipients = $db->table('users')->select('id')->where('is_active', 1)->whereIn('id', $recipientIds)->get()->getResultArray();
        $recipientIds = array_map('intval', array_column($activeRecipients, 'id'));
        if ($recipientIds === []) {
            return $this->error('Pilih minimal satu penerima aktif.', 422);
        }

        $recordKey = 'D-' . bin2hex(random_bytes(8));
        $workflow = $this->settings()['approval_workflow'];
        $db->transBegin();
        try {
            $db->table('dispositions')->insert([
                'record_key' => $recordKey,
                'incoming_letter_id' => $letter['id'],
                'target' => $target,
                'instruction' => $instruction,
                'disposition_date' => $date,
                'deadline' => $deadline,
                'status' => 'Menunggu',
                'recipient_user_ids' => json_encode($recipientIds),
                'created_by' => (int) session()->get('auth_user')['id'],
            ]);
            $dispositionId = (int) $db->insertID();
            foreach ($workflow as $index => $approverId) {
                $db->table('disposition_approvals')->insert([
                    'disposition_id' => $dispositionId,
                    'stage_order' => $index + 1,
                    'approver_user_id' => (int) $approverId,
                    'status' => 'Menunggu',
                ]);
            }
            AuditTrail::record('forwarded', 'disposition', $recordKey, null, [
                'letter' => $letterKey,
                'target' => $target,
                'deadline' => $deadline,
                'recipients' => $recipientIds,
                'approvalStages' => count($workflow),
            ]);
            if (! $db->transStatus()) {
                throw new \RuntimeException('Saving disposition failed.');
            }
            $db->transCommit();
            return $this->response->setStatusCode(201)->setJSON(['id' => $recordKey]);
        } catch (\Throwable $exception) {
            $db->transRollback();
            log_message('error', 'Saving disposition failed: {message}', ['message' => $exception->getMessage()]);
            return $this->error('Disposisi tidak dapat disimpan.', 500);
        }
    }

    public function updateDisposition(string $recordKey): ResponseInterface
    {
        $status = (string) ($this->jsonInput()['status'] ?? '');
        if (! in_array($status, ['Menunggu', 'Dalam proses', 'Selesai'], true)) {
            return $this->error('Status disposisi tidak valid.', 422);
        }

        $db = db_connect();
        $disposition = $db->table('dispositions')->where('record_key', $recordKey)->get()->getRowArray();
        if (! $disposition) {
            return $this->error('Disposisi tidak ditemukan.', 404);
        }
        $approvals = $db->table('disposition_approvals')->where('disposition_id', $disposition['id'])->orderBy('stage_order')->get()->getResultArray();
        if ($status === 'Selesai' && $approvals !== [] && array_filter($approvals, static fn (array $approval): bool => $approval['status'] !== 'Disetujui') !== []) {
            return $this->error('Disposisi belum melewati seluruh tahap persetujuan.', 409);
        }
        $db->transBegin();
        $db->table('dispositions')->where('id', $disposition['id'])->update(['status' => $status]);
        AuditTrail::record('updated', 'disposition', $recordKey, ['status' => $disposition['status']], ['status' => $status]);
        $db->transCommit();

        return $this->response->setJSON(['status' => $status]);
    }

    public function decideApproval(string $recordKey): ResponseInterface
    {
        $input = $this->jsonInput();
        $decision = (string) ($input['decision'] ?? '');
        $comment = $this->text($input, 'comment', 5000);
        if (! in_array($decision, ['Disetujui', 'Ditolak'], true)) {
            return $this->error('Keputusan persetujuan tidak valid.', 422);
        }
        $db = db_connect();
        $disposition = $db->table('dispositions')->where('record_key', $recordKey)->get()->getRowArray();
        if (! $disposition) {
            return $this->error('Disposisi tidak ditemukan.', 404);
        }
        $userId = (int) session()->get('auth_user')['id'];
        $approvals = $db->table('disposition_approvals')->where('disposition_id', $disposition['id'])->orderBy('stage_order')->get()->getResultArray();
        $pending = null;
        foreach ($approvals as $approval) {
            if ($approval['status'] !== 'Disetujui') {
                $pending = $approval;
                break;
            }
        }
        if (! $pending || (int) $pending['approver_user_id'] !== $userId || ! in_array($pending['status'], ['Menunggu', 'Ditolak'], true)) {
            return $this->error('Anda bukan penyetuju tahap yang sedang aktif.', 403);
        }
        $db->transBegin();
        $db->table('disposition_approvals')->where('id', $pending['id'])->where('status', $pending['status'])->update([
            'status' => $decision,
            'comment' => $comment ?: null,
            'decided_at' => date('Y-m-d H:i:s'),
        ]);
        if (! $db->affectedRows()) {
            $db->transRollback();
            return $this->error('Tahap persetujuan sudah diproses.', 409);
        }
        if ($decision === 'Ditolak') {
            $db->table('dispositions')->where('id', $disposition['id'])->update(['status' => 'Menunggu']);
        }
        AuditTrail::record('approval_' . strtolower($decision), 'disposition', $recordKey, ['status' => $pending['status']], ['status' => $decision, 'comment' => $comment, 'stage' => $pending['stage_order']]);
        $db->transCommit();
        return $this->response->setJSON(['decision' => $decision]);
    }

    public function updateApprovalWorkflow(): ResponseInterface
    {
        if ($error = $this->requireAdmin()) {
            return $error;
        }
        $workflow = $this->jsonInput()['stages'] ?? null;
        if (! is_array($workflow) || count($workflow) > 10) {
            return $this->error('Alur persetujuan harus berupa maksimal 10 tahap.', 422);
        }
        $workflow = array_values(array_map('intval', $workflow));
        if (count(array_unique($workflow)) !== count($workflow) || in_array(0, $workflow, true)) {
            return $this->error('Setiap tahap harus memakai penyetuju yang berbeda.', 422);
        }
        $db = db_connect();
        if ($workflow !== []) {
            $active = $db->table('users')->select('id')->where('is_active', 1)->whereIn('id', $workflow)->get()->getResultArray();
            $activeIds = array_map('intval', array_column($active, 'id'));
            if (array_diff($workflow, $activeIds) !== []) {
                return $this->error('Semua penyetuju harus merupakan akun aktif.', 422);
            }
        }
        $previous = $this->settings()['approval_workflow'];
        $db->transBegin();
        $db->table('application_settings')->where('id', 1)->update([
            'approval_workflow' => json_encode($workflow),
            'updated_at' => date('Y-m-d H:i:s'),
        ]);
        AuditTrail::record('workflow_updated', 'settings', 'approval_workflow', ['stages' => $previous], ['stages' => $workflow]);
        $db->transCommit();
        return $this->response->setJSON(['stages' => $workflow]);
    }

    public function notifications(): ResponseInterface
    {
        $userId = (int) session()->get('auth_user')['id'];
        $rows = db_connect()->table('dispositions')->where('deadline <', date('Y-m-d'))->where('status !=', 'Selesai')->get()->getResultArray();
        $overdue = [];
        foreach ($rows as $row) {
            $recipients = json_decode((string) ($row['recipient_user_ids'] ?? ''), true) ?: [];
            if (in_array($userId, array_map('intval', $recipients), true)) {
                $overdue[] = ['id' => $row['record_key'], 'type' => 'overdue', 'target' => $row['target'], 'deadline' => $row['deadline']];
            }
        }
        $fresh = db_connect()->table('audit_events')
            ->where('action', 'forwarded')->where('actor_user_id !=', $userId)
            ->where('created_at >=', date('Y-m-d H:i:s', time() - 86400))
            ->orderBy('id', 'DESC')->limit(100)->get()->getResultArray();
        $new = [];
        foreach ($fresh as $event) {
            $after = json_decode((string) $event['after_data'], true) ?: [];
            if (in_array($userId, array_map('intval', $after['recipients'] ?? []), true)) {
                $new[] = ['id' => $event['record_key'], 'type' => 'disposition', 'target' => $after['target'] ?? '', 'at' => $event['created_at']];
            }
        }
        return $this->response->setJSON(['items' => [...$new, ...$overdue]]);
    }

    public function importLetters(): ResponseInterface
    {
        $file = $this->request->getFile('file');
        $kind = (string) $this->request->getPost('kind');
        if (! in_array($kind, ['incoming', 'outgoing'], true) || ! $file || ! $file->isValid() || $file->hasMoved() || $file->getSize() > 5 * 1024 * 1024 || ! in_array(strtolower($file->getExtension()), ['csv', 'xlsx'], true)) {
            return $this->error('Pilih berkas CSV/XLSX maksimal 5 MB dan jenis surat yang valid.', 422);
        }
        try {
            $rows = SpreadsheetReader::rows($file->getTempName(), strtolower($file->getExtension()));
        } catch (\Throwable $exception) {
            return $this->error($exception->getMessage(), 422);
        }
        if (count($rows) < 2 || count($rows) > 5001) {
            return $this->error('Impor harus berisi header dan maksimal 5.000 baris.', 422);
        }
        $headers = array_map(static fn ($value): string => mb_strtolower(trim((string) $value)), array_shift($rows));
        $headers[0] = preg_replace('/^\\xEF\\xBB\\xBF/', '', $headers[0] ?? '');
        $expected = $kind === 'incoming'
            ? ['nomor surat', 'tanggal surat', 'tanggal diterima', 'pengirim', 'perihal', 'jenis surat', 'bidang tujuan']
            : ['nomor surat', 'tanggal surat', 'tujuan', 'perihal', 'pembuat', 'jenis surat'];
        if (count(array_unique($headers)) !== count($headers) || array_slice($headers, 0, count($expected)) !== $expected) {
            return $this->error('Header tidak cocok. Unduh format CSV contoh dari halaman surat.', 422);
        }
        $db = db_connect();
        $errors = [];
        $prepared = [];
        foreach ($rows as $index => $values) {
            if (count(array_filter($values, static fn ($value): bool => trim((string) $value) !== '')) === 0) continue;
            $data = array_combine($headers, array_pad(array_slice($values, 0, count($headers)), count($headers), ''));
            $letterDate = $this->validDate($data['tanggal surat'] ?? null);
            $receivedDate = $kind === 'incoming' ? $this->validDate($data['tanggal diterima'] ?? null) : null;
            $required = $kind === 'incoming'
                ? ['nomor surat', 'pengirim', 'perihal', 'jenis surat', 'bidang tujuan']
                : ['nomor surat', 'tujuan', 'perihal', 'pembuat', 'jenis surat'];
            $invalid = $letterDate === null || ($kind === 'incoming' && $receivedDate === null);
            foreach ($required as $column) $invalid = $invalid || trim((string) ($data[$column] ?? '')) === '';
            if ($invalid) {
                $errors[] = ['row' => $index + 2, 'error' => 'Kolom wajib atau tanggal tidak valid.'];
                continue;
            }
            if ($kind === 'incoming' && $db->table('letter_references')->where(['category' => 'Bidang tujuan', 'value' => $data['bidang tujuan']])->countAllResults() === 0) {
                $errors[] = ['row' => $index + 2, 'error' => 'Bidang tujuan tidak terdaftar di referensi.'];
                continue;
            }
            $classification = trim((string) ($data['klasifikasi'] ?? ''));
            if ($classification !== '' && $db->table('letter_references')->where(['category' => 'Klasifikasi surat', 'value' => $classification])->countAllResults() === 0) {
                $errors[] = ['row' => $index + 2, 'error' => 'Klasifikasi tidak terdaftar di referensi.'];
                continue;
            }
            $prepared[] = ['row' => $index + 2, 'data' => $data, 'date' => $letterDate, 'received' => $receivedDate];
        }
        $numberColumn = 'nomor surat';
        $numbers = array_map(static fn (array $entry): string => mb_strtolower(trim((string) $entry['data'][$numberColumn])), $prepared);
        if (count(array_unique($numbers)) !== count($numbers)) {
            $errors[] = ['row' => 0, 'error' => 'Nomor surat duplikat di dalam berkas impor.'];
        }
        foreach ($prepared as $entry) {
            $duplicate = $db->table($kind === 'incoming' ? 'incoming_letters' : 'outgoing_letters')
                ->where('letter_number', $entry['data'][$numberColumn])->countAllResults() > 0;
            if ($duplicate) $errors[] = ['row' => $entry['row'], 'error' => 'Nomor surat sudah terdaftar.'];
        }
        if ($errors !== []) return $this->response->setStatusCode(422)->setJSON(['error' => 'Impor dibatalkan karena terdapat baris tidak valid.', 'rows' => $errors]);

        $db->transBegin();
        try {
            foreach ($prepared as $entry) {
                $data = $entry['data'];
                $year = (int) substr($kind === 'incoming' ? $entry['received'] : $entry['date'], 0, 4);
                $sequence = $this->nextSequence($kind, $year);
                $key = sprintf('%s-%d-%04d', $kind === 'incoming' ? 'MI' : 'SK', $year, $sequence);
                $fields = $kind === 'incoming' ? [
                    'record_key' => $key, 'agenda_number' => sprintf('%03d/MI/%d', $sequence, $year),
                    'letter_number' => $data['nomor surat'], 'letter_date' => $entry['date'], 'received_date' => $entry['received'],
                    'sender' => $data['pengirim'], 'subject' => $data['perihal'], 'letter_type' => $data['jenis surat'],
                    'destination_field' => $data['bidang tujuan'], 'work_year' => $year,
                ] : [
                    'record_key' => $key, 'letter_number' => $data['nomor surat'], 'letter_date' => $entry['date'],
                    'recipient' => $data['tujuan'], 'subject' => $data['perihal'], 'creator' => $data['pembuat'],
                    'letter_type' => $data['jenis surat'], 'work_year' => $year,
                ];
                $fields['classification'] = trim((string) ($data['klasifikasi'] ?? '')) ?: null;
                $fields['note'] = trim((string) ($data['keterangan'] ?? '')) ?: null;
                $fields['is_public'] = 0;
                $fields['created_by'] = (int) session()->get('auth_user')['id'];
                $db->table($kind === 'incoming' ? 'incoming_letters' : 'outgoing_letters')->insert($fields);
                AuditTrail::record('imported', $kind, $key, null, $fields);
            }
            if (! $db->transStatus()) throw new \RuntimeException('Import transaction failed.');
            $db->transCommit();
            return $this->response->setJSON(['imported' => count($prepared)]);
        } catch (\Throwable $exception) {
            $db->transRollback();
            log_message('error', 'Letter import failed: {message}', ['message' => $exception->getMessage()]);
            return $this->error('Impor gagal; tidak ada data yang disimpan.', 409);
        }
    }

    public function exportBackup(): ResponseInterface
    {
        if ($error = $this->requireAdmin()) return $error;
        try {
            $sql = (new DatabaseBackup())->backupSql();
        } catch (\Throwable $exception) {
            log_message('error', 'Full backup database failed: {message}', ['message' => $exception->getMessage()]);
            return $this->error('Backup database gagal dibuat.', 500);
        }
        $directory = WRITEPATH . 'backups';
        if (! is_dir($directory) && ! mkdir($directory, 0700, true) && ! is_dir($directory)) {
            return $this->error('Folder backup tidak dapat dibuat.', 500);
        }
        $temporary = tempnam($directory, 'archive-');
        if ($temporary === false) return $this->error('Paket backup tidak dapat dibuat.', 500);
        $zip = new \ZipArchive();
        if ($zip->open($temporary, \ZipArchive::OVERWRITE) !== true) {
            @unlink($temporary);
            return $this->error('Paket backup tidak dapat dibuat.', 500);
        }
        $zip->addFromString('database.sql', $sql);
        foreach (['letters', 'organization'] as $bucket) {
            $path = WRITEPATH . 'uploads' . DIRECTORY_SEPARATOR . $bucket;
            if (! is_dir($path)) continue;
            $root = realpath($path);
            $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($path, \FilesystemIterator::SKIP_DOTS));
            foreach ($iterator as $file) {
                $realPath = $file->getRealPath();
                if (! $file->isFile() || $root === false || $realPath === false || ! str_starts_with($realPath, $root . DIRECTORY_SEPARATOR)) {
                    continue;
                }
                if (! $zip->addFile($realPath, 'uploads/' . $bucket . '/' . $iterator->getSubPathName())) {
                    $zip->close();
                    @unlink($temporary);
                    return $this->error('Berkas unggahan tidak dapat dimasukkan ke backup.', 500);
                }
            }
        }
        if (! $zip->close()) {
            @unlink($temporary);
            return $this->error('Paket backup tidak dapat diselesaikan.', 500);
        }
        $contents = file_get_contents($temporary);
        @unlink($temporary);
        return $this->response->setHeader('Content-Type', 'application/zip')
            ->setHeader('Content-Disposition', 'attachment; filename="ruang-arsip-backup-' . date('Y-m-d-His') . '.zip"')
            ->setHeader('Cache-Control', 'no-store')->setBody($contents === false ? '' : $contents);
    }

    public function audit(): ResponseInterface
    {
        if ($error = $this->requireAdmin()) return $error;
        $rows = db_connect()->table('audit_events a')->select('a.*, u.full_name AS actor')
            ->join('users u', 'u.id = a.actor_user_id', 'left')->orderBy('a.id', 'DESC')->limit(500)->get()->getResultArray();
        return $this->response->setJSON($rows);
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
            $existingClassification = null;
            if ($recordKey !== null) {
                $existingRow = $db->table('incoming_letters')
                    ->select('destination_field, classification')
                    ->where('record_key', $recordKey)
                    ->get()
                    ->getRowArray();
                $existingField = $existingRow['destination_field'] ?? null;
                $existingClassification = $existingRow['classification'] ?? null;
            }
            if (! $fieldExists && $existingField !== $fields['destination_field']) {
                return $this->error('Pilih bidang tujuan dari daftar referensi.', 422);
            }

            $classification = $this->text($input, 'classification', 100);
            if ($classification !== '') {
                $classificationExists = $db->table('letter_references')
                    ->where(['category' => 'Klasifikasi surat', 'value' => $classification])
                    ->countAllResults() > 0;
                if (! $classificationExists && $existingClassification !== $classification) {
                    return $this->error('Pilih klasifikasi dari daftar referensi.', 422);
                }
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
        if (! is_string($value)) {
            return null;
        }
        if (preg_match('/^\d{5,6}$/', $value)) {
            return (new \DateTimeImmutable('1899-12-30'))->modify('+' . (int) $value . ' days')->format('Y-m-d');
        }
        if (preg_match('/^(\d{1,2})[\/.-](\d{1,2})[\/.-](\d{4})$/', $value, $matches)) {
            $value = sprintf('%04d-%02d-%02d', $matches[3], $matches[2], $matches[1]);
        }
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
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
