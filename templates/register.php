<?php /** @var list<string> $errors @var string $name @var callable $csrfToken */ ?>
<h1 class="page-title">会員登録</h1>
<?= $this->partial('_errors', ['errors' => $errors]) ?>
<form class="form" action="/register" method="post">
    <input type="hidden" name="_token" value="<?= e($csrfToken()) ?>">
    <label>ユーザー名 <small>(3〜20文字)</small>
        <input type="text" name="name" value="<?= e($name) ?>" autocomplete="username" minlength="3" maxlength="20" required>
    </label>
    <label>パスワード <small>(8文字以上)</small>
        <input type="password" name="password" autocomplete="new-password" minlength="8" required>
    </label>
    <button type="submit" class="button primary">登録する</button>
</form>
<p>登録済みの方は <a href="/login">ログイン</a></p>
