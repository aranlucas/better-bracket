<?php

declare(strict_types=1);

namespace App\Commands;

use App\Models\UserModel;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

final class MapMembers extends BaseCommand
{
    protected $group = 'Auth';
    protected $name = 'auth:map';
    protected $description = 'Validate a local JSON list of id/sub pairs. Pass --apply to bind members.';

    public function run(array $params): int
    {
        $db = config('Database')->default;
        if (ENVIRONMENT !== 'development' || $db['DSN'] !== '' || $db['failover'] !== []
            || ! in_array($db['hostname'], ['localhost', '127.0.0.1', '::1'], true)) {
            CLI::error('Use a local development database only.');
            return EXIT_ERROR;
        }
        try {
            $rows = json_decode(file_get_contents($params[0] ?? ''), true, 8, JSON_THROW_ON_ERROR);
            $apply = CLI::getOption('apply') === true;
            (new UserModel())->bindSubjects($rows, $apply);
            CLI::write($apply ? 'Mappings applied.' : 'Dry run passed. No changes written.');
            return EXIT_SUCCESS;
        } catch (\DomainException $error) {
            CLI::error($error->getMessage());
        } catch (\Throwable) {
            CLI::error('Check the mapping file and local database.');
        }

        return EXIT_ERROR;
    }
}
