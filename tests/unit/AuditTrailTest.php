<?php

use App\Libraries\AuditTrail;
use CodeIgniter\Test\CIUnitTestCase;

final class AuditTrailTest extends CIUnitTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $db = db_connect();
        $db->query('DROP TABLE IF EXISTS db_audit_events');
        $db->query('CREATE TABLE db_audit_events (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            actor_user_id INTEGER NULL,
            action VARCHAR(40) NOT NULL,
            record_type VARCHAR(40) NOT NULL,
            record_key VARCHAR(80) NOT NULL,
            before_data TEXT NULL,
            after_data TEXT NULL,
            created_at DATETIME NOT NULL
        )');
    }

    protected function tearDown(): void
    {
        db_connect()->query('DROP TABLE IF EXISTS db_audit_events');
        session()->remove('auth_user');

        parent::tearDown();
    }

    public function testRecordsActorAndUnicodeSnapshots(): void
    {
        session()->set('auth_user', ['id' => 42]);

        AuditTrail::record('update', 'incoming', 'IN-001', ['subject' => 'Old'], ['subject' => 'Rapat 東京']);

        $event = db_connect()->table('audit_events')->get()->getRowArray();

        $this->assertSame(42, (int) $event['actor_user_id']);
        $this->assertSame('update', $event['action']);
        $this->assertSame('incoming', $event['record_type']);
        $this->assertSame('IN-001', $event['record_key']);
        $this->assertSame(['subject' => 'Old'], json_decode($event['before_data'], true));
        $this->assertSame(['subject' => 'Rapat 東京'], json_decode($event['after_data'], true));
    }

    public function testAllowsUnauthenticatedActorAndNullSnapshots(): void
    {
        AuditTrail::record('create', 'outgoing', 'OUT-001');

        $event = db_connect()->table('audit_events')->get()->getRowArray();

        $this->assertNull($event['actor_user_id']);
        $this->assertNull($event['before_data']);
        $this->assertNull($event['after_data']);
    }

    public function testRejectsSnapshotsThatCannotBeJsonEncoded(): void
    {
        $this->expectException(JsonException::class);

        AuditTrail::record('update', 'incoming', 'IN-001', null, ['value' => "\xB1\x31"]);
    }
}
