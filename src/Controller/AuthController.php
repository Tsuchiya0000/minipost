<?php

declare(strict_types=1);

namespace MiniPost\Controller;

use MiniPost\Http\Request;
use MiniPost\Http\Response;
use MiniPost\Repository\DuplicateNameException;
use MiniPost\Repository\UserRepository;
use MiniPost\Security\Auth;
use MiniPost\Security\Session;
use MiniPost\View;

final class AuthController
{
    public function __construct(
        private View $view,
        private Auth $auth,
        private Session $session,
        private UserRepository $users,
    ) {
    }

    public function registerForm(): Response
    {
        if ($this->auth->user() !== null) {
            return Response::redirect('/');
        }
        return Response::html($this->view->render('register', ['errors' => [], 'name' => ''], '会員登録'));
    }

    public function register(Request $r): Response
    {
        $name     = trim($r->str('name'));
        $password = $r->str('password');

        $errors = [];
        if (preg_match('/^[\p{L}\p{N}_-]{3,20}$/u', $name) !== 1) {
            $errors[] = 'ユーザー名は3〜20文字の英数字・日本語・「_」「-」で入力してください';
        }
        if (mb_strlen($password) < 8) {
            $errors[] = 'パスワードは8文字以上にしてください';
        }
        if (strlen($password) > 72) { // bcrypt は72バイトを超える部分を無視するため
            $errors[] = 'パスワードは72バイト以内にしてください';
        }

        if ($errors === []) {
            try {
                $id = $this->users->create($name, $password);
                $this->auth->login($id);
                $this->session->set('flash', 'ようこそ、' . $name . ' さん');
                return Response::redirect('/');
            } catch (DuplicateNameException $e) {
                $errors[] = $e->getMessage();
            }
        }
        return Response::html(
            $this->view->render('register', ['errors' => $errors, 'name' => $name], '会員登録'),
            422
        );
    }

    public function loginForm(): Response
    {
        if ($this->auth->user() !== null) {
            return Response::redirect('/');
        }
        return Response::html($this->view->render('login', ['errors' => [], 'name' => ''], 'ログイン'));
    }

    public function login(Request $r): Response
    {
        $name = trim($r->str('name'));
        $user = $this->users->verify($name, $r->str('password'));
        if ($user === null) {
            // ユーザー名の有無が分からないよう、失敗理由は一つにまとめる。
            return Response::html(
                $this->view->render('login', ['errors' => ['ユーザー名またはパスワードが違います'], 'name' => $name], 'ログイン'),
                401
            );
        }
        $this->auth->login((int) $user['id']);
        return Response::redirect('/');
    }

    public function logout(): Response
    {
        $this->auth->logout();
        return Response::redirect('/');
    }
}
