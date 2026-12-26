<?php

namespace Tests\Feature;

use App\Models\TaxDocument;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class TaxDocumentTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('receipts');
        $this->travelTo('2026-12-26 12:00');
        $this->user = User::factory()->admin()->create();
        $this->actingAs($this->user);
    }

    private function file(array $overrides = [], string $content = 'aangifte'): TestResponse
    {
        return $this->post(route('taxes.store'), $overrides + [
            'kind' => 'btw', 'year' => 2026, 'quarter' => 4, 'file' => UploadedFile::fake()->createWithContent('aangifte Q4.pdf', $content),
        ]);
    }

    public function test_taxes_sits_in_the_finance_menu_for_admins_only(): void
    {
        $this->get(route('dashboard'))->assertSeeInOrder(['Finance', 'Bookkeeping', 'Taxes', 'Hours'], false);

        $this->actingAs(User::factory()->create(['role' => User::ROLE_MEMBER]));
        $this->get(route('dashboard'))->assertDontSee('href="'.route('taxes.index').'"', false);
    }

    public function test_an_aangifte_is_kept_privately_under_its_year_and_quarter(): void
    {
        $this->file()->assertRedirect(route('taxes.index', ['year' => 2026]))->assertSessionHasNoErrors();

        $document = TaxDocument::firstOrFail();
        $this->assertSame([2026, 4, 'btw', 'aangifte Q4.pdf'], [$document->year, $document->quarter, $document->kind, $document->original_name]);
        Storage::disk('receipts')->assertExists($document->path);
        $this->assertStringStartsWith('bookkeeping/taxes/'.$this->user->id.'/', $document->path);
        $this->assertStringNotContainsString('aangifte', $document->path);

        $this->get(route('taxes.index', ['year' => 2026]))->assertOk()->assertSee('aangifte Q4.pdf')->assertSee('BTW return');
        $this->get(route('taxes.show', $document))->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
    }

    public function test_the_same_file_is_not_filed_twice_for_one_period(): void
    {
        $this->file();
        $this->file();
        $this->file(['quarter' => 3]);

        $this->assertSame(2, TaxDocument::count());
    }

    public function test_an_income_tax_return_belongs_to_a_year_and_a_btw_return_to_a_quarter(): void
    {
        $this->file(['kind' => 'income_tax', 'quarter' => 0])->assertSessionHasNoErrors();
        $this->file(['kind' => 'income_tax', 'quarter' => 2])->assertSessionHasErrors('quarter');
        $this->file(['kind' => 'btw', 'quarter' => 0])->assertSessionHasErrors('quarter');

        $this->assertSame(1, TaxDocument::count());
    }

    public function test_only_documents_of_a_known_type_and_period_are_accepted(): void
    {
        $this->file(['kind' => 'other'])->assertSessionHasErrors('kind');
        $this->file(['quarter' => 5])->assertSessionHasErrors('quarter');
        $this->file(['file' => UploadedFile::fake()->create('run.php', 5)])->assertSessionHasErrors('file');

        $this->assertSame(0, TaxDocument::count());
    }

    public function test_a_document_can_be_removed_with_its_file(): void
    {
        $this->file();
        $document = TaxDocument::firstOrFail();

        $this->post(route('taxes.destroy', $document))->assertRedirect(route('taxes.index', ['year' => 2026]));

        $this->assertSame(0, TaxDocument::count());
        Storage::disk('receipts')->assertMissing($document->path);
    }

    public function test_someone_elses_document_does_not_exist_and_a_member_cannot_reach_the_page(): void
    {
        $this->file();
        $document = TaxDocument::firstOrFail();

        $this->actingAs(User::factory()->admin()->create());
        $this->get(route('taxes.show', $document))->assertNotFound();
        $this->post(route('taxes.destroy', $document))->assertNotFound();
        $this->get(route('taxes.index'))->assertDontSee('aangifte Q4.pdf');

        $this->actingAs(User::factory()->create(['role' => User::ROLE_MEMBER]));
        $this->get(route('taxes.index'))->assertForbidden();
    }
}
