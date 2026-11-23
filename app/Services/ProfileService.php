<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

class ProfileService
{
    public function update(User $user, array $data): User
    {
        $fields = Arr::only($data, ['full_name', 'address']);
        $avatar = $data['avatar'] ?? null;
        $removeAvatar = in_array($data['remove_avatar'] ?? false, [true, '1'], true);
        $disk = Storage::disk(config('filesystems.image_disk', 'public'));
        $filename = $avatar?->hashName();
        $newPath = $filename === null ? null : 'avatars/'.$filename;

        try {
            if ($avatar !== null && $disk->putFileAs('avatars', $avatar, $filename, 'public') === false) {
                throw new RuntimeException('Không thể lưu ảnh đại diện.');
            }

            return DB::transaction(function () use ($user, $fields, $newPath, $removeAvatar, $disk): User {
                $profile = User::query()->lockForUpdate()->findOrFail($user->getKey());
                $oldPath = $profile->avatar_url;
                $profile->forceFill($fields);

                if ($newPath !== null || $removeAvatar) {
                    $profile->avatar_url = $newPath;
                }

                if (! $profile->save()) {
                    throw new RuntimeException('Không thể cập nhật hồ sơ.');
                }

                if (is_string($oldPath) && $oldPath !== $profile->avatar_url && preg_match('~\Aavatars/[a-z0-9_-]+\.(?:jpe?g|png|webp)\z~i', $oldPath)) {
                    DB::afterCommit(fn () => $this->deleteAvatar($disk, $oldPath, checkReferences: true));
                }

                return $profile;
            }, 3);
        } catch (Throwable $exception) {
            if ($newPath !== null) {
                $this->deleteAvatar($disk, $newPath);
            }

            throw $exception;
        }
    }

    private function deleteAvatar(Filesystem $disk, string $path, bool $checkReferences = false): void
    {
        try {
            if ($checkReferences && User::query()->where('avatar_url', $path)->exists()) {
                return;
            }

            if (! $disk->delete($path)) {
                Log::warning('Không thể xóa ảnh đại diện.', ['path' => $path]);
            }
        } catch (Throwable $exception) {
            Log::warning('Không thể xóa ảnh đại diện.', ['path' => $path, 'exception' => $exception]);
        }
    }
}
