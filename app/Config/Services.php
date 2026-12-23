<?php

declare(strict_types=1);

namespace Config;

use App\Services\SharedAuth;
use CodeIgniter\Config\BaseService;

class Services extends BaseService
{
    public static function sharedAuth(bool $getShared = true): SharedAuth
    {
        if ($getShared) {
            return static::getSharedInstance('sharedAuth');
        }

        return new SharedAuth(
            (string) env('SIDEQUEST_CLIENT_ID'),
            (string) env('SIDEQUEST_CLIENT_SECRET'),
            config('App')->baseURL,
        );
    }
}
