<?php
/** @var array<string,mixed> $post @var callable $currentUser @var callable $csrfToken */
$user    = $currentUser();
$isOwner = $user !== null && (int) $user['id'] === (int) $post['user_id'];
?>
<article class="post">
    <h1><?= e($post['title']) ?></h1>
    <p class="meta"><?= e($post['author']) ?> ・ <?= e(format_date((string) $post['created_at'])) ?></p>

    <img class="post-image" src="/<?= e($post['image_path']) ?>" alt="<?= e($post['title']) ?>"
         width="<?= e($post['width']) ?>" height="<?= e($post['height']) ?>">

    <?php if (trim((string) $post['description']) !== ''): ?>
        <p class="description"><?= nl2br(e($post['description'])) ?></p>
    <?php endif; ?>

    <?php if ($post['tags'] !== []): ?>
        <ul class="tags">
            <?php foreach ($post['tags'] as $t): ?>
                <li><a href="/?<?= e(http_build_query(['tag' => $t])) ?>">#<?= e($t) ?></a></li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>

    <div class="actions">
        <?php if ($user !== null): ?>
            <form action="/posts/<?= e($post['id']) ?>/bookmark" method="post" class="inline">
                <input type="hidden" name="_token" value="<?= e($csrfToken()) ?>">
                <button type="submit" class="button"><?= $post['bookmarked'] ? '★ ブックマーク済み' : '☆ ブックマーク' ?></button>
            </form>
        <?php endif; ?>
        <span class="count">ブックマーク <?= e($post['bookmark_count']) ?></span>
    </div>

    <?php if ($isOwner): ?>
        <details class="danger-zone">
            <summary>この投稿を削除する</summary>
            <form action="/posts/<?= e($post['id']) ?>/delete" method="post">
                <input type="hidden" name="_token" value="<?= e($csrfToken()) ?>">
                <p>削除すると元に戻せません。</p>
                <button type="submit" class="button danger">本当に削除する</button>
            </form>
        </details>
    <?php endif; ?>
</article>
