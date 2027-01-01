<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Models\GroupModel;
use App\Models\UserModel;
use CodeIgniter\HTTP\ResponseInterface;
use CodeIgniter\Exceptions\PageNotFoundException;

class Groups extends BaseController
{
    public function index(): string|ResponseInterface
    {
        $userId = current_user_id();
        if ($userId === null) {
            return redirect()->to('/login');
        }

        return view('groups/index', ['groups' => (new GroupModel())->forUser($userId)]);
    }

    public function all(): string|ResponseInterface
    {
        if (current_user_id() === null) {
            return redirect()->to('/login');
        }

        return view('groups/all', ['groups' => (new GroupModel())->all()]);
    }

    public function createForm(): string|ResponseInterface
    {
        if (current_user_id() === null) {
            return redirect()->to('/login');
        }

        return view('groups/create');
    }

    public function create(): ResponseInterface
    {
        $userId = current_user_id();
        if ($userId === null) {
            return redirect()->to('/login');
        }

        $data = [];
        foreach (['name', 'description', 'caption'] as $field) {
            $value = $this->request->getPost($field) ?? '';
            // Browsers submit line breaks as CRLF but count each one as a single character.
            $data[$field] = is_string($value) ? trim(str_replace("\r\n", "\n", $value)) : $value;
        }

        $textErrors = ['is_string' => 'The {field} field must be text.'];
        if (! $this->validateData($data, [
            'name' => [
                'rules'  => 'is_string|required|min_length[2]|max_length[125]|is_unique[groups.name]',
                'errors' => $textErrors + ['is_unique' => 'Another group already has that name. Choose a different one.'],
            ],
            'description' => ['rules' => 'is_string|max_length[2000]', 'errors' => $textErrors],
            'caption'     => ['rules' => 'is_string|max_length[125]', 'errors' => $textErrors],
        ])) {
            session()->setFlashdata('error', implode(' ', $this->validator->getErrors()));

            return redirect()->back()->withInput();
        }

        $result = (new GroupModel())->createGroup(
            $data['name'],
            $data['description'],
            $data['caption'],
            $userId,
        );

        if (isset($result['error'])) {
            session()->setFlashdata('error', $result['error']);

            return redirect()->back()->withInput();
        }

        session()->setFlashdata('success', 'Group created. Invite people when you are ready.');

        return redirect()->to('/groups/' . $result['id']);
    }

    public function show(int $id): string|ResponseInterface
    {
        $userId = current_user_id();
        if ($userId === null) {
            return redirect()->to('/login');
        }

        $model = new GroupModel();
        $group = $model->findWithProfile($id);
        if ($group === null) {
            throw PageNotFoundException::forPageNotFound('Group not found.');
        }

        $isMember = $model->isMember($id, $userId);

        return view('groups/show', [
            'group'   => $group,
            'members' => $isMember ? $model->members($id) : [],
            'isMember' => $isMember,
        ]);
    }

    public function addMember(int $id): ResponseInterface
    {
        $userId = current_user_id();
        if ($userId === null) {
            return redirect()->to('/login');
        }

        $groupModel = new GroupModel();
        if ($groupModel->findWithProfile($id) === null) {
            throw PageNotFoundException::forPageNotFound('Group not found.');
        }

        $target = $userId;
        $requested = $this->request->getPost('member_id');
        if ($requested !== null) {
            if (! $groupModel->isMember($id, $userId)
                || ! $this->validateData(['member_id' => $requested], ['member_id' => 'required|is_natural_no_zero|max_length[10]'])
                || (int) $requested > 2147483647
                || empty((new UserModel())->find((int) $requested)['auth_sub'])) {
                return redirect()->to('/groups/' . $id)->with('error', 'Unable to add that member.');
            }
            $target = (int) $requested;
        }

        if (! $groupModel->addMember($id, $target)) {
            session()->setFlashdata('error', $groupModel->isMember($id, $target)
                ? 'That player is already in this group.'
                : 'We could not add that member right now.');

            return redirect()->to('/groups/' . $id);
        }

        session()->setFlashdata('success', 'Member added to the group.');

        return redirect()->to('/groups/' . $id);
    }
}
