<?php declare(strict_types=1); ?>
<?= view('layouts/header', ['title' => 'Welcome']) ?>
<section class="auth-shell container">
    <div class="auth-intro">
        <div class="eyebrow">Tournament day, organized</div>
        <h1>Bring your bracket crew together.</h1>
        <p class="lede">Make picks, create private groups, and keep every game in one place.</p>
        <div class="feature-list">
            <div><span class="feature-icon">✓</span><span>One clean bracket for every tournament</span></div>
            <div><span class="feature-icon">✓</span><span>Groups for friends, family, and coworkers</span></div>
            <div><span class="feature-icon">✓</span><span>Your account stays yours</span></div>
        </div>
    </div>
    <div class="auth-card card">
        <h2>Members only</h2>
        <p>Ask the operator for an invitation and a shared account.</p>
        <a class="button button-primary" href="<?= site_url('login/sidequest') ?>">Sign in with Sidequest</a>
    </div>
</section>
<?= view('layouts/footer') ?>
