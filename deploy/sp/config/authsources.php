<?php

declare(strict_types=1);

use SAML2\Constants;

$config = [
    'admin' => ['core:AdminPassword'],
    'project-sp' => [
        'saml:SP',
        'entityID' => 'https://sp.example.com',
        'idp' => 'https://idp.example.com',
        'privatekey' => 'saml.key',
        'certificate' => 'saml.crt',
        'acs.Bindings' => [Constants::BINDING_HTTP_POST],
        'ProtocolBinding' => Constants::BINDING_HTTP_POST,
        'WantAssertionsSigned' => true,
        'enable_unsolicited' => false,
    ],
];

if (getenv('CSE722_SAML_PROFILE') === 'v2') {
    $config['project-sp']['sign.authnrequest'] = true;
    $config['project-sp']['assertion.encryption'] = true;
}
