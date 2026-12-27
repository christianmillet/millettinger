<x-mail::message>
# Hi {{ $user->name }},

Your {{ config('app.name') }} password was just saved. Sign in any time with this email address and that password.

If this wasn't you, go to the sign-in page and choose "Forgot password?" to set a new one. That signs out every other device.

<x-mail::button :url="route('login')">
Go to {{ config('app.name') }}
</x-mail::button>

</x-mail::message>
