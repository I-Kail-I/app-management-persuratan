<?php

use App\Libraries\InitialAdminBootstrap;
use CodeIgniter\Test\CIUnitTestCase;

final class InitialAdminBootstrapTest extends CIUnitTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        db_connect()->query('DROP TABLE IF EXISTS db_users');
        db_connect()->query('CREATE TABLE db_users (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            username VARCHAR(80) NOT NULL UNIQUE,
            full_name VARCHAR(160) NOT NULL,
            password_hash VARCHAR(255) NOT NULL,
            role VARCHAR(30) NOT NULL DEFAULT "operator",
            is_active INTEGER NOT NULL DEFAULT 1,
            last_login_at DATETIME NULL,
            created_at DATETIME NULL,
            updated_at DATETIME NULL
        )');
        putenv('INITIAL_ADMIN_USERNAME=');
        putenv('INITIAL_ADMIN_NAME=');
        putenv('INITIAL_ADMIN_PASSWORD=');
    }

    protected function tearDown(): void
    {
        db_connect()->query('DROP TABLE IF EXISTS db_users');
        putenv('INITIAL_ADMIN_USERNAME');
        putenv('INITIAL_ADMIN_NAME');
        putenv('INITIAL_ADMIN_PASSWORD');

        parent::tearDown();
    }

    public function testCreatesAnAdminWithHashedPassword(): void
    {
        putenv('INITIAL_ADMIN_USERNAME=bootstrap-admin');
        putenv('INITIAL_ADMIN_NAME=Initial Admin');
        putenv('INITIAL_ADMIN_PASSWORD=long-bootstrap-secret');

        $this->assertTrue((new InitialAdminBootstrap())->ensureAdminExists());

        $admin = db_connect()->table('users')->where('username', 'bootstrap-admin')->get()->getRowArray();
        $this->assertSame('admin', $admin['role']);
        $this->assertSame('Initial Admin', $admin['full_name']);
        $this->assertSame(1, (int) $admin['is_active']);
        $this->assertNotSame('long-bootstrap-secret', $admin['password_hash']);
        $this->assertTrue(password_verify('long-bootstrap-secret', $admin['password_hash']));
    }

    public function testDoesNothingWhenAnAdminAlreadyExists(): void
    {
        db_connect()->table('users')->insert([
            'username' => 'existing-admin',
            'full_name' => 'Existing Admin',
            'password_hash' => password_hash('existing-secret', PASSWORD_DEFAULT),
            'role' => 'admin',
            'is_active' => 1,
        ]);

        $this->assertFalse((new InitialAdminBootstrap())->ensureAdminExists());
        $this->assertSame(1, db_connect()->table('users')->countAllResults());
    }

    public function testRejectsMissingBootstrapCredentials(): void
    {
        $this->expectException(RuntimeException::class);

        (new InitialAdminBootstrap())->ensureAdminExists();
    }

    public function testRejectsBootstrapUsernameAlreadyAssignedToAnOperator(): void
    {
        db_connect()->table('users')->insert([
            'username' => 'reserved-name',
            'full_name' => 'Operator',
            'password_hash' => password_hash('operator-secret', PASSWORD_DEFAULT),
            'role' => 'operator',
            'is_active' => 1,
        ]);
        putenv('INITIAL_ADMIN_USERNAME=reserved-name');
        putenv('INITIAL_ADMIN_PASSWORD=long-bootstrap-secret');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('already assigned to a non-admin account');

        (new InitialAdminBootstrap())->ensureAdminExists();
    }
}
