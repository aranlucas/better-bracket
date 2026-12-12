<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Model;
use Throwable;

class BracketModel extends Model
{
    /** @return list<array<string, mixed>> */
    public function bracketTeams(): array
    {
        return $this->db->table('teams')
            ->select('id, team_name, seed, region')
            ->orderBy('region', 'ASC')
            ->orderBy('seed', 'ASC')
            ->get()
            ->getResultArray();
    }

    /** @return list<array<string, mixed>> */
    public function acceptedPicks(int $userId, ?int $groupId = null): array
    {
        $query = $this->db->table('picks p')
            ->select('p.group_id, g.name, p.region, p.round, p.game, p.team, p.team_id, t.team_name')
            ->join('user_groups ug', 'ug.group_id = p.group_id AND ug.user_id = p.user_id')
            ->join('groups g', 'g.id = p.group_id')
            ->join('teams t', 't.id = p.team_id')
            ->where('p.user_id', $userId);
        if ($groupId !== null) {
            $query->where('p.group_id', $groupId);
        }

        return $query->orderBy('p.group_id, p.round, p.region, p.game')
            ->get()
            ->getResultArray();
    }

    /** @return array<int, array<string, int>> */
    public function savedSelections(int $userId, ?int $groupId = null): array
    {
        $saved = [];
        foreach ($this->acceptedPicks($userId, $groupId) as $pick) {
            $slot = (int) $pick['round'] === 6
                ? 'champion'
                : "{$pick['region']}-{$pick['round']}-{$pick['game']}-{$pick['team']}";
            $saved[(int) $pick['group_id']][$slot] = (int) $pick['team_id'];
        }

        return $saved;
    }

    /**
     * @param list<array{team_id:int, region:int, round:int, game:int, team:int}> $picks
     * @param array<string, mixed>|null $expected Last confirmed selections, omitted by legacy clients.
     * @return bool|null Null indicates a stale edit.
     */
    public function savePicks(int $groupId, int $userId, array $picks, ?array $expected = null): ?bool
    {
        try {
            $this->db->transBegin();
            // Lock the stable membership row even when the bracket has no picks.
            // Query Builder's no-op update serializes replacement across sessions.
            $this->db->table('user_groups')->where([
                'group_id' => $groupId,
                'user_id' => $userId,
            ])->update(['group_id' => $groupId]);
            if ($expected !== null) {
                $current = $this->savedSelections($userId, $groupId)[$groupId] ?? [];
                ksort($current);
                ksort($expected);
                if ($current !== $expected) {
                    $this->db->transRollback();

                    return null;
                }
            }

            $this->db->table('picks')->where([
                'group_id' => $groupId,
                'user_id'  => $userId,
            ])->delete();

            foreach ($picks as $pick) {
                $this->db->table('picks')->insert([
                    'user_id' => $userId,
                    'group_id' => $groupId,
                    'team_id' => $pick['team_id'],
                    'region'  => $pick['region'],
                    'round'   => $pick['round'],
                    'game'    => $pick['game'],
                    'team'    => $pick['team'],
                ]);
            }

            if (! $this->db->transStatus()) {
                throw new \RuntimeException('The picks transaction failed.');
            }

            $this->db->transCommit();

            return true;
        } catch (Throwable $exception) {
            $this->db->transRollback();
            log_message('error', 'Pick save failed: ' . $exception->getMessage());

            return false;
        }
    }

}
