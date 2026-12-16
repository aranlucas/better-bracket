<?php

declare(strict_types=1);

namespace Tests\Feature;

use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\FeatureTestTrait;

final class PrivacyTest extends CIUnitTestCase
{
    use FeatureTestTrait;

    public function testFailedRegistrationRetainsOnlyPublicFields(): void
    {
        $this->post('/register', [
            csrf_token() => csrf_hash(), 'email' => 'invalid', 'first' => 'Alex',
            'last' => 'Jones', 'password' => 'private-passphrase',
        ])->assertRedirect();
        self::assertSame('Alex', session()->getFlashdata('auth_input')['first']);
        self::assertStringNotContainsString('private-passphrase', serialize(session()->get()));
    }

    public function testOnlyMembersSeeNamesAndNobodySeesMemberEmails(): void
    {
        $db = db_connect();
        try {
            $db->query('CREATE TABLE test_user_groups (user_id INTEGER, group_id INTEGER)');
            $db->query('CREATE TABLE test_groups (id INTEGER, name TEXT, date_created TEXT)');
            $db->query('CREATE TABLE test_groups_profile (group_id INTEGER, description TEXT, caption TEXT, picturelocation TEXT)');
            $db->query('CREATE TABLE test_users (id INTEGER, email TEXT)');
            $db->query('CREATE TABLE test_users_profile (user_id INTEGER, first TEXT, last TEXT)');
            $db->query("INSERT INTO test_groups (id, name) VALUES (1, 'Pool')");
            $db->query('INSERT INTO test_user_groups VALUES (1, 1)');
            $db->query("INSERT INTO test_users VALUES (1, 'alex@example.org')");
            $db->query("INSERT INTO test_users_profile VALUES (1, 'Alex', 'Jones')");

            $outside = $this->withSession(['user_id' => 2])->get('/groups/1');
            $outside->assertSee('Join group');
            $outside->assertDontSee('Alex Jones');
            $outside->assertDontSee('alex@example.org');
            $inside = $this->withSession(['user_id' => 1])->get('/groups/1');
            $inside->assertSee('Alex Jones');
            $inside->assertDontSee('alex@example.org');
        } finally {
            $db->close();
        }
    }
}
