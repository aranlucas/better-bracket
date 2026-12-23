<?php

declare(strict_types=1);

namespace Tests\Feature;

use CodeIgniter\Database\BaseConnection;
use CodeIgniter\I18n\Time;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\FeatureTestTrait;

final class BracketTest extends CIUnitTestCase
{
    use FeatureTestTrait;

    public function testLateFormCannotReplaceAcceptedPicks(): void
    {
        $db = db_connect();
        $this->createTournament($db);

        $previous = $_ENV['BRACKET_LOCK_AT'] ?? null;
        try {
            $_ENV['BRACKET_LOCK_AT'] = '2030-03-20T12:00:00Z';
            Time::setTestNow('2030-03-20 11:59:59', 'UTC');
            $this->withSession(['auth_sub' => 'one']);
            $stale = ['group_id' => '1', 'picks' => '{"1-1-1-2":16}'];
            $path = [
                '1-1-1-2' => 16, '1-2-1-1' => 16, '1-3-1-1' => 16, '1-4-1-1' => 16,
                '1-5-1-1' => 16, '3-5-1-1' => 16, 'champion' => 16,
            ];
            $this->post('/bracket/picks', [
                csrf_token() => csrf_hash(), 'group_id' => '1', 'picks' => json_encode($path), 'expected' => '{}',
            ])->assertStatus(200);

            $editor = $this->get('/bracket');
            $editor->assertStatus(200);
            $page = \Dom\HTMLDocument::createFromString($editor->getBody(), LIBXML_NOERROR);
            $saved = $page->getElementById('bracket-saved')->textContent;
            self::assertSame([1 => $path], json_decode($saved, true));

            // A second tab replaces the bracket before the original tab submits late.
            $stale['expected'] = json_encode($path);
            $this->post('/bracket/picks', [
                csrf_token() => csrf_hash(), 'group_id' => '1', 'picks' => '{"1-1-1-1":1}',
                'expected' => json_encode(array_reverse($path)),
            ])->assertStatus(200);

            $conflict = $this->post('/bracket/picks', $stale + [csrf_token() => csrf_hash()]);
            $conflict->assertStatus(409);
            $conflict->assertJSONFragment(['ok' => false, 'conflict' => true]);
            $current = $db->table('picks')->where(['user_id' => 1, 'group_id' => 1])->get()->getResultArray();
            self::assertSame([1], array_column($current, 'team_id'));


            Time::setTestNow('2030-03-20 12:00:00', 'UTC');
            $result = $this->post('/bracket/picks', $stale + [csrf_token() => csrf_hash()]);
            $saved = $db->table('picks')->where(['user_id' => 1, 'group_id' => 1])->get()->getResultArray();
            self::assertSame([1], array_column($saved, 'team_id'));
            $result->assertStatus(409);
            $result->assertJSONFragment(['ok' => false, 'locked' => true]);
            self::assertSame([1 => ['1-1-1-1' => 1]], json_decode($result->getJSON(), true)['saved']);
            $receipt = $this->get('/bracket');
            $receipt->assertStatus(200);
            $receipt->assertSee('Office pool');
            $receipt->assertSee('Owls');
            $receipt->assertDontSee('Hawks');
            $receipt->assertDontSee('Former group');
            $receipt->assertDontSeeElement('#bracket-form');
        } finally {
            Time::setTestNow();
            if ($previous === null) {
                unset($_ENV['BRACKET_LOCK_AT']);
            } else {
                $_ENV['BRACKET_LOCK_AT'] = $previous;
            }
            $db->close();
        }
    }

    public function testEditorShowsTheLockDeadlineOnlyWhenOneIsAhead(): void
    {
        $db = db_connect();
        $this->createTournament($db);
        $previous = $_ENV['BRACKET_LOCK_AT'] ?? null;
        try {
            Time::setTestNow('2030-03-20 11:59:59', 'UTC');
            $this->withSession(['auth_sub' => 'one']);

            $_ENV['BRACKET_LOCK_AT'] = '';
            $open = $this->get('/bracket');
            $open->assertSeeElement('#bracket-form');
            $open->assertDontSeeElement('#bracket-lock');

            $_ENV['BRACKET_LOCK_AT'] = '2030-03-20T12:00:00Z';
            $page = \Dom\HTMLDocument::createFromString($this->get('/bracket')->getBody(), LIBXML_NOERROR);
            $lock = $page->getElementById('bracket-lock');
            self::assertSame('2030-03-20T12:00:00Z', $lock?->getAttribute('datetime'));
            self::assertSame('March 20, 2030 at 12:00 UTC', $lock->textContent);

            Time::setTestNow('2030-03-20 12:00:00', 'UTC');
            $locked = $this->get('/bracket');
            $locked->assertSee('Submitted picks');
            $locked->assertDontSeeElement('#bracket-lock');
        } finally {
            Time::setTestNow();
            if ($previous === null) {
                unset($_ENV['BRACKET_LOCK_AT']);
            } else {
                $_ENV['BRACKET_LOCK_AT'] = $previous;
            }
            $db->close();
        }
    }

    private function createTournament(BaseConnection $db): void
    {
        $db->query('CREATE TABLE test_users (id INTEGER, auth_sub TEXT)');
        $db->query("INSERT INTO test_users VALUES (1, 'one')");
        $db->query('CREATE TABLE test_user_groups (user_id INTEGER, group_id INTEGER)');
        $db->query('CREATE TABLE test_groups (id INTEGER, name TEXT, date_created TEXT)');
        $db->query('CREATE TABLE test_groups_profile (group_id INTEGER, description TEXT, caption TEXT)');
        $db->query('CREATE TABLE test_teams (id INTEGER, team_name TEXT, seed INTEGER, region TEXT)');
        $db->query('CREATE TABLE test_picks (user_id INTEGER, group_id INTEGER, team_id INTEGER, region INTEGER, round INTEGER, game INTEGER, team INTEGER)');
        $db->query("INSERT INTO test_groups (id, name) VALUES (1, 'Office pool'), (2, 'Former group')");
        $db->query('INSERT INTO test_user_groups VALUES (1, 1), (2, 1)');
        $db->query("INSERT INTO test_teams VALUES (1, 'Owls', 1, 'south'), (16, 'Hawks', 16, 'south')");
        $db->query('INSERT INTO test_picks VALUES (2, 1, 16, 1, 1, 1, 2), (1, 2, 16, 1, 1, 1, 2)');
    }
}
