<?php

namespace App\Models;

use App\Enums\BatchStatus;
use App\Enums\Screening;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A pile of photos being sorted for an event's album. New uploads wait here
 * as drafts only their uploader can see, until the uploader has gone over
 * what Claude recommends. An "album" batch does the same looking over photos
 * already in the album, only to choose their highlights.
 */
#[Fillable(['event_id', 'user_id', 'kind', 'status', 'moments', 'by_hand'])]
class PhotoBatch extends Model
{
    protected $attributes = ['kind' => 'upload', 'status' => 'open', 'by_hand' => false];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['status' => BatchStatus::class, 'moments' => 'array', 'by_hand' => 'boolean'];
    }

    /** @return BelongsTo<Event, $this> */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isAlbum(): bool
    {
        return $this->kind === 'album';
    }

    /** @return Builder<Photo> What there is to sort: this batch's drafts, or everything showing in the album. */
    public function pile(): Builder
    {
        return $this->isAlbum()
            ? Photo::query()->where('event_id', $this->event_id)->whereIn('screening', Screening::shown())->whereNull('hidden_at')
            : Photo::query()->where('batch_id', $this->id)->where('screening', Screening::Draft->value);
    }

    /** The host names the parts of the day; whoever brings the first photos may too, while the album has none. */
    public function mayAddMoments(): bool
    {
        return $this->user->can('update', $this->event) || ! $this->event->chapters()->exists();
    }
}
