<?php

namespace Tests\Feature;

use App\Models\Attachment;
use App\Models\JournalEntry;
use App\Models\User;
use App\Services\Bookkeeping\Bookings;
use App\Services\Bookkeeping\ChartOfAccounts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;
use ZipArchive;

class BookkeepingAttachmentTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private JournalEntry $entry;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('receipts');
        $this->travelTo('2026-12-03 12:00');
        $this->user = User::factory()->admin()->create();
        $this->entry = $this->expense($this->user);
        $this->actingAs($this->user);
    }

    private function expense(User $user, string $description = 'Hosting'): JournalEntry
    {
        ChartOfAccounts::ensureFor($user);

        return app(Bookings::class)->expense($user, [
            'date' => '2026-12-01', 'description' => $description, 'counterparty' => 'Host Example', 'country' => 'NL',
            'treatment' => 'purchase_nl', 'amount' => 10000, 'category' => '4000', 'paid' => 'bank',
        ]);
    }

    private function upload(UploadedFile $file)
    {
        return $this->post(route('bookkeeping.attachments.store', $this->entry), ['file' => $file]);
    }

    /** @return array<string, array{string}> */
    public static function receiptTypes(): array
    {
        return ['pdf' => ['pdf'], 'png' => ['png'], 'jpg' => ['jpg'], 'jpeg' => ['jpeg'], 'webp' => ['webp']];
    }

    #[DataProvider('receiptTypes')]
    public function test_a_receipt_is_stored_privately_under_a_random_name(string $extension): void
    {
        $this->upload(UploadedFile::fake()->create("my receipt.$extension", 20))->assertSessionHasNoErrors();

        $attachment = Attachment::sole();
        $this->assertStringStartsWith("bookkeeping/{$this->user->id}/", $attachment->path);
        $this->assertStringNotContainsString('receipt', $attachment->path);
        $this->assertSame("my receipt.$extension", $attachment->original_name);
        $this->assertSame(hash('sha256', Storage::disk('receipts')->get($attachment->path)), $attachment->sha256);
        $this->get(route('bookkeeping.attachments.show', $attachment))->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
    }

    /** @return array<string, array{string, int}> */
    public static function refusedFiles(): array
    {
        return ['html' => ['a.html', 1], 'svg' => ['a.svg', 1], 'too big' => ['a.pdf', 10241]];
    }

    #[DataProvider('refusedFiles')]
    public function test_other_files_are_refused(string $name, int $kilobytes): void
    {
        $this->upload(UploadedFile::fake()->create($name, $kilobytes))->assertSessionHasErrors('file');

        $this->assertDatabaseCount('journal_attachments', 0);
    }

    public function test_another_user_cannot_reach_or_add_receipts(): void
    {
        $this->upload(UploadedFile::fake()->create('a.pdf', 1));
        $this->actingAs(User::factory()->admin()->create());

        $this->get(route('bookkeeping.attachments.show', Attachment::sole()))->assertNotFound();
        $this->upload(UploadedFile::fake()->create('b.pdf', 1))->assertNotFound();
        $this->assertDatabaseCount('journal_attachments', 1);
    }

    public function test_the_year_export_holds_the_entries_and_receipts_of_that_user_and_year(): void
    {
        // Booked before any request: during one, the app only sees the signed-in user's books.
        $this->expense(User::factory()->create(), 'Not mine');
        $this->upload(UploadedFile::fake()->createWithContent('bill.pdf', 'receipt-body'));
        $this->entry = $this->expense($this->user, '=1+1');
        app(Bookings::class)->reverse($this->entry);

        $response = $this->get(route('bookkeeping.export', 2026))->assertOk();

        $zip = new ZipArchive;
        $zip->open($response->baseResponse->getFile()->getPathname());
        $csv = $zip->getFromName('entries.csv');
        $this->assertStringContainsString(";'=1+1;", $csv);
        $this->assertStringContainsString(';-21,00', $csv);
        $this->assertStringNotContainsString('Not mine', $csv);
        $this->assertSame(1 + 9, substr_count(trim($csv), "\n") + 1);
        $this->assertSame('receipt-body', $zip->getFromName('attachments/2026-0001-'.Attachment::sole()->id.'-bill.pdf'));
    }

    public function test_a_receipt_whose_file_is_gone_is_reported_in_the_export(): void
    {
        $this->upload(UploadedFile::fake()->createWithContent('bill.pdf', 'receipt-body'));
        Storage::disk('receipts')->delete(Attachment::sole()->path);

        $response = $this->get(route('bookkeeping.export', 2026))->assertOk();

        $zip = new ZipArchive;
        $zip->open($response->baseResponse->getFile()->getPathname());
        $this->assertStringContainsString('bill.pdf', (string) $zip->getFromName('MISSING.txt'));
        $this->assertFalse($zip->getFromName('attachments/2026-0001-'.Attachment::sole()->id.'-bill.pdf'));
    }

    public function test_receipts_are_readable_by_the_group_the_backup_runs_in_and_by_nobody_else(): void
    {
        // A real disk: the fake one does not apply the configured permissions.
        $root = storage_path('framework/testing/receipt-permissions');
        File::deleteDirectory($root);
        config(['filesystems.disks.receipts.root' => $root]);
        Storage::forgetDisk('receipts');

        $this->upload(UploadedFile::fake()->create('a.pdf', 1))->assertSessionHasNoErrors();

        $path = $root.'/'.Attachment::sole()->path;
        clearstatcache();
        foreach ([dirname($path), dirname($path, 2)] as $directory) {
            // Group may list and enter (the umask decides about writing); others get nothing.
            $this->assertSame(0050, fileperms($directory) & 0057, $directory);
        }
        $this->assertSame(0640, fileperms($path) & 0777);
        File::deleteDirectory($root);
    }
}
