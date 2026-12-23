<?php

declare(strict_types=1);

// Standalone, synthetic fixture for Node's browser contract tests. No database.
require __DIR__ . '/../../app/Services/BracketService.php';

use App\Services\BracketService;

$catalogue = [];
foreach (BracketService::REGIONS as $index => $region) {
    for ($seed = 1; $seed <= 16; $seed++) {
        $catalogue[] = ['id' => $index * 16 + $seed, 'region' => $region, 'seed' => $seed, 'team_name' => $region . ' ' . $seed];
    }
}
$definition = BracketService::definition($catalogue);
if (($argv[1] ?? '') === 'validate') {
    $picks = json_decode(stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR);
    echo json_encode(BracketService::validatePicks($picks, $catalogue), JSON_THROW_ON_ERROR);
    exit;
}
if (($argv[1] ?? '') === 'alternate-layout') {
    $rename = static fn (string $id): string => $id === '1-1-1-1' ? 'south-opening-top-seed' : $id;
    $alternate = [];
    foreach ($definition as $id => $slot) {
        $slot['feeders'] = array_map($rename, $slot['feeders']);
        $alternate[$rename($id)] = $slot;
    }
    $definition = $alternate;
    $definition['champion']['feeders'] = array_reverse($definition['champion']['feeders']);
}
$teams = array_column($catalogue, null, 'id');
$saved = [];
$lockAt = new DateTimeImmutable('2030-03-20T12:00:00Z');
$groups = [['id' => 1, 'name' => 'Synthetic test group']];
function view(string $name, array $data): string { return ''; }
function e(mixed $value): string { return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8'); }
function base_url(string $path): string { return '/' . $path; }
function csrf_hash(): string { return 'synthetic-token'; }
function csrf_field(): string { return ''; }
require __DIR__ . '/../../app/Views/bracket/index.php';
