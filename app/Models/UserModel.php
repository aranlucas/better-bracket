<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Model;
use DomainException;

class UserModel extends Model
{
    protected $table = 'users';
    protected $primaryKey = 'id';
    protected $returnType = 'array';
    protected $allowedFields = ['auth_sub'];
    protected $useTimestamps = false;

    /** @return array<string, mixed>|null */
    public function findBySubject(string $sub): ?array
    {
        $user = $this->where('auth_sub', $sub)->first();

        return is_array($user) ? $user : null;
    }

    /** @return array<string, mixed>|null */
    public function profileFor(int $id): ?array
    {
        $profile = $this->db->table('users u')
            ->select('u.id, u.email, u.date_joined, up.first, up.last, up.description, up.caption')
            ->join('users_profile up', 'up.user_id = u.id', 'left')
            ->where('u.id', $id)
            ->get()
            ->getRowArray();

        return is_array($profile) ? $profile : null;
    }

    /** @param array<mixed> $rows */
    public function bindSubjects(array $rows, bool $apply = false): void
    {
        if (! array_is_list($rows) || $rows === []) {
            throw new DomainException('Expected a non-empty list of mappings.');
        }
        $errors = $bindings = $subjects = [];
        foreach ($rows as $index => $row) {
            $id = $row['id'] ?? null;
            $sub = $row['sub'] ?? null;
            if (! is_int($id) || $id < 1 || $id > 2147483647 || ! is_string($sub) || $sub === ''
                || trim($sub) !== $sub || strlen($sub) > 255 || isset($bindings[$id]) || isset($subjects[$sub])) {
                $errors[] = "Invalid or duplicate mapping at index $index.";
                continue;
            }
            $bindings[$id] = $sub;
            $subjects[$sub] = true;
            $user = $this->find($id);
            $owner = $this->findBySubject($sub);
            if (! is_array($user)) {
                $errors[] = "Missing user $id.";
            } elseif (($user['auth_sub'] !== null && $user['auth_sub'] !== $sub)
                || ($owner !== null && (int) $owner['id'] !== $id)) {
                $errors[] = "Binding conflict for user $id.";
            }
        }
        if ($errors !== []) {
            throw new DomainException(implode(PHP_EOL, $errors));
        }
        if (! $apply) {
            return;
        }

        if (! $this->db->transBegin()) {
            throw new DomainException('Unable to start mapping transaction.');
        }
        try {
            foreach ($bindings as $id => $sub) {
                $this->db->table('users')->where('id', $id)->where('auth_sub', null)->update(['auth_sub' => $sub]);
                if (! $this->db->transStatus() || (int) ($this->findBySubject($sub)['id'] ?? 0) !== $id) {
                    throw new DomainException("Mapping changed for user $id. Retry the dry run.");
                }
            }
            if (! $this->db->transCommit()) {
                throw new DomainException('Unable to commit mappings.');
            }
        } catch (\Throwable $error) {
            $this->db->transRollback();
            throw $error;
        }
    }
}
