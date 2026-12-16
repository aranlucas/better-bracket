<?php

declare(strict_types=1);

namespace App\Services;

use JakubOnderka\OpenIDConnectClient;

class SharedAuth extends OpenIDConnectClient
{
    private const ISSUER = 'https://auth.aranlucas.workers.dev/api/auth';

    public function __construct(string $id, string $secret, string $baseURL)
    {
        if (trim($id) === '' || trim($secret) === '' || ! str_starts_with($baseURL, 'https://')
            || ! filter_var($baseURL, FILTER_VALIDATE_URL)) {
            throw new \InvalidArgumentException('Set SIDEQUEST_CLIENT_ID, SIDEQUEST_CLIENT_SECRET and an HTTPS app.baseURL.');
        }
        parent::__construct(self::ISSUER, $id, $secret);
        // Static metadata prevents discovery from relaxing the trust boundary.
        $this->providerConfigParam([
            'authorization_endpoint' => self::ISSUER . '/oauth2/authorize',
            'token_endpoint' => self::ISSUER . '/oauth2/token',
            'jwks_uri' => self::ISSUER . '/jwks',
            'token_endpoint_auth_methods_supported' => ['client_secret_basic'],
            'request_parameter_supported' => false,
            'pushed_authorization_request_endpoint' => false,
        ]);
        $this->setIssuerValidator(static fn (string $issuer): bool => $issuer === self::ISSUER);
        $this->setEnabledSignatureAlgo(['RS256']);
        $this->setCodeChallengeMethod('S256');
        $this->setRedirectURL(rtrim($baseURL, '/') . '/api/auth/callback/sidequest');
        $this->addScope(['profile', 'email']);
    }

    public function subject(): string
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
            $claims = $this->getVerifiedClaims();
            if (! is_string($claims->sub) || trim($claims->sub) === '' || $claims->exp <= time()
                || ! in_array($claims->aud, [$this->getClientID(), [$this->getClientID()]], true)) {
                throw new \DomainException('Invalid identity.');
            }

            return $claims->sub;
        } finally {
            unset($_SESSION[self::STATE], $_SESSION[self::NONCE], $_SESSION[self::CODE_VERIFIER]);
        }
    }
}
