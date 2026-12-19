<?php

declare(strict_types=1);

use SAML2\Constants;
use SimpleSAML\Metadata\SAMLParser;

require '/opt/simplesamlphp/src/_autoload.php';

$role = $argv[1] ?? '';
$fingerprint = strtolower(str_replace(':', '', $argv[2] ?? ''));
$profile = $argv[3] ?? 'v1';
if ($argc < 3 || $argc > 4 || !in_array($role, ['idp', 'sp'], true) ||
    !in_array($profile, ['v1', 'v2'], true) || !preg_match('/\A[a-f0-9]{64}\z/', $fingerprint)) {
    fwrite(STDERR, "Usage: php convert-peer-metadata.php {idp|sp} PEER_SHA256 [v1|v2] < peer.xml\n");
    exit(2);
}

$entityId = "https://$role.example.com";
try {
    $xml = stream_get_contents(STDIN);
    if ($xml === false || stripos($xml, '<!DOCTYPE') !== false) {
        throw new RuntimeException('Expected SAML metadata XML without a document type.');
    }
    $entities = SAMLParser::parseDescriptorsString($xml);
    if (array_keys($entities) !== [$entityId]) {
        throw new RuntimeException("Expected a single entity with ID $entityId.");
    }

    $descriptor = $entities[$entityId];
    if ($role === 'idp') {
        $metadata = $descriptor->getMetadata20IdP();
        $endpoints = $metadata['SingleSignOnService'] ?? [];
        $expectedBinding = Constants::BINDING_HTTP_REDIRECT;
        $expectedLocation = 'https://idp.example.com:8443/simplesaml/module.php/saml/idp/singleSignOnService';
        $requestSigningSetting = 'sign.authnrequest';
    } else {
        $metadata = $descriptor->getMetadata20SP();
        $endpoints = $metadata['AssertionConsumerService'] ?? [];
        $expectedBinding = Constants::BINDING_HTTP_POST;
        $expectedLocation = 'https://sp.example.com/simplesaml/module.php/saml/sp/saml2-acs.php/project-sp';
        $requestSigningSetting = 'validate.authnrequest';
    }

    if (count($endpoints) !== 1 || ($endpoints[0]['Binding'] ?? '') !== $expectedBinding ||
        ($endpoints[0]['Location'] ?? '') !== $expectedLocation) {
        throw new RuntimeException("The peer metadata must advertise $expectedLocation using $expectedBinding.");
    }

    if ($profile === 'v2' && ($metadata[$requestSigningSetting] ?? false) !== true) {
        throw new RuntimeException('V2 peer metadata must advertise its signed AuthnRequest policy.');
    }

    $keys = $metadata['keys'] ?? [];
    $hasSigningKey = false;
    $hasEncryptionKey = false;
    foreach ($keys as $key) {
        $certificate = base64_decode($key['X509Certificate'] ?? '', true);
        if ($certificate === false || $certificate === '' || !hash_equals($fingerprint, hash('sha256', $certificate))) {
            throw new RuntimeException('The metadata certificate differs from the approved SAML certificate.');
        }
        $hasSigningKey = $hasSigningKey || ($key['signing'] ?? false);
        $hasEncryptionKey = $hasEncryptionKey || ($key['encryption'] ?? false);
    }
    if (!$hasSigningKey) {
        throw new RuntimeException('No approved signing certificate was found in the peer metadata.');
    }
    if ($profile === 'v2' && $role === 'sp' && !$hasEncryptionKey) {
        throw new RuntimeException('No approved SP encryption certificate was found in the peer metadata.');
    }

    printf("<?php\n\n\$metadata[%s] = %s;\n", var_export($entityId, true), var_export($metadata, true));
} catch (Throwable $exception) {
    fwrite(STDERR, $exception->getMessage() . PHP_EOL);
    exit(1);
}
