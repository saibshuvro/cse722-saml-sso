<?php

declare(strict_types=1);

require __DIR__ . '/service-page.php';

renderServicePage(
    '/service1',
    'Service A',
    'Open Service B to continue in the same SAML session.',
);
