<?php

declare(strict_types=1);

namespace Tests\Odiseo\SyliusThemeEditorPlugin\Unit\Content;

use Odiseo\SyliusThemeEditorPlugin\Content\FileTooLargeException;
use Odiseo\SyliusThemeEditorPlugin\Content\InvalidImageException;
use Odiseo\SyliusThemeEditorPlugin\Content\MediaLibrary;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\String\Slugger\AsciiSlugger;

final class MediaLibraryTest extends TestCase
{
    private string $path;

    protected function setUp(): void
    {
        $this->path = (string) tempnam(sys_get_temp_dir(), 'te_');
    }

    protected function tearDown(): void
    {
        unlink($this->path);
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

    public function testTheLimitIsTheLowestOfPhpAndTheEditor(): void
    {
        self::assertSame((int) min(5 * 1024 * 1024, UploadedFile::getMaxFilesize()), $this->library()->maxSize());
    }

    private function library(): MediaLibrary
    {
        return new MediaLibrary(sys_get_temp_dir() . '/te_media', '/media', new AsciiSlugger());
    }
}
