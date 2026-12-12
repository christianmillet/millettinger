<x-mail::message>
# You're invited: {{ $event->title }}

**{{ $when }}**@if($event->location) · {{ $event->location }}@endif


{{ $host }} would love for you to come.

<x-mail::button :url="$url">
See the invitation & RSVP
</x-mail::button>

The button signs you in and opens the event page. Come back to the same page during the event for photos and the live stream, and afterward to see everything.

</x-mail::message>
