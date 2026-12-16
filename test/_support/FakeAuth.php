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
    public bool $requestedProfile = false;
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

    public function identity(): array
    {
        try {
            return parent::identity();
        } catch (\Throwable $error) {
            if (PHP_SAPI === 'cli-server') {
                // Never print provider text, request parameters, claims or traces.
                $reason = match ($error->getMessage()) {
                    'Invalid authorization response.' => 'missing code or invalid session state',
                    'Code verifier from session is empty' => 'missing PKCE verifier',
                    'Session nonce not set' => 'missing session nonce',
                    'Unable to verify signature of ID token' => 'signature verification failed',
                    'Unable to validate ID token claims' => 'claim validation failed',
                    'Missing required scopes.' => 'incomplete scope grant',
                    default => $this->requestedProfile ? 'UserInfo failed' : 'code exchange or ID token failed',
                };
                error_log('Mock sign-in ' . $error::class . ': ' . $reason);
            }
            throw $error;
        }
    }

    public function fetchURL(string $url, $postBody = null, array $headers = []): CurlResponse
    {
        if ($url === 'https://auth.aranlucas.workers.dev/api/auth/jwks') {
            return new CurlResponse(json_encode($this->keys, JSON_THROW_ON_ERROR));
        }
        if ($url === 'https://auth.aranlucas.workers.dev/api/auth/oauth2/userinfo?schema=openid') {
            $this->requestedProfile = true;
            if ($postBody !== null || ! in_array('Authorization: Bearer opaque', $headers, true)) {
                return new CurlResponse('{"error":"invalid_token"}', 401);
            }
            $profile = ['sub' => $this->fault === 'mismatch' ? 'other' : 'player', 'name' => 'Fixture Player'];
            if ($this->fault !== 'no-email') {
                $profile['email'] = 'fixture@example.test';
            }

            return new CurlResponse(json_encode($profile, JSON_THROW_ON_ERROR));
        }
        if ($url !== 'https://auth.aranlucas.workers.dev/api/auth/oauth2/token' || empty($postBody['code_verifier'])) {
            throw new \LogicException('Unexpected provider request');
        }
        if (! in_array('Authorization: Basic ' . base64_encode('fixture:secret'), $headers, true)
            || isset($postBody['client_id']) || isset($postBody['client_secret'])) {
            return new CurlResponse('{"error":"invalid_client"}', 401);
        }
        $claims = [
            'auth_time' => time(), 'acr' => '0',
            'at_hash' => rtrim(strtr(base64_encode(substr(hash('sha256', 'opaque', true), 0, 16)), '+/', '-_'), '='),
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
        // The client caches the JWKS across requests by URI and selects keys by kid.
        $kid = bin2hex(random_bytes(16));
        $this->keys = new Jwks();
        $this->keys->addPublicKey(($this->fault === 'signature' ? RSA::createKey(2048) : $key)->getPublicKey(), $kid);
        $token = $ec ? Jwt::createEcSigned($claims, $key, $kid)
            : Jwt::createRsaSigned($claims, $this->fault === 'RS384' ? 'RS384' : 'RS256', $key, $kid);
        $response = ['access_token' => 'opaque'];
        if ($this->fault !== 'missing-scope') {
            $response['scope'] = match ($this->fault) {
                'no-openid' => 'profile email',
                'no-profile' => 'openid email',
                'no-email-scope' => 'openid profile email_extra',
                default => 'email openid profile',
            };
        }
        if ($this->fault !== 'missing') {
            $response['id_token'] = (string) $token;
        }

        return new CurlResponse(json_encode($response, JSON_THROW_ON_ERROR));
    }
}
