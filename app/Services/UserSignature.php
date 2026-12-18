<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * A person's own signature, saved once on their profile (drawn, or an uploaded photo/scan) and
 * copied into every inspection they choose to sign with it. It lives on the private disk, is only
 * ever shown to its owner, and is stored as a plain PNG no bigger than 800×300 pixels.
 */
class UserSignature
{
    public const MAX_BYTES = 600_000;

    private const MAX_WIDTH = 800;

    private const MAX_HEIGHT = 300;

    public function has(User $user): bool
    {
        return $user->signature_path && Storage::disk('local')->exists($user->signature_path);
    }

    public function bytes(User $user): ?string
    {
        return $this->has($user) ? Storage::disk('local')->get($user->signature_path) : null;
    }

    public function dataUri(User $user): ?string
    {
        $png = $this->bytes($user);

        return $png === null ? null : 'data:image/png;base64,'.base64_encode($png);
    }

    /** Save a signature drawn on the pad (a PNG data URL). */
    public function storeDrawn(User $user, string $dataUrl): void
    {
        if (! str_starts_with($dataUrl, 'data:image/png;base64,') || strlen($dataUrl) > self::MAX_BYTES * 1.4) {
            $this->invalid();
        }
        $bytes = base64_decode(substr($dataUrl, 22), true);
        $this->save($user, $bytes === false ? $this->invalid() : $this->normalise($bytes));
    }

    /** Save an uploaded picture of a signature (PNG, JPEG or WebP). */
    public function storeUpload(User $user, UploadedFile $file): void
    {
        $bytes = $file->get();
        if ($bytes === false || $bytes === '' || strlen($bytes) > 4_000_000) {
            $this->invalid();
        }
        $this->save($user, $this->normalise($bytes));
    }

    public function forget(User $user): void
    {
        if ($user->signature_path) {
            Storage::disk('local')->delete($user->signature_path);
        }
        $user->forceFill(['signature_path' => null, 'signature_saved_at' => null])->save();
    }

    /** Re-draw whatever arrived as a clean opaque PNG (white background), or refuse it. */
    private function normalise(string $bytes): string
    {
        $info = @getimagesizefromstring($bytes);
        if (! $info || ! in_array($info[2], [IMAGETYPE_PNG, IMAGETYPE_JPEG, IMAGETYPE_WEBP], true) || $info[0] < 20 || $info[1] < 10 || $info[0] > 6000 || $info[1] > 6000) {
            $this->invalid();
        }
        if (! function_exists('imagecreatefromstring')) {
            // Without GD only a small plain PNG can be kept as it is.
            if ($info[2] !== IMAGETYPE_PNG || strlen($bytes) > self::MAX_BYTES) {
                $this->invalid();
            }

            return $bytes;
        }
        $src = @imagecreatefromstring($bytes);
        if (! $src) {
            $this->invalid();
        }
        [$w, $h] = [imagesx($src), imagesy($src)];
        $scale = min(1, self::MAX_WIDTH / $w, self::MAX_HEIGHT / $h);
        [$nw, $nh] = [max(1, (int) round($w * $scale)), max(1, (int) round($h * $scale))];
        $dst = imagecreatetruecolor($nw, $nh);
        imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255));
        imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);
        ob_start();
        imagepng($dst, null, 6);
        $png = (string) ob_get_clean();

        return strlen($png) > self::MAX_BYTES ? $this->invalid() : $png;
    }

    private function save(User $user, string $png): void
    {
        $path = 'signatures/user-'.$user->id.'.png';
        Storage::disk('local')->put($path, $png);
        $user->forceFill(['signature_path' => $path, 'signature_saved_at' => now()])->save();
    }

    private function invalid(): never
    {
        throw ValidationException::withMessages(['signature' => __('ui.profile.signature_invalid')]);
    }
}
