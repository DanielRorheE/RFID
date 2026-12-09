<?php

namespace Tests\Feature;

use App\Models\AudioAnnouncement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AudioAnnouncementTest extends TestCase
{
    use RefreshDatabase;

    public function test_authenticated_admin_can_upload_play_and_remove_a_private_audio_clip(): void
    {
        Storage::fake('local');
        $admin = User::factory()->create();
        $wav = $this->fakeWav();

        $this->actingAs($admin)
            ->post(route('audio-announcements.store', 'ON_USER_ID_SCANNED'), ['audio' => $wav])
            ->assertRedirect()
            ->assertSessionHas('success');

        $announcement = AudioAnnouncement::firstOrFail();
        $this->assertSame('ON_USER_ID_SCANNED', $announcement->event_key);
        $this->assertSame($admin->id, $announcement->updated_by);
        Storage::disk('local')->assertExists($announcement->file_path);

        $this->actingAs($admin)
            ->get(route('audio-announcements.play', $announcement->event_key))
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        $this->actingAs($admin)
            ->delete(route('audio-announcements.destroy', $announcement->event_key))
            ->assertRedirect()
            ->assertSessionHas('success');

        Storage::disk('local')->assertMissing($announcement->file_path);
        $this->assertDatabaseMissing('audio_announcements', ['id' => $announcement->id]);
    }

    public function test_audio_management_requires_authentication_and_rejects_unsupported_files(): void
    {
        Storage::fake('local');

        $this->get(route('audio-announcements.play', 'ON_USER_ID_SCANNED'))
            ->assertRedirect(route('login'));

        $this->actingAs(User::factory()->create())
            ->from(route('dashboard'))
            ->post(route('audio-announcements.store', 'ON_USER_ID_SCANNED'), [
                'audio' => UploadedFile::fake()->create('announcement.txt', 10, 'text/plain'),
            ])
            ->assertRedirect(route('dashboard'))
            ->assertSessionHasErrors('audio');

        $this->assertDatabaseCount('audio_announcements', 0);
    }

    public function test_dashboard_renders_audio_settings_for_authenticated_users(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Audio announcements')
            ->assertSee('Enable audio')
            ->assertSee('ON_USER_ID_SCANNED')
            ->assertSee('Hello! Please tap your card to borrow.')
            ->assertSee('Borrow confirmed.')
            ->assertSee('To return, please tap twice.')
            ->assertSee('Return confirmed. Salamat!')
            ->assertSee("localStorage.getItem('rfid-audio-enabled') !== 'false'", false)
            ->assertSee("localStorage.setItem('rfid-audio-enabled', 'true')", false)
            ->assertSee('Test announcement');
    }

    private function fakeWav(): UploadedFile
    {
        $sample = str_repeat("\x80", 16);
        $wav = 'RIFF'.pack('V', 36 + strlen($sample))
            .'WAVEfmt '.pack('VvvVVvv', 16, 1, 1, 8000, 8000, 1, 8)
            .'data'.pack('V', strlen($sample)).$sample;

        return UploadedFile::fake()->createWithContent('guidelines.wav', $wav);
    }
}
