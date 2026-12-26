<?php

namespace App\Console\Commands;

use App\Enums\EventStatus;
use App\Enums\Role;
use App\Enums\Screening;
use App\Models\Event;
use App\Models\Photo;
use App\Models\User;
use App\Services\PhotoStore;
use Illuminate\Console\Command;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;

/**
 * Brings in a gathering that was organized somewhere else (an email, a shared
 * photo album) from a folder: event.json for the details, photos/ for the
 * album. event.json can also name the cover picture and split the album into
 * chapters by the time each one starts. The folder stays out of the repository, since it is a real family's.
 * Safe to run again: the event is matched by title and start, and pictures
 * already in its album are skipped.
 */
class ImportEvent extends Command
{
    protected $signature = 'event:import {folder : Holds event.json and, optionally, photos/} {--host= : Email of the host’s login (default: the first admin)}';

    protected $description = 'Add an event and its album from a folder';

    public function handle(PhotoStore $store): int
    {
        $folder = rtrim($this->argument('folder'), '/');
        $details = File::exists("{$folder}/event.json") ? json_decode(File::get("{$folder}/event.json"), true) : null;
        if (! is_array($details)) {
            $this->error("No readable event.json in {$folder}.");

            return self::FAILURE;
        }

        $check = Validator::make($details, [
            'title' => ['required', 'string', 'max:255'],
            'starts_at' => ['required', 'date'],
            'ends_at' => ['nullable', 'date', 'after:starts_at'],
            'location' => ['nullable', 'string', 'max:255'],
            'address' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'cover' => ['nullable', 'string'],
            'chapters' => ['nullable', 'array'],
            'chapters.*.title' => ['required', 'string', 'max:120'],
            'chapters.*.story' => ['nullable', 'string', 'max:1000'],
            'chapters.*.from' => ['required', 'date'],
        ]);
        if ($check->fails()) {
            collect($check->errors()->all())->each(fn (string $e) => $this->error($e));

            return self::FAILURE;
        }

        $host = $this->option('host')
            ? User::query()->where('email', strtolower($this->option('host')))->first()
            : User::query()->where('role', Role::Admin)->oldest('id')->first();
        if (! $host) {
            $this->error('No login found for the host. Make one with family:admin first.');

            return self::FAILURE;
        }

        $fields = $check->validated();
        $event = Event::query()->firstOrCreate(
            ['title' => $fields['title'], 'starts_at' => Carbon::parse($fields['starts_at'])],
            [...collect($fields)->except(['title', 'starts_at', 'cover', 'chapters'])->all(), 'status' => EventStatus::Published, 'host_id' => $host->id],
        );
        $this->info(($event->wasRecentlyCreated ? 'Added' : 'Found')." “{$event->title}”.");

        // Chapters only when the album has none, so a host's own arrangement is never touched.
        $chapters = collect();
        if (! $event->chapters()->exists()) {
            $chapters = collect($fields['chapters'] ?? [])->sortBy(fn (array $c) => Carbon::parse($c['from']))->values()
                ->map(fn (array $c, int $i) => [
                    'from' => Carbon::parse($c['from']),
                    'id' => $event->chapters()->create(['title' => $c['title'], 'story' => $c['story'] ?? null, 'position' => $i + 1])->id,
                ]);
        }

        $have = Photo::query()->where('event_id', $event->id)->get()
            ->map(fn (Photo $p) => hash('sha256', (string) Storage::disk($p->disk)->get($p->path)))->flip();
        $added = $held = $skipped = 0;

        foreach ($this->pictures("{$folder}/photos") as [$path, $takenAt]) {
            $hash = hash_file('sha256', $path);
            if ($have->has($hash)) {
                $skipped++;

                continue;
            }
            $photo = $store->store(new UploadedFile($path, basename($path), test: true), $event->host, [
                'event_id' => $event->id,
                'chapter_id' => $takenAt ? ($chapters->last(fn (array $c) => $c['from']->lte($takenAt))['id'] ?? null) : null,
                'taken_on' => ($takenAt ?? $event->starts_at)->toDateString(),
            ]);
            $have->put($hash, true);
            $added++;
            if (basename($path) === ($fields['cover'] ?? null) && ! $event->cover_photo_id) {
                $event->update(['cover_photo_id' => $photo->id]);
            }
            $held += $photo->screening === Screening::Held ? 1 : 0;
        }

        $this->info("Photos: {$added} added, {$skipped} already there.");
        if ($held) {
            $this->warn("{$held} are waiting for a host to check them at ".route('review'));
        }
        $this->line(route('events.show', $event));

        return self::SUCCESS;
    }

    /**
     * The album in the order it was shot; files with no date go last, by name.
     *
     * @return list<array{string, ?Carbon}>
     */
    private function pictures(string $folder): array
    {
        if (! File::isDirectory($folder)) {
            return [];
        }

        return collect(File::files($folder))
            ->filter(fn ($f) => in_array(strtolower($f->getExtension()), ['jpg', 'jpeg', 'png', 'webp', 'mp4', 'mov'], true))
            ->map(fn ($f) => [$f->getPathname(), $this->takenAt($f->getPathname())])
            ->sortBy(fn (array $p) => ($p[1]?->format('YmdHis') ?? '99999999999999').basename($p[0]))
            ->values()->all();
    }

    /** From the camera's own stamp, or a file name like 20261224-143000.mp4 (clips carry no stamp we can read). */
    private function takenAt(string $path): ?Carbon
    {
        $isJpeg = in_array(strtolower(pathinfo($path, PATHINFO_EXTENSION)), ['jpg', 'jpeg'], true);
        $stamp = $isJpeg && function_exists('exif_read_data') ? ((@exif_read_data($path) ?: [])['DateTimeOriginal'] ?? null) : null;
        if ($stamp) {
            return rescue(fn () => Carbon::createFromFormat('Y:m:d H:i:s', $stamp), null, false);
        }

        return preg_match('/(20\d{6})[-_](\d{6})/', basename($path), $m)
            ? rescue(fn () => Carbon::createFromFormat('YmdHis', $m[1].$m[2]), null, false)
            : null;
    }
}
