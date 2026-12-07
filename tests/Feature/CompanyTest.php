<?php

namespace Tests\Feature;

use App\Models\CompanyProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CompanyTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->admin()->create();
    }

    /** @return array{error: bool, data: array<mixed>} */
    private function callTool(string $tool, array $arguments = []): array
    {
        $result = $this->postJson('/mcp/lore', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => $tool, 'arguments' => $arguments]])->assertOk()->json('result');

        return ['error' => (bool) ($result['isError'] ?? false), 'data' => json_decode($result['content'][0]['text'] ?? '', true) ?? []];
    }

    public function test_details_are_saved_tidied_and_shown_with_the_ob_number_encrypted(): void
    {
        $this->actingAs($this->user);
        $this->get(route('company.show'))->assertOk();

        $this->put(route('company.update'), ['trade_name' => 'Example Works', 'btw_id' => 'nl 0012.34567 b89', 'ob_number' => '123456789B01'])
            ->assertSessionHasNoErrors()->assertRedirect(route('company.show'));
        $this->put(route('company.update'), ['trade_name' => 'Example Works', 'city' => 'Heerenveen', 'btw_id' => 'NL001234567B89', 'ob_number' => '123456789B01']);

        $this->assertSame(1, CompanyProfile::count());
        $this->assertSame('NL001234567B89', CompanyProfile::sole()->btw_id);
        $this->assertStringNotContainsString('123456789B01', DB::table('company_profiles')->value('ob_number'));
        $this->get(route('company.show'))->assertSee('data-copy-value="NL001234567B89"', false)->assertSee('123456789B01')->assertSee('Heerenveen');
    }

    public function test_a_malformed_btw_id_is_refused(): void
    {
        $this->actingAs($this->user)->put(route('company.update'), ['btw_id' => '123456789B01'])->assertSessionHasErrors('btw_id');

        $this->assertSame(0, CompanyProfile::count());
    }

    public function test_only_admins_reach_the_company_section(): void
    {
        $this->actingAs(User::factory()->create());

        $this->get(route('company.show'))->assertForbidden();
        $this->put(route('company.update'), ['trade_name' => 'x'])->assertForbidden();
    }

    public function test_mcp_changes_only_the_given_fields_and_never_touches_the_ob_number(): void
    {
        CompanyProfile::factory()->create(['user_id' => $this->user->id, 'trade_name' => 'Example Works', 'ob_number' => '123456789B01']);
        Sanctum::actingAs($this->user);

        $updated = $this->callTool('update-company-tool', ['kvk_number' => '1234 5678', 'ob_number' => '999999999B99']);

        $this->assertFalse($updated['error']);
        $this->assertSame(['Example Works', '12345678'], [$updated['data']['trade_name'], $updated['data']['kvk_number']]);
        $this->assertSame('123456789B01', CompanyProfile::withoutGlobalScopes()->sole()->ob_number);
        $this->assertArrayNotHasKey('ob_number', $this->callTool('get-company-tool')['data']);
    }
}
