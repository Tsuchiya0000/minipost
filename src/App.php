<?php

declare(strict_types=1);

namespace MiniPost;

use MiniPost\Controller\AuthController;
use MiniPost\Controller\PostController;
use MiniPost\Http\Request;
use MiniPost\Http\Response;
use MiniPost\Http\Router;
use MiniPost\Repository\PostRepository;
use MiniPost\Repository\UserRepository;
use MiniPost\Security\Auth;
use MiniPost\Security\Csrf;
use MiniPost\Security\Session;
use MiniPost\Service\ImageProcessor;
use PDO;

/** 依存の組み立てとルーティング定義。 */
final class App
{
    private Router $router;
    private PostController $postController;
    private View $view;
    private Csrf $csrf;

    public function __construct(PDO $pdo, Session $session, string $publicDir)
    {
        $users = new UserRepository($pdo);
        $auth  = new Auth($session, $users);
        $this->csrf = new Csrf($session);

        $this->view = new View(dirname(__DIR__) . '/templates');
        $this->view->share([
            'currentUser' => static fn (): ?array => $auth->user(),
            'csrfToken'   => fn (): string => $this->csrf->token(),
            'pullFlash'   => static fn (): ?string => $session->pull('flash'),
        ]);

        $this->postController = new PostController(
            $this->view, $auth, $session, new PostRepository($pdo), new ImageProcessor(), $publicDir
        );
        $authController = new AuthController($this->view, $auth, $session, $users);

        $this->router = new Router();
        $this->router->get('/', [$this->postController, 'index']);
        $this->router->get('/bookmarks', [$this->postController, 'bookmarks']);
        $this->router->get('/new', [$this->postController, 'createForm']);
        $this->router->post('/posts', [$this->postController, 'store']);
        $this->router->get('/posts/{id}', [$this->postController, 'show']);
        $this->router->post('/posts/{id}/delete', [$this->postController, 'delete']);
        $this->router->post('/posts/{id}/bookmark', [$this->postController, 'toggleBookmark']);
        $this->router->get('/register', [$authController, 'registerForm']);
        $this->router->post('/register', [$authController, 'register']);
        $this->router->get('/login', [$authController, 'loginForm']);
        $this->router->post('/login', [$authController, 'login']);
        $this->router->post('/logout', [$authController, 'logout']);
    }

    public function handle(Request $request): Response
    {
        try {
            // 状態を変えるリクエスト(POST)は、すべて CSRF トークンを要求する。
            if ($request->method === 'POST' && !$this->csrf->verify((string) ($request->post[Csrf::FIELD] ?? ''))) {
                return Response::html($this->view->render('error', [
                    'code' => 419, 'message' => 'ページの有効期限が切れました。戻ってやり直してください',
                ], 'エラー'), 419);
            }
            return $this->router->dispatch($request) ?? $this->postController->notFound();
        } catch (\Throwable $e) {
            error_log('[minipost] ' . $e::class . ': ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
            return Response::html($this->view->render('error', [
                'code' => 500, 'message' => 'サーバーでエラーが発生しました',
            ], 'エラー'), 500);
        }
    }
}
