<?php

namespace App\Http\Middleware;

use App\Enums\Screening;
use App\Models\Photo;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /** @var string */
    protected $rootView = 'app';

    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();

        return [
            ...parent::share($request),
            'auth' => [
                'user' => $user ? [
                    'id' => $user->id,
                    'name' => $user->name,
                    'person_id' => $user->person_id,
                    'role' => $user->role->value,
                    'has_password' => $user->hasPassword(),
                    'can_host' => $user->canHost(),
                    // Photos the image filter is holding for a host to look at.
                    'to_review' => $user->canHost() ? Photo::query()->where('screening', Screening::Held->value)->count() : 0,
                ] : null,
            ],
            'flash' => ['status' => fn () => $request->session()->get('status')],
        ];
    }
}
