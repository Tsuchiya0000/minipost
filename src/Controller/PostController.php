<?php

declare(strict_types=1);

namespace MiniPost\Controller;

use MiniPost\Http\Request;
use MiniPost\Http\Response;
use MiniPost\Repository\PostRepository;
use MiniPost\Security\Auth;
use MiniPost\Security\Session;
use MiniPost\Service\ImageProcessor;
use MiniPost\Service\InvalidImageException;
use MiniPost\Service\TagParser;
use MiniPost\View;

final class PostController
{
    public function __construct(
        private View $view,
        private Auth $auth,
        private Session $session,
        private PostRepository $posts,
        private ImageProcessor $images,
        private string $publicDir,
    ) {
    }

    public function index(Request $r): Response
    {
        $keyword = mb_substr(trim($r->queryStr('q')), 0, 100);
        $tag     = mb_substr(trim($r->queryStr('tag')), 0, TagParser::MAX_LENGTH);
        $result  = $this->posts->search($keyword, $tag, (int) $r->queryStr('page', '1'), $this->auth->userId());

        return Response::html($this->view->render('home', [
            'heading' => $tag !== '' ? "#{$tag}" : ($keyword !== '' ? "「{$keyword}」の検索結果" : '新着の投稿'),
            'q'       => $keyword,
            'tag'     => $tag,
            'baseUrl' => '/',
            'filter'  => array_filter(['q' => $keyword, 'tag' => $tag], static fn (string $v): bool => $v !== ''),
        ] + $result, $tag !== '' ? "#{$tag}" : ''));
    }

    public function bookmarks(Request $r): Response
    {
        $userId = $this->auth->userId();
        if ($userId === null) {
            return Response::redirect('/login');
        }
        $result = $this->posts->search('', '', (int) $r->queryStr('page', '1'), $userId, true);
        return Response::html($this->view->render('home', [
            'heading' => 'ブックマーク',
            'q'       => '',
            'tag'     => '',
            'baseUrl' => '/bookmarks',
            'filter'  => [],
        ] + $result, 'ブックマーク'));
    }

    public function show(Request $r, array $params): Response
    {
        $post = $this->posts->find($params['id'], $this->auth->userId());
        if ($post === null) {
            return $this->notFound();
        }
        return Response::html($this->view->render('post', ['post' => $post], (string) $post['title']));
    }

    public function createForm(): Response
    {
        if ($this->auth->user() === null) {
            return Response::redirect('/login');
        }
        return Response::html($this->view->render('post_form', [
            'errors' => [], 'title' => '', 'description' => '', 'tags' => '',
        ], '投稿する'));
    }

    public function store(Request $r): Response
    {
        $userId = $this->auth->userId();
        if ($userId === null) {
            return Response::redirect('/login');
        }

        $title       = trim($r->str('title'));
        $description = trim($r->str('description'));
        $tagsRaw     = $r->str('tags');

        $errors = [];
        if ($title === '' || mb_strlen($title) > 100) {
            $errors[] = 'タイトルは1〜100文字で入力してください';
        }
        if (mb_strlen($description) > 2000) {
            $errors[] = '説明は2000文字以内にしてください';
        }

        $file = $r->files['image'] ?? null;
        $tmp  = is_array($file) && ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK
            ? (string) ($file['tmp_name'] ?? '') : '';
        if ($tmp === '' || !is_uploaded_file($tmp)) {
            $errors[] = match (is_array($file) ? ($file['error'] ?? UPLOAD_ERR_NO_FILE) : UPLOAD_ERR_NO_FILE) {
                UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => '画像のサイズは5MB以下にしてください',
                UPLOAD_ERR_NO_FILE                        => '画像を選んでください',
                default                                   => '画像のアップロードに失敗しました',
            };
        }

        $image = null;
        if ($errors === []) {
            try {
                $image = $this->images->process($tmp, $this->publicDir);
            } catch (InvalidImageException $e) {
                $errors[] = $e->getMessage();
            }
        }

        if ($image === null) {
            return Response::html($this->view->render('post_form', [
                'errors' => $errors, 'title' => $title, 'description' => $description, 'tags' => $tagsRaw,
            ], '投稿する'), 422);
        }

        try {
            $id = $this->posts->create($userId, $title, $description, $image, TagParser::parse($tagsRaw));
        } catch (\Throwable $e) {
            // DB への登録に失敗したら、保存済みの画像ファイルを残さない。
            $this->images->delete($this->publicDir, $image['image_path'], $image['thumb_path']);
            throw $e;
        }
        $this->session->set('flash', '投稿しました');
        return Response::redirect('/posts/' . $id);
    }

    public function delete(Request $r, array $params): Response
    {
        $userId = $this->auth->userId();
        if ($userId === null) {
            return Response::redirect('/login');
        }
        $deleted = $this->posts->deleteOwned($params['id'], $userId);
        if ($deleted === null) {
            return $this->notFound(); // 他人の投稿は「存在しない」と同じ扱いにする
        }
        $this->images->delete($this->publicDir, $deleted['image_path'], $deleted['thumb_path']);
        $this->session->set('flash', '投稿を削除しました');
        return Response::redirect('/');
    }

    public function toggleBookmark(Request $r, array $params): Response
    {
        $userId = $this->auth->userId();
        if ($userId === null) {
            return Response::redirect('/login');
        }
        if ($this->posts->toggleBookmark($userId, $params['id']) === null) {
            return $this->notFound();
        }
        return Response::redirect('/posts/' . $params['id']);
    }

    public function notFound(): Response
    {
        return Response::html($this->view->render('error', [
            'code' => 404, 'message' => 'ページが見つかりません',
        ], '404'), 404);
    }
}
