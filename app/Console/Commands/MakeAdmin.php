<?php

namespace App\Console\Commands;

use App\Enums\Role;
use App\Mail\SignInLink;
use App\Models\Person;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;

/**
 * The way in on a fresh server: makes (or promotes) an admin login, with the
 * person behind it, and prints a sign-in link. Everyone after that is added
 * from the site.
 */
class MakeAdmin extends Command
{
    protected $signature = 'family:admin {email} {first_name?} {last_name?} {--send : Email the sign-in link too}';

    protected $description = 'Create or promote an admin login and print a sign-in link';

    public function handle(): int
    {
        $email = strtolower(trim($this->argument('email')));
        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->error('That doesn’t look like an email address.');

            return self::FAILURE;
        }

        $user = User::query()->where('email', $email)->first();

        if ($user) {
            $user->update(['role' => Role::Admin]);
            $this->info("{$user->name} is now an admin.");
        } else {
            $first = $this->argument('first_name') ?? $this->ask('First name');
            $last = $this->argument('last_name') ?? $this->ask('Last name');
            $person = Person::query()->where('email', $email)->first()
                ?? Person::create(['first_name' => $first, 'last_name' => $last, 'email' => $email]);
            $user = User::create(['name' => $person->displayName(), 'email' => $email, 'person_id' => $person->id, 'role' => Role::Admin]);
            $this->info("Created admin {$user->name}.");
        }

        $link = URL::temporarySignedRoute('login.link', now()->addMinutes(30), ['user' => $user]);
        $this->line("Sign-in link (30 minutes): {$link}");

        if ($this->option('send')) {
            Mail::to($user->email)->send(new SignInLink($user));
            $this->info('Sent.');
        }

        return self::SUCCESS;
    }
}
