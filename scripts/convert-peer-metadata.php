<?php

declare(strict_types=1);

use SAML2\Constants;
use SimpleSAML\Metadata\SAMLParser;

require '/opt/simplesamlphp/src/_autoload.php';

$role = $argv[1] ?? '';
$fingerprint = strtolower(str_replace(':', '', $argv[2] ?? ''));
if ($argc !== 3 || !in_array($role, ['idp', 'sp'], true) || !preg_match('/\A[a-f0-9]{64}\z/', $fingerprint)) {
    fwrite(STDERR, "Usage: php convert-peer-metadata.php {idp|sp} PEER_SHA256 < peer.xml\n");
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
    } else {
        $metadata = $descriptor->getMetadata20SP();
        $endpoints = $metadata['AssertionConsumerService'] ?? [];
        $expectedBinding = Constants::BINDING_HTTP_POST;
        $expectedLocation = 'https://sp.example.com/simplesaml/module.php/saml/sp/saml2-acs.php/project-sp';
    }

    if (count($endpoints) !== 1 || ($endpoints[0]['Binding'] ?? '') !== $expectedBinding ||
        ($endpoints[0]['Location'] ?? '') !== $expectedLocation) {
        throw new RuntimeException("The peer metadata must advertise $expectedLocation using $expectedBinding.");
    }

    $keys = $metadata['keys'] ?? [];
    $hasSigningKey = false;
    foreach ($keys as $key) {
        $certificate = base64_decode($key['X509Certificate'] ?? '', true);
        if ($certificate === false || $certificate === '' || !hash_equals($fingerprint, hash('sha256', $certificate))) {
            throw new RuntimeException('The metadata certificate differs from the approved SAML certificate.');
        }
        $hasSigningKey = $hasSigningKey || ($key['signing'] ?? false);
    }
    if (!$hasSigningKey) {
        throw new RuntimeException('No approved signing certificate was found in the peer metadata.');
    }

    printf("<?php\n\n\$metadata[%s] = %s;\n", var_export($entityId, true), var_export($metadata, true));
} catch (Throwable $exception) {
    fwrite(STDERR, $exception->getMessage() . PHP_EOL);
    exit(1);
}
