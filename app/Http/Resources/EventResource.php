<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class EventResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'category' => $this->category,
            'description' => $this->description,
            'starts_at' => $this->starts_at,
            'ends_at' => $this->ends_at,
            'venue' => $this->venue,
            'directions' => $this->directions,
            'theme' => $this->theme,
            'speaker' => $this->speaker,
            'organizer' => $this->organizer,
            'target_age_categories' => $this->target_age_categories,
            'registration_required' => $this->registration_required,
            'fee' => $this->fee,
            'currency' => $this->currency,
            'capacity' => $this->capacity,
            'registration_deadline' => $this->registration_deadline,
            'poster_path' => $this->poster_path,
            'status' => $this->status,
            'contact_name' => $this->contact_name,
            'contact_phone' => $this->contact_phone,
            'contact_email' => $this->contact_email,
            'registration_count' => $this->when(isset($this->registrations_count), $this->registrations_count),
        ];
    }
}
