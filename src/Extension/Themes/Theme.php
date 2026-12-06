<?php

declare(strict_types=1);

namespace Zenith\Extension\Themes;

/**
 * A theme: a folder with theme.json, Twig templates in templates/ and files
 * (CSS, images, fonts) in assets/. A theme may name a parent theme; templates
 * and assets it does not have come from the parent.
 */
final class Theme
{
    /** @param list<string> $errors Why the theme cannot be used; empty when it can. */
    public function __construct(
        public readonly string $name,
        public readonly string $title,
        public readonly string $description,
        public readonly string $version,
        public readonly string $author,
        public readonly ?string $parent,
        public readonly string $path,
        public readonly array $errors = [],
    ) {
    }

    public function isValid(): bool
    {
        return $this->errors === [];
    }

    public function templatesPath(): string
    {
        return $this->path . '/templates';
    }

    public function assetsPath(): string
    {
        return $this->path . '/assets';
    }

    /** The screenshot in assets/ (screenshot.png, .jpg or .webp), if there is one. */
    public function screenshot(): ?string
    {
        foreach (['png', 'jpg', 'webp'] as $extension) {
            if (is_file($this->assetsPath() . '/screenshot.' . $extension)) {
                return 'screenshot.' . $extension;
            }
        }

        return null;
    }

    /** @param list<string> $errors */
    public function withErrors(array $errors): self
    {
        return new self($this->name, $this->title, $this->description, $this->version, $this->author, $this->parent, $this->path, [...$this->errors, ...$errors]);
    }
}
