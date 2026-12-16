<?php

declare(strict_types=1);

namespace Tests\Unit\Models;

use App\Models\UserModel;
use CodeIgniter\Test\CIUnitTestCase;
use Config\Database;

final class UserModelTest extends CIUnitTestCase
{
    public function testOnlyExplicitBindingsUnlockOriginalAccounts(): void
    {
        $db = Database::connect(['DBDriver' => 'SQLite3', 'database' => ':memory:', 'DBPrefix' => ''], false);
        $db->query('CREATE TABLE users (id INTEGER PRIMARY KEY, email TEXT, auth_sub TEXT UNIQUE)');
        $db->query("INSERT INTO users VALUES (1, 'one@example.test', NULL), (2, 'two@example.test', 'taken')");
        $model = new UserModel($db);
        $rows = [['id' => 1, 'sub' => 'Player']];
        $model->bindSubjects($rows);
        self::assertNull($model->findBySubject('Player'));
        foreach ([[2, 'other'], [3, 'other'], [1, 'taken'], [2, 'Player']] as [$id, $sub]) {
            try {
                $model->bindSubjects([...$rows, compact('id', 'sub')], true);
                self::fail('Conflicting batch accepted');
            } catch (\DomainException) {
                self::assertNull($model->findBySubject('Player'));
            }
        }
        $model->bindSubjects($rows, true);
        $model->bindSubjects($rows, true);
        self::assertSame(1, (int) $model->findBySubject('Player')['id']);
        self::assertNull($model->findBySubject('player'));
        self::assertNull($model->findBySubject('one@example.test'));
        $db->close();
    }
}
