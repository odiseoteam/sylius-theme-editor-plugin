<?php

declare(strict_types=1);

namespace Odiseo\SyliusThemeEditorPlugin\Content;

use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\File\File;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\String\Slugger\SluggerInterface;

/** Images uploaded from the editor, kept in a public directory. */
final class MediaLibrary
{
    private const MAX_SIZE = 5 * 1024 * 1024;

    private const EXTENSIONS = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif', 'image/avif' => 'avif'];

    public function __construct(
        private readonly string $directory,
        private readonly string $publicPath,
        private readonly SluggerInterface $slugger,
    ) {
    }

    /** In bytes: the limit of the editor, or the one of PHP when it is lower. */
    public function maxSize(): int
    {
        return (int) min(self::MAX_SIZE, UploadedFile::getMaxFilesize());
    }

    /** @return list<array{url: string, name: string, size: int}> newest first */
    public function all(): array
    {
        $files = [];
        foreach (is_dir($this->directory) ? (scandir($this->directory) ?: []) : [] as $name) {
            $path = $this->directory . '/' . $name;
            if (in_array(strtolower(pathinfo($name, \PATHINFO_EXTENSION)), self::EXTENSIONS, true) && is_file($path)) {
                $files[] = ['modified' => (int) filemtime($path), 'item' => $this->describe($path)];
            }
        }
        usort($files, static fn (array $a, array $b): int => $b['modified'] <=> $a['modified']);

        return array_column($files, 'item');
    }

    /**
     * @return array{url: string, name: string, size: int}
     *
     * @throws FileTooLargeException
     * @throws InvalidImageException
     */
    public function store(UploadedFile $file): array
    {
        // First what PHP says of the upload: a file it rejected is not there to be read.
        if (in_array($file->getError(), [\UPLOAD_ERR_INI_SIZE, \UPLOAD_ERR_FORM_SIZE], true) || ($file->isValid() && $file->getSize() > $this->maxSize())) {
            throw new FileTooLargeException('The file is too large.');
        }

        if (!$file->isValid()) {
            throw new InvalidImageException('The file did not arrive.');
        }

        return $this->describe($file->move($this->directory, $this->name($file, $file->getClientOriginalName()))->getPathname());
    }

    /**
     * Adds an image that is already in the server, and leaves the original where it is.
     *
     * @return array{url: string, name: string, size: int}
     *
     * @throws InvalidImageException
     */
    public function import(string $path): array
    {
        $target = $this->directory . '/' . $this->name(new File($path), basename($path));
        (new Filesystem())->copy($path, $target);

        return $this->describe($target);
    }

    /** The name an image is kept with: the same image always gets the same one. */
    private function name(File $file, string $originalName): string
    {
        $extension = self::EXTENSIONS[(string) $file->getMimeType()] ?? null;
        if (null === $extension || false === @getimagesize($file->getPathname())) {
            throw new InvalidImageException('The file is not an accepted image.');
        }

        $base = strtolower($this->slugger->slug(pathinfo($originalName, \PATHINFO_FILENAME))->slice(0, 60)->toString());

        return sprintf('%s-%s.%s', '' === $base ? 'image' : $base, substr(hash_file('sha256', $file->getPathname()) ?: uniqid(), 0, 8), $extension);
    }

    /** @return array{url: string, name: string, size: int} */
    private function describe(string $path): array
    {
        return ['url' => rtrim($this->publicPath, '/') . '/' . basename($path), 'name' => basename($path), 'size' => (int) filesize($path)];
    }
}
