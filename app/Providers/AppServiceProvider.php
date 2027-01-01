<?php

namespace App\Providers;

use App\Models\Chapter;
use App\Models\Event;
use App\Models\Household;
use App\Models\Moment;
use App\Models\Person;
use App\Models\Pet;
use App\Models\Photo;
use App\Models\Place;
use App\Models\Tribe;
use App\Models\User;
use App\Services\PhotoEye\ClaudeEye;
use App\Services\PhotoEye\PhotoEye;
use App\Services\PhotoEye\PlainEye;
use App\Services\PhotoFilter\HoldForReview;
use App\Services\PhotoFilter\NoFilter;
use App\Services\PhotoFilter\PhotoFilter;
use App\Services\PhotoFilter\Sightengine;
use App\Support\SharedNames;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(SharedNames::class);
        $this->app->singleton(PhotoFilter::class, fn () => match (config('services.photo_filter.driver')) {
            'sightengine' => new Sightengine(
                (string) config('services.sightengine.user'),
                (string) config('services.sightengine.secret'),
                (float) config('services.photo_filter.threshold', 0.5),
            ),
            'off' => new NoFilter,
            default => new HoldForReview,
        });
        $this->app->singleton(PhotoEye::class, fn () => filled(config('services.photo_eye.key'))
            ? new ClaudeEye((string) config('services.photo_eye.key'), (string) config('services.photo_eye.model'))
            : new PlainEye);
    }

    public function boot(): void
    {
        Relation::enforceMorphMap([
            'person' => Person::class,
            'household' => Household::class,
            'tribe' => Tribe::class,
            'user' => User::class,
            'event' => Event::class,
            'photo' => Photo::class,
            'moment' => Moment::class,
            'pet' => Pet::class,
            'place' => Place::class,
            'chapter' => Chapter::class,
        ]);
    }
}
