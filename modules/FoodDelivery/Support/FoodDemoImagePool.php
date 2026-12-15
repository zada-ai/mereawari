<?php

namespace Modules\FoodDelivery\Support;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class FoodDemoImagePool
{
    /** @var array<string, list<string>> */
    private array $files = [];

    /** @var array<string, int> */
    private array $indexes = [];

    public function __construct(private readonly ?string $basePath)
    {
        if ($this->basePath && is_dir($this->basePath)) {
            $this->files = [
                'cuisines' => $this->collectFiles('cuisines'),
                'store_logos' => $this->collectFiles('stores/logos'),
                'store_banners' => $this->collectFiles('stores/banners'),
                'menu_items' => $this->collectFiles('menu-items'),
            ];
        }
    }

    public function hasImages(): bool
    {
        return collect($this->files)->flatten()->isNotEmpty();
    }

    public function summary(): array
    {
        return [
            'path' => $this->basePath,
            'cuisines' => count($this->files['cuisines'] ?? []),
            'store_logos' => count($this->files['store_logos'] ?? []),
            'store_banners' => count($this->files['store_banners'] ?? []),
            'menu_items' => count($this->files['menu_items'] ?? []),
        ];
    }

    public function nextCuisineImage(): ?string
    {
        return $this->importNext('cuisines', 'cuisines');
    }

    public function nextStoreLogo(): ?string
    {
        return $this->importNext('store_logos', 'stores', 'logo');
    }

    public function nextStoreBanner(): ?string
    {
        return $this->importNext('store_banners', 'stores', 'banner');
    }

    public function nextMenuItemImage(): ?string
    {
        return $this->importNext('menu_items', 'menu-items');
    }

    public function importNamed(?string $relativePath, string $poolKey, string $storageDir, ?string $prefix = null): ?string
    {
        if (! $relativePath || ! $this->basePath) {
            return $this->importNext($poolKey, $storageDir, $prefix);
        }

        $absolute = $this->basePath.'/'.ltrim($relativePath, '/');

        if (! is_file($absolute)) {
            return $this->importNext($poolKey, $storageDir, $prefix);
        }

        return $this->copyToStorage($absolute, $storageDir, $prefix);
    }

  /**
   * @return list<string>
   */
    private function collectFiles(string $relativeDir): array
    {
        $directory = $this->basePath.'/'.ltrim($relativeDir, '/');

        if (! is_dir($directory)) {
            return [];
        }

        return collect(File::files($directory))
            ->filter(fn ($file) => in_array(strtolower($file->getExtension()), ['jpg', 'jpeg', 'png', 'webp', 'gif'], true))
            ->sortBy(fn ($file) => $file->getFilename())
            ->map(fn ($file) => $file->getPathname())
            ->values()
            ->all();
    }

    private function importNext(string $poolKey, string $storageDir, ?string $prefix = null): ?string
    {
        $files = $this->files[$poolKey] ?? [];

        if ($files === []) {
            return null;
        }

        $index = $this->indexes[$poolKey] ?? 0;
        $path = $files[$index % count($files)];
        $this->indexes[$poolKey] = $index + 1;

        return $this->copyToStorage($path, $storageDir, $prefix);
    }

    private function copyToStorage(string $sourcePath, string $storageDir, ?string $prefix = null): string
    {
        $extension = strtolower(pathinfo($sourcePath, PATHINFO_EXTENSION) ?: 'jpg');
        $filename = ($prefix ? $prefix.'_' : '').Str::uuid()->toString().'.'.$extension;
        $target = 'uploads/food/'.$storageDir.'/'.$filename;

        Storage::disk('local')->put($target, file_get_contents($sourcePath));

        return $filename;
    }
}
