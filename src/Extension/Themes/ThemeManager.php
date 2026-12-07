<?php

declare(strict_types=1);

namespace Zenith\Extension\Themes;

use JsonException;
use RuntimeException;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;
use Zenith\Domain\Exception\ValidationException;
use Zenith\Domain\Settings\Settings;

/**
 * Finds the installed themes and tells Twig where the active theme's
 * templates are.
 *
 * Site templates are loaded as "@theme/post.html.twig": Twig looks in the
 * active theme, then its parents, then the default theme, so a theme only
 * needs the templates it changes. Each theme's own templates are also
 * available as "@theme-<name>/...", for a child theme that extends a block
 * of its parent's template.
 */
final class ThemeManager
{
    public const NAME_PATTERN = '[a-z0-9][a-z0-9-]{0,63}';
    public const SETTING = 'theme';

    /** @var array<string, Theme>|null */
    private ?array $themes = null;

    private ?Environment $twig = null;

    public function __construct(
        private readonly string $directory,
        private readonly Settings $settings,
        private readonly string $default = 'default',
    ) {
    }

    /** The folder themes are installed in. */
    public function directory(): string
    {
        return $this->directory;
    }

    /** The theme that is used when none is chosen, and that every theme falls back to. */
    public function defaultName(): string
    {
        return $this->default;
    }

    /** Forget the theme list after theme folders changed (the marketplace installed, updated or removed one). */
    public function refresh(): void
    {
        $this->themes = null;
    }

    /** @return array<string, Theme> Every theme folder, by name, valid or not. */
    public function all(): array
    {
        if ($this->themes !== null) {
            return $this->themes;
        }

        $themes = [];
        foreach (glob($this->directory . '/*/theme.json') ?: [] as $manifest) {
            $theme = self::read(dirname($manifest));
            if ($theme !== null) {
                $themes[$theme->name] = $theme;
            }
        }
        ksort($themes);

        foreach ($themes as $name => $theme) {
            $errors = [];
            if ($theme->parent !== null && !isset($themes[$theme->parent])) {
                $errors[] = sprintf('Its parent theme "%s" is not installed.', $theme->parent);
            } elseif ($theme->parent !== null && self::hasLoop($themes, $name)) {
                $errors[] = 'Its parent themes form a loop.';
            }
            if ($errors !== []) {
                $themes[$name] = $theme->withErrors($errors);
            }
        }

        return $this->themes = $themes;
    }

    public function find(string $name): ?Theme
    {
        return $this->all()[$name] ?? null;
    }

    /** The theme the site uses: the one chosen in the admin panel, or the default theme. */
    public function active(): Theme
    {
        $chosen = $this->find($this->settings->string(self::SETTING, $this->default));
        if ($chosen !== null && $chosen->isValid()) {
            return $chosen;
        }

        $default = $this->find($this->default);
        if ($default === null || !$default->isValid()) {
            throw new RuntimeException(sprintf('The default theme "%s" is missing or broken in %s.', $this->default, $this->directory));
        }

        return $default;
    }

    /**
     * The theme, its parents and finally the default theme: where templates and assets are looked up.
     *
     * @return list<Theme>
     */
    public function chain(?Theme $theme = null): array
    {
        $chain = [];
        $current = $theme ?? $this->active();
        while ($current !== null && !isset($chain[$current->name])) {
            $chain[$current->name] = $current;
            $current = $current->parent !== null ? $this->find($current->parent) : null;
        }
        $default = $this->find($this->default);
        if ($default !== null && !isset($chain[$default->name])) {
            $chain[$default->name] = $default;
        }

        return array_values($chain);
    }

    /** @throws ValidationException */
    public function activate(string $name): Theme
    {
        $theme = $this->find($name);
        if ($theme === null) {
            throw new ValidationException(['theme' => sprintf('There is no theme "%s".', $name)]);
        }
        if (!$theme->isValid()) {
            throw new ValidationException(['theme' => implode(' ', $theme->errors)]);
        }

        $this->settings->set(self::SETTING, $theme->name);
        if ($this->twig !== null) {
            $this->configure($this->twig);
        }

        return $theme;
    }

    /** Point Twig's "@theme" namespace at the active theme. Called at boot and after a theme change. */
    public function configure(Environment $twig): void
    {
        $this->twig = $twig;
        $loader = $twig->getLoader();
        if (!$loader instanceof FilesystemLoader) {
            return;
        }

        $loader->setPaths(array_values(array_filter(
            array_map(static fn (Theme $t): string => $t->templatesPath(), $this->chain()),
            is_dir(...),
        )), 'theme');
        foreach ($this->all() as $theme) {
            if (is_dir($theme->templatesPath())) {
                $loader->setPaths([$theme->templatesPath()], 'theme-' . $theme->name);
            }
        }
    }

    /**
     * The URL of a theme file, such as "site.css", from the first theme in
     * the chain that has it. The ?v= part changes when the file does, so
     * browsers may cache it for a long time.
     */
    public function assetUrl(string $path): string
    {
        $path = ltrim($path, '/');
        foreach ($this->chain() as $theme) {
            $file = $this->assetFile($theme->name, $path);
            if ($file !== null) {
                return sprintf('/themes/%s/%s?v=%d', $theme->name, $path, (int) filemtime($file));
            }
        }

        return sprintf('/themes/%s/%s', $this->active()->name, $path);
    }

    /** The file behind /themes/{theme}/{path}, or null if there is none (or the path leaves assets/). */
    public function assetFile(string $themeName, string $path): ?string
    {
        $theme = $this->find($themeName);
        if ($theme === null || $path === '' || str_contains($path, "\0") || str_contains($path, '\\')) {
            return null;
        }
        $root = realpath($theme->assetsPath());
        $file = realpath($theme->assetsPath() . '/' . $path);
        if ($root === false || $file === false || !is_file($file)) {
            return null;
        }

        return str_starts_with($file, $root . DIRECTORY_SEPARATOR) ? $file : null;
    }

    /** Read <path>/theme.json; null when the folder name is not a valid theme name. */
    public static function read(string $path): ?Theme
    {
        $name = basename($path);
        if (preg_match('/^' . self::NAME_PATTERN . '$/', $name) !== 1) {
            return null;
        }

        $errors = [];
        try {
            $data = json_decode((string) file_get_contents($path . '/theme.json'), true, 16, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            $data = [];
            $errors[] = 'theme.json is not valid JSON: ' . $e->getMessage() . '.';
        }
        $data = is_array($data) ? $data : [];
        $text = static fn (string $key, string $default = ''): string => is_string($data[$key] ?? null) ? trim($data[$key]) : $default;

        $parent = $text('parent');
        if ($parent !== '' && preg_match('/^' . self::NAME_PATTERN . '$/', $parent) !== 1) {
            $errors[] = sprintf('The parent "%s" is not a valid theme name.', $parent);
            $parent = '';
        }
        if ($parent === '' && !is_dir($path . '/templates')) {
            $errors[] = 'It has no templates folder.';
        }

        return new Theme(
            name: $name,
            title: $text('title', $name),
            description: $text('description'),
            version: $text('version'),
            author: $text('author'),
            parent: $parent === '' || $parent === $name ? null : $parent,
            path: str_replace('\\', '/', $path),
            errors: $errors,
        );
    }

    /** @param array<string, Theme> $themes */
    private static function hasLoop(array $themes, string $name): bool
    {
        $seen = [];
        $current = $themes[$name] ?? null;
        while ($current !== null && $current->parent !== null) {
            if (isset($seen[$current->name])) {
                return true;
            }
            $seen[$current->name] = true;
            $current = $themes[$current->parent] ?? null;
        }

        return false;
    }
}
