<?php

namespace App\Libraries;

/**
 * Single source of truth for the organization identity shown in the
 * workspace, login screen, and public site.
 */
class Organization
{
    private LogoBucket $bucket;

    public function __construct(?LogoBucket $bucket = null)
    {
        $this->bucket = $bucket ?? new LogoBucket();
    }

    /**
     * @return array{organization_name:string,address:string,contact:string,public_enabled:bool,logo_path:string|null,logo_url:string|null}
     */
    public function settings(): array
    {
        $row = db_connect()->table('application_settings')->where('id', 1)->get()->getRowArray();
        $logoPath = $row['logo_path'] ?? null;

        return [
            'organization_name' => $row['organization_name'] ?? 'Ruang Arsip',
            'address'           => $row['address'] ?? '',
            'contact'           => $row['contact'] ?? '',
            'public_enabled'    => (bool) ($row['public_enabled'] ?? false),
            'approval_workflow' => json_decode((string) ($row['approval_workflow'] ?? ''), true) ?: [],
            'logo_path'         => $logoPath,
            'logo_url'          => $this->bucket->url($logoPath),
        ];
    }

    /**
     * @return array{name:string,logo_url:string|null}
     */
    public function brand(): array
    {
        $settings = $this->settings();

        return [
            'name'     => $settings['organization_name'] ?: 'Ruang Arsip',
            'logo_url' => $settings['logo_url'],
        ];
    }

    public function bucket(): LogoBucket
    {
        return $this->bucket;
    }
}
