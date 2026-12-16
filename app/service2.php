<?php

declare(strict_types=1);

require __DIR__ . '/service-page.php';

renderServicePage(
    '/service2',
    'Service B',
    'The same signed-in identity gives you access to Service A and Service B.',
);
