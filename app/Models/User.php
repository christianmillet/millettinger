<?php

namespace App\Models;

use App\Enums\Role;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'email', 'person_id', 'role'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'role' => Role::class,
        ];
    }

    /** @return BelongsTo<Person, $this> */
    public function person(): BelongsTo
    {
        return $this->belongsTo(Person::class);
    }

    /** Their name as others read it, told apart from anyone who shares it. */
    public function label(): string
    {
        return $this->person?->label() ?? $this->name;
    }

    /** A member who has finished joining; until then an emailed link is their only way in. */
    public function hasPassword(): bool
    {
        return filled($this->password);
    }

    public function isAdmin(): bool
    {
        return $this->role === Role::Admin;
    }

    /** Hosts create events and build guest lists; admins can too. */
    public function canHost(): bool
    {
        return in_array($this->role, [Role::Admin, Role::Host], true);
    }
}
