<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AddAuditAndApprovalWorkflow extends Migration
{
    public function up()
    {
        $this->forge->addColumn('application_settings', [
            'approval_workflow' => ['type' => 'TEXT', 'null' => true],
        ]);
        $this->forge->addColumn('dispositions', [
            'recipient_user_ids' => ['type' => 'TEXT', 'null' => true],
        ]);

        $this->forge->addField([
            'id' => ['type' => 'BIGINT', 'unsigned' => true, 'auto_increment' => true],
            'actor_user_id' => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true, 'null' => true],
            'action' => ['type' => 'VARCHAR', 'constraint' => 40],
            'record_type' => ['type' => 'VARCHAR', 'constraint' => 40],
            'record_key' => ['type' => 'VARCHAR', 'constraint' => 80],
            'before_data' => ['type' => 'LONGTEXT', 'null' => true],
            'after_data' => ['type' => 'LONGTEXT', 'null' => true],
            'created_at' => ['type' => 'DATETIME'],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey(['record_type', 'record_key', 'created_at']);
        $this->forge->addKey('created_at');
        $this->forge->addForeignKey('actor_user_id', 'users', 'id', 'SET NULL', 'CASCADE');
        $this->forge->createTable('audit_events', true);

        $this->forge->addField([
            'id' => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true, 'auto_increment' => true],
            'disposition_id' => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true],
            'stage_order' => ['type' => 'SMALLINT', 'unsigned' => true],
            'approver_user_id' => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true],
            'status' => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'Menunggu'],
            'comment' => ['type' => 'TEXT', 'null' => true],
            'decided_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['disposition_id', 'stage_order']);
        $this->forge->addKey(['approver_user_id', 'status']);
        $this->forge->addForeignKey('disposition_id', 'dispositions', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('approver_user_id', 'users', 'id', 'RESTRICT', 'CASCADE');
        $this->forge->createTable('disposition_approvals', true);
    }

    public function down()
    {
        $this->forge->dropTable('disposition_approvals', true);
        $this->forge->dropTable('audit_events', true);
        $this->forge->dropColumn('dispositions', 'recipient_user_ids');
        $this->forge->dropColumn('application_settings', 'approval_workflow');
    }
}
