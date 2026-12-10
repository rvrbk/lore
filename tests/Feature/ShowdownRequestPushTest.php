<?php

namespace Tests\Feature;

use App\Models\Task;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ShowdownRequestPushTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_character_request_becomes_a_todo_card(): void
    {
        config(['services.verbeek_ug.token' => 'secret-token']);

        $this->postJson(route('api.showdown.requests.store'), [
            'character' => 'Napoleon',
            'note' => 'Against Gandalf please',
            'display_name' => 'Sam',
            'show_name' => true,
        ], ['Authorization' => 'Bearer secret-token'])->assertCreated();

        $task = Task::firstOrFail();
        $this->assertSame('Showdown character request: Napoleon', $task->title);
        $this->assertSame('todo', $task->status);
        $this->assertSame("Note: Against Gandalf please\nFrom: Sam (name may be shown in the gallery)", $task->description);
    }

    public function test_the_push_is_refused_without_the_right_token_or_when_unconfigured(): void
    {
        $payload = ['character' => 'Napoleon'];

        $this->postJson(route('api.showdown.requests.store'), $payload)->assertStatus(503);

        config(['services.verbeek_ug.token' => 'secret-token']);
        $this->postJson(route('api.showdown.requests.store'), $payload)->assertUnauthorized();
        $this->postJson(route('api.showdown.requests.store'), $payload, ['Authorization' => 'Bearer wrong'])->assertUnauthorized();
        $this->postJson(route('api.showdown.requests.store'), [], ['Authorization' => 'Bearer secret-token'])->assertUnprocessable();

        $this->assertDatabaseCount('tasks', 0);
    }
}
