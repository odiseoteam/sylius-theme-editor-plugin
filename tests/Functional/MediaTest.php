<?php

declare(strict_types=1);

namespace Tests\Odiseo\SyliusThemeEditorPlugin\Functional;

use Symfony\Component\HttpFoundation\File\UploadedFile;

final class MediaTest extends ThemeEditorTestCase
{
    /** @var list<string> */
    private array $files = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->signInAsAdmin();
    }

    protected function tearDown(): void
    {
        array_map('unlink', array_filter($this->files, 'is_file'));
        parent::tearDown();
    }

    public function testAnImageIsStoredAndListed(): void
    {
        $this->upload($this->temporaryFile('png', self::png()), 'Summer Banner.png');

        self::assertResponseIsSuccessful();
        /** @var array{url: string, name: string} $item */
        $item = json_decode((string) $this->client->getResponse()->getContent(), true);
        $publicDirectory = static::getContainer()->getParameter('sylius_core.public_dir');
        self::assertIsString($publicDirectory);
        $this->files[] = $publicDirectory . $item['url'];
        self::assertMatchesRegularExpression('/^summer-banner-[0-9a-f]{8}\.png$/', $item['name']);

        $this->client->request('GET', '/admin/theme-editor/_media');
        self::assertStringContainsString($item['name'], (string) $this->client->getResponse()->getContent());
    }

    public function testAFileThatIsNotAnImageIsRejected(): void
    {
        $this->upload($this->temporaryFile('png', '<?php echo 1;'), 'photo.png');

        self::assertResponseStatusCodeSame(400);
    }

    private function upload(string $path, string $name): void
    {
        $csrf = $this->editorConfig()['csrf'];
        self::assertIsString($csrf);

        $this->client->request(
            'POST',
            '/admin/theme-editor/_media',
            files: ['file' => new UploadedFile($path, $name, test: true)],
            server: ['HTTP_X_CSRF_TOKEN' => $csrf, 'HTTP_ACCEPT' => 'application/json'],
        );
    }

    private function temporaryFile(string $extension, string $content): string
    {
        $path = sprintf('%s/te_%s.%s', sys_get_temp_dir(), bin2hex(random_bytes(4)), $extension);
        file_put_contents($path, $content);
        $this->files[] = $path;

        return $path;
    }

    private static function png(): string
    {
        return (string) base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==', true);
    }
}
