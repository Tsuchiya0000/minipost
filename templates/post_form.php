<?php
/** @var list<string> $errors @var string $title @var string $description @var string $tags @var callable $csrfToken */
?>
<h1 class="page-title">投稿する</h1>
<?= $this->partial('_errors', ['errors' => $errors]) ?>
<form class="form" action="/posts" method="post" enctype="multipart/form-data">
    <input type="hidden" name="_token" value="<?= e($csrfToken()) ?>">

    <label>画像 <small>(JPEG / PNG / GIF / WebP、5MBまで)</small>
        <input type="file" name="image" accept="image/jpeg,image/png,image/gif,image/webp" required>
    </label>
    <label>タイトル <small>(100文字まで)</small>
        <input type="text" name="title" value="<?= e($title) ?>" maxlength="100" required>
    </label>
    <label>説明
        <textarea name="description" rows="5" maxlength="2000"><?= e($description) ?></textarea>
    </label>
    <label>タグ <small>(スペースまたはカンマ区切り、10個まで)</small>
        <input type="text" name="tags" value="<?= e($tags) ?>" placeholder="風景 水彩 オリジナル">
    </label>
    <button type="submit" class="button primary">投稿する</button>
</form>
