<?php

namespace App\Http\Controllers;

use App\Models\AudioAnnouncement;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

class AudioAnnouncementController extends Controller
{
    public function store(Request $request, string $event): RedirectResponse
    {
        $label = $this->eventLabel($event);
        $data = $request->validate([
            'audio' => ['required', 'file', 'mimes:mp3,wav,ogg', 'max:10240'],
        ]);

        $file = $data['audio'];
        $path = $file->store('audio-announcements', 'local');
        if (! $path) {
            throw new \RuntimeException('The audio clip could not be stored.');
        }

        $existing = AudioAnnouncement::where('event_key', $event)->first();

        try {
            AudioAnnouncement::updateOrCreate(
                ['event_key' => $event],
                [
                    'file_path' => $path,
                    'original_name' => Str::limit($file->getClientOriginalName(), 255, ''),
                    'mime_type' => $file->getMimeType() ?? 'application/octet-stream',
                    'updated_by' => $request->user()->id,
                ],
            );
        } catch (Throwable $exception) {
            Storage::disk('local')->delete($path);
            throw $exception;
        }

        if ($existing && $existing->file_path !== $path && ! Storage::disk('local')->delete($existing->file_path)) {
            Log::warning('An old audio announcement could not be removed after replacement.', [
                'event_key' => $event,
                'file_path' => $existing->file_path,
            ]);
        }

        return back()->with('success', $label.' announcement uploaded.');
    }

    public function play(string $event): BinaryFileResponse
    {
        $this->eventLabel($event);
        $announcement = AudioAnnouncement::where('event_key', $event)->firstOrFail();
        $disk = Storage::disk('local');
        abort_unless($disk->exists($announcement->file_path), 404, 'Audio clip file is missing.');

        return response()->file($disk->path($announcement->file_path), [
            'Content-Type' => $announcement->mime_type,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=300',
        ]);
    }

    public function destroy(string $event): RedirectResponse
    {
        $label = $this->eventLabel($event);
        $announcement = AudioAnnouncement::where('event_key', $event)->firstOrFail();
        $disk = Storage::disk('local');

        if ($disk->exists($announcement->file_path) && ! $disk->delete($announcement->file_path)) {
            throw new \RuntimeException('The audio clip file could not be removed.');
        }

        $announcement->delete();

        return back()->with('success', $label.' announcement removed.');
    }

    private function eventLabel(string $event): string
    {
        $events = config('rfid.audio_events', []);
        abort_unless(isset($events[$event]), 404);

        return $events[$event];
    }
}
