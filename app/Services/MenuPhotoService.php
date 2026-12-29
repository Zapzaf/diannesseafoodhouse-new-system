<?php

namespace App\Services;

use App\Models\Menu;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Small copies of the dish photos (menu/thumbs/...) for the order screens, where
 * dozens of photos are shown at once and the full-size files are too slow.
 */
class MenuPhotoService
{
    private const THUMBNAIL_WIDTH = 360;

    private const THUMBNAIL_QUALITY = 75;

    /**
     * Where a stored menus.image value lives: a CDN URL, or, for older uploads,
     * a path on the public disk. Null for photos hosted anywhere else.
     *
     * @return array{0: string, 1: string}|null disk name and path
     */
    public function locate(?string $image): ?array
    {
        if (! $image) {
            return null;
        }

        $cdnUrl = rtrim((string) config('filesystems.disks.'.Menu::IMAGE_DISK.'.url'), '/').'/';

        if (Str::startsWith($image, $cdnUrl)) {
            return [Menu::IMAGE_DISK, rawurldecode(Str::after($image, $cdnUrl))];
        }

        return Str::startsWith($image, ['http://', 'https://']) ? null : ['public', $image];
    }

    /** URL of the small copy, or of the full photo while there is no small copy. */
    public function thumbnailUrl(Menu $menu): ?string
    {
        $location = $this->locate($menu->image);

        if ($location === null || ! $this->hasThumbnail($menu->image)) {
            return $menu->image_url;
        }

        [$disk, $path] = $location;
        $encodedPath = implode('/', array_map('rawurlencode', explode('/', $this->thumbnailPath($path))));

        return $disk === 'public'
            ? asset('storage/'.$encodedPath)
            : rtrim((string) config("filesystems.disks.{$disk}.url"), '/').'/'.$encodedPath;
    }

    public function hasThumbnail(?string $image): bool
    {
        $location = $this->locate($image);

        return $location !== null && Storage::disk($location[0])->exists($this->thumbnailPath($location[1]));
    }

    /** @throws \Throwable when the photo is missing or cannot be read as an image */
    public function createThumbnail(string $image): void
    {
        [$disk, $path] = $this->locate($image) ?? throw new RuntimeException('The photo is not stored on this server.');

        $contents = Storage::disk($disk)->get($path) ?? throw new RuntimeException('The photo file is missing.');
        $source = @imagecreatefromstring($contents);

        if ($source === false) {
            throw new RuntimeException('The file is not a readable image.');
        }

        $source = $this->applyOrientation($source, $contents);
        $width = min(self::THUMBNAIL_WIDTH, imagesx($source));
        $height = max(1, (int) round(imagesy($source) * $width / imagesx($source)));

        // JPEG has no transparency: put transparent photos on white.
        $thumbnail = imagecreatetruecolor($width, $height);
        imagefill($thumbnail, 0, 0, imagecolorallocate($thumbnail, 255, 255, 255));
        imagecopyresampled($thumbnail, $source, 0, 0, 0, 0, $width, $height, imagesx($source), imagesy($source));

        ob_start();
        imagejpeg($thumbnail, null, self::THUMBNAIL_QUALITY);
        $jpeg = (string) ob_get_clean();

        if (! Storage::disk($disk)->put($this->thumbnailPath($path), $jpeg)) {
            throw new RuntimeException('The small photo could not be saved.');
        }
    }

    public function deleteThumbnail(string $image): void
    {
        if ($this->hasThumbnail($image)) {
            [$disk, $path] = $this->locate($image);
            Storage::disk($disk)->delete($this->thumbnailPath($path));
        }
    }

    /** menu/Udon.jpg → menu/thumbs/Udon.jpg.jpg (the full name, so Udon.png cannot collide). */
    private function thumbnailPath(string $path): string
    {
        return dirname($path).'/thumbs/'.basename($path).'.jpg';
    }

    /** Phone photos are often stored sideways with a rotation flag, which GD ignores. */
    private function applyOrientation(\GdImage $source, string $contents): \GdImage
    {
        if (! function_exists('exif_read_data') || ! str_starts_with($contents, "\xFF\xD8")) {
            return $source;
        }

        $stream = fopen('php://temp', 'r+');
        fwrite($stream, $contents);
        rewind($stream);
        $exif = @exif_read_data($stream);
        fclose($stream);

        $angle = [3 => 180, 6 => -90, 8 => 90][$exif['Orientation'] ?? 0] ?? 0;

        return $angle === 0 ? $source : imagerotate($source, $angle, 0);
    }
}
