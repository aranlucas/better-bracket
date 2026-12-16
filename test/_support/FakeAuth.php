<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Services\SharedAuth;
use JakubOnderka\CurlResponse;
use JakubOnderka\OpenIDConnectClient\{Jwks, Jwt};
use phpseclib3\Crypt\{EC, RSA};

// No external requests. Exercise the client's real code exchange and JWKS verification.
final class FakeAuth extends SharedAuth
{
    public string $fault = '';
    public array $params = [];
    private Jwks $keys;

    public function __construct(string $id, string $secret, string $baseURL)
    {
        if (PHP_SAPI === 'cli-server' && $baseURL === 'http://127.0.0.1:8080/') {
            parent::__construct('fixture', 'secret', 'https://app.test/');
            return;
        }
        parent::__construct($id, $secret, $baseURL);
    }

    protected function commitSession(): void
    {
        // CodeIgniter writes the session at request shutdown.
    }

    protected function redirect(string $url): void
    {
        parse_str(parse_url($url, PHP_URL_QUERY), $this->params);
        if (PHP_SAPI === 'cli-server') {
            header('Location: /api/auth/callback/sidequest?code=test&state=' . urlencode($this->params['state']));
            exit;
        }
    }

    public function fetchURL(string $url, $postBody = null, array $headers = []): CurlResponse
    {
        if ($url === 'https://auth.aranlucas.workers.dev/api/auth/jwks') {
            return new CurlResponse(json_encode($this->keys, JSON_THROW_ON_ERROR));
        }
        if ($url !== 'https://auth.aranlucas.workers.dev/api/auth/oauth2/token' || empty($postBody['code_verifier'])) {
            throw new \LogicException('Unexpected provider request');
        }
        $claims = [
            'iss' => 'https://auth.aranlucas.workers.dev/api/auth', 'aud' => 'fixture',
            'exp' => time() + 60, 'iat' => time(), 'sub' => 'player', 'nonce' => $_SESSION[self::NONCE],
        ];
        if (isset($claims[$this->fault])) {
            $claims[$this->fault] = match ($this->fault) {
                'exp' => time() - 1, 'iss' => $claims['iss'] . '/', 'sub' => '', default => 'different',
            };
        }
        $ec = $this->fault === 'ES256';
        $key = $ec ? EC::createKey('secp256r1') : RSA::createKey(2048);
        $this->keys = new Jwks();
        $this->keys->addPublicKey(($this->fault === 'signature' ? RSA::createKey(2048) : $key)->getPublicKey(), 'test');
        $token = $ec ? Jwt::createEcSigned($claims, $key, 'test')
            : Jwt::createRsaSigned($claims, $this->fault === 'RS384' ? 'RS384' : 'RS256', $key, 'test');
        $response = ['access_token' => 'opaque'];
        if ($this->fault !== 'missing') {
            $response['id_token'] = (string) $token;
        }

        return new CurlResponse(json_encode($response, JSON_THROW_ON_ERROR));
    }
}
