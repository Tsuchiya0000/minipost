<?php

declare(strict_types=1);

// 使い方: php tests/run.php
// Composer(PHPUnit)が使えない環境でも回せるよう、最小のテストランナーを自前で持つ。

use MiniPost\App;
use MiniPost\Database;
use MiniPost\Http\Request;
use MiniPost\Repository\DuplicateNameException;
use MiniPost\Repository\PostRepository;
use MiniPost\Repository\UserRepository;
use MiniPost\Security\Csrf;
use MiniPost\Security\Session;
use MiniPost\Service\ImageProcessor;
use MiniPost\Service\InvalidImageException;
use MiniPost\Service\TagParser;

require dirname(__DIR__) . '/src/autoload.php';
require dirname(__DIR__) . '/src/helpers.php';

/** prepare() の回数を数える PDO。N+1 クエリが無いことの確認に使う。 */
final class CountingPDO extends PDO
{
    public int $prepares = 0;

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        $this->prepares++;
        return parent::prepare($query, $options);
    }
}

$GLOBALS['__tests'] = [];
$GLOBALS['__assertions'] = 0;

function test(string $name, callable $fn): void
{
    $GLOBALS['__tests'][] = [$name, $fn];
}

function check(bool $cond, string $message): void
{
    $GLOBALS['__assertions']++;
    if (!$cond) {
        throw new RuntimeException('assertion failed: ' . $message);
    }
}

function same(mixed $expected, mixed $actual, string $message = ''): void
{
    check($expected === $actual, ($message !== '' ? "$message: " : '')
        . 'expected ' . var_export($expected, true) . ', got ' . var_export($actual, true));
}

function throws(string $class, callable $fn, string $message = ''): void
{
    try {
        $fn();
    } catch (Throwable $e) {
        check($e instanceof $class, ($message !== '' ? "$message: " : '') . "expected $class, got " . $e::class);
        return;
    }
    check(false, ($message !== '' ? "$message: " : '') . "expected $class to be thrown");
}

function memoryDb(string $class = PDO::class): PDO
{
    $pdo = Database::connect('sqlite::memory:', $class);
    Database::migrate($pdo);
    return $pdo;
}

function tmpDir(): string
{
    $dir = sys_get_temp_dir() . '/minipost-test-' . bin2hex(random_bytes(4));
    mkdir($dir, 0755, true);
    return $dir;
}

function rrmdir(string $dir): void
{
    foreach (glob($dir . '/*') ?: [] as $p) {
        is_dir($p) ? rrmdir($p) : unlink($p);
    }
    @rmdir($dir);
}

/** @return array{image_path:string,thumb_path:string,width:int,height:int} */
function fakeImage(string $n = 'a'): array
{
    return ['image_path' => "uploads/00/$n.webp", 'thumb_path' => "uploads/00/{$n}_t.webp", 'width' => 10, 'height' => 10];
}

function pngFile(string $dir, int $w, int $h, bool $palette = false): string
{
    $img = $palette ? imagecreate($w, $h) : imagecreatetruecolor($w, $h);
    imagecolorallocate($img, 200, 30, 30);
    $path = $dir . '/' . bin2hex(random_bytes(3)) . '.png';
    imagepng($img, $path);
    return $path;
}

// ---------------------------------------------------------------- TagParser

test('TagParser: 区切り・#除去・重複・上限', function (): void {
    same(['風景', '水彩', 'art'], TagParser::parse("#風景、水彩　 art,ART  Art"), '最初に出た表記を残す');
    same([], TagParser::parse('  ,, 、 '));
    same(['ok'], TagParser::parse('ok ' . str_repeat('あ', 31)), '長すぎるタグは捨てる');
    same(TagParser::MAX_TAGS, count(TagParser::parse(implode(' ', range(1, 30)))));
});

// ------------------------------------------------------------ UserRepository

test('UserRepository: 登録・認証・重複(大文字小文字無視)', function (): void {
    $users = new UserRepository(memoryDb());
    $id = $users->create('Alice', 'password123');
    check($id > 0, 'id');
    check($users->verify('Alice', 'password123') !== null, '正しいパスワード');
    check($users->verify('alice', 'password123') !== null, 'ユーザー名は大文字小文字を区別しない');
    same(null, $users->verify('Alice', 'wrong-password'), '誤りパスワード');
    same(null, $users->verify('nobody', 'password123'), '存在しないユーザー');
    throws(DuplicateNameException::class, fn () => $users->create('ALICE', 'password123'));
});

test('UserRepository: パスワードは平文で保存されない', function (): void {
    $pdo = memoryDb();
    (new UserRepository($pdo))->create('bob', 'password123');
    $hash = (string) $pdo->query('SELECT password_hash FROM users')->fetchColumn();
    check($hash !== 'password123' && password_verify('password123', $hash), 'ハッシュ化されている');
});

// ----------------------------------------------------------- ImageProcessor

test('ImageProcessor: PNG を WebP に再エンコードしサムネイルも作る', function (): void {
    $dir = tmpDir();
    try {
        $out = (new ImageProcessor())->process(pngFile($dir, 3000, 1500), $dir);
        same(2000, $out['width'], '長辺は2000pxに縮小');
        same(1000, $out['height']);
        check(is_file("$dir/{$out['image_path']}"), '本体');
        check(is_file("$dir/{$out['thumb_path']}"), 'サムネイル');
        same('image/webp', (new finfo(FILEINFO_MIME_TYPE))->file("$dir/{$out['image_path']}"));
        [$tw] = getimagesize("$dir/{$out['thumb_path']}");
        same(360, $tw, 'サムネイルの長辺');

        $small = (new ImageProcessor())->process(pngFile($dir, 100, 50), $dir);
        same(100, $small['width'], '小さい画像は拡大しない');
    } finally {
        rrmdir($dir);
    }
});

test('ImageProcessor: 画像でないもの・巨大画素・空ファイルを拒否', function (): void {
    $dir = tmpDir();
    try {
        $ip = new ImageProcessor();
        file_put_contents("$dir/fake.png", "<?php echo 'hi';");
        throws(InvalidImageException::class, fn () => $ip->process("$dir/fake.png", $dir), '偽装ファイル');

        file_put_contents("$dir/empty.png", '');
        throws(InvalidImageException::class, fn () => $ip->process("$dir/empty.png", $dir), '空ファイル');

        $huge = pngFile($dir, 5000, 5000, true); // 2500万画素(パレット形式なので生成時のメモリは小さい)
        throws(InvalidImageException::class, fn () => $ip->process($huge, $dir), '巨大画素');

        check(glob("$dir/uploads/*/*") === [] || glob("$dir/uploads/*/*") === false, '失敗時にファイルを残さない');
    } finally {
        rrmdir($dir);
    }
});

test('ImageProcessor: delete は uploads 配下の想定パス以外を消さない', function (): void {
    $dir = tmpDir();
    try {
        file_put_contents("$dir/keep.txt", 'x');
        (new ImageProcessor())->delete($dir, '../keep.txt', 'keep.txt', 'uploads/../keep.txt');
        check(is_file("$dir/keep.txt"), 'パストラバーサルを拒否');
    } finally {
        rrmdir($dir);
    }
});

// ----------------------------------------------------------- PostRepository

test('PostRepository: タグは大文字小文字を区別せず1つにまとまる', function (): void {
    $pdo = memoryDb();
    $uid = (new UserRepository($pdo))->create('carol', 'password123');
    $posts = new PostRepository($pdo);
    $a = $posts->create($uid, 'A', '', fakeImage('a'), ['Art', '風景']);
    $b = $posts->create($uid, 'B', '', fakeImage('b'), ['art']);
    same(2, (int) $pdo->query("SELECT COUNT(*) FROM tags")->fetchColumn(), 'tags の行数');
    same(['Art', '風景'], $posts->find($a)['tags'] ?? null);
    same(['Art'], $posts->find($b)['tags'] ?? null, '既存の表記に寄る');
    same(2, $posts->search('', 'ART', 1)['total'], 'タグ検索も大文字小文字を無視');
});

test('PostRepository: キーワード検索で % と _ をワイルドカード扱いしない', function (): void {
    $pdo = memoryDb();
    $uid = (new UserRepository($pdo))->create('dave', 'password123');
    $posts = new PostRepository($pdo);
    $posts->create($uid, '100% 完成', '', fakeImage('a'), []);
    $posts->create($uid, '100 完成', '', fakeImage('b'), []);
    $posts->create($uid, 'a_b', '', fakeImage('c'), []);
    $posts->create($uid, 'axb', '', fakeImage('d'), []);
    same(1, $posts->search('100%', '', 1)['total'], '%');
    same(1, $posts->search('a_b', '', 1)['total'], '_');
    same(2, $posts->search('完成', '', 1)['total'], '通常検索');
});

test('PostRepository: ページネーションと新しい順', function (): void {
    $pdo = memoryDb();
    $uid = (new UserRepository($pdo))->create('erin', 'password123');
    $posts = new PostRepository($pdo);
    for ($i = 1; $i <= 30; $i++) {
        $posts->create($uid, "post $i", '', fakeImage("p$i"), []);
    }
    $p1 = $posts->search('', '', 1);
    same(30, $p1['total']);
    same(2, $p1['pages']);
    same(24, count($p1['posts']));
    same('post 30', $p1['posts'][0]['title'], '新しい順');
    $p2 = $posts->search('', '', 2);
    same(6, count($p2['posts']));
    same('post 1', $p2['posts'][5]['title']);
    same(2, $posts->search('', '', 99)['page'], '範囲外のページは最終ページに丸める');
    same(1, $posts->search('', '', -5)['page'], '負のページは1に丸める');
});

test('PostRepository: 一覧のクエリ数は投稿数に依存しない(N+1なし)', function (): void {
    /** @var CountingPDO $pdo */
    $pdo = memoryDb(CountingPDO::class);
    $uid = (new UserRepository($pdo))->create('frank', 'password123');
    $posts = new PostRepository($pdo);
    for ($i = 1; $i <= 24; $i++) {
        $posts->create($uid, "post $i", '', fakeImage("p$i"), ['tag' . ($i % 5), 'common']);
    }
    $pdo->prepares = 0;
    $r = $posts->search('', '', 1, $uid);
    same(24, count($r['posts']));
    same(3, $pdo->prepares, '件数 + 本体 + タグ一括 の3回だけ');
    check($r['posts'][0]['tags'] !== [], 'タグが付いている');
});

test('PostRepository: ブックマークの切り替えと件数の整合', function (): void {
    $pdo = memoryDb();
    $users = new UserRepository($pdo);
    $u1 = $users->create('gina', 'password123');
    $u2 = $users->create('hank', 'password123');
    $posts = new PostRepository($pdo);
    $id = $posts->create($u1, 'T', '', fakeImage(), []);

    same(true, $posts->toggleBookmark($u2, $id));
    same(true, $posts->toggleBookmark($u1, $id));
    same(2, (int) $posts->find($id)['bookmark_count']);
    same(true, (bool) $posts->find($id, $u2)['bookmarked']);
    same(false, (bool) $posts->find($id, null)['bookmarked'], '未ログインは未ブックマーク');

    same(false, $posts->toggleBookmark($u2, $id), '2回目は解除');
    same(1, (int) $posts->find($id)['bookmark_count']);
    same(null, $posts->toggleBookmark($u2, 9999), '存在しない投稿');

    same(1, $posts->search('', '', 1, $u1, true)['total'], 'ブックマーク一覧');
    same(0, $posts->search('', '', 1, $u2, true)['total']);
});

test('PostRepository: 削除は本人のみ。関連行も消える', function (): void {
    $pdo = memoryDb();
    $users = new UserRepository($pdo);
    $owner = $users->create('ivy', 'password123');
    $other = $users->create('jack', 'password123');
    $posts = new PostRepository($pdo);
    $id = $posts->create($owner, 'T', '', fakeImage('zz'), ['x']);
    $posts->toggleBookmark($other, $id);

    same(null, $posts->deleteOwned($id, $other), '他人は削除できない');
    check($posts->find($id) !== null, '残っている');
    $deleted = $posts->deleteOwned($id, $owner);
    same('uploads/00/zz.webp', $deleted['image_path'] ?? null);
    same(null, $posts->find($id));
    same(0, (int) $pdo->query('SELECT COUNT(*) FROM post_tag')->fetchColumn(), 'post_tag も消える');
    same(0, (int) $pdo->query('SELECT COUNT(*) FROM bookmarks')->fetchColumn(), 'bookmarks も消える');
});

// ------------------------------------------------------------ Security / App

test('Csrf: トークンは安定していて、不一致は拒否', function (): void {
    $store = [];
    $csrf = new Csrf(new Session($store));
    $t = $csrf->token();
    same($t, $csrf->token(), '同一セッションで同じ値');
    check($csrf->verify($t), '一致');
    check(!$csrf->verify('wrong'), '不一致');
    check(!$csrf->verify(''), '空');
});

/** セッション・DBをメモリ上に持つアプリを作る。 */
function makeApp(?string &$dir = null): App
{
    $dir = tmpDir();
    $store = [];
    $GLOBALS['__session_store'] = &$store;
    return new App(memoryDb(), new Session($GLOBALS['__session_store']), $dir);
}

test('App: CSRFトークン無しの POST は 419', function (): void {
    $app = makeApp($dir);
    try {
        $res = $app->handle(new Request('POST', '/register', [], ['name' => 'kate', 'password' => 'password123']));
        same(419, $res->status);
    } finally {
        rrmdir($dir);
    }
});

test('App: 登録→ログイン状態→未ログインの保護→ログアウト', function (): void {
    $app = makeApp($dir);
    try {
        $token = $GLOBALS['__session_store']['csrf_token'] ?? null;
        check($token === null, '最初はトークン無し');
        $app->handle(new Request('GET', '/register')); // フォーム表示でトークンが発行される
        $token = (string) $GLOBALS['__session_store']['csrf_token'];

        $res = $app->handle(new Request('POST', '/register', [], ['_token' => $token, 'name' => 'kate', 'password' => 'short']));
        same(422, $res->status, '短いパスワードは拒否');
        check(str_contains($res->body, '8文字以上'), 'エラーメッセージ');

        $res = $app->handle(new Request('POST', '/register', [], ['_token' => $token, 'name' => 'kate', 'password' => 'password123']));
        same(303, $res->status);
        same('/', $res->headers['Location'] ?? null);
        check(isset($GLOBALS['__session_store']['user_id']), 'ログイン済み');

        $res = $app->handle(new Request('GET', '/'));
        check(str_contains($res->body, 'kate'), 'ヘッダーにユーザー名');
        check(str_contains($res->body, 'ようこそ'), 'フラッシュ表示');
        $res = $app->handle(new Request('GET', '/'));
        check(!str_contains($res->body, 'ようこそ'), 'フラッシュは一度だけ');

        $res = $app->handle(new Request('POST', '/logout', [], ['_token' => $token]));
        same(303, $res->status);
        same(303, $app->handle(new Request('GET', '/new'))->status, '未ログインは投稿画面に入れない');
        same('/login', $app->handle(new Request('GET', '/new'))->headers['Location'] ?? null);
    } finally {
        rrmdir($dir);
    }
});

test('App: 404 と、不正な ID の扱い', function (): void {
    $app = makeApp($dir);
    try {
        same(404, $app->handle(new Request('GET', '/nope'))->status);
        same(404, $app->handle(new Request('GET', '/posts/999'))->status);
        same(404, $app->handle(new Request('GET', '/posts/abc'))->status);
    } finally {
        rrmdir($dir);
    }
});

test('App: タイトル・タグ・検索語は HTML エスケープされる(XSS対策)', function (): void {
    $dir = tmpDir();
    try {
        $store = [];
        $pdo = memoryDb();
        $app = new App($pdo, new Session($store), $dir);
        $uid = (new UserRepository($pdo))->create('mallory', 'password123');
        $evil = '<script>alert(1)</script>';
        $posts = new PostRepository($pdo);
        $id = $posts->create($uid, $evil, "line1\n$evil", fakeImage(), ['<b>x</b>']);

        foreach (['/', "/posts/$id"] as $path) {
            $body = $app->handle(new Request('GET', $path))->body;
            check(!str_contains($body, '<script>alert(1)'), "$path にスクリプトが素通りしていない");
            check(str_contains($body, '&lt;script&gt;'), "$path でエスケープ済み");
        }
        $body = $app->handle(new Request('GET', '/', ['q' => $evil]))->body;
        check(!str_contains($body, '<script>alert(1)'), '検索語の見出し');
        $body = $app->handle(new Request('GET', '/', ['tag' => '"><img src=x onerror=1>']))->body;
        check(!str_contains($body, '<img src=x'), 'タグ見出し');
    } finally {
        rrmdir($dir);
    }
});

// ------------------------------------------------------------------- runner

$failed = 0;
foreach ($GLOBALS['__tests'] as [$name, $fn]) {
    try {
        $fn();
        fwrite(STDOUT, "  ok    $name\n");
    } catch (Throwable $e) {
        $failed++;
        fwrite(STDOUT, "  FAIL  $name\n        " . $e->getMessage() . "\n        at " . basename($e->getFile()) . ':' . $e->getLine() . "\n");
    }
}
$total = count($GLOBALS['__tests']);
fwrite(STDOUT, sprintf("\n%d tests, %d assertions, %d failed\n", $total, $GLOBALS['__assertions'], $failed));
exit($failed === 0 ? 0 : 1);
