<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Models\UserModel;
use App\Services\SharedAuth;
use CodeIgniter\HTTP\ResponseInterface;

class Auth extends BaseController
{
    public function loginForm(): string|ResponseInterface
    {
        return is_authenticated() ? redirect()->to('/dashboard') : view('auth/login');
    }

    public function login(bool $callback = false): ResponseInterface
    {
        session();
        try {
            $client = new SharedAuth(
                (string) env('SIDEQUEST_CLIENT_ID'),
                (string) env('SIDEQUEST_CLIENT_SECRET'),
                config('App')->baseURL,
            );
        } catch (\InvalidArgumentException $error) {
            return $this->response->setStatusCode(503)->setBody($error->getMessage());
        }

        try {
            if (! $callback) {
                if (isset($_REQUEST['code']) || isset($_REQUEST['error'])) {
                    return $this->response->setStatusCode(400);
                }
                $client->authenticate(); // Redirects to Sidequest and exits.
                throw new \DomainException();
            }
            $identity = $client->identity();
        } catch (\Throwable) {
            return redirect()->to('/login')->with('error', 'Sidequest sign-in failed. Please try again.');
        }

        if ((new UserModel())->findBySubject($identity['sub']) === null) {
            return redirect()->to('/login')->with('error', 'Ask the operator for a Better Bracket invitation.');
        }
        session()->regenerate(true);
        session()->set([
            'auth_sub' => $identity['sub'],
            'display_name' => $identity['name'],
            'display_email' => $identity['email'],
        ]);

        return redirect()->to('/dashboard');
    }

    public function callback(): ResponseInterface
    {
        return $this->login(true);
    }

    public function logout(): ResponseInterface
    {
        session()->destroy();

        return redirect()->to('/login');
    }
}
