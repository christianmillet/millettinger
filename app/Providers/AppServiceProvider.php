<?php

namespace App\Providers;

use App\Models\Event;
use App\Models\Household;
use App\Models\Person;
use App\Models\Photo;
use App\Models\Tribe;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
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
        ]);
    }
}
