<?php

namespace Database\Factories;

use App\Models\Contact;
use App\Models\ContactInteraction;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ContactInteraction>
 */
class ContactInteractionFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'contact_id' => Contact::factory(),
            'happened_on' => today(),
            'channel' => 'linkedin',
            'note' => fake()->sentence(),
        ];
    }
}
