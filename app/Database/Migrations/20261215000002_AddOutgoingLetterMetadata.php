<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AddOutgoingLetterMetadata extends Migration
{
    public function up()
    {
        $this->forge->addColumn('outgoing_letters', [
            'attachment_path' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true, 'after' => 'note'],
            'attachment_name' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true, 'after' => 'attachment_path'],
            'reply_to_incoming_id' => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true, 'null' => true, 'after' => 'attachment_name'],
        ]);
    }

    public function down()
    {
        $this->forge->dropColumn('outgoing_letters', ['attachment_path', 'attachment_name', 'reply_to_incoming_id']);
    }
}
