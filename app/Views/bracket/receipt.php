<?php declare(strict_types=1); ?>
<?= view('layouts/header', ['title' => 'Submitted picks']) ?>
<section class="container page-heading compact-heading">
    <div>
        <div class="eyebrow">Picks are locked</div>
        <h1>Submitted picks</h1>
        <p class="lede">Only picks saved before the deadline count. Changes submitted after the deadline were not saved.</p>
    </div>
</section>
<section class="container section-block">
    <?php if ($receipts === []): ?>
        <p class="empty-state">You have no saved picks in your current groups.</p>
    <?php endif; ?>
    <?php foreach ($receipts as $picks): ?>
        <h2><?= e($picks[0]['name']) ?></h2>
        <div class="card table-card table-wrap">
            <table>
                <thead><tr><th>Matchup</th><th>Your winner</th></tr></thead>
                <tbody>
                <?php foreach ($picks as $pick): ?>
                    <?php
                    $region = (int) $pick['region'];
                    $matchup = match ((int) $pick['round']) {
                        6 => 'Champion',
                        5 => $region === 3 ? 'Championship' : "Semifinal {$region}",
                        default => ucfirst(\App\Services\BracketService::REGIONS[$region - 1])
                            . " · Round {$pick['round']} · Game {$pick['game']}",
                    };
                    ?>
                    <tr><td><?= e($matchup) ?></td><td><?= e($pick['team_name']) ?></td></tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endforeach; ?>
</section>
<?= view('layouts/footer') ?>
