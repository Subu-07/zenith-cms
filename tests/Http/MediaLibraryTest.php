<?php

declare(strict_types=1);

namespace Zenith\Tests\Http;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Zenith\Domain\Content\Post;
use Zenith\Domain\Exception\ValidationException;
use Zenith\Domain\Media\ImageResizer;
use Zenith\Domain\Media\Media;
use Zenith\Domain\Media\MediaService;
use Zenith\Domain\Media\MediaStorage;
use Zenith\Domain\Users\Role;
use Zenith\Tests\TestCase;
use ZiraPHP\Orm\Connection;

final class MediaLibraryTest extends TestCase
{
    private const UPLOADS = __DIR__ . '/../../var/testing/uploads';

    protected function tearDown(): void
    {
        self::removeDirectory(self::UPLOADS);
        parent::tearDown();
    }

    public function testImagesAreStoredWithSmallerCopies(): void
    {
        $this->signIn($this->createUser());

        $response = $this->upload('/admin/media', self::png(1600, 900), 'Team photo.png');

        self::assertSame(201, $response->getStatusCode(), (string) $response->getBody());
        $media = self::json($response)['media'];
        self::assertIsArray($media);
        self::assertSame('Team photo.png', $media['name']);
        self::assertSame('image', $media['kind']);
        self::assertSame([1600, 900], [$media['width'], $media['height']]);
        self::assertMatchesRegularExpression('~^/uploads/\d{4}/\d{2}/[0-9a-f]{16}\.png$~', $media['url']);
        self::assertIsArray($media['sizes']);
        self::assertSame([400, 225], [$media['sizes']['thumb']['width'], $media['sizes']['thumb']['height']]);
        self::assertSame([1200, 675], [$media['sizes']['medium']['width'], $media['sizes']['medium']['height']]);
        self::assertSame($media['sizes']['thumb']['url'], $media['thumb']);

        $stored = Media::query()->first();
        self::assertInstanceOf(Media::class, $stored);
        foreach ($stored->files() as $path) {
            self::assertFileExists(self::UPLOADS . '/' . $path);
        }
        $thumb = $stored->sizes['thumb'] ?? null;
        self::assertNotNull($thumb, 'A thumbnail was made.');
        self::assertSame([400, 225], array_slice((array) getimagesize(self::UPLOADS . '/' . $thumb['path']), 0, 2));
    }

    public function testSmallImagesGetNoCopies(): void
    {
        $this->signIn($this->createUser());

        $media = self::json($this->upload('/admin/media', self::png(120, 80), 'icon.png'))['media'];

        self::assertIsArray($media);
        self::assertSame([], $media['sizes'], 'An empty JSON object.');
        self::assertSame($media['url'], $media['thumb']);
    }

    public function testTheFileTypeComesFromTheContentNotTheName(): void
    {
        $this->signIn($this->createUser());

        $script = $this->upload('/admin/media', "<?php echo 'hacked';", 'innocent.jpg');
        $renamed = $this->upload('/admin/media', self::png(10, 10), '../../photo.php');
        $svg = $this->upload('/admin/media', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>', 'logo.svg');

        self::assertSame(422, $script->getStatusCode());
        self::assertArrayHasKey('file', (array) self::json($script)['errors']);
        self::assertSame(422, $svg->getStatusCode());
        self::assertSame(201, $renamed->getStatusCode());
        $media = self::json($renamed)['media'];
        self::assertIsArray($media);
        self::assertSame('photo.png', $media['name']);
        self::assertStringEndsWith('.png', $media['url']);
        self::assertSame(1, Media::query()->count());
    }

    public function testDocumentsAreAccepted(): void
    {
        $this->signIn($this->createUser());

        $response = $this->upload('/admin/media', self::pdf(), 'Price list.pdf');

        self::assertSame(201, $response->getStatusCode(), (string) $response->getBody());
        $media = self::json($response)['media'];
        self::assertIsArray($media);
        self::assertSame('document', $media['kind']);
        self::assertNull($media['thumb']);
        self::assertNull($media['width']);
    }

    public function testFilesOverTheSizeLimitAreRefused(): void
    {
        $user = $this->createUser();
        $file = (string) tempnam(sys_get_temp_dir(), 'zenith-test-');

        try {
            file_put_contents($file, str_repeat('x', 200));
            self::assertValidationError(fn () => $this->limitedService(100, 1000)->store($file, 'big.png', $user), 'larger than 100 bytes');

            file_put_contents($file, self::png(50, 50));
            self::assertValidationError(fn () => $this->limitedService(1_000_000, 1000)->store($file, 'wide.png', $user), 'too large (50 × 50 pixels)');
        } finally {
            unlink($file);
        }
        self::assertSame(0, Media::query()->count());
    }

    public function testTheLibraryFiltersBySearchAndKind(): void
    {
        $this->signIn($this->createUser());
        $this->upload('/admin/media', self::png(10, 10), 'sunset.png');
        $this->upload('/admin/media', self::png(10, 10), 'logo.png');
        $this->upload('/admin/media', self::pdf(), 'menu.pdf');

        $documents = self::json($this->visit('/admin/media?type=document'))['props'];
        $search = self::json($this->request('GET', '/admin/media/library?q=sun'));

        self::assertIsArray($documents);
        self::assertSame(['menu.pdf'], array_column($documents['items'], 'name'));
        self::assertSame(['all' => 3, 'image' => 2, 'document' => 1, 'audio' => 0, 'video' => 0], $documents['counts']);
        self::assertSame(['sunset.png'], array_column($search['items'], 'name'));
    }

    public function testAuthorsSeeEveryFileButChangeOnlyTheirOwn(): void
    {
        $admin = $this->createUser();
        $this->signIn($admin);
        $shared = self::json($this->upload('/admin/media', self::png(10, 10), 'logo.png'))['media'];
        self::assertIsArray($shared);

        $this->signIn($this->createUser('author', 'author@example.test'));
        $own = self::json($this->upload('/admin/media', self::png(10, 10), 'mine.png'))['media'];
        self::assertIsArray($own);
        $library = self::json($this->request('GET', '/admin/media/library'));

        self::assertSame([['mine.png', true], ['logo.png', false]], array_map(
            static fn (array $item): array => [$item['name'], $item['can_change']],
            $library['items'],
        ));
        self::assertSame(403, $this->post("/admin/media/{$shared['id']}", ['alt' => 'Changed'])->getStatusCode());
        self::assertSame(403, $this->post("/admin/media/{$shared['id']}/delete")->getStatusCode());
        self::assertSame(200, $this->post("/admin/media/{$own['id']}", ['alt' => 'My picture'])->getStatusCode());
        self::assertSame('My picture', Media::find($own['id'])?->getAttribute('alt'));
    }

    public function testUsersWithoutMediaPermissionsAreTurnedAway(): void
    {
        $this->createUser();
        $role = new Role();
        $role->forceFill(['name' => 'reviewer', 'label' => 'Reviewer', 'permissions' => ['admin.access']])->save();
        $this->signIn($this->createUser('reviewer', 'reviewer@example.test'));

        self::assertSame(403, $this->visit('/admin/media')->getStatusCode());
        self::assertSame(403, $this->upload('/admin/media', self::png(10, 10), 'x.png')->getStatusCode());
    }

    public function testDeletingAFileRemovesItAndShowsWhereItWasUsed(): void
    {
        $this->signIn($this->createUser());
        $media = self::json($this->upload('/admin/media', self::png(1600, 900), 'cover.png'))['media'];
        self::assertIsArray($media);
        $post = new Post();
        $post->forceFill(['type' => 'post', 'title' => 'Uses it', 'slug' => 'uses-it', 'status' => 'draft', 'featured_image' => $media['url']])->save();
        $page = new Post();
        $page->forceFill(['type' => 'page', 'title' => 'Also', 'slug' => 'also', 'status' => 'draft', 'body' => '<p><img src="' . $media['sizes']['medium']['url'] . '"></p>'])->save();
        $stored = Media::find($media['id']);
        self::assertInstanceOf(Media::class, $stored);
        $files = $stored->files();

        $details = self::json($this->request('GET', "/admin/media/{$media['id']}"))['media'];
        $response = $this->post("/admin/media/{$media['id']}/delete", ['back' => '/admin/media?type=image']);

        self::assertIsArray($details);
        self::assertSame(2, $details['usage']);
        self::assertSame(['redirect' => '/admin/media?type=image'], self::json($response));
        self::assertNull(Media::find($media['id']));
        self::assertCount(3, $files);
        foreach ($files as $path) {
            self::assertFileDoesNotExist(self::UPLOADS . '/' . $path);
        }
    }

    public function testChangesReturnOnlyToTheMediaLibrary(): void
    {
        $this->signIn($this->createUser());
        $media = self::json($this->upload('/admin/media', self::png(10, 10), 'a.png'))['media'];
        self::assertIsArray($media);

        $response = $this->post("/admin/media/{$media['id']}", ['alt' => 'A', 'back' => 'https://evil.test/']);

        self::assertSame(['redirect' => '/admin/media'], self::json($response));
    }

    private function limitedService(int $maxSize, int $maxPixels): MediaService
    {
        return new MediaService(
            $this->service(MediaStorage::class),
            new ImageResizer(),
            $this->service(Connection::class),
            $maxSize,
            $maxPixels,
            ['image/png' => 'png'],
            [],
        );
    }

    private static function assertValidationError(callable $action, string $message): void
    {
        try {
            $action();
            self::fail('Expected a validation error.');
        } catch (ValidationException $e) {
            self::assertStringContainsString($message, $e->errors()['file'] ?? '');
        }
    }

    /**
     * @param positive-int $width
     * @param positive-int $height
     */
    private static function png(int $width, int $height): string
    {
        $image = imagecreatetruecolor($width, $height);
        imagefilledrectangle($image, 0, 0, intdiv($width, 2), $height, (int) imagecolorallocate($image, 200, 60, 40));
        ob_start();
        imagepng($image);

        return (string) ob_get_clean();
    }

    private static function pdf(): string
    {
        return "%PDF-1.4\n1 0 obj << /Type /Catalog /Pages 2 0 R >> endobj\n"
            . "2 0 obj << /Type /Pages /Kids [] /Count 0 >> endobj\n"
            . "trailer << /Root 1 0 R >>\n%%EOF\n";
    }

    private static function removeDirectory(string $directory): void
    {
        if (!is_dir($directory)) {
            return;
        }
        $items = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST,
        );
        foreach ($items as $item) {
            $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
        }
        rmdir($directory);
    }
}
