<?php

declare(strict_types=1);

$metadata['https://idp.example.com'] = [
    'host' => '__DEFAULT__',
    'auth' => 'project-users',
    'privatekey' => 'saml.key',
    'certificate' => 'saml.crt',
    'SingleSignOnServiceBinding' => [SAML2\Constants::BINDING_HTTP_REDIRECT],
    'saml20.sign.response' => true,
    'saml20.sign.assertion' => true,
];

if (getenv('CSE722_SAML_PROFILE') === 'v2') {
    $metadata['https://idp.example.com']['validate.authnrequest'] = true;
    $metadata['https://idp.example.com']['assertion.encryption'] = true;
}
