<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use RuntimeException;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    use RefreshDatabase;

    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMB/axnC1sAAAAASUVORK5CYII=';

    protected function setUp(): void
    {
        parent::setUp();

        config(['filesystems.image_disk' => 'public']);
        Storage::fake('public', ['url' => 'http://localhost/storage']);
    }

    public function test_profile_and_all_update_transports_require_a_token(): void
    {
        $this->getJson('/api/v1/me')->assertUnauthorized()->assertJsonPath('code', 'UNAUTHENTICATED');
        $this->patchJson('/api/v1/me', ['address' => 'Đà Nẵng'])->assertUnauthorized();
        $this->multipart(['avatar' => $this->avatar()])->assertUnauthorized();
        $this->multipart(['_method' => 'PATCH', 'avatar' => $this->avatar()])->assertUnauthorized();

        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_authenticated_account_can_access_and_partially_update_its_own_profile(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create(['full_name' => 'Người khác']);
        $this->withToken($user->createToken('test', ['*'], now()->addDay())->plainTextToken);

        $this->assertFalse($user->can('view', $other));
        $this->assertFalse($user->can('update', $other));
        $this->getJson('/api/v1/me')->assertOk()->assertExactJson(['data' => [
            'id' => $user->id,
            'full_name' => $user->full_name,
            'email' => $user->email,
            'role' => 'user',
            'avatar_url' => null,
            'address' => null,
        ]]);

        $this->patchJson('/api/v1/me', ['full_name' => '  Nguyễn An  ', 'address' => 'Đà Nẵng'])
            ->assertOk()
            ->assertJsonPath('data.full_name', 'Nguyễn An')
            ->assertJsonPath('data.address', 'Đà Nẵng');
        $this->patchJson('/api/v1/me', ['address' => null])
            ->assertOk()
            ->assertJsonPath('data.full_name', 'Nguyễn An')
            ->assertJsonPath('data.email', $user->email)
            ->assertJsonPath('data.address', null);

        $this->assertDatabaseHas('users', ['id' => $user->id, 'full_name' => 'Nguyễn An', 'address' => null]);
        $this->assertDatabaseHas('users', ['id' => $other->id, 'full_name' => 'Người khác']);
    }

    public function test_avatar_can_be_uploaded_kept_replaced_and_removed(): void
    {
        $user = User::factory()->create();
        $this->withToken($user->createToken('test', ['*'], now()->addDay())->plainTextToken);
        $disk = Storage::disk('public');

        $uploaded = $this->multipart(['avatar' => $this->avatar()])->assertOk();
        $firstPath = $user->fresh()->avatar_url;
        $this->assertStringStartsWith('avatars/', $firstPath);
        $uploaded->assertJsonPath('data.avatar_url', $disk->url($firstPath));
        $disk->assertExists($firstPath);

        $this->patchJson('/api/v1/me', ['address' => 'Hà Nội', 'remove_avatar' => false])
            ->assertOk()
            ->assertJsonPath('data.avatar_url', $disk->url($firstPath));
        $this->multipart(['remove_avatar' => '0'])
            ->assertOk()
            ->assertJsonPath('data.avatar_url', $disk->url($firstPath));

        $replaced = $this->multipart(['_method' => 'PATCH', 'avatar' => $this->avatar()])->assertOk();
        $secondPath = $user->fresh()->avatar_url;
        $this->assertNotSame($firstPath, $secondPath);
        $replaced
            ->assertJsonPath('data.avatar_url', $disk->url($secondPath))
            ->assertJsonPath('data.address', 'Hà Nội');
        $disk->assertExists($secondPath);
        $disk->assertMissing($firstPath);

        $this->multipart(['remove_avatar' => '1'])->assertOk()->assertJsonPath('data.avatar_url', null);
        $disk->assertMissing($secondPath);
        $this->assertDatabaseHas('users', ['id' => $user->id, 'avatar_url' => null]);
    }

    public function test_profile_rejects_protected_fields_wrong_flags_and_invalid_files(): void
    {
        $user = User::factory()->create();
        $this->withToken($user->createToken('test', ['*'], now()->addDay())->plainTextToken);

        $this->patchJson('/api/v1/me', [
            'email' => 'other@example.test',
            'password' => 'new-password',
            'role' => 'admin',
            'user_id' => $user->id,
            'avatar_url' => 'avatars/forged.png',
        ])->assertUnprocessable()->assertJsonValidationErrors(['email', 'password', 'role', 'user_id', 'avatar_url']);
        $this->patchJson('/api/v1/me', ['remove_avatar' => '1'])
            ->assertUnprocessable()->assertJsonValidationErrors('remove_avatar');
        $this->patchJson('/api/v1/me')->assertUnprocessable()->assertJsonValidationErrors('payload');
        $this->postJson('/api/v1/me', ['full_name' => 'Nguyễn An'])
            ->assertUnprocessable()->assertJsonValidationErrors('payload');
        $this->multipart(['_method' => 'PATCH', 'remove_avatar' => 'true'])
            ->assertUnprocessable()->assertJsonValidationErrors('remove_avatar');
        $this->multipart(['avatar' => $this->avatar(), 'remove_avatar' => '1'])
            ->assertUnprocessable()->assertJsonValidationErrors('avatar');

        $text = UploadedFile::fake()->createWithContent('forged.jpg', 'Tệp văn bản, không phải ảnh.');
        $forgedImage = new UploadedFile($text->getPathname(), 'forged.jpg', 'image/jpeg', null, true);
        $this->multipart(['avatar' => $forgedImage])->assertUnprocessable()->assertJsonValidationErrors('avatar');
        $this->multipart(['avatar' => UploadedFile::fake()->create('large.png', 5121, 'image/png')])
            ->assertUnprocessable()->assertJsonValidationErrors('avatar');

        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_avatar_written_before_database_failure_is_removed_after_rollback(): void
    {
        $user = User::factory()->create();
        $user->forceFill(['avatar_url' => 'avatars/old.png', 'address' => 'Hà Nội'])->save();
        $this->withToken($user->createToken('test', ['*'], now()->addDay())->plainTextToken);
        $disk = Storage::disk('public');
        $disk->put('avatars/old.png', 'Ảnh cũ');

        $newFileWasWritten = false;
        User::updated(function (User $profile) use ($disk, &$newFileWasWritten): void {
            $newFileWasWritten = $profile->avatar_url !== 'avatars/old.png' && $disk->exists($profile->avatar_url);

            throw new RuntimeException('Mô phỏng lỗi sau khi ghi hồ sơ.');
        });

        $this->multipart(['avatar' => $this->avatar(), 'address' => 'Đà Nẵng'])
            ->assertInternalServerError()
            ->assertJsonPath('code', 'INTERNAL_ERROR');

        $this->assertTrue($newFileWasWritten);
        $this->assertSame(['avatars/old.png'], $disk->allFiles());
        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'avatar_url' => 'avatars/old.png',
            'address' => 'Hà Nội',
        ]);
    }

    private function multipart(array $data): TestResponse
    {
        return $this->post('/api/v1/me', $data, [
            'Accept' => 'application/json',
            'Content-Type' => 'multipart/form-data; boundary=eventhub',
        ]);
    }

    private function avatar(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('avatar.png', base64_decode(self::PNG, true));
    }
}
