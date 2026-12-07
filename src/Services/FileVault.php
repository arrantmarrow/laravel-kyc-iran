<?php
declare(strict_types=1);

namespace KycIran\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use KycIran\Models\KycFile;

/** Stores documents encrypted on a private disk. Names are random, so a path reveals nothing about the user. */
final class FileVault
{
    private const TYPES = [
        'image' => ['image/jpeg' => 'jpg', 'image/png' => 'png'],
        'video' => ['video/mp4' => 'mp4', 'video/webm' => 'webm'],
    ];

    private function disk()
    {
        return Storage::disk((string) config('kyc.storage.disk', 'local'));
    }

    public function store(int $userId, string $step, string $type, UploadedFile $file): KycFile
    {
        $max = (int) config($type === 'video' ? 'kyc.storage.max_video_kb' : 'kyc.storage.max_image_kb') * 1024;
        if (!$file->isValid() || $file->getSize() > $max) {
            throw ValidationException::withMessages(['file' => __('kyc::messages.file_size')]);
        }
        $real = (new \finfo(FILEINFO_MIME_TYPE))->file($file->getRealPath());   // never trust the client's mime
        if (!isset(self::TYPES[$type][$real])) {
            throw ValidationException::withMessages(['file' => __('kyc::messages.file_type')]);
        }
        $bytes = (string) file_get_contents($file->getRealPath());
        $path = trim((string) config('kyc.storage.path', 'kyc'), '/') . '/' . Str::random(40) . '.bin';
        $this->disk()->put($path, Crypt::encryptString($bytes));

        $old = KycFile::where('user_id', $userId)->where('step', $step)->first();
        $old && $this->disk()->delete($old->path);
        return KycFile::updateOrCreate(['user_id' => $userId, 'step' => $step], [
            'path' => $path, 'mime' => $real, 'size' => strlen($bytes), 'sha256' => hash('sha256', $bytes),
        ]);
    }

    public function read(KycFile $file): string
    {
        return Crypt::decryptString($this->disk()->get($file->path));
    }

    public function delete(KycFile $file): void
    {
        $this->disk()->delete($file->path);
        $file->delete();
    }

    public function deleteForUser(int $userId): void
    {
        KycFile::where('user_id', $userId)->get()->each(fn (KycFile $f) => $this->delete($f));
    }
}
