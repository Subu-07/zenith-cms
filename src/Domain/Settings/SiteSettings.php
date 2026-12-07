<?php

declare(strict_types=1);

namespace Zenith\Domain\Settings;

use Zenith\Domain\Exception\ValidationException;
use ZiraPHP\ServiceProvider\Config\ConfigInterface;

/**
 * The settings an administrator edits under Settings in the admin panel. A
 * value saved there wins; until then the config files (app.name) apply.
 */
final class SiteSettings
{
    public const NAME = 'site.name';
    public const TAGLINE = 'site.tagline';
    public const POSTS_PER_PAGE = 'site.posts_per_page';

    public function __construct(
        private readonly Settings $settings,
        private readonly ConfigInterface $config,
    ) {
    }

    public function name(): string
    {
        $name = $this->settings->string(self::NAME);

        return $name !== '' ? $name : $this->config->string('app.name', 'Zenith CMS');
    }

    public function tagline(): string
    {
        return $this->settings->string(self::TAGLINE);
    }

    public function postsPerPage(): int
    {
        $value = $this->settings->get(self::POSTS_PER_PAGE);

        return is_int($value) && $value >= 1 && $value <= 100 ? $value : 10;
    }

    /** @return array{name: string, tagline: string, posts_per_page: int} */
    public function all(): array
    {
        return ['name' => $this->name(), 'tagline' => $this->tagline(), 'posts_per_page' => $this->postsPerPage()];
    }

    /**
     * @param array<string, mixed> $input
     * @throws ValidationException
     */
    public function update(array $input): void
    {
        $errors = [];
        $name = trim(is_scalar($input['name'] ?? null) ? (string) $input['name'] : '');
        if ($name === '' || mb_strlen($name) > 100) {
            $errors['name'] = 'Enter a site name of up to 100 characters.';
        }
        $tagline = trim(is_scalar($input['tagline'] ?? null) ? (string) $input['tagline'] : '');
        if (mb_strlen($tagline) > 200) {
            $errors['tagline'] = 'The tagline may be at most 200 characters.';
        }
        $perPage = $input['posts_per_page'] ?? null;
        $perPage = is_string($perPage) && ctype_digit($perPage) ? (int) $perPage : $perPage;
        if (!is_int($perPage) || $perPage < 1 || $perPage > 100) {
            $errors['posts_per_page'] = 'Enter a number from 1 to 100.';
        }

        ValidationException::throwIfAny($errors);

        $this->settings->set(self::NAME, $name);
        $this->settings->set(self::TAGLINE, $tagline);
        $this->settings->set(self::POSTS_PER_PAGE, $perPage);
    }
}
