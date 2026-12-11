<?php

namespace Database\Factories;

use App\Models\Upload;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Upload>
 */
class UploadFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'workspace_id' => fn (array $attributes) => User::find($attributes['user_id'])->workspace_id,
            'title' => fake()->sentence(3),
            'path' => 'library/'.Str::random(40).'.pdf',
            'original_name' => 'file.pdf',
            'size' => 1024,
            'sha256' => hash('sha256', Str::random()),
        ];
    }
}
