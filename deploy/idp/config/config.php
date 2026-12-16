<?php

declare(strict_types=1);

require '/opt/cse722/simplesamlphp/common.php';

$config['baseurlpath'] = 'https://idp.example.com:8443/simplesaml/';
$config['enable.saml20-idp'] = true;
$config['module.enable']['exampleauth'] = true;
$config['metadata.sources'] = [
    ['type' => 'flatfile', 'directory' => __DIR__ . '/metadata'],
    ['type' => 'flatfile'],
];
