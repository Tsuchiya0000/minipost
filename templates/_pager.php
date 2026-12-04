<?php
/** @var int $page @var int $pages @var string $baseUrl @var array<string,string> $filter */
if ($pages <= 1) {
    return;
}
$link = static fn (int $n): string => $baseUrl . '?' . http_build_query($filter + ['page' => $n]);
?>
<nav class="pager" aria-label="ページ送り">
    <?php if ($page > 1): ?>
        <a rel="prev" href="<?= e($link($page - 1)) ?>">&laquo; 前へ</a>
    <?php endif; ?>
    <span><?= e($page) ?> / <?= e($pages) ?></span>
    <?php if ($page < $pages): ?>
        <a rel="next" href="<?= e($link($page + 1)) ?>">次へ &raquo;</a>
    <?php endif; ?>
</nav>
