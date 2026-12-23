<?php

declare(strict_types=1);

// Test-only entry point for the browser suite. It replaces public/index.php and
// spark, and is the only place that selects the offline sign-in provider.
// Production code never loads it, so no setting there can turn it on.

use CodeIgniter\Boot;
use CodeIgniter\CodeIgniter;
use CodeIgniter\Config\Factories;
use Config\Cookie;
use Config\Paths;
use Config\Services;
use Tests\Support\FakeAuth;

define('FCPATH', dirname(__DIR__, 2) . '/public/');

if (PHP_SAPI === 'cli-server') {
    $_SERVER['SCRIPT_NAME'] = '/index.php';
    if (is_file(FCPATH . ltrim(urldecode((string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH)), '/'))) {
        return false;
    }
}

chdir(FCPATH);
require FCPATH . '../app/Config/Paths.php';
$paths = new Paths();
require $paths->systemDirectory . '/Boot.php';

final class BrowserTestBoot extends Boot
{
    protected static function loadDotEnv(Paths $paths): void
    {
        // A developer's .env could point this suite at a real database.
    }

    protected static function initializeCodeIgniter(): CodeIgniter
    {
        $cookie = new Cookie();
        $cookie->secure = false; // The suite serves plain HTTP on loopback.
        Factories::injectMock('config', 'Cookie', $cookie);
        Services::injectMock('sharedAuth', new FakeAuth('fixture', 'secret', 'https://app.test/'));

        return parent::initializeCodeIgniter();
    }
}

exit(PHP_SAPI === 'cli-server' ? BrowserTestBoot::bootWeb($paths) : BrowserTestBoot::bootSpark($paths));
