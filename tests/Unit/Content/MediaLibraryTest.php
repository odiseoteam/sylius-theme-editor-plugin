<?php

declare(strict_types=1);

namespace Tests\Odiseo\SyliusThemeEditorPlugin\Unit\Content;

use Odiseo\SyliusThemeEditorPlugin\Content\FileTooLargeException;
use Odiseo\SyliusThemeEditorPlugin\Content\InvalidImageException;
use Odiseo\SyliusThemeEditorPlugin\Content\MediaLibrary;
use Odiseo\SyliusThemeEditorPlugin\Content\SvgInspector;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\String\Slugger\AsciiSlugger;

final class MediaLibraryTest extends TestCase
{
    private const SVG = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 10 10"><path d="M0 0h10v10z"/></svg>';

    private string $path;

    private string $directory;

    protected function setUp(): void
    {
        $this->path = (string) tempnam(sys_get_temp_dir(), 'te_');
        $this->directory = sys_get_temp_dir() . '/te_media_' . bin2hex(random_bytes(4));
    }

    protected function tearDown(): void
    {
        if (is_file($this->path)) {
            unlink($this->path);
        }
        array_map('unlink', glob($this->directory . '/*') ?: []);
        if (is_dir($this->directory)) {
            rmdir($this->directory);
        }
    }

    public function testAFileOverThePhpLimitIsTooLarge(): void
    {
        // PHP leaves no file behind: only its name and the error.
        $this->expectException(FileTooLargeException::class);

        $this->library()->store(new UploadedFile('', 'photo.jpg', null, \UPLOAD_ERR_INI_SIZE, true));
    }

    public function testAFileOverTheEditorLimitIsTooLarge(): void
    {
        $file = fopen($this->path, 'w');
        self::assertIsResource($file);
        fseek($file, $this->library()->maxSize());
        fwrite($file, 'x');
        fclose($file);

        $this->expectException(FileTooLargeException::class);

        $this->library()->store(new UploadedFile($this->path, 'photo.jpg', test: true));
    }

    public function testAFileThatIsNotAnImageIsInvalid(): void
    {
        file_put_contents($this->path, '<?php echo 1;');

        $this->expectException(InvalidImageException::class);

        $this->library()->store(new UploadedFile($this->path, 'photo.jpg', test: true));
    }

    public function testAnInterruptedUploadIsInvalid(): void
    {
        $this->expectException(InvalidImageException::class);

        $this->library()->store(new UploadedFile('', 'photo.jpg', null, \UPLOAD_ERR_PARTIAL, true));
    }

    public function testACleanSvgIsStoredAndListed(): void
    {
        file_put_contents($this->path, self::SVG);

        $item = $this->library()->store(new UploadedFile($this->path, 'Logo.svg', test: true));

        self::assertMatchesRegularExpression('/^logo-[0-9a-f]{8}\.svg$/', $item['name']);
        self::assertContains($item['name'], array_column($this->library()->all(), 'name'));
    }

    public function testAnSvgWithCodeIsRejectedAndNothingIsWritten(): void
    {
        file_put_contents($this->path, '<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"/>');

        try {
            $this->library()->store(new UploadedFile($this->path, 'logo.svg', test: true));
            self::fail('It was stored.');
        } catch (InvalidImageException) {
        }

        self::assertSame([], $this->library()->all());
    }

    public function testTheExtensionComesFromTheContentNotTheName(): void
    {
        file_put_contents($this->path, self::SVG);
        self::assertStringEndsWith('.svg', $this->library()->store(new UploadedFile($this->path, 'photo.png', test: true))['name']);

        file_put_contents($this->path, (string) base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==', true));
        self::assertStringEndsWith('.png', $this->library()->store(new UploadedFile($this->path, 'x.svg', test: true))['name']);
    }

    public function testTheLimitIsTheLowestOfPhpAndTheEditor(): void
    {
        self::assertSame((int) min(5 * 1024 * 1024, UploadedFile::getMaxFilesize()), $this->library()->maxSize());
    }

    private function library(): MediaLibrary
    {
        return new MediaLibrary($this->directory, '/media', new AsciiSlugger(), new SvgInspector());
    }
}
