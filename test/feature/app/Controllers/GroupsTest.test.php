<?php

declare(strict_types=1);

namespace Tests\Feature;

use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\FeatureTestTrait;

final class GroupsTest extends CIUnitTestCase
{
    use FeatureTestTrait;

    private BaseConnection $database;

    protected function setUp(): void
    {
        parent::setUp();
        $this->db = db_connect();
        $this->db->query('CREATE TABLE test_groups (id INTEGER PRIMARY KEY, name TEXT UNIQUE, date_created TEXT)');
        $this->db->query('CREATE TABLE test_groups_profile (group_id INTEGER, description TEXT, caption TEXT, picturelocation TEXT)');
        $this->db->query('CREATE TABLE test_user_groups (user_id INTEGER, group_id INTEGER)');
        $this->db->query('CREATE TABLE test_users (id INTEGER, email TEXT, auth_sub TEXT)');
        $this->db->query('CREATE TABLE test_users_profile (user_id INTEGER, first TEXT, last TEXT)');
        $this->db->query("INSERT INTO test_users VALUES (1, 'one@example.org', 'one')");
        $this->db->query("INSERT INTO test_users_profile VALUES (1, 'élodie', 'Jones')");
        $this->db->query("INSERT INTO test_groups (id, name) VALUES (1, 'Pool')");
        $this->db->query('INSERT INTO test_user_groups VALUES (1, 1)');
    }

    protected function tearDown(): void
    {
        $this->db->close();
        parent::tearDown();
    }

    public function testATakenGroupNameIsNamedAsTheProblem(): void
    {
        $this->withSession(['auth_sub' => 'one'])->post('/groups', [csrf_token() => csrf_hash(), 'name' => ' Pool ']);

        self::assertSame('Another group already has that name. Choose a different one.', session()->getFlashdata('error'));
        self::assertSame(1, $this->db->table('groups')->countAllResults());
    }

    public function testAnUnusedGroupNameIsAccepted(): void
    {
        $this->withSession(['auth_sub' => 'one'])->post('/groups', [csrf_token() => csrf_hash(), 'name' => 'Office'])
            ->assertRedirectTo('/groups/2');
    }

    public function testAMemberInitialKeepsItsAccent(): void
    {
        $this->withSession(['auth_sub' => 'one'])->get('/groups/1')->assertSee('É', 'span.avatar');
    }

    public function testAGroupNumberTooLongForAnIntegerIsNotFound(): void
    {
        $this->expectException(PageNotFoundException::class);
        $this->withSession(['auth_sub' => 'one'])->get('/groups/99999999999999999999999');
    }
}
