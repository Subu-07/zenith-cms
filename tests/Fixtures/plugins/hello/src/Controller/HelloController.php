<?php

declare(strict_types=1);

namespace HelloPlugin\Controller;

use HelloPlugin\HelloPlugin;
use Psr\Http\Message\ResponseInterface;
use ZiraPHP\Router\Attribute\Get;
use ZiraPHP\Templating\View;

final class HelloController
{
    public function __construct(private readonly View $view)
    {
    }

    /** A single-segment path, like a page's: it must win over the site's /{slug} route. */
    #[Get('/hello-plugin', name: 'hello.index')]
    public function __invoke(): ResponseInterface
    {
        return $this->view->render('@hello/hello.html.twig', [
            'saved' => HelloPlugin::$saved,
            'seo' => ['title' => 'Hello', 'description' => null, 'canonical' => '/hello-plugin', 'image' => null, 'type' => 'website', 'noindex' => false, 'site_name' => 'Zenith CMS'],
        ]);
    }
}
