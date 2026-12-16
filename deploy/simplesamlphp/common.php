<?php

declare(strict_types=1);

require '/opt/simplesamlphp/config/config.php.dist';

$localConfigPath = '/run/cse722/local.php';
if (!is_readable($localConfigPath)) {
    throw new RuntimeException('Mount the role-local SimpleSAMLphp settings at /run/cse722/local.php.');
}

$localConfig = require $localConfigPath;
$secretSalt = $localConfig['secretsalt'] ?? null;
$adminPasswordHash = $localConfig['auth.adminpassword'] ?? null;
if (!is_string($secretSalt) || strlen($secretSalt) < 32) {
    throw new RuntimeException('Configure a role-local SimpleSAMLphp secret salt of at least 32 characters.');
}
if (!is_string($adminPasswordHash) || password_get_info($adminPasswordHash)['algo'] === null) {
    throw new RuntimeException('Configure a role-local SimpleSAMLphp administrator password hash.');
}

$config['secretsalt'] = $secretSalt;
$config['auth.adminpassword'] = $adminPasswordHash;
$config['certdir'] = '/run/cse722/saml';
$config['metadatadir'] = '/run/cse722/metadata';
$config['store.type'] = 'phpsession';
$config['session.phpsession.savepath'] = '/var/lib/cse722/sessions';
$config['session.phpsession.httponly'] = true;
$config['session.cookie.domain'] = '';
$config['session.cookie.path'] = '/';
$config['session.cookie.secure'] = true;
$config['session.cookie.samesite'] = 'Lax';
$config['logging.handler'] = 'errorlog';
$config['showerrors'] = false;
$config['errorreporting'] = false;
