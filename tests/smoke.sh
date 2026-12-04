#!/usr/bin/env bash
# 実サーバーを起動して、登録→投稿→検索→ブックマーク→削除までを HTTP で通して確認する。
# 使い方: bash tests/smoke.sh   (一時DBを使うので、通常のデータには触れない)
set -u
cd "$(dirname "$0")/.."

PORT="${PORT:-8099}"
BASE="http://127.0.0.1:$PORT"
WORK="$(mktemp -d)"
export MINIPOST_DB="$WORK/smoke.sqlite"
PASS=0
FAIL=0

cleanup() {
    [ -n "${SERVER_PID:-}" ] && kill "$SERVER_PID" 2>/dev/null
    rm -rf "$WORK"
}
trap cleanup EXIT

ok()   { PASS=$((PASS + 1)); echo "  ok    $1"; }
fail() { FAIL=$((FAIL + 1)); echo "  FAIL  $1"; }
expect() { # expect <説明> <期待値> <実際の値>
    if [ "$2" = "$3" ]; then ok "$1"; else fail "$1 (expected: $2, got: $3)"; fi
}
contains() { # contains <説明> <本文> <部分文字列>
    if printf '%s' "$2" | grep -qF -- "$3"; then ok "$1"; else fail "$1 (「$3」が見つからない)"; fi
}
not_contains() {
    if printf '%s' "$2" | grep -qF -- "$3"; then fail "$1 (「$3」が含まれている)"; else ok "$1"; fi
}
token() { sed -n 's/.*name="_token" value="\([0-9a-f]*\)".*/\1/p' | head -1; }
status() { curl -s -o /dev/null -w '%{http_code}' "$@"; }

php -d upload_max_filesize=6M -d post_max_size=8M -S "127.0.0.1:$PORT" -t public >"$WORK/server.log" 2>&1 &
SERVER_PID=$!
for _ in $(seq 1 50); do
    curl -s -o /dev/null "$BASE/" && break
    sleep 0.1
done

A="$WORK/a.jar"   # 投稿者
B="$WORK/b.jar"   # 別のユーザー

php -r '
$img = imagecreatetruecolor(800, 600);
imagefill($img, 0, 0, imagecolorallocate($img, 40, 120, 200));
imagepng($img, $argv[1]);
' "$WORK/pic.png"
echo '<?php echo 1;' >"$WORK/evil.png"

echo "== 認証"
expect "未ログインで /new はログインへ" "303" "$(status -c "$A" "$BASE/new")"
T=$(curl -s -c "$A" -b "$A" "$BASE/register" | token)
expect "登録(短いパスワードは 422)" "422" "$(status -c "$A" -b "$A" -d "_token=$T" -d name=alice -d password=short "$BASE/register")"
expect "登録に成功" "303" "$(status -c "$A" -b "$A" -d "_token=$T" -d name=alice -d password=password123 "$BASE/register")"
expect "同名の登録は 422" "422" "$(status -c "$B" -b "$B" -d "_token=$(curl -s -c "$B" -b "$B" "$BASE/register" | token)" -d name=ALICE -d password=password123 "$BASE/register")"
expect "CSRFトークン無しは 419" "419" "$(status -c "$A" -b "$A" -d name=x -d password=password123 "$BASE/login")"

echo "== 投稿"
T=$(curl -s -c "$A" -b "$A" "$BASE/new" | token)
HDR=$(curl -s -D - -o /dev/null -c "$A" -b "$A" -F "_token=$T" -F 'title=夕焼けの<script>テスト' -F 'description=説明文' \
    -F 'tags=風景 水彩,Sunset' -F "image=@$WORK/pic.png;type=image/png" "$BASE/posts")
contains "投稿に成功(詳細へリダイレクト)" "$HDR" "Location: /posts/1"

expect "画像でないファイルは 422" "422" "$(status -c "$A" -b "$A" -F "_token=$T" -F 'title=偽装' -F "image=@$WORK/evil.png;type=image/png" "$BASE/posts")"
expect "画像なしは 422" "422" "$(status -c "$A" -b "$A" -F "_token=$T" -F 'title=なし' "$BASE/posts")"

POST=$(curl -s -c "$A" -b "$A" "$BASE/posts/1")
contains "詳細にタイトルが出る" "$POST" "夕焼けの&lt;script&gt;テスト"
not_contains "タイトルのHTMLがエスケープされている" "$POST" "<script>テスト"
contains "タグが出る" "$POST" "#水彩"
IMG=$(printf '%s' "$POST" | sed -n 's/.*class="post-image" src="\([^"]*\)".*/\1/p' | head -1)
expect "本体画像が配信される" "image/webp" "$(curl -s -o /dev/null -w '%{content_type}' "$BASE$IMG")"
SIZE=$(printf '%s' "$POST" | sed -n 's/.*width="\([0-9]*\)" height="\([0-9]*\)".*/\1x\2/p' | head -1)
expect "画像サイズが記録されている" "800x600" "$SIZE"

echo "== 一覧・検索"
contains "一覧に表示" "$(curl -s "$BASE/")" "夕焼け"
contains "タグ検索(大文字小文字無視)" "$(curl -s "$BASE/?tag=sunset")" "夕焼け"
contains "キーワード検索" "$(curl -s "$BASE/?q=%E5%A4%95%E7%84%BC")" "夕焼け"
not_contains "該当なしの検索" "$(curl -s "$BASE/?q=zzzz")" "夕焼け"

echo "== セキュリティヘッダー"
H=$(curl -s -D - -o /dev/null "$BASE/")
contains "CSP" "$H" "Content-Security-Policy"
contains "nosniff" "$H" "X-Content-Type-Options: nosniff"
contains "セッションCookieは HttpOnly + SameSite" "$(curl -s -D - -o /dev/null -c /dev/null "$BASE/register")" "HttpOnly; SameSite=Lax"

echo "== ブックマーク"
expect "トークン無効のブックマークは拒否(419)" "419" "$(status -d "_token=x" "$BASE/posts/1/bookmark")"
C="$WORK/c.jar"   # 未ログインだがトークンは持っている
TC=$(curl -s -c "$C" -b "$C" "$BASE/login" | token)
expect "未ログインはブックマークできない(ログインへ)" "303" "$(status -c "$C" -b "$C" -d "_token=$TC" "$BASE/posts/1/bookmark")"
curl -s -o /dev/null -c "$A" -b "$A" -d "_token=$T" "$BASE/posts/1/bookmark"
contains "ブックマーク済み表示" "$(curl -s -c "$A" -b "$A" "$BASE/posts/1")" "ブックマーク済み"
contains "ブックマーク一覧に出る" "$(curl -s -c "$A" -b "$A" "$BASE/bookmarks")" "夕焼け"
curl -s -o /dev/null -c "$A" -b "$A" -d "_token=$T" "$BASE/posts/1/bookmark"
not_contains "解除できる" "$(curl -s -c "$A" -b "$A" "$BASE/bookmarks")" "夕焼け"

echo "== 削除の権限"
TB=$(curl -s -c "$B" -b "$B" "$BASE/register" | token)
curl -s -o /dev/null -c "$B" -b "$B" -d "_token=$TB" -d name=bob -d password=password123 "$BASE/register"
TB=$(curl -s -c "$B" -b "$B" "$BASE/new" | token)
expect "他人の投稿は削除できない(404)" "404" "$(status -c "$B" -b "$B" -d "_token=$TB" "$BASE/posts/1/delete")"
expect "本人は削除できる" "303" "$(status -c "$A" -b "$A" -d "_token=$T" "$BASE/posts/1/delete")"
expect "削除後は 404" "404" "$(status "$BASE/posts/1")"
expect "画像ファイルも消えている" "404" "$(status "$BASE$IMG")"

echo
echo "$PASS passed, $FAIL failed"
[ "$FAIL" -eq 0 ]
