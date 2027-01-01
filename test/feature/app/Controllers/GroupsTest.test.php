<?php

declare(strict_types=1);

namespace Tests\Feature;

use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\FeatureTestTrait;
use PHPUnit\Framework\Attributes\TestWith;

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

    #[TestWith(['name'])]
    #[TestWith(['description'])]
    public function testArrayInputReturnsToTheFormWithoutCreatingAGroup(string $field): void
    {
        $input = ['name' => 'Office', 'description' => 'Friends & family'];
        $input[$field] = ['x'];
        $this->withSession(['auth_sub' => 'one', '_ci_previous_url' => site_url('groups/new')])
            ->post('/groups', $input + [csrf_token() => csrf_hash()])
            ->assertRedirectTo('/groups/new');

        self::assertSame(1, $this->db->table('groups')->countAllResults());
        self::assertSame(0, $this->db->table('groups_profile')->countAllResults());
        self::assertSame(1, $this->db->table('user_groups')->countAllResults());

        $form = $this->withSession()->get('/groups/new');
        $form->assertStatus(200);
        $form->assertSee("The {$field} field must be text.");
        $form->assertSeeInField('name', $field === 'name' ? '' : 'Office');
        $page = \Dom\HTMLDocument::createFromString($form->getBody(), LIBXML_NOERROR);
        self::assertSame($field === 'description' ? '' : 'Friends & family', $page->getElementById('description')->textContent);

        $this->withSession()->post('/groups', [
            csrf_token() => csrf_hash(), 'name' => ' Office ', 'description' => ' Friends & family ',
        ])->assertRedirectTo('/groups/2');
        self::assertSame('Office', $this->db->table('groups')->where('id', 2)->get()->getRow()->name);
        self::assertSame('Friends & family', $this->db->table('groups_profile')->where('group_id', 2)->get()->getRow()->description);
    }

    public function testAnUnusedGroupNameIsAccepted(): void
    {
        $this->withSession(['auth_sub' => 'one'])->post('/groups', [csrf_token() => csrf_hash(), 'name' => 'Office'])
            ->assertRedirectTo('/groups/2');
    }

    public function testAMultilineDescriptionMayUseTheWholeLimit(): void
    {
        // Browsers count a line break as one character but submit it as two.
        $description = "Rules\n" . str_repeat('a', 1994);
        $this->withSession(['auth_sub' => 'one'])->post('/groups', [
            csrf_token() => csrf_hash(), 'name' => 'Office', 'description' => str_replace("\n", "\r\n", $description),
        ])->assertRedirectTo('/groups/2');

        self::assertSame($description, $this->db->table('groups_profile')->where('group_id', 2)->get()->getRow()->description);
    }

    public function testAddingAnExistingMemberSaysTheyAreAlreadyInTheGroup(): void
    {
        $this->withSession(['auth_sub' => 'one'])->post('/groups/1/members', [csrf_token() => csrf_hash(), 'member_id' => '1'])
            ->assertRedirectTo('/groups/1');

        self::assertSame('That player is already in this group.', session()->getFlashdata('error'));
        self::assertSame(1, $this->db->table('user_groups')->countAllResults());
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
