<?php

declare(strict_types=1);

namespace Tests\Feature;

use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\FeatureTestTrait;

final class PrivacyTest extends CIUnitTestCase
{
    use FeatureTestTrait;

    public function testApplicationRequiresSecureSessionCookies(): void
    {
        $cookie = new \Config\Cookie();
        self::assertTrue($cookie->secure);
        self::assertTrue($cookie->httponly);
        self::assertSame('Lax', $cookie->samesite);
    }

    public function testOldSessionsCannotAccessPicks(): void
    {
        $this->withSession(['user_id' => 1])->get('/bracket')->assertRedirectTo('/login');
        $page = $this->get('/login');
        $page->assertDontSee('password');
        $page->assertSee('Sidequest');
    }

    public function testOnlyMembersSeeNamesAndNobodySeesMemberEmails(): void
    {
        $db = db_connect();
        try {
            $db->query('CREATE TABLE test_user_groups (user_id INTEGER, group_id INTEGER)');
            $db->query('CREATE TABLE test_groups (id INTEGER, name TEXT, date_created TEXT)');
            $db->query('CREATE TABLE test_groups_profile (group_id INTEGER, description TEXT, caption TEXT, picturelocation TEXT)');
            $db->query('CREATE TABLE test_users (id INTEGER, email TEXT, auth_sub TEXT)');
            $db->query('CREATE TABLE test_users_profile (user_id INTEGER, first TEXT, last TEXT)');
            $db->query("INSERT INTO test_groups (id, name) VALUES (1, 'Pool')");
            $db->query('INSERT INTO test_user_groups VALUES (1, 1)');
            $db->query("INSERT INTO test_users VALUES (1, 'alex@example.org', 'one'), (2, 'two@example.org', 'two'), (3, 'three@example.org', 'three')");
            $db->query("INSERT INTO test_users_profile VALUES (1, 'Alex', 'Jones')");

            $this->withSession(['auth_sub' => 'unmapped'])->get('/groups/1')->assertRedirectTo('/login');
            $outside = $this->withSession(['auth_sub' => 'two'])->get('/groups/1');
            $outside->assertSee('Join group');
            $outside->assertDontSee('Alex Jones');
            $outside->assertDontSee('alex@example.org');
            $this->post('/groups/1/members', [csrf_token() => csrf_hash(), 'member_id' => '3']);
            self::assertSame(1, $db->table('user_groups')->countAllResults());
            $inside = $this->withSession(['auth_sub' => 'one'])->get('/groups/1');
            $inside->assertSee('Alex Jones');
            $inside->assertDontSee('alex@example.org');
            $this->post('/groups/1/members', [csrf_token() => csrf_hash(), 'member_id' => '3']);
            self::assertSame(1, $db->table('user_groups')->where('user_id', 3)->countAllResults());
            $this->withSession(['auth_sub' => 'two'])->post('/groups/1/members', [csrf_token() => csrf_hash()]);
            self::assertSame(1, $db->table('user_groups')->where('user_id', 2)->countAllResults());
        } finally {
            $db->close();
        }
    }
}
