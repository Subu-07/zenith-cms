<?php

declare(strict_types=1);

namespace Zenith\Http\Site;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Zenith\Domain\Content\Post;
use Zenith\Domain\Content\Term;
use Zenith\Domain\Content\TermService;
use Zenith\Domain\Settings\SiteSettings;
use Zenith\Zenith;
use ZiraPHP\Core\Http\Exception\HttpException;
use ZiraPHP\Core\Http\Responder;
use ZiraPHP\Router\Attribute\Get;
use ZiraPHP\ServiceProvider\Config\ConfigInterface;

/** The public website: the blog, single posts and pages, archives and the feed. */
final class SiteController
{
    private const SLUG = '{slug:[a-z0-9]+(?:-[a-z0-9]+)*}';

    public function __construct(
        private readonly SiteRenderer $renderer,
        private readonly TermService $terms,
        private readonly Responder $responder,
        private readonly ConfigInterface $config,
        private readonly SiteSettings $site,
    ) {
    }

    #[Get('/', name: 'home')]
    #[Get('/blog', name: 'blog')]
    public function blog(ServerRequestInterface $request): ResponseInterface
    {
        $page = self::pageNumber($request);
        $result = Post::visible(Post::TYPE_POST)->with('author')
            ->orderByDesc('published_at')->orderByDesc('id')
            ->paginate($this->site->postsPerPage(), $page);
        self::assertPageExists($page, $result->lastPage());

        return $this->renderer->renderList($result->items, ['page' => $page, 'last_page' => $result->lastPage()], $request->getUri()->getPath());
    }

    #[Get('/blog/' . self::SLUG, name: 'post')]
    public function post(string $slug): ResponseInterface
    {
        return $this->renderer->renderPost(Post::findVisible(Post::TYPE_POST, $slug) ?? throw HttpException::notFound());
    }

    #[Get('/category/' . self::SLUG, name: 'category')]
    #[Get('/tag/' . self::SLUG, name: 'tag')]
    public function archive(ServerRequestInterface $request, string $slug): ResponseInterface
    {
        $taxonomy = str_starts_with($request->getUri()->getPath(), '/tag/') ? Term::TAG : Term::CATEGORY;
        $term = Term::findBySlug($taxonomy, $slug) ?? throw HttpException::notFound();

        $page = self::pageNumber($request);
        $ids = $this->terms->postIdsWith($term);
        $query = Post::visible(Post::TYPE_POST)->with('author')->orderByDesc('published_at')->orderByDesc('id');
        $query->whereIn('id', $ids === [] ? [0] : $ids);
        $result = $query->paginate($this->site->postsPerPage(), $page);
        self::assertPageExists($page, $result->lastPage());

        return $this->renderer->renderList(
            $result->items,
            ['page' => $page, 'last_page' => $result->lastPage()],
            $term->url(),
            [
                'title' => ($taxonomy === Term::TAG ? 'Tagged: ' : '') . $term->name,
                'description' => $term->description,
            ],
        );
    }

    /** RSS 2.0 feed of the latest posts. */
    #[Get('/feed.xml', name: 'feed')]
    public function feed(): ResponseInterface
    {
        $base = rtrim($this->config->string('app.url', 'http://localhost:8080'), '/');
        $name = $this->site->name();
        $posts = Post::visible(Post::TYPE_POST)->orderByDesc('published_at')->limit(20)->get();

        $xml = new \XMLWriter();
        $xml->openMemory();
        $xml->startDocument('1.0', 'UTF-8');
        $xml->startElement('rss');
        $xml->writeAttribute('version', '2.0');
        $xml->startElement('channel');
        $xml->writeElement('title', $name);
        $xml->writeElement('link', $base . '/');
        $xml->writeElement('description', 'Latest posts from ' . $name);
        $xml->writeElement('generator', 'Zenith CMS ' . Zenith::VERSION);
        foreach ($posts as $post) {
            $xml->startElement('item');
            $xml->writeElement('title', $post->title);
            $xml->writeElement('link', $base . $post->url());
            $xml->writeElement('guid', $base . $post->url());
            $xml->writeElement('pubDate', ($post->published_at ?? Post::now())->format(DATE_RSS));
            $xml->writeElement('description', $post->excerpt ?? \Zenith\Domain\Content\ContentSanitizer::plainText($post->body ?? '', 300));
            $xml->endElement();
        }
        $xml->endElement();
        $xml->endElement();
        $xml->endDocument();

        return $this->responder->text($xml->outputMemory(), 200, ['Content-Type' => 'application/rss+xml; charset=utf-8']);
    }

    /** @return array{status: string, version: string} */
    #[Get('/api/health', name: 'health')]
    public function health(): array
    {
        return ['status' => 'ok', 'version' => Zenith::VERSION];
    }

    /** Pages live at the top level, so this route goes last. */
    #[Get('/' . self::SLUG, name: 'page', priority: -100)]
    public function page(string $slug): ResponseInterface
    {
        return $this->renderer->renderPost(Post::findVisible(Post::TYPE_PAGE, $slug) ?? throw HttpException::notFound());
    }

    private static function pageNumber(ServerRequestInterface $request): int
    {
        $page = $request->getQueryParams()['page'] ?? '1';

        return is_string($page) && ctype_digit($page) ? max(1, (int) $page) : 1;
    }

    private static function assertPageExists(int $page, int $lastPage): void
    {
        if ($page > max(1, $lastPage)) {
            throw HttpException::notFound();
        }
    }
}
