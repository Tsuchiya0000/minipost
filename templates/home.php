<?php
/**
 * @var string $heading @var list<array<string,mixed>> $posts @var int $total
 * @var int $page @var int $pages @var string $baseUrl @var array<string,string> $filter
 */
?>
<h1 class="page-title"><?= e($heading) ?> <small><?= e($total) ?>件</small></h1>

<?php if ($posts === []): ?>
    <p class="empty">まだ投稿がありません。</p>
<?php else: ?>
    <ul class="grid">
        <?php foreach ($posts as $post): ?>
            <li class="card">
                <a class="thumb" href="/posts/<?= e($post['id']) ?>">
                    <img src="/<?= e($post['thumb_path']) ?>" alt="<?= e($post['title']) ?>" loading="lazy">
                </a>
                <div class="card-body">
                    <a class="card-title" href="/posts/<?= e($post['id']) ?>"><?= e($post['title']) ?></a>
                    <div class="meta">
                        <?= e($post['author']) ?>
                        <span class="count" title="ブックマーク数"><?= $post['bookmarked'] ? '★' : '☆' ?> <?= e($post['bookmark_count']) ?></span>
                    </div>
                    <?php if ($post['tags'] !== []): ?>
                        <ul class="tags">
                            <?php foreach ($post['tags'] as $t): ?>
                                <li><a href="/?<?= e(http_build_query(['tag' => $t])) ?>">#<?= e($t) ?></a></li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                </div>
            </li>
        <?php endforeach; ?>
    </ul>
    <?= $this->partial('_pager', compact('page', 'pages', 'baseUrl', 'filter')) ?>
<?php endif; ?>
