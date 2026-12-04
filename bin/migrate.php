<?php

// データベースのマイグレーションスクリプト
declare(strict_types=1);

// クラスインポート
use MiniPost\Database;

// Composerのオートローダーを読み込む
require dirname(__DIR__) . '/src/autoload.php';

// データベースのパス取得
$dbPath = getenv('MINIPOST_DB') ?: dirname(__DIR__) . '/var/minipost.sqlite';

// データベースのマイグレーションを実行
Database::migrate(Database::connect('sqlite:' . $dbPath));

// マイグレーション完了のメッセージを出力
fwrite(STDOUT, "migrated: $dbPath\n");
