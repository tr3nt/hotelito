<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Hotel;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

/**
 * Saves and removes the logo of a hotel in the `public` disk, always under the hotel's own folder
 * (`hotels/{hotel_id}/logo_{timestamp}.{ext}`) and never keeping more than one file per hotel.
 */
class HotelLogoService
{
    private const DISK = 'public';

    /**
     * Stores the uploaded image as the hotel's logo and deletes the previous file.
     * The extension is the one that matches the real type of the file, not the name the browser sent.
     *
     * @throws RuntimeException When the file cannot be written.
     */
    public function store(Hotel $hotel, UploadedFile $file): void
    {
        $disk = Storage::disk(self::DISK);
        $previousPath = $hotel->logo_path;

        $path = $disk->putFileAs("hotels/{$hotel->id}", $file, 'logo_'.now()->timestamp.'.'.$file->extension());

        if ($path === false) {
            throw new RuntimeException('The logo could not be saved.');
        }

        try {
            $hotel->update(['logo_path' => $path]);
        } catch (Throwable $exception) {
            if ($path !== $previousPath) {
                $disk->delete($path);
            }

            throw $exception;
        }

        // An upload in the same second with the same type reuses the name: nothing else to delete.
        if (filled($previousPath) && $previousPath !== $path) {
            $disk->delete($previousPath);
        }
    }

    /**
     * Deletes the hotel's logo file, if any, and clears its path.
     */
    public function remove(Hotel $hotel): void
    {
        if (blank($hotel->logo_path)) {
            return;
        }

        Storage::disk(self::DISK)->delete($hotel->logo_path);

        $hotel->update(['logo_path' => null]);
    }
}
