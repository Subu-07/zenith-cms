<?php

declare(strict_types=1);

namespace Zenith\Http\Site;

use Psr\Http\Message\ResponseInterface;
use Zenith\Zenith;
use ZiraPHP\Router\Attribute\Get;
use ZiraPHP\Templating\View;

/** The public website. Content and themes arrive in later phases; for now a welcome page. */
final class HomeController
{
    public function __construct(private readonly View $view)
    {
    }

    #[Get('/', name: 'home')]
    public function index(): ResponseInterface
    {
        return $this->view->render('site/home.html.twig', ['version' => Zenith::VERSION]);
    }

    /** @return array{status: string, version: string} */
    #[Get('/api/health', name: 'health')]
    public function health(): array
    {
        return ['status' => 'ok', 'version' => Zenith::VERSION];
    }
}
