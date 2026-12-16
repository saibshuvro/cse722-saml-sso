<?php

declare(strict_types=1);

$users = json_decode(file_get_contents('/run/cse722/users.json'), true, flags: JSON_THROW_ON_ERROR);
$accounts = [];
foreach ($users as $username => $password) {
    $accounts["$username:$password"] = [
        'uid' => [$username],
        'mail' => ["$username@example.test"],
    ];
}

$config = [
    'admin' => ['core:AdminPassword'],
    'project-users' => ['exampleauth:UserPass', 'users' => $accounts],
];
