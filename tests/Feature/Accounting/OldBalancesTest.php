<?php

namespace Tests\Feature\Accounting;

use App\Modules\Accounting\Enums\AdjustmentType;
use App\Modules\Accounting\Enums\FeeBasis;
use App\Modules\Accounting\Enums\FeeCategory;
use App\Modules\Accounting\Enums\PaymentMethod;
use App\Modules\Accounting\Filament\Pages\Receivables\OldBalances;
use App\Modules\Accounting\Filament\Resources\FeeAdjustments\FeeAdjustmentResource;
use App\Modules\Accounting\Models\ChartAccount;
use App\Modules\Accounting\Models\Fee;
use App\Modules\Accounting\Models\FeeAdjustment;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Accounting\Services\AssessmentService;
use App\Modules\Accounting\Services\LedgerService;
use App\Modules\Accounting\Services\OldBalanceService;
use App\Modules\Accounting\Services\PaymentService;
use App\Modules\Accounting\Services\ReceivablesService;
use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Enums\TermType;
use App\Modules\Registrar\Models\Enrollment;
use App\Modules\Registrar\Services\EnrollmentService;
use App\Modules\Students\Models\Student;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\Feature\Registrar\RegistrarTestCase;

/** Receivables > Old Balances: importing the old system's balances, how they are paid, removed and shown. */
class OldBalancesTest extends RegistrarTestCase
{
    private Student $abad;

    private Student $bautista;

    private Enrollment $current;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs($this->userWithRole('accountant'));
        $bsit = $this->program('BSIT', Department::College);
        $curriculum = $this->curriculum($this->level('COL2'), TermType::FirstSemester, ['ITCC 002'], $bsit);
        Fee::query()->create(['school_year_id' => $this->year->id, 'category' => FeeCategory::Tuition, 'name' => 'Tuition', 'basis' => FeeBasis::PerUnit,
            'amount' => 1000, 'department' => Department::College]);
        $this->abad = Student::factory()->create(['student_no' => '2024-0001', 'last_name' => 'Abad', 'curriculum_id' => $curriculum->id, 'program_id' => $bsit->id,
            'grade_level_id' => $this->level('COL2')->id]);
        $this->bautista = Student::factory()->create(['student_no' => '2023-0105', 'last_name' => 'Bautista', 'grade_level_id' => $this->level('COL2')->id]);
        $this->current = app(EnrollmentService::class)->enroll($this->abad, $this->firstSem, $this->level('COL2'), $bsit);
        app(AssessmentService::class)->assess($this->current, null); // 3 units = 3,000
    }

    private function file(): string
    {
        return "Student No.,S.Y.,Semester,Year Level,Balance,Description\n"
            ."2024-0001,2025-2026,2nd,COL1,\"12,500.50\",Tuition balance\n"
            ."2023-0105,SY 2024-25,,,3000,\n"
            ."2024-0001,2025-2026,Second semester,,100,\n"
            ."9999-0001,2025-2026,1st,,500,\n"
            ."2024-0001,2025,1st,,abc,\n"
            ."2024-0001,2026-2027,1st,,700,\n"
            ."2023-0105,2024-2025,Midyear,,20,\n";
    }

    public function test_import_checks_rows_and_carries_the_balances_over(): void
    {
        Storage::fake('local');
        $service = app(OldBalanceService::class);
        $path = Storage::disk('local')->path('old.csv');
        Storage::disk('local')->put('old.csv', $this->file());

        $rows = $service->check($service->read($path));
        $this->assertSame([null, null, 'Repeated in the file (line 2).', 'No student with ID 9999-0001.', 'Amount "abc" (a number above zero).'],
            array_column(array_slice($rows, 0, 5), 'error'));
        $this->assertStringContainsString('is enrolled in S.Y. 2026-2027 1st Semester in this system', $rows[5]['error']);
        $this->assertNull($rows[6]['error']); // midyear = summer
        $this->assertSame(['S.Y. 2025-2026 2nd Semester', 'S.Y. 2024-2025', 12500.5], [$rows[0]['term'], $rows[1]['term'], $rows[0]['amount']]);

        $result = $service->import($service->read($path), '2026-06-14', auth()->user());
        $this->assertSame(['imported' => 3, 'amount' => 15520.5, 'skipped' => 4], $result);

        // On the ledger as old-record terms, before the current term; the statement's old accounts include them.
        $accounts = app(LedgerService::class)->accounts($this->abad);
        $this->assertSame(['2025-2026 2nd Semester', '2026-2027 1st Semester'], $accounts->map(fn ($a) => $a['enrollment']->term->name)->all());
        $this->assertSame([12500.5, 3000.0], $accounts->pluck('balance')->all());
        $this->assertTrue($accounts[0]['enrollment']->is_old_record);
        $this->assertSame(12500.5, app(LedgerService::class)->oldAccounts($this->abad, $this->firstSem));
        $statement = app(ReceivablesService::class)->statement(app(ReceivablesService::class)->accounts(['term_id' => $this->firstSem->id])->sole());
        $this->assertSame([12500.5, 15500.5], [$statement['old_accounts'], $statement['total_due']]);

        // Receivables: overdue since the end of the old term; the books: Dr receivable, Cr retained earnings, as of the cut-off.
        $old = app(ReceivablesService::class)->accounts(['student_id' => $this->bautista->id]);
        $this->assertSame(3020.0, round($old->sum('overdue'), 2));
        $entry = JournalEntry::query()->with('lines')->where('source_type', 'fee_adjustment')
            ->where('source_id', FeeAdjustment::query()->where('amount', 12500.5)->value('id'))->sole();
        $this->assertSame('2026-06-14', $entry->entry_date->toDateString());
        $this->assertEquals(12500.5, $entry->lines->firstWhere('chart_account_id', ChartAccount::query()->where('system_key', 'retained_earnings')->value('id'))->credit);

        // Importing the same file again adds nothing.
        $again = $service->check($service->read($path));
        $this->assertStringContainsString('Already has an old balance for S.Y. 2025-2026 2nd Semester (₱12,500.50)', $again[0]['error']);

        // A payment on account settles the old balance first.
        app(PaymentService::class)->record($this->abad, ['or_no' => '0000201', 'paid_on' => today()->toDateString(), 'method' => PaymentMethod::Cash->value], 13000, null);
        $this->assertSame([0.0, 2500.5], app(LedgerService::class)->accounts($this->abad)->pluck('balance')->all());

        // Paid in part: can't be removed. Unpaid: removed, with its old-record term and books entry reversed.
        $paid = FeeAdjustment::query()->where('amount', 12500.5)->sole();
        $this->expectRemoveRefused($service, $paid);
        $unpaid = FeeAdjustment::query()->where('amount', 3000)->sole();
        $service->remove($unpaid);
        $this->assertSoftDeleted($unpaid);
        $this->assertSame(1, Enrollment::query()->where('student_id', $this->bautista->id)->count()); // the summer one is left
        $this->assertSame(1, JournalEntry::query()->where('source_type', 'fee_adjustment')->where('source_id', $unpaid->id)->where('kind', 'reversal')->count());
    }

    private function expectRemoveRefused(OldBalanceService $service, FeeAdjustment $balance): void
    {
        try {
            $service->remove($balance);
            $this->fail('Removing a paid old balance should be refused.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('OR 0000201 paid part of this old balance', collect($e->errors())->flatten()->first());
        }
    }

    public function test_page_preview_import_add_and_access(): void
    {
        Storage::fake('local');
        $file = UploadedFile::fake()->createWithContent('old.csv', $this->file());

        Livewire::test(OldBalances::class)
            ->callAction('import', data: ['file' => $file, 'as_of' => '2026-06-14'])
            ->assertHasNoActionErrors()
            ->assertSeeHtml('<strong>3</strong> of 7 rows can be imported')
            ->assertSee('No student with ID 9999-0001.')
            ->call('importPreview')
            ->assertNotified('3 old balances imported (₱15,520.50)')
            ->assertSet('preview', [])
            ->assertSee('Tuition balance');
        $this->assertSame(3, FeeAdjustment::query()->where('type', AdjustmentType::OldBalance->value)->count());

        Livewire::test(OldBalances::class)
            ->callAction('add', data: ['student_id' => $this->bautista->id, 'school_year' => '2022-2023', 'semester' => TermType::SecondSemester->value,
                'amount' => 450, 'as_of' => '2026-06-14'])
            ->assertHasNoActionErrors()
            ->assertNotified('Old balance of ₱450.00 added');
        $this->assertSame('Old balance S.Y. 2022-2023 2nd Semester', FeeAdjustment::query()->where('amount', 450)->value('description'));

        $this->get(OldBalances::getUrl())->assertOk()->assertSee('Still owed');
        $this->get(FeeAdjustmentResource::getUrl())->assertOk()->assertDontSee('Tuition balance'); // kept on Old Balances only
        $this->get('/admin')->assertSeeInOrder(['Receivables', 'Promissory Note Monitoring', 'Old Balances'], false);

        $this->actingAs($this->userWithRole('cashier'));
        $this->get(OldBalances::getUrl())->assertForbidden();
    }
}
