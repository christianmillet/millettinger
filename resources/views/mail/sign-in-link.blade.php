<x-mail::message>
# Hi {{ $user->name }},

Tap the button to sign in. No password needed.

<x-mail::button :url="$url">
Sign in
</x-mail::button>

The link works for {{ $minutes }} minutes. If you didn't ask for it, you can ignore this email.

</x-mail::message>
