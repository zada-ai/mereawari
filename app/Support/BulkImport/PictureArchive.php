<?php

namespace App\Support\BulkImport;

use Illuminate\Validation\ValidationException;
use ZipArchive;

/**
 * A ZIP of product pictures, read in memory and never unpacked to disk (so folder tricks like "../" cannot reach
 * anything). Pictures are found by file name: the name without folders or extension, ignoring case, so "RICE-5KG.jpg",
 * "photos/rice-5kg.PNG" and "RICE-5KG" all answer to the name "RICE-5KG". Junk a Mac or Windows adds ("__MACOSX",
 * ".DS_Store", "Thumbs.db") is skipped, and every picture is checked when it is read.
 */
class PictureArchive
{
    public const MAX_ENTRIES = 10000;

    public const MAX_TOTAL_BYTES = 209715200;

    public const MAX_FILE_BYTES = 2097152;

    private const EXTENSIONS = ['jpg', 'jpeg', 'png', 'webp', 'gif'];

    private const MIMES = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif'];

    /** @var array<string, int> lower(name without extension) => zip index (first one wins) */
    private array $byStem = [];

    /** @var array<string, int> lower(full file name) => zip index */
    private array $byName = [];

    /** @var array<int, string> zip index => file name as written in the zip */
    private array $names = [];

    /** @var array<int, true> zip indexes handed out by find() */
    private array $used = [];

    /** @var list<string> */
    private array $duplicates = [];

    private function __construct(private readonly ZipArchive $zip)
    {
    }

    public static function supported(): bool
    {
        return class_exists(ZipArchive::class);
    }

    /** @throws ValidationException when the file is not a usable ZIP of pictures */
    public static function open(string $path, int $maxEntries = self::MAX_ENTRIES, int $maxTotalBytes = self::MAX_TOTAL_BYTES): self
    {
        if (! self::supported()) {
            throw ValidationException::withMessages(['pictures' => 'This server cannot read ZIP files (the PHP "zip" extension is missing).']);
        }
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            throw ValidationException::withMessages(['pictures' => 'The pictures file is not a valid ZIP.']);
        }
        if ($zip->numFiles > $maxEntries) {
            $zip->close();
            throw ValidationException::withMessages(['pictures' => "The ZIP holds too many files ($maxEntries at most). Split it and upload the parts one by one."]);
        }

        $self = new self($zip);
        $total = 0;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $stat = $zip->statIndex($i);
            $total += (int) ($stat['size'] ?? 0);
            if ($total > $maxTotalBytes) {
                $zip->close();
                throw ValidationException::withMessages(['pictures' => 'The pictures are too large when unpacked ('.round($maxTotalBytes / 1048576).' MB at most). Split the ZIP.']);
            }
            $self->index($i, (string) ($stat['name'] ?? ''));
        }

        return $self;
    }

    private function index(int $i, string $path): void
    {
        $path = str_replace('\\', '/', $path);
        if ($path === '' || str_ends_with($path, '/') || str_starts_with($path, '__MACOSX/') || str_contains($path, '/__MACOSX/')) {
            return;
        }
        $file = basename($path);
        $extension = strtolower(pathinfo($file, PATHINFO_EXTENSION));
        if ($file === '' || $file[0] === '.' || ! in_array($extension, self::EXTENSIONS, true)) {
            return;
        }

        $stem = self::normalise(pathinfo($file, PATHINFO_FILENAME));
        if (isset($this->byStem[$stem])) {
            $this->duplicates[] = $path;

            return;
        }
        $this->byStem[$stem] = $i;
        $this->byName[self::normalise($file)] = $i;
        $this->names[$i] = $file;
    }

    private static function normalise(string $name): string
    {
        return mb_strtolower(trim(preg_replace('/\s+/u', ' ', $name)));
    }

    /** Count of pictures in the ZIP that can be matched. */
    public function count(): int
    {
        return count($this->names);
    }

    /** Whether a picture answers to this name, without claiming it. */
    public function has(string $name): bool
    {
        return $this->lookup($name) !== null;
    }

    /** The picture answering to this name (marked as used), or null. @return string|null the zip entry's file name */
    public function find(string $name): ?string
    {
        $i = $this->lookup($name);
        if ($i === null) {
            return null;
        }
        $this->used[$i] = true;

        return $this->names[$i];
    }

    private function lookup(string $name): ?int
    {
        $name = str_replace('\\', '/', trim($name));
        $key = self::normalise(basename($name));

        return $this->byName[$key] ?? $this->byStem[$key] ?? null;
    }

    public function matched(): int
    {
        return count($this->used);
    }

    /** @return list<string> pictures nobody asked for, plus same-named duplicates that were set aside */
    public function unmatched(): array
    {
        $left = [];
        foreach ($this->names as $i => $file) {
            if (! isset($this->used[$i])) {
                $left[] = $file;
            }
        }

        return array_merge($left, array_map(fn ($d) => $d.' (same name as another picture)', $this->duplicates));
    }

    /**
     * The picture's bytes, once it passes: within the size cap, a real image, and one of the accepted types.
     *
     * @param  list<string>  $extensions  accepted extensions, e.g. ['jpg','png','webp']
     * @return array{0: string, 1: string} bytes and extension
     *
     * @throws ImageFetchException
     */
    public function read(string $file, array $extensions): array
    {
        $i = $this->lookup($file);
        if ($i === null) {
            throw new ImageFetchException('the picture is no longer in the ZIP');
        }
        $stat = $this->zip->statIndex($i);
        if ((int) ($stat['size'] ?? 0) > self::MAX_FILE_BYTES) {
            throw new ImageFetchException('the picture is larger than '.(self::MAX_FILE_BYTES / 1048576).' MB');
        }

        $stream = $this->zip->getStream($stat['name']);
        if (! $stream) {
            throw new ImageFetchException('the picture could not be read from the ZIP (is it password protected?)');
        }
        $data = stream_get_contents($stream, self::MAX_FILE_BYTES + 1);
        fclose($stream);
        if (strlen((string) $data) > self::MAX_FILE_BYTES) {
            throw new ImageFetchException('the picture is larger than '.(self::MAX_FILE_BYTES / 1048576).' MB');
        }

        $mime = @getimagesizefromstring((string) $data)['mime'] ?? null;
        $extension = $mime ? (self::MIMES[$mime] ?? null) : null;
        if (! $extension || ! in_array($extension, $extensions, true)) {
            throw new ImageFetchException('the file is not a '.strtoupper(implode(', ', $extensions)).' picture');
        }

        return [$data, $extension];
    }

    public function close(): void
    {
        $this->zip->close();
    }
}
