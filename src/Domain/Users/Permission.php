<?php

declare(strict_types=1);

namespace Zenith\Domain\Users;

/**
 * The permissions Zenith knows about, and the default roles built from them.
 *
 * Roles store their permissions as a list of these strings, so a site can
 * customise roles without code changes. "*" grants everything.
 */
final class Permission
{
    public const ALL = '*';

    public const ADMIN_ACCESS = 'admin.access';
    public const USERS_MANAGE = 'users.manage';

    public const POSTS_CREATE = 'posts.create';
    public const POSTS_EDIT_ANY = 'posts.edit_any';
    public const POSTS_PUBLISH = 'posts.publish';
    public const POSTS_DELETE = 'posts.delete';
    public const PAGES_MANAGE = 'pages.manage';
    public const TAXONOMY_MANAGE = 'taxonomy.manage';

    public const MEDIA_UPLOAD = 'media.upload';
    public const MEDIA_MANAGE = 'media.manage';

    public const THEMES_MANAGE = 'themes.manage';
    public const PLUGINS_MANAGE = 'plugins.manage';
    public const SETTINGS_MANAGE = 'settings.manage';

    /** @var array<string, string> permission => human label */
    public const LABELS = [
        self::ADMIN_ACCESS => 'Sign in to the admin panel',
        self::USERS_MANAGE => 'Manage users',
        self::POSTS_CREATE => 'Write posts',
        self::POSTS_EDIT_ANY => 'Edit anyone\'s posts',
        self::POSTS_PUBLISH => 'Publish posts',
        self::POSTS_DELETE => 'Delete posts',
        self::PAGES_MANAGE => 'Manage pages',
        self::TAXONOMY_MANAGE => 'Manage categories and tags',
        self::MEDIA_UPLOAD => 'Upload media',
        self::MEDIA_MANAGE => 'Manage all media',
        self::THEMES_MANAGE => 'Manage themes',
        self::PLUGINS_MANAGE => 'Manage plugins',
        self::SETTINGS_MANAGE => 'Manage settings',
    ];

    /**
     * The roles a fresh installation starts with.
     *
     * @var array<string, array{label: string, permissions: list<string>}>
     */
    public const DEFAULT_ROLES = [
        'administrator' => [
            'label' => 'Administrator',
            'permissions' => [self::ALL],
        ],
        'editor' => [
            'label' => 'Editor',
            'permissions' => [
                self::ADMIN_ACCESS,
                self::POSTS_CREATE,
                self::POSTS_EDIT_ANY,
                self::POSTS_PUBLISH,
                self::POSTS_DELETE,
                self::PAGES_MANAGE,
                self::TAXONOMY_MANAGE,
                self::MEDIA_UPLOAD,
                self::MEDIA_MANAGE,
            ],
        ],
        'author' => [
            'label' => 'Author',
            'permissions' => [
                self::ADMIN_ACCESS,
                self::POSTS_CREATE,
                self::POSTS_PUBLISH,
                self::MEDIA_UPLOAD,
            ],
        ],
    ];

    private function __construct()
    {
    }

    /** @param list<string> $granted */
    public static function allows(array $granted, string $permission): bool
    {
        return in_array(self::ALL, $granted, true) || in_array($permission, $granted, true);
    }
}
