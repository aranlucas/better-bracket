<?php declare(strict_types=1); ?>
<?= view('layouts/header', ['title' => 'Make your picks', 'description' => 'Choose a winner for every tournament matchup.']) ?>
<?php
$regions = \App\Services\BracketService::REGIONS;
$roundLabels = [1 => 'Round of 64', 2 => 'Round of 32', 3 => 'Sweet 16', 4 => 'Elite 8'];
$regionalGames = [];
foreach ($definition as $slotId => $slot) {
    if (isset($roundLabels[$slot['round']])) {
        $regionalGames[$slot['region']][$slot['round']][$slot['game']][$slotId] = $slot['team_id'];
    }
}

$championSlot = 'champion';
$finalistSlots = $definition[$championSlot]['feeders'];
$semifinalGames = [];
foreach ($finalistSlots as $finalistSlot) {
    $entrants = [];
    foreach ($definition[$finalistSlot]['feeders'] as $slotId) {
        $regionalFinal = $definition[$slotId]['feeders'][0];
        $region = $regions[$definition[$regionalFinal]['region'] - 1];
        $entrants[$slotId] = ucfirst($region) . ' winner';
    }
    $semifinalGames[] = $entrants;
}
$championship = array_combine($finalistSlots, ['Finalist one', 'Finalist two']);
$finalRounds = [
    ['heading' => 'Final Four', 'games' => $semifinalGames, 'championship' => false],
    ['heading' => 'Championship', 'games' => [$championship], 'championship' => true],
];
?>
<section class="container page-heading compact-heading">
    <div><div class="eyebrow">Your tournament path</div><h1>Make your picks</h1><p class="lede">Tap a team to move it through the bracket. Your progress stays here until you save it.<?php if ($lockAt !== null): ?> Picks lock on <time id="bracket-lock" datetime="<?= e($lockAt->format('Y-m-d\TH:i:s\Z')) ?>"><?= e($lockAt->format('F j, Y \a\t H:i')) ?> UTC</time>.<?php endif; ?></p></div>
</section>
<section class="container bracket-controls card">
    <div class="field"><label for="bracket-group">Save picks to</label><select id="bracket-group" name="group_id" form="bracket-form" <?= $groups === [] ? 'disabled' : '' ?>><option value="">Choose a group</option><?php foreach ($groups as $group): ?><option value="<?= (int) $group['id'] ?>" <?= count($groups) === 1 ? 'selected' : '' ?>><?= e($group['name']) ?></option><?php endforeach; ?></select></div>
    <?php if ($groups === []): ?><p class="control-note">Create a group before saving picks. <a class="text-link" href="<?= base_url('groups/new') ?>">Create one now →</a></p><?php else: ?><p id="bracket-status" class="control-note" role="status">Choose a group to load your saved picks.</p><?php endif; ?>
    <a id="bracket-receipt" class="text-link" href="<?= base_url('bracket') ?>" hidden>View submitted picks</a>
    <form id="bracket-form" action="<?= base_url('bracket/picks') ?>" method="post" data-csrf-token="<?= e(csrf_hash()) ?>">
        <?= csrf_field() ?>
        <button class="button button-primary" type="submit" <?= $groups === [] ? 'disabled' : '' ?>>Save picks <span aria-hidden="true">→</span></button>
    </form>
</section>
<section class="bracket-board container" aria-label="Tournament bracket">
    <?php foreach ($regions as $regionIndex => $region): ?>
        <?php
        $regionNumber = $regionIndex + 1;
        ?>
        <section class="bracket-region" aria-labelledby="region-<?= $regionNumber ?>">
            <div class="bracket-region-heading"><span class="region-number">0<?= $regionNumber ?></span><h2 id="region-<?= $regionNumber ?>"><?= e(ucfirst($region)) ?></h2></div>
            <div class="bracket-rounds">
                <?php foreach ($regionalGames[$regionNumber] as $round => $games): ?>
                    <div class="bracket-round">
                        <h3><?= e($roundLabels[$round]) ?></h3>
                        <div class="bracket-games round-<?= $round ?>">
                            <?php foreach ($games as $game => $slots): ?>
                                <div class="bracket-game" data-region="<?= $regionNumber ?>" data-round="<?= $round ?>" data-game="<?= $game ?>">
                                    <?php foreach ($slots as $slotId => $teamId): ?>
                                        <?php
                                        $team = $teamId === null ? null : ($teams[$teamId] ?? null);
                                        ?>
                                        <button type="button" class="team-choice" data-slot="<?= e($slotId) ?>" data-team-id="<?= $team ? (int) $team['id'] : '' ?>" <?= $team ? '' : 'disabled' ?>>
                                            <span class="seed"><?= $team ? (int) $team['seed'] : '' ?></span><span class="team-name"><?= $team ? e($team['team_name']) : 'Winner advances here' ?></span>
                                        </button>
                                    <?php endforeach; ?>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </section>
    <?php endforeach; ?>

    <section class="finals-panel" aria-labelledby="finals-heading">
        <div class="bracket-region-heading"><span class="region-number accent-number">★</span><h2 id="finals-heading">Finals</h2></div>
        <div class="finals-grid">
            <?php foreach ($finalRounds as $round): ?>
                <div class="bracket-round">
                    <h3><?= e($round['heading']) ?></h3>
                    <?php foreach ($round['games'] as $entrants): ?>
                        <div class="bracket-game<?= $round['championship'] ? ' championship-game' : '' ?>">
                            <?php foreach ($entrants as $slotId => $label): ?>
                                <button type="button" class="team-choice" data-slot="<?= e($slotId) ?>" data-team-id="" disabled><span class="seed"></span><span class="team-name"><?= e($label) ?></span></button>
                            <?php endforeach; ?>
                        </div>
                    <?php endforeach; ?>
                    <?php if ($round['championship']): ?>
                        <button type="button" class="champion-choice" id="champion" data-slot="<?= e($championSlot) ?>" data-team-id="" disabled><span class="champion-label">Champion</span><span class="team-name">Make it all the way</span></button>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>
    </section>
</section>
<script type="application/json" id="bracket-saved"><?= json_encode($saved, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
<script type="application/json" id="bracket-definition"><?= json_encode($definition, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
<?= view('layouts/footer', ['scripts' => ['assets/js/bracket-state.js', 'assets/js/bracket.js']]) ?>
