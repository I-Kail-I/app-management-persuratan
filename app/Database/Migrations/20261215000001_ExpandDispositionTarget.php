<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class ExpandDispositionTarget extends Migration
{
    public function up()
    {
        $this->forge->modifyColumn('dispositions', [
            'target' => ['type' => 'VARCHAR', 'constraint' => 500],
        ]);
    }

    public function down()
    {
        $this->forge->modifyColumn('dispositions', [
            'target' => ['type' => 'VARCHAR', 'constraint' => 180],
        ]);
    }
}
