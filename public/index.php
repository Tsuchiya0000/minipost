<?php

declare(strict_types=1);

use MiniPost\App;
use MiniPost\Database;
use MiniPost\Http\Request;
use MiniPost\Security\Session;

require dirname(__DIR__) . '/src/autoload.php';
require dirname(__DIR__) . '/src/helpers.php';

$dbPath = getenv('MINIPOST_DB') ?: dirname(__DIR__) . '/var/minipost.sqlite';
$isNew  = !is_file($dbPath);

$pdo = Database::connect('sqlite:' . $dbPath);
if ($isNew) {
    Database::migrate($pdo); // 開発の手間を減らすため、初回だけ自動作成する
}

$app = new App($pdo, Session::native(), __DIR__);
$app->handle(Request::fromGlobals())->send();
