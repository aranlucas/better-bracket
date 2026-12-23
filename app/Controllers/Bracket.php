<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Models\BracketModel;
use App\Models\GroupModel;
use App\Services\BracketService;
use CodeIgniter\HTTP\ResponseInterface;
use CodeIgniter\HTTP\Exceptions\HTTPException;
use CodeIgniter\I18n\Time;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;

class Bracket extends BaseController
{
    public function index(): string|ResponseInterface
    {
        $userId = current_user_id();
        if ($userId === null) {
            return redirect()->to('/login');
        }

        $bracket = new BracketModel();
        $lockAt = $this->lockAt();
        if ($this->locked($lockAt)) {
            $receipts = [];
            foreach ($bracket->acceptedPicks($userId) as $pick) {
                $receipts[$pick['group_id']][] = $pick;
            }

            return view('bracket/receipt', ['receipts' => $receipts]);
        }

        $groupModel = new GroupModel();
        $teams = $bracket->bracketTeams();

        return view('bracket/index', [
            'title'  => 'Make your picks',
            'groups' => $groupModel->forUser($userId),
            'teams'  => array_column($teams, null, 'id'),
            'saved' => $bracket->savedSelections($userId),
            'definition' => BracketService::definition($teams),
            'lockAt' => $lockAt,
        ]);
    }

    public function save(): ResponseInterface
    {
        $userId = current_user_id();
        if ($userId === null) {
            return $this->json(['ok' => false, 'error' => 'Please sign in again.'], 401);
        }

        if ($this->locked($this->lockAt())) {
            return $this->json([
                'ok' => false,
                'locked' => true,
                'saved' => (new BracketModel())->savedSelections($userId),
                'error' => 'Picks are locked. Your changes were not saved.',
            ], 409);
        }

        try {
            $payload = $this->request->is('json')
                ? $this->request->getJSON(true)
                : $this->request->getPost();
        } catch (HTTPException) {
            return $this->json(['ok' => false, 'error' => 'Send a valid JSON object.'], 422);
        }
        if (! is_array($payload)) {
            return $this->json(['ok' => false, 'error' => 'Send a valid picks object.'], 422);
        }

        $groupId = (int) ($payload['group_id'] ?? 0);
        $picks = $payload['picks'] ?? [];
        if (is_string($picks)) {
            $picks = json_decode($picks, true);
        }

        if ($groupId < 1 || ! is_array($picks)) {
            return $this->json(['ok' => false, 'error' => 'Choose a group and at least one valid pick.'], 422);
        }

        $groupModel = new GroupModel();
        if (! $groupModel->isMember($groupId, $userId)) {
            return $this->json(['ok' => false, 'error' => 'You must be a member of that group.'], 403);
        }

        $bracketModel = new BracketModel();
        try {
            $normalized = BracketService::validatePicks($picks, $bracketModel->bracketTeams());
        } catch (InvalidArgumentException $exception) {
            return $this->json(['ok' => false, 'error' => $exception->getMessage()], 422);
        }

        $expected = null;
        if (array_key_exists('expected', $payload)) {
            $expected = $payload['expected'];
            if (is_string($expected)) {
                $expected = json_decode($expected, true);
            }
            if (! is_array($expected)) {
                return $this->json(['ok' => false, 'error' => 'Send the previously saved picks.'], 422);
            }
        }

        $saved = $bracketModel->savePicks($groupId, $userId, $normalized, $expected);
        if ($saved === null) {
            return $this->json([
                'ok' => false,
                'conflict' => true,
                'error' => 'Your picks changed elsewhere. This draft was not saved. Reload to review the latest picks.',
            ], 409);
        }
        if (! $saved) {
            return $this->json(['ok' => false, 'error' => 'Your picks could not be saved.'], 500);
        }

        return $this->json([
            'ok'       => true,
            'message'  => 'Picks saved.',
        ]);
    }

    private function locked(?DateTimeImmutable $lockAt): bool
    {
        return $lockAt !== null && Time::now() >= $lockAt;
    }

    private function lockAt(): ?DateTimeImmutable
    {
        $deadline = env('BRACKET_LOCK_AT', '');
        if ($deadline === '') {
            return null;
        }

        $format = 'Y-m-d\TH:i:s\Z';
        $lock = DateTimeImmutable::createFromFormat($format, (string) $deadline, new DateTimeZone('UTC'));
        if (! $lock || $lock->format($format) !== $deadline) {
            log_message('error', 'Invalid BRACKET_LOCK_AT. Picks are locked until corrected.');

            return new DateTimeImmutable('@0'); // Already passed, so picks stay locked.
        }

        return $lock;
    }

    /** @param array<string, mixed> $data */
    private function json(array $data, int $status = 200): ResponseInterface
    {
        return $this->response->setStatusCode($status)->setJSON($data + ['csrfHash' => csrf_hash()]);
    }
}
