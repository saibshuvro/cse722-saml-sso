<?php

declare(strict_types=1);

use SimpleSAML\Auth\Simple;
use SimpleSAML\Session;

require_once '/opt/simplesamlphp/src/_autoload.php';

function renderServicePage(string $path, string $title, string $description): void
{
    $auth = new Simple('project-sp');
    $auth->requireAuth([
        'ReturnTo' => 'https://sp.example.com' . $path,
        'KeepPost' => false,
    ]);

    $attributes = $auth->getAttributes();
    $identity = [
        'Username' => $attributes['uid'][0] ?? null,
        'Email' => $attributes['mail'][0] ?? null,
        'Identity provider' => $auth->getAuthData('saml:sp:IdP'),
    ];
    Session::getSessionFromRequest()->cleanup();

    header('Content-Type: text/html; charset=UTF-8');
    header('Cache-Control: no-store');

    $escape = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    ?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= $escape($title) ?> · CSE722 SAML SSO</title>
    <link rel="stylesheet" href="/assets/styles.css">
</head>
<body>
    <main class="app-shell">
        <header class="page-header">
            <div>
                <p class="course">CSE722 · Project 2</p>
                <h1>Federated SSO</h1>
            </div>
            <span class="session-status">Signed in</span>
        </header>

        <nav class="service-nav" aria-label="Services">
            <a href="/service1"<?= $path === '/service1' ? ' aria-current="page"' : '' ?>>Service A</a>
            <a href="/service2"<?= $path === '/service2' ? ' aria-current="page"' : '' ?>>Service B</a>
        </nav>

        <section class="panel" aria-labelledby="service-title">
            <h2 id="service-title"><?= $escape($title) ?></h2>
            <p><?= $escape($description) ?></p>

            <dl class="identity-grid">
                <?php foreach ($identity as $label => $value): ?>
                    <div>
                        <dt><?= $escape($label) ?></dt>
                        <dd><?= $escape(is_string($value) && $value !== '' ? $value : 'Unavailable') ?></dd>
                    </div>
                <?php endforeach; ?>
            </dl>
        </section>
    </main>
</body>
</html>
    <?php
}
