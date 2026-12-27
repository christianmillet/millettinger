<x-mail::message>
# Hi {{ $user->name }},

@if ($for === \App\Mail\SignInLink::JOIN)
You've been added to {{ config('app.name') }}, our private place for family events, photos and the family tree. Tap the button and choose a password to join. After that you stay signed in.
@elseif ($for === \App\Mail\SignInLink::PASSWORD)
Tap the button to choose a new password.
@else
Tap the button to sign in.
@endif

<x-mail::button :url="$url">
{{ match ($for) { \App\Mail\SignInLink::JOIN => 'Join '.config('app.name'), \App\Mail\SignInLink::PASSWORD => 'Choose a new password', default => 'Sign in' } }}
</x-mail::button>

The link works for {{ $lasts }}.@if ($for !== \App\Mail\SignInLink::JOIN) If you didn't ask for it, you can ignore this email.@endif


</x-mail::message>
