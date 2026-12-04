<?php /** @var list<string> $errors */ ?>
<?php if ($errors !== []): ?>
    <ul class="errors" role="alert">
        <?php foreach ($errors as $message): ?>
            <li><?= e($message) ?></li>
        <?php endforeach; ?>
    </ul>
<?php endif; ?>
