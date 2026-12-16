<?php

declare(strict_types=1);

namespace Tests\Unit\Services;

use PHPUnit\Framework\TestCase;
use Tests\Support\FakeAuth;

final class SharedAuthTest extends TestCase
{
    public function testNoCredentialsFailClosed(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new FakeAuth('', '', 'https://better-bracket.localhost/');
    }

    public function testWebClientRequiresNonLoopbackHttps(): void
    {
        foreach (['http://better-bracket.localhost/', 'https://localhost/', 'https://127.0.0.1/', 'https://[::1]/'] as $url) {
            try {
                new FakeAuth('fixture', 'secret', $url);
                self::fail("Accepted $url");
            } catch (\InvalidArgumentException $error) {
                self::assertStringContainsString('app.baseURL', $error->getMessage());
            }
        }
    }

    public function testTokenEndpointRequiresBasicAndRejectsBodyCredentials(): void
    {
        $client = new FakeAuth('fixture', 'secret', 'https://better-bracket.localhost/');
        $url = 'https://auth.aranlucas.workers.dev/api/auth/oauth2/token';
        $body = ['code_verifier' => 'fixture'];
        $basic = ['Authorization: Basic ' . base64_encode('fixture:secret')];
        foreach ([[$body, []], [$body + ['client_id' => 'fixture', 'client_secret' => 'secret'], []],
            [$body + ['client_secret' => 'secret'], $basic], [$body + ['client_id' => 'fixture'], $basic]] as [$params, $headers]) {
            $response = $client->fetchURL($url, $params, $headers);
            self::assertSame(401, $response->responseCode);
            self::assertSame('invalid_client', $response->json()->error);
        }
    }

    public function testOnlyVerifiedCodeFlowCanReturnAMatchingProfile(): void
    {
        $original = $_REQUEST;
        $session = $_SESSION ?? [];
        try {
            $previousKeyId = null;
            foreach ([
                '', 'no-email', 'mismatch', 'state', 'missing', 'nonce', 'exp', 'iss', 'aud', 'signature',
                'RS384', 'ES256', 'sub', 'missing-scope', 'no-openid', 'no-profile', 'no-email-scope',
            ] as $fault) {
                $_SESSION = $_REQUEST = [];
                $client = new FakeAuth('fixture', 'secret', 'https://better-bracket.localhost/');
                $client->fault = $fault;
                $client->authenticate();
                self::assertSame('code', $client->params['response_type']);
                self::assertEqualsCanonicalizing(['openid', 'profile', 'email'], explode(' ', $client->params['scope']));
                self::assertSame('S256', $client->params['code_challenge_method']);
                self::assertSame('https://better-bracket.localhost/api/auth/callback/sidequest', $client->params['redirect_uri']);
                $_REQUEST = ['code' => 'test', 'state' => $fault === 'state' ? 'wrong' : $client->params['state']];
                try {
                    $identity = $client->identity();
                    self::assertContains($fault, ['', 'no-email'], "Accepted $fault");
                    // Each mock exchange rotates the signing key. A cached JWKS must miss the new ID.
                    $keyId = $client->getIdToken()->header()->kid;
                    self::assertNotSame($previousKeyId, $keyId);
                    $previousKeyId = $keyId;
                    self::assertSame('player', $identity['sub']);
                    self::assertSame('Fixture Player', $identity['name']);
                    self::assertSame($fault === 'no-email' ? 'player@users.sidequest.invalid' : 'fixture@example.test', $identity['email']);
                    self::assertNull($client->getVerifiedClaims('email'));
                    self::assertNull($client->getVerifiedClaims('name'));
                } catch (\JakubOnderka\OpenIDConnectClientException|\DomainException $e) {
                    self::assertNotContains($fault, ['', 'no-email'], $e->getMessage());
                    self::assertSame($fault === 'mismatch', $client->requestedProfile);
                }
            }
        } finally {
            $_REQUEST = $original;
            $_SESSION = $session;
        }
    }
}
