<?php

declare(strict_types=1);

use CodeIgniter\Router\RouteCollection;

/** @var RouteCollection $routes */
$routes->get('/', 'Home::index');
$routes->get('health/live', 'Health::live');
$routes->get('health/ready', 'Health::ready');
$routes->get('login', 'Auth::loginForm');
$routes->get('login/sidequest', 'Auth::login');
$routes->get('api/auth/callback/sidequest', 'Auth::callback');
$routes->post('logout', 'Auth::logout');

$routes->get('dashboard', 'Dashboard::index');
$routes->addPlaceholder('id', '[1-9][0-9]{0,9}'); // Longer numbers do not fit an integer.
$routes->get('groups', 'Groups::index');
$routes->get('groups/all', 'Groups::all');
$routes->get('groups/new', 'Groups::createForm');
$routes->post('groups', 'Groups::create');
$routes->get('groups/(:id)', 'Groups::show/$1');
$routes->post('groups/(:id)/members', 'Groups::addMember/$1');

$routes->get('bracket', 'Bracket::index');
$routes->post('bracket/picks', 'Bracket::save');
$routes->get('games', 'Games::index');
$routes->get('profile', 'Profile::index');
