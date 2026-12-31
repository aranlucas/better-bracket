<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Models\GroupModel;
use CodeIgniter\HTTP\ResponseInterface;

class Dashboard extends BaseController
{
    public function index(): string|ResponseInterface
    {
        $userId = current_user_id();
        if ($userId === null) {
            session()->destroy();

            return redirect()->to('/login');
        }

        return view('dashboard', ['groups' => (new GroupModel())->forUser($userId)]);
    }
}
