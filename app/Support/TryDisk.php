<?php

namespace App\Support;

use League\Flysystem\Config;
use League\Flysystem\FileAttributes;
use League\Flysystem\FilesystemAdapter;

/** The files of the office as they are, while what is written or removed stays in a folder that is thrown away. */
class TryDisk implements FilesystemAdapter
{
    /** @var array<string, true> */
    private array $gone = [];

    public function __construct(private readonly FilesystemAdapter $real, private readonly FilesystemAdapter $tried) {}

    private function of(string $path): FilesystemAdapter
    {
        return $this->tried->fileExists($path) ? $this->tried : $this->real;
    }

    public function fileExists(string $path): bool
    {
        return $this->tried->fileExists($path) || (! isset($this->gone[$path]) && $this->real->fileExists($path));
    }

    public function directoryExists(string $path): bool
    {
        return $this->tried->directoryExists($path) || $this->real->directoryExists($path);
    }

    public function write(string $path, string $contents, Config $config): void
    {
        $this->tried->write($path, $contents, $config);
    }

    public function writeStream(string $path, $contents, Config $config): void
    {
        $this->tried->writeStream($path, $contents, $config);
    }

    public function read(string $path): string
    {
        return $this->of($path)->read($path);
    }

    public function readStream(string $path)
    {
        return $this->of($path)->readStream($path);
    }

    public function delete(string $path): void
    {
        $this->tried->delete($path);
        $this->gone[$path] = true;
    }

    public function deleteDirectory(string $path): void
    {
        $this->tried->deleteDirectory($path);
    }

    public function createDirectory(string $path, Config $config): void
    {
        $this->tried->createDirectory($path, $config);
    }

    public function setVisibility(string $path, string $visibility): void {}

    public function visibility(string $path): FileAttributes
    {
        return $this->of($path)->visibility($path);
    }

    public function mimeType(string $path): FileAttributes
    {
        return $this->of($path)->mimeType($path);
    }

    public function lastModified(string $path): FileAttributes
    {
        return $this->of($path)->lastModified($path);
    }

    public function fileSize(string $path): FileAttributes
    {
        return $this->of($path)->fileSize($path);
    }

    public function listContents(string $path, bool $deep): iterable
    {
        yield from $this->real->listContents($path, $deep);
        yield from $this->tried->listContents($path, $deep);
    }

    public function move(string $source, string $destination, Config $config): void
    {
        $this->copy($source, $destination, $config);
        $this->delete($source);
    }

    public function copy(string $source, string $destination, Config $config): void
    {
        $this->tried->write($destination, $this->read($source), $config);
    }
}
