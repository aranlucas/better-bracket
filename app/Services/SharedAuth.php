<?php

declare(strict_types=1);

namespace App\Services;

use JakubOnderka\CurlResponse;
use JakubOnderka\OpenIDConnectClient;

class SharedAuth extends OpenIDConnectClient
{
    private const ISSUER = 'https://auth.aranlucas.workers.dev/api/auth';

    public function __construct(string $id, string $secret, string $baseURL)
    {
        if (trim($id) === '' || trim($secret) === '' || ! str_starts_with($baseURL, 'https://')
            || ! filter_var($baseURL, FILTER_VALIDATE_URL)
            || in_array(strtolower((string) parse_url($baseURL, PHP_URL_HOST)), ['localhost', '127.0.0.1', '[::1]'], true)) {
            throw new \InvalidArgumentException('Set SIDEQUEST_CLIENT_ID, SIDEQUEST_CLIENT_SECRET and a non-loopback HTTPS app.baseURL.');
        }
        parent::__construct(self::ISSUER, $id, $secret);
        // Static metadata prevents discovery from relaxing the trust boundary.
        $this->providerConfigParam([
            'authorization_endpoint' => self::ISSUER . '/oauth2/authorize',
            'token_endpoint' => self::ISSUER . '/oauth2/token',
            'userinfo_endpoint' => self::ISSUER . '/oauth2/userinfo',
            'jwks_uri' => self::ISSUER . '/jwks',
            'token_endpoint_auth_methods_supported' => ['client_secret_basic'],
            'request_parameter_supported' => false,
            'pushed_authorization_request_endpoint' => false,
        ]);
        $this->setAuthenticationMethod('client_secret_basic');
        $this->setIssuerValidator(static fn (string $issuer): bool => $issuer === self::ISSUER);
        $this->setEnabledSignatureAlgo(['RS256']);
        $this->setCodeChallengeMethod('S256');
        $this->setRedirectURL(rtrim($baseURL, '/') . '/api/auth/callback/sidequest');
        $this->addScope(['profile', 'email']);
    }

    /** @param array<string, mixed> $params */
    protected function endpointRequestRaw(array $params, string $endpointName): CurlResponse
    {
        // The library adds client_id for PKCE even when HTTP Basic authenticates the client.
        if ($endpointName === 'token') {
            unset($params['client_id']);
        }

        return parent::endpointRequestRaw($params, $endpointName);
    }

    /** @return array{sub: string, name: string, email: string} */
    public function identity(): array
    {
        // The library checks state after the exchange. Also check before sending the code.
        $state = $_REQUEST['state'] ?? null;
        if (! is_string($state) || ! hash_equals($_SESSION[self::STATE] ?? '', $state) || $state === ''
            || ! is_string($_REQUEST['code'] ?? null) || $_REQUEST['code'] === '') {
            throw new \DomainException('Invalid authorization response.');
        }

        try {
            if (! $this->authenticate()) {
                throw new \DomainException('Authentication failed.');
            }
            $scope = $this->getTokenResponse()->scope ?? null;
            if (! is_string($scope) || array_diff(['openid', 'profile', 'email'], explode(' ', $scope)) !== []) {
                throw new \DomainException('Missing required scopes.');
            }
            $claims = $this->getVerifiedClaims();
            if (! is_string($claims->sub) || trim($claims->sub) === '' || $claims->exp <= time()
                || ! in_array($claims->aud, [$this->getClientID(), [$this->getClientID()]], true)) {
                throw new \DomainException('Invalid identity.');
            }

            // requestUserInfo sends the access token and requires an exact ID-token sub match.
            $profile = $this->requestUserInfo();

            return [
                'sub' => $claims->sub,
                'name' => is_string($profile->name ?? null) ? trim($profile->name) : '',
                'email' => is_string($profile->email ?? null) && trim($profile->email) !== ''
                    ? trim($profile->email) : $claims->sub . '@users.sidequest.invalid',
            ];
        } finally {
            unset($_SESSION[self::STATE], $_SESSION[self::NONCE], $_SESSION[self::CODE_VERIFIER]);
        }
    }
}
