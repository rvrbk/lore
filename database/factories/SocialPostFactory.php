<?php

namespace Database\Factories;

use App\Models\SocialPost;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Auth;

/**
 * @extends Factory<SocialPost>
 */
class SocialPostFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => Auth::id() ?? User::factory(),
            'project' => 'job-scout',
            'subject' => fake()->sentence(3),
            'body' => fake()->paragraph(),
            'graphic' => [
                'layout' => 'flow',
                'kicker' => 'How it works',
                'title' => fake()->sentence(4),
                'takeaway' => fake()->sentence(5),
                'items' => [['icon' => 'search', 'label' => 'Find a job'], ['icon' => 'document', 'label' => 'Draft a CV']],
            ],
            'scheduled_at' => now()->addDays(3),
        ];
    }

    /** Due now, with the preview sent long enough ago to publish. */
    public function due(): static
    {
        return $this->state(['scheduled_at' => now()->subMinute(), 'previewed_at' => now()->subDay()]);
    }
}
