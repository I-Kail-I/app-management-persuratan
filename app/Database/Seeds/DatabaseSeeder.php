<?php

namespace App\Database\Seeds;

use App\Libraries\InitialAdminBootstrap;
use CodeIgniter\Database\Seeder;
use Faker\Factory;

class DatabaseSeeder extends Seeder
{
    private const DEFAULT_REFERENCES = [
        'Penerima surat' => [
            'Dinas Pendidikan Kota',
            'Kantor Kecamatan Sukamaju',
            'SMP Negeri 4 Sukamaju',
            'Dinas Perpustakaan',
        ],
        'Pembuat surat' => [
            'Nadia Putri',
            'Rizky Maulana',
            'Dimas Pratama',
        ],
        'Bidang tujuan' => [
            'Bidang Umum',
            'Bidang Program',
            'Sarana & Prasarana',
            'Kepegawaian',
        ],
        'Jenis surat' => [
            'Biasa',
            'Undangan',
            'Permohonan',
            'Laporan',
            'Pemberitahuan',
        ],
        'Klasifikasi surat' => [
            '005 — Undangan',
            '045 — Laporan',
            '400 — Kesejahteraan',
            '421 — Pendidikan',
            '800 — Kepegawaian',
        ],
    ];

    public function run(): void
    {
        service('migrations')->latest();

        $this->seedApplicationSettings();
        $this->seedReferences();
        (new InitialAdminBootstrap())->ensureAdminExists();

        if (ENVIRONMENT !== 'production') {
            $this->seedDemoData();
        }
    }

    private function seedApplicationSettings(): void
    {
        $exists = $this->db->table('application_settings')
            ->where('id', 1)
            ->countAllResults();

        if ($exists > 0) {
            return;
        }

        $this->db->table('application_settings')->insert([
            'id' => 1,
            'organization_name' => 'Ruang Arsip',
            'public_enabled' => 0,
            'updated_at' => date('Y-m-d H:i:s'),
        ]);
    }

    private function seedReferences(): void
    {
        $now = date('Y-m-d H:i:s');

        foreach (self::DEFAULT_REFERENCES as $category => $values) {
            foreach ($values as $value) {
                $exists = $this->db->table('letter_references')
                    ->where(['category' => $category, 'value' => $value])
                    ->countAllResults();

                if ($exists > 0) {
                    continue;
                }

                $this->db->table('letter_references')->insert([
                    'category' => $category,
                    'value' => $value,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }
    }

    private function seedDemoData(): void
    {
        if ($this->db->table('incoming_letters')->countAllResults() > 0
            || $this->db->table('outgoing_letters')->countAllResults() > 0
        ) {
            return;
        }

        $faker = Factory::create('id_ID');
        $now = date('Y-m-d H:i:s');
        $users = [];

        for ($index = 0; $index < 12; $index++) {
            $fullName = $faker->name();
            $username = strtolower(preg_replace('/[^a-z0-9]+/i', '.', $fullName)) . '.' . $faker->unique()->numberBetween(100, 99999);
            $this->db->table('users')->insert([
                'username' => substr($username, 0, 80),
                'full_name' => substr($fullName, 0, 160),
                'password_hash' => password_hash($faker->password(14, 24), PASSWORD_DEFAULT),
                'role' => 'operator',
                'is_active' => 1,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $users[] = (int) $this->db->insertID();
        }

        $letterTypes = ['Biasa', 'Undangan', 'Permohonan', 'Laporan', 'Pemberitahuan'];
        $classifications = ['005 — Undangan', '045 — Laporan', '400 — Kesejahteraan', '421 — Pendidikan', '800 — Kepegawaian'];
        $departments = ['Bidang Umum', 'Bidang Program', 'Sarana & Prasarana', 'Kepegawaian'];
        $incomingIds = [];
        $incomingCount = 150;
        $outgoingCount = 120;

        for ($index = 1; $index <= $incomingCount; $index++) {
            $letterDate = $faker->dateTimeBetween('-3 years', 'now');
            $receivedDate = (clone $letterDate)->modify('+' . $faker->numberBetween(0, 7) . ' days');
            $year = (int) $receivedDate->format('Y');
            $this->db->table('incoming_letters')->insert([
                'record_key' => bin2hex(random_bytes(16)),
                'agenda_number' => sprintf('%d/%04d', $year, $index),
                'letter_number' => strtoupper($faker->bothify('??/###/####')),
                'letter_date' => $letterDate->format('Y-m-d'),
                'received_date' => $receivedDate->format('Y-m-d'),
                'sender' => $faker->company(),
                'subject' => ucfirst($faker->sentence(6)),
                'letter_type' => $faker->randomElement($letterTypes),
                'classification' => $faker->randomElement($classifications),
                'destination_field' => $faker->randomElement($departments),
                'note' => $faker->optional(0.6)->paragraph(),
                'is_public' => $faker->boolean(25) ? 1 : 0,
                'work_year' => $year,
                'created_by' => $faker->randomElement($users),
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $incomingIds[] = (int) $this->db->insertID();
        }

        for ($index = 1; $index <= $outgoingCount; $index++) {
            $letterDate = $faker->dateTimeBetween('-3 years', 'now');
            $this->db->table('outgoing_letters')->insert([
                'record_key' => bin2hex(random_bytes(16)),
                'letter_number' => sprintf('%03d/%s/%d', $index, strtoupper($faker->bothify('??')), $letterDate->format('Y')),
                'letter_date' => $letterDate->format('Y-m-d'),
                'recipient' => $faker->company(),
                'subject' => ucfirst($faker->sentence(6)),
                'creator' => $faker->name(),
                'letter_type' => $faker->randomElement($letterTypes),
                'classification' => $faker->randomElement($classifications),
                'note' => $faker->optional(0.6)->paragraph(),
                'is_public' => $faker->boolean(25) ? 1 : 0,
                'work_year' => (int) $letterDate->format('Y'),
                'created_by' => $faker->randomElement($users),
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        for ($index = 0; $index < 90; $index++) {
            $date = $faker->dateTimeBetween('-3 years', 'now');
            $this->db->table('dispositions')->insert([
                'record_key' => bin2hex(random_bytes(20)),
                'incoming_letter_id' => $faker->randomElement($incomingIds),
                'target' => $faker->randomElement($departments),
                'instruction' => $faker->sentence(12),
                'disposition_date' => $date->format('Y-m-d'),
                'deadline' => $faker->optional(0.75)->dateTimeBetween($date, '+30 days')?->format('Y-m-d'),
                'status' => $faker->randomElement(['Menunggu', 'Diproses', 'Selesai']),
                'created_by' => $faker->randomElement($users),
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }
}
