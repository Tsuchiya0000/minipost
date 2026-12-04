<?php
/** @var string $content @var string $title @var callable $currentUser @var callable $csrfToken @var callable $pullFlash */
$user  = $currentUser();
$flash = $pullFlash();
?>
<!doctype html>
<html lang="ja">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= $title !== '' ? e($title) . ' - ' : '' ?>MiniPost</title>
    <link rel="stylesheet" href="/css/app.css">
</head>
<body>
<header class="site-header">
    <a class="brand" href="/">MiniPost</a>
    <form class="search" action="/" method="get" role="search">
        <input type="search" name="q" placeholder="タイトルで検索" maxlength="100" aria-label="タイトルで検索">
        <button type="submit">検索</button>
    </form>
    <nav class="nav">
        <?php if ($user !== null): ?>
            <a href="/new">投稿する</a>
            <a href="/bookmarks">ブックマーク</a>
            <form action="/logout" method="post" class="inline">
                <input type="hidden" name="_token" value="<?= e($csrfToken()) ?>">
                <button type="submit" class="link"><?= e($user['name']) ?> ログアウト</button>
            </form>
        <?php else: ?>
            <a href="/login">ログイン</a>
            <a href="/register">会員登録</a>
        <?php endif; ?>
    </nav>
</header>
<main class="container">
    <?php if ($flash !== null): ?>
        <p class="flash" role="status"><?= e($flash) ?></p>
    <?php endif; ?>
    <?= $content ?>
</main>
<footer class="site-footer">MiniPost - 学習用のミニ投稿サイト</footer>
</body>
</html>
