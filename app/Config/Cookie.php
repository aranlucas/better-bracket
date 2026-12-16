<?php

declare(strict_types=1);

namespace Config;

use CodeIgniter\Config\BaseConfig;

class Cookie extends BaseConfig
{
    public string $prefix = '';
    public $expires = 0;
    public string $path = '/';
    public string $domain = '';
    public bool $secure = true;
    public bool $httponly = true;
    public string $samesite = 'Lax';
    public bool $raw = false;

    public function __construct()
    {
        parent::__construct();
        $this->secure = true;
        $this->httponly = true;
        $this->samesite = 'Lax';
    }
}
