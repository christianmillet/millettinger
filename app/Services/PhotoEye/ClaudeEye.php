<?php

namespace App\Services\PhotoEye;

use Anthropic\Client;
use App\Models\Chapter;
use App\Models\Event;
use App\Models\Photo;
use GuzzleHttp\Client as Http;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Intervention\Image\Drivers\Gd\Driver;
use Intervention\Image\ImageManager;
use Psr\Http\Client\ClientInterface;
use RuntimeException;

/**
 * Claude goes over the photos. It is sent small copies with nothing else
 * attached (no location, no file name) and is asked about the picture, never
 * who is in it: telling people apart is left to the family's own tags.
 */
class ClaudeEye implements PhotoEye
{
    /** Long edge of the copy Claude sees: enough for eyes in a group shot, about 1,000 tokens each. */
    private const EDGE = 1024;

    private const ISSUES = ['blurry', 'eyes_closed', 'bad_framing', 'too_dark_or_bright', 'blocked', 'awkward_expression', 'accidental', 'private'];

    private readonly Client $client;

    public function __construct(string $key, private readonly string $model, ?ClientInterface $http = null)
    {
        $this->client = new Client(apiKey: $key, requestOptions: [
            'transporter' => $http ?? new Http(['timeout' => 90]),
            'maxRetries' => 1,
        ]);
    }

    public function sees(): bool
    {
        return true;
    }

    public function look(Collection $photos, Event $event): array
    {
        $content = [];
        foreach ($photos as $photo) {
            $content[] = ['type' => 'text', 'text' => "Photo {$photo->id}".($photo->taken_at ? ', taken '.$photo->taken_at->format('g:i:s A') : '')];
            $content[] = ['type' => 'image', 'source' => ['type' => 'base64', 'mediaType' => 'image/jpeg', 'data' => base64_encode($this->copy($photo))]];
        }
        $content[] = ['type' => 'text', 'text' => "These photos are from “{$event->title}”. Judge every one of them."];

        $answer = $this->ask(<<<'PROMPT'
            You help a family choose which of their snapshots go in an event's shared album. These are phone photos by ordinary people, so judge them as family memories, not as professional work: a warm, real moment that is a little imperfect beats a sharp photo of nothing.

            For every photo, give:
            - keep: whether it belongs in the album. Leave out photos that are clearly blurry, badly framed, accidental, or where the main person's eyes are shut. Keep a flawed photo when it is the only one of something that matters.
            - better: when this photo is essentially the same shot as another one in this set (same people, same pose or setup, moments apart), the number of the best take. Choose the best take by open eyes, expressions and sharpness, looking at every face in a group. The best take itself, and any photo that is not a repeat, gets null. Different people, or the same people doing something different, is not a repeat.
            - score: 1 to 10 for how much the family will enjoy it. 8 and up is for photos that could stand for the whole event.
            - issues: what is wrong with it, if anything. Use "private" for something its subject would not want shared, such as someone undressed, or a document, card or screen with personal details.
            - about: what is happening, in under 15 words, for someone who will sort the photos into parts of the day without seeing them. Mention activity, place and roughly how many people. Describe people only by role or clothing; never guess anyone's name.
            - spotlight: true only when one person (or a couple) is plainly being celebrated, such as blowing out candles, being toasted, or opening a present while others watch.
            PROMPT, $content, [
            'type' => 'object',
            'properties' => ['photos' => ['type' => 'array', 'items' => [
                'type' => 'object',
                'properties' => [
                    'photo' => ['type' => 'integer'],
                    'keep' => ['type' => 'boolean'],
                    'better' => ['anyOf' => [['type' => 'integer'], ['type' => 'null']]],
                    'score' => ['type' => 'integer'],
                    'issues' => ['type' => 'array', 'items' => ['type' => 'string', 'enum' => self::ISSUES]],
                    'about' => ['type' => 'string'],
                    'spotlight' => ['type' => 'boolean'],
                ],
                'required' => ['photo', 'keep', 'better', 'score', 'issues', 'about', 'spotlight'],
                'additionalProperties' => false,
            ]]],
            'required' => ['photos'],
            'additionalProperties' => false,
        ], 'low');

        $ids = $photos->pluck('id');

        return collect($answer['photos'])->whereIn('photo', $ids)->mapWithKeys(fn (array $p) => [$p['photo'] => [
            'keep' => $p['keep'] && ! in_array('private', $p['issues'], true),
            'score' => max(1, min(10, $p['score'])),
            'issues' => array_values(array_unique($p['issues'])),
            'about' => str($p['about'])->limit(160)->toString(),
            'better' => $p['better'] !== $p['photo'] && $ids->contains($p['better']) ? $p['better'] : null,
            'spotlight' => $p['spotlight'],
        ]])->all();
    }

    public function arrange(Collection $photos, Event $event, Collection $chapters, bool $mayAdd): array
    {
        $when = fn (Photo $p) => $p->taken_at?->format('M j g:i A') ?? 'time unknown';
        $have = $chapters->map(function (Chapter $c) {
            $times = $c->photos->pluck('taken_at')->filter()->sort();

            return "Moment {$c->id}: {$c->title}".($times->isNotEmpty() ? " ({$times->first()->format('M j g:i A')} to {$times->last()->format('g:i A')})" : '');
        });
        $lines = $photos->map(fn (Photo $p) => implode(' | ', array_filter([
            $p->id, $when($p), 'score '.($p->score ?? '?'), $p->kind === 'video' ? 'a video clip' : ($p->look['about'] ?? null),
            ($p->look['spotlight'] ?? false) ? 'someone is being celebrated' : null,
            $p->chapter_id ? "already in moment {$p->chapter_id}" : null,
        ])));
        $add = $mayAdd
            ? 'Use an existing moment wherever one fits, and add a new one only for a part of the day none of them covers. A whole event usually has 3 to 6 moments, and a small set of photos may be just one.'
            : 'Use only the existing moments. Leave out photos that fit none of them.';
        $honor = $event->honorees->isNotEmpty() ? ' This event is in someone’s honor, so favor photos where someone is being celebrated.' : '';

        $answer = $this->ask(<<<PROMPT
            You arrange a family's event album so it tells the story of the day instead of being an endless wall. You are given one line for each photo, in the order taken.

            Sort the photos into moments: parts of the day a guest would remember, such as Arrivals, Dinner, Opening presents, After the party. Go by what is happening first and the time second. {$add} Titles are 1 to 4 plain words, with no names or dates you were not given. Give existing moments their number; give a new one null. Put each photo in at most one moment.

            Then choose the highlights: for each moment, the 4 to 8 photos that tell it best (fewer when it is small). Favor high scores, but choose for variety, so different people, groups and things happening are all seen and no two highlights look alike.{$honor}
            PROMPT, [['type' => 'text', 'text' => implode("\n", [
            "Event: {$event->title}, ".$event->starts_at->format('M j g:i A'),
            '', 'Existing moments:', ...($have->isEmpty() ? ['none yet'] : $have->all()),
            '', 'Photos:', ...$lines->all(),
        ])]], [
            'type' => 'object',
            'properties' => [
                'moments' => ['type' => 'array', 'items' => [
                    'type' => 'object',
                    'properties' => [
                        'existing' => ['anyOf' => [['type' => 'integer'], ['type' => 'null']]],
                        'title' => ['type' => 'string'],
                        'photos' => ['type' => 'array', 'items' => ['type' => 'integer']],
                    ],
                    'required' => ['existing', 'title', 'photos'],
                    'additionalProperties' => false,
                ]],
                'highlights' => ['type' => 'array', 'items' => ['type' => 'integer']],
            ],
            'required' => ['moments', 'highlights'],
            'additionalProperties' => false,
        ], 'medium');

        $left = $photos->pluck('id')->flip();
        $moments = [];
        foreach ($answer['moments'] as $moment) {
            $chapter = $chapters->firstWhere('id', $moment['existing']);
            $mine = collect($moment['photos'])->filter(fn (int $id) => $left->has($id))->unique()->values();
            if ((! $chapter && ! $mayAdd) || $mine->isEmpty() || blank($chapter?->title ?? $moment['title'])) {
                continue;
            }
            $left = $left->except($mine);
            $moments[] = ['title' => $chapter?->title ?? str($moment['title'])->limit(120, '')->toString(), 'chapter_id' => $chapter?->id, 'photos' => $mine->all()];
        }

        return ['moments' => $moments, 'highlights' => collect($answer['highlights'])->intersect($photos->pluck('id'))->unique()->values()->all()];
    }

    /**
     * @param  list<array<string, mixed>>  $content
     * @param  array<string, mixed>  $schema
     * @return array<string, mixed>
     */
    private function ask(string $system, array $content, array $schema, string $effort): array
    {
        $message = $this->client->beta->messages->create(
            model: $this->model,
            maxTokens: 16000,
            system: $system,
            messages: [['role' => 'user', 'content' => $content]],
            outputConfig: ['effort' => $effort, 'format' => ['type' => 'json_schema', 'schema' => $schema]],
            fallbacks: 'default',
            betas: ['server-side-fallback-2026-07-01'],
        );
        if ($message->stopReason !== 'end_turn') {
            throw new RuntimeException("Claude gave no usable answer ({$message->stopReason}).");
        }
        $text = collect($message->content)->filter(fn ($block) => $block->type === 'text')->map(fn ($block) => $block->text)->join('');

        return json_decode($text, true, flags: JSON_THROW_ON_ERROR);
    }

    /** A small upright copy, re-made from the pixels so nothing the camera wrote goes along. */
    private function copy(Photo $photo): string
    {
        $image = (new ImageManager(new Driver))->read((string) Storage::disk($photo->disk)->get($photo->path))->orient();

        return (string) $image->scaleDown(self::EDGE, self::EDGE)->toJpeg(80);
    }
}
