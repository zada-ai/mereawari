<?php

namespace App\Support\BulkImport;

/**
 * Lets an adapter look up an uploaded ZIP of pictures. A picture is found either by the file name the seller wrote in
 * the `image_file` column (a wrong name is an error, so a typo is never silent) or, when that is blank, by the
 * product's own name (its SKU or item name).
 */
trait UsesPictureArchive
{
    protected ?PictureArchive $archive = null;

    public function usePictures(?PictureArchive $archive): void
    {
        $this->archive = $archive;
    }

    /**
     * @param  list<string>  $fallbackNames  names to try when image_file is blank, best first
     * @return list<string> picture file names in the ZIP; empty when the ZIP has nothing for this product
     *
     * @throws ImportRowException when image_file names a picture that is not there
     */
    protected function archiveFiles(string $explicit, array $fallbackNames, int $max = 1): array
    {
        $explicit = trim($explicit);
        if ($explicit !== '') {
            if (! $this->archive) {
                throw new ImportRowException(['image_file is filled in, but no ZIP of pictures was uploaded with this file.']);
            }
            $files = [];
            foreach (array_filter(array_map('trim', explode('|', $explicit))) as $name) {
                $found = $this->archive->find($name);
                if ($found === null) {
                    throw new ImportRowException(["image_file \"$name\" was not found in the uploaded ZIP."]);
                }
                $files[] = $found;
            }
            $files = array_values(array_unique($files));
            if (count($files) > $max) {
                throw new ImportRowException(["image_file lists ".count($files)." pictures; at most $max for this item."]);
            }

            return $files;
        }

        if (! $this->archive) {
            return [];
        }
        foreach ($fallbackNames as $name) {
            if (($found = $this->archive->find($name)) !== null) {
                return [$found];
            }
        }

        return [];
    }
}
