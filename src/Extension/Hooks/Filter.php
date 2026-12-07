<?php

declare(strict_types=1);

namespace Zenith\Extension\Hooks;

/**
 * The filters Zenith applies. HTML filters return HTML that is printed as it
 * is: a callback must escape anything it did not write itself, for example
 * with htmlspecialchars().
 */
final class Filter
{
    /** string $html: HTML for the end of <head>. Arguments: array $seo. */
    public const SITE_HEAD = 'site.head';

    /** string $html: HTML for the end of <body>. */
    public const SITE_FOOTER = 'site.footer';

    /** list<array{label: string, url: string}> $items: the site navigation. */
    public const SITE_NAV = 'site.nav';

    /** array $seo: title, description, canonical, image, type, noindex, site_name. */
    public const SITE_SEO = 'site.seo';

    /** string $html: the body of a post or page, before it is shown. Arguments: Post $post. */
    public const CONTENT_HTML = 'content.html';

    /** string $html: HTML after the date and author of a post. Arguments: array $post (as the template sees it). */
    public const POST_META = 'post.meta';

    /** string $html: HTML after the body of a post. Arguments: array $post. */
    public const POST_AFTER = 'post.after';

    /** array $data: a post or page as the content API returns it. Arguments: Post $post. */
    public const API_POST = 'api.post';

    private function __construct()
    {
    }
}
