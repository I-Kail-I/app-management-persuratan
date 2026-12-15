<?php

namespace App\Controllers;

use CodeIgniter\HTTP\ResponseInterface;

class DatabaseBackup extends BaseController
{
    public function download(): ResponseInterface
    {
        if ((session()->get('auth_user')['role'] ?? '') !== 'admin') {
            return $this->response->setStatusCode(403)->setBody('Administrator access required.');
        }

        try {
            $sql = $this->backupSql();
            $filename = 'ruang-arsip-backup-' . date('Y-m-d-His') . '.sql';

            return $this->response
                ->setHeader('Content-Type', 'application/sql; charset=utf-8')
                ->setHeader('Content-Disposition', 'attachment; filename="' . $filename . '"')
                ->setHeader('Cache-Control', 'no-store, no-cache, must-revalidate')
                ->setBody($sql);
        } catch (\Throwable $exception) {
            log_message('error', 'Database backup failed: {message}', ['message' => $exception->getMessage()]);

            return $this->response->setStatusCode(500)->setBody('Backup database gagal dibuat.');
        }
    }

    public function backupSql(): string
    {
        if ((session()->get('auth_user')['role'] ?? '') !== 'admin') {
            throw new \RuntimeException('Administrator access required.');
        }

        $db = db_connect();
        $tables = $db->query('SHOW TABLES')->getResultArray();
        $lines = [
            '-- Ruang Arsip database backup',
            '-- Generated at ' . date(DATE_ATOM),
            'SET FOREIGN_KEY_CHECKS=0;',
            '',
        ];

        foreach ($tables as $tableRow) {
            $table = (string) array_values($tableRow)[0];
            $createRow = $db->query('SHOW CREATE TABLE ' . $db->escapeIdentifiers($table))->getRowArray();
            $createSql = (string) array_values($createRow)[1];
            $lines[] = 'DROP TABLE IF EXISTS ' . $db->escapeIdentifiers($table) . ';';
            $lines[] = $createSql . ';';

            $rows = $db->table($table)->get()->getResultArray();
            if ($rows === []) {
                $lines[] = '';
                continue;
            }

            $columns = array_keys($rows[0]);
            $columnSql = implode(', ', array_map([$db, 'escapeIdentifiers'], $columns));
            foreach (array_chunk($rows, 200) as $batch) {
                $values = [];
                foreach ($batch as $row) {
                    $values[] = '(' . implode(', ', array_map(static fn ($value): string => $db->escape($value), array_values($row))) . ')';
                }
                $lines[] = 'INSERT INTO ' . $db->escapeIdentifiers($table) . ' (' . $columnSql . ') VALUES';
                $lines[] = implode(",\n", $values) . ';';
            }
            $lines[] = '';
        }

        $lines[] = 'SET FOREIGN_KEY_CHECKS=1;';

        return implode("\n", $lines);
    }
}
