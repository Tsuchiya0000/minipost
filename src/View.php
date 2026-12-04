<?php

declare(strict_types=1);

namespace MiniPost;

/** テンプレート(素のPHP)を描画する。変数は出力時に e() で必ずエスケープすること。 */
final class View
{
    /** @var array<string,mixed> */
    private array $shared = [];

    public function __construct(private string $dir)
    {
    }

    /** @param array<string,mixed> $vars 全テンプレートから見える変数 */
    public function share(array $vars): void
    {
        $this->shared = $vars + $this->shared;
    }

    /** @param array<string,mixed> $vars */
    public function render(string $template, array $vars = [], string $title = ''): string
    {
        $content = $this->capture($template, $vars);
        return $this->capture('layout', ['content' => $content, 'title' => $title]);
    }

    /** @param array<string,mixed> $vars */
    public function partial(string $template, array $vars = []): string
    {
        return $this->capture($template, $vars);
    }

    /** @param array<string,mixed> $vars */
    private function capture(string $template, array $vars): string
    {
        $file = $this->dir . '/' . $template . '.php';
        $render = function () use ($file, $vars): string {
            // 個別の変数を優先し、$file など内部変数は上書きさせない。
            extract($vars, EXTR_SKIP);
            extract($this->shared, EXTR_SKIP);
            ob_start();
            try {
                include $file;
                return (string) ob_get_contents();
            } finally {
                ob_end_clean();
            }
        };
        return $render();
    }
}
