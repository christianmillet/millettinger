<?php

namespace App\Http\Requests;

use App\Enums\EventStatus;
use App\Models\Event;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveEventRequest extends FormRequest
{
    public function authorize(): bool
    {
        $event = $this->route('event');

        return $event ? $this->user()->can('update', $event) : $this->user()->can('create', Event::class);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:10000'],
            'starts_at' => ['required', 'date'],
            'ends_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
            'all_day' => ['boolean'],
            'location' => ['nullable', 'string', 'max:150'],
            'address' => ['nullable', 'string', 'max:255'],
            'stream_url' => ['nullable', 'url:https', 'max:500'],
            'is_virtual' => ['boolean'],
            'rsvp_deadline' => ['nullable', 'date', 'before_or_equal:starts_at'],
            'status' => ['required', Rule::enum(EventStatus::class)],
            'cover' => ['nullable', 'image', 'max:10240'],
            'honorees' => ['array'],
            'honorees.*' => ['integer', 'exists:people,id'],
            'guests' => ['array'],
            'guests.people' => ['array'],
            'guests.people.*' => ['integer', 'exists:people,id'],
            'guests.households' => ['array'],
            'guests.households.*' => ['integer', 'exists:households,id'],
            'guests.tribes' => ['array'],
            'guests.tribes.*' => ['integer', 'exists:tribes,id'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'title.required' => 'Give the event a name.',
            'starts_at.required' => 'Pick when the event starts.',
            'ends_at.after_or_equal' => 'The event can’t end before it starts.',
            'rsvp_deadline.before_or_equal' => 'The RSVP deadline should be before the event.',
            'stream_url.url' => 'The stream link should be a full https:// address (YouTube, Zoom, FaceTime…).',
            'cover.image' => 'The cover has to be an image.',
            'cover.max' => 'The cover image can be at most 10 MB.',
        ];
    }
}
