<?php /** @var list<string> $errors @var string $name @var callable $csrfToken */ ?>
<h1 class="page-title">ログイン</h1>
<?= $this->partial('_errors', ['errors' => $errors]) ?>
<form class="form" action="/login" method="post">
    <input type="hidden" name="_token" value="<?= e($csrfToken()) ?>">
    <label>ユーザー名
        <input type="text" name="name" value="<?= e($name) ?>" autocomplete="username" required>
    </label>
    <label>パスワード
        <input type="password" name="password" autocomplete="current-password" required>
    </label>
    <button type="submit" class="button primary">ログイン</button>
</form>
<p>アカウントがない方は <a href="/register">会員登録</a></p>
