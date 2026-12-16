<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

final class BindSharedAccounts extends Migration
{
    public function up(): void
    {
        $this->db->query('ALTER TABLE users ADD COLUMN IF NOT EXISTS auth_sub varchar(255) UNIQUE, DROP COLUMN IF EXISTS password');
    }

    public function down(): void
    {
        throw new \RuntimeException('Restore the pre-migration backup. Password hashes cannot be reconstructed.');
    }
}
