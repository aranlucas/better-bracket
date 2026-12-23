<?php

declare(strict_types=1);

namespace Tests\Feature;

use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class ProductionAuthTest extends TestCase
{
    // The browser suite signs in with an offline provider and plain HTTP cookies.
    // The deployed entry point must ignore every setting that suite uses, even here
    // where the test classes are autoloadable.
    #[TestWith(['production'])]
    #[TestWith(['development'])]
    public function testSignInAlwaysUsesTheRealProviderAndSecureCookies(string $environment): void
    {
        $headers = $this->signIn($environment);
        self::assertMatchesRegularExpression('#^Location: https://auth\.aranlucas\.workers\.dev/api/auth/oauth2/authorize\?#mi', $headers);
        self::assertMatchesRegularExpression('/^Set-Cookie: .*; secure/mi', $headers);
    }

    public function testSignInFailsClosedInTheTestingEnvironment(): void
    {
        // CodeIgniter starts no web session here, so the real client cannot sign in.
        $headers = $this->signIn('testing');
        self::assertMatchesRegularExpression('#^Location: https://[^/]+/login$#mi', $headers);
        self::assertDoesNotMatchRegularExpression('/^Set-Cookie:/mi', $headers);
    }

    private function signIn(string $environment): string
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        $address = stream_socket_get_name($socket, false);
        fclose($socket);

        $root = dirname(__DIR__, 4);
        $server = proc_open(
            // Populating $_ENV keeps a developer's .env from blanking the credentials.
            [PHP_BINARY, '-d', 'variables_order=EGPCS', '-S', $address, '-t', 'public', 'public/index.php'],
            [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']],
            $pipes,
            $root,
            [
                'CI_ENVIRONMENT' => $environment,
                'app_baseURL' => 'https://app.test/',
                'cookie_secure' => 'false',
                'SIDEQUEST_CLIENT_ID' => 'fixture',
                'SIDEQUEST_CLIENT_SECRET' => 'secret',
            ],
        );
        try {
            $deadline = microtime(true) + 5;
            while (! $connection = @stream_socket_client("tcp://{$address}")) {
                self::assertLessThan($deadline, microtime(true), 'The server did not start.');
                usleep(20_000);
            }
            fclose($connection);

            $context = stream_context_create(['http' => ['follow_location' => 0, 'ignore_errors' => true, 'timeout' => 5]]);
            file_get_contents("http://{$address}/login/sidequest", false, $context);

            return implode("\n", http_get_last_response_headers() ?? []);
        } finally {
            proc_terminate($server);
            proc_close($server);
        }
    }
}
