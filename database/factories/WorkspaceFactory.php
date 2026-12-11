<?php

namespace Database\Factories;

use App\Models\Workspace;
use App\Support\Modules;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Workspaces made by the factory have every module, like the operator's own, so that a test only turns things off when it is about that.
 *
 * @extends Factory<Workspace>
 */
class WorkspaceFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->company(),
            'modules' => Modules::keys(),
            'is_operator' => true,
        ];
    }

    /** A customer's workspace: only the core, and no internal modules. */
    public function customer(): static
    {
        return $this->state(['modules' => Modules::defaults(), 'is_operator' => false]);
    }

    /**
     * @param  list<string>  $modules  The optional modules to switch on besides the core.
     */
    public function withModules(array $modules): static
    {
        return $this->state(fn (array $attributes) => ['modules' => [...Modules::defaults(), ...$modules]]);
    }
}
