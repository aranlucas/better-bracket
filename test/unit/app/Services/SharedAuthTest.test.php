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
        new FakeAuth('', '', 'https://app.test/');
    }

    public function testOnlyVerifiedCodeFlowCanReturnASubject(): void
    {
        $original = $_REQUEST;
        $session = $_SESSION ?? [];
        try {
            foreach (['', 'state', 'missing', 'nonce', 'exp', 'iss', 'aud', 'signature', 'RS384', 'ES256', 'sub'] as $fault) {
                $_SESSION = $_REQUEST = [];
                $client = new FakeAuth('fixture', 'secret', 'https://app.test/');
                $client->fault = $fault;
                $client->authenticate();
                self::assertSame('code', $client->params['response_type']);
                self::assertEqualsCanonicalizing(['openid', 'profile', 'email'], explode(' ', $client->params['scope']));
                self::assertSame('S256', $client->params['code_challenge_method']);
                self::assertSame('https://app.test/api/auth/callback/sidequest', $client->params['redirect_uri']);
                $_REQUEST = ['code' => 'test', 'state' => $fault === 'state' ? 'wrong' : $client->params['state']];
                try {
                    $subject = $client->subject();
                    self::assertSame('', $fault, "Accepted $fault");
                    self::assertSame('player', $subject);
                } catch (\JakubOnderka\OpenIDConnectClientException|\DomainException $e) {
                    self::assertNotSame('', $fault, $e->getMessage());
                }
            }
        } finally {
            $_REQUEST = $original;
            $_SESSION = $session;
        }
    }
}
