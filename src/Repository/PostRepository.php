<?php

declare(strict_types=1);

namespace MiniPost\Repository;

use PDO;

final class PostRepository
{
    public const PER_PAGE = 24;

    public function __construct(private PDO $pdo)
    {
    }

    /**
     * 投稿を作成し、タグを紐付ける(1トランザクション)。
     *
     * @param array{image_path:string,thumb_path:string,width:int,height:int} $image
     * @param list<string> $tags
     */
    public function create(int $userId, string $title, string $description, array $image, array $tags): int
    {
        $this->pdo->beginTransaction();
        try {
            $stmt = $this->pdo->prepare(
                'INSERT INTO posts (user_id, title, description, image_path, thumb_path, width, height)
                 VALUES (:u, :t, :d, :i, :th, :w, :h)'
            );
            $stmt->execute([
                ':u' => $userId, ':t' => $title, ':d' => $description,
                ':i' => $image['image_path'], ':th' => $image['thumb_path'],
                ':w' => $image['width'], ':h' => $image['height'],
            ]);
            $postId = (int) $this->pdo->lastInsertId();
            $this->attachTagNames($postId, $tags);
            $this->pdo->commit();
            return $postId;
        } catch (\Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }

    /** @param list<string> $tags */
    private function attachTagNames(int $postId, array $tags): void
    {
        if ($tags === []) {
            return;
        }
        $insert = $this->pdo->prepare('INSERT OR IGNORE INTO tags (name) VALUES (:n)');
        foreach ($tags as $name) {
            $insert->execute([':n' => $name]);
        }
        // タグIDは1回の IN クエリでまとめて取る(名前は NOCASE 照合で大文字小文字を区別しない)。
        $marks = implode(',', array_fill(0, count($tags), '?'));
        $sel = $this->pdo->prepare("SELECT id FROM tags WHERE name IN ($marks)");
        $sel->execute($tags);
        $link = $this->pdo->prepare('INSERT OR IGNORE INTO post_tag (post_id, tag_id) VALUES (:p, :t)');
        foreach ($sel->fetchAll(PDO::FETCH_COLUMN) as $tagId) {
            $link->execute([':p' => $postId, ':t' => $tagId]);
        }
    }

    /**
     * 一覧取得。タイトルの部分一致・タグ完全一致・ブックマーク限定を組み合わせられる。
     * 各投稿のタグは、投稿数に関わらず追加1クエリでまとめて取得する(N+1 を避ける)。
     *
     * @return array{posts:list<array<string,mixed>>,total:int,page:int,pages:int}
     */
    public function search(
        string $keyword,
        string $tag,
        int $page,
        ?int $viewerId = null,
        bool $onlyBookmarked = false,
    ): array {
        $where  = [];
        $params = [];

        if ($keyword !== '') {
            $where[] = "p.title LIKE :kw ESCAPE '\\'";
            $params[':kw'] = '%' . addcslashes($keyword, '%_\\') . '%';
        }
        if ($tag !== '') {
            $where[] = 'EXISTS (SELECT 1 FROM post_tag pt JOIN tags t ON t.id = pt.tag_id
                                WHERE pt.post_id = p.id AND t.name = :tag)';
            $params[':tag'] = $tag;
        }
        $whereSql = $where === [] ? '' : 'WHERE ' . implode(' AND ', $where);

        $joinBm = ($onlyBookmarked ? 'JOIN' : 'LEFT JOIN')
            . ' bookmarks bm ON bm.post_id = p.id AND bm.user_id = :viewer';
        $viewer = $viewerId ?? 0; // 0 は存在しないユーザーID

        // 件数
        $countSql = 'SELECT COUNT(*) FROM posts p '
            . ($onlyBookmarked ? $joinBm : '') . " $whereSql";
        $countStmt = $this->pdo->prepare($countSql);
        $countStmt->execute($params + ($onlyBookmarked ? [':viewer' => $viewer] : []));
        $total = (int) $countStmt->fetchColumn();

        $pages = max(1, (int) ceil($total / self::PER_PAGE));
        $page  = min(max(1, $page), $pages);

        $order = $onlyBookmarked ? 'ORDER BY bm.created_at DESC, p.id DESC' : 'ORDER BY p.id DESC';
        $sql = "SELECT p.id, p.user_id, p.title, p.description, p.thumb_path, p.image_path,
                       p.width, p.height, p.bookmark_count, p.created_at,
                       u.name AS author, (bm.user_id IS NOT NULL) AS bookmarked
                FROM posts p
                JOIN users u ON u.id = p.user_id
                $joinBm
                $whereSql
                $order
                LIMIT :limit OFFSET :offset";
        $stmt = $this->pdo->prepare($sql);
        foreach ($params as $k => $v) {
            $stmt->bindValue($k, $v);
        }
        $stmt->bindValue(':viewer', $viewer, PDO::PARAM_INT);
        $stmt->bindValue(':limit', self::PER_PAGE, PDO::PARAM_INT);
        $stmt->bindValue(':offset', ($page - 1) * self::PER_PAGE, PDO::PARAM_INT);
        $stmt->execute();

        return [
            'posts' => $this->withTags($stmt->fetchAll()),
            'total' => $total,
            'page'  => $page,
            'pages' => $pages,
        ];
    }

    /** @return array<string,mixed>|null */
    public function find(int $id, ?int $viewerId = null): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT p.*, u.name AS author, (bm.user_id IS NOT NULL) AS bookmarked
             FROM posts p
             JOIN users u ON u.id = p.user_id
             LEFT JOIN bookmarks bm ON bm.post_id = p.id AND bm.user_id = :viewer
             WHERE p.id = :id'
        );
        $stmt->execute([':id' => $id, ':viewer' => $viewerId ?? 0]);
        $row = $stmt->fetch();
        return $row === false ? null : $this->withTags([$row])[0];
    }

    /**
     * 自分の投稿だけ削除できる。削除できたら画像パスを返す(ファイル削除は呼び出し側)。
     *
     * @return array{image_path:string,thumb_path:string}|null
     */
    public function deleteOwned(int $postId, int $userId): ?array
    {
        $stmt = $this->pdo->prepare('SELECT image_path, thumb_path FROM posts WHERE id = :id AND user_id = :u');
        $stmt->execute([':id' => $postId, ':u' => $userId]);
        $row = $stmt->fetch();
        if ($row === false) {
            return null;
        }
        $del = $this->pdo->prepare('DELETE FROM posts WHERE id = :id AND user_id = :u');
        $del->execute([':id' => $postId, ':u' => $userId]);
        return $row;
    }

    /**
     * ブックマークの追加/解除を切り替える。
     *
     * @return bool|null 追加したら true、解除したら false、投稿が無ければ null
     */
    public function toggleBookmark(int $userId, int $postId): ?bool
    {
        $this->pdo->beginTransaction();
        try {
            $exists = $this->pdo->prepare('SELECT 1 FROM posts WHERE id = :id');
            $exists->execute([':id' => $postId]);
            if ($exists->fetchColumn() === false) {
                $this->pdo->rollBack();
                return null;
            }

            $del = $this->pdo->prepare('DELETE FROM bookmarks WHERE user_id = :u AND post_id = :p');
            $del->execute([':u' => $userId, ':p' => $postId]);
            if ($del->rowCount() > 0) {
                $this->bumpCount($postId, -1);
                $this->pdo->commit();
                return false;
            }

            $ins = $this->pdo->prepare('INSERT INTO bookmarks (user_id, post_id) VALUES (:u, :p)');
            $ins->execute([':u' => $userId, ':p' => $postId]);
            $this->bumpCount($postId, 1);
            $this->pdo->commit();
            return true;
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    private function bumpCount(int $postId, int $delta): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE posts SET bookmark_count = MAX(0, bookmark_count + :d) WHERE id = :id'
        );
        $stmt->execute([':d' => $delta, ':id' => $postId]);
    }

    /**
     * 投稿の配列にタグ名の配列(tags)を付ける。クエリは1回だけ。
     *
     * @param list<array<string,mixed>> $posts
     * @return list<array<string,mixed>>
     */
    private function withTags(array $posts): array
    {
        if ($posts === []) {
            return [];
        }
        $ids   = array_map(static fn (array $p): int => (int) $p['id'], $posts);
        $marks = implode(',', array_fill(0, count($ids), '?'));
        $stmt  = $this->pdo->prepare(
            "SELECT pt.post_id, t.name FROM post_tag pt
             JOIN tags t ON t.id = pt.tag_id
             WHERE pt.post_id IN ($marks)
             ORDER BY t.name"
        );
        $stmt->execute($ids);

        $byPost = [];
        foreach ($stmt->fetchAll() as $r) {
            $byPost[(int) $r['post_id']][] = (string) $r['name'];
        }
        foreach ($posts as &$p) {
            $p['tags'] = $byPost[(int) $p['id']] ?? [];
        }
        unset($p);
        return $posts;
    }
}
