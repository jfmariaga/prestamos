<?php

namespace Tests\Feature;

use App\Models\Borrower;
use App\Models\Loan;
use App\Services\LoanLedger;
use App\Services\LoanPaymentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class LoanLedgerTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function makeLoan(string $loanDate, float $principal = 1000000, float $rate = 10, array $extra = []): Loan
    {
        return Loan::create(array_merge([
            'borrower_id' => Borrower::factory()->create()->id,
            'principal_amount' => $principal,
            'outstanding_principal' => $principal,
            'interest_rate' => $rate,
            'outstanding_interest' => 0,
            'loan_date' => $loanDate,
            'next_interest_due_date' => $loanDate,
            'status' => Loan::STATUS_ACTIVE,
        ], $extra));
    }

    private function pay(Loan $loan, float $amount, string $date): void
    {
        Carbon::setTestNow($date);
        app(LoanPaymentService::class)->applyPayment($loan, $amount, $date);
    }

    private function statementOn(Loan $loan, string $date)
    {
        Carbon::setTestNow($date);

        return app(LoanLedger::class)->statement($loan->fresh());
    }

    public function test_new_loan_runs_interest_from_today_and_is_due_next_month(): void
    {
        $loan = $this->makeLoan('2026-12-02');

        $s = $this->statementOn($loan, '2026-12-02');

        $this->assertSame(0.0, $s->overdueInterest);
        $this->assertSame(100000.0, $s->currentInterest);
        $this->assertSame('2027-01-02', $s->nextDueDate->toDateString());
        $this->assertFalse($s->isOverdue());
    }

    public function test_on_the_cut_date_itself_it_is_not_overdue_yet(): void
    {
        $loan = $this->makeLoan('2026-12-02');

        $s = $this->statementOn($loan, '2027-01-02');

        $this->assertFalse($s->isOverdue());
        $this->assertSame(100000.0, $s->currentInterest);
        $this->assertCount(1, $s->periods);
    }

    public function test_unpaid_month_goes_into_arrears_plus_the_running_month(): void
    {
        $loan = $this->makeLoan('2026-12-02');

        $s = $this->statementOn($loan, '2027-01-03');

        $this->assertTrue($s->isOverdue());
        $this->assertSame(100000.0, $s->overdueInterest);
        $this->assertSame(1, $s->overdueMonths);
        $this->assertSame(1, $s->daysOverdue);
        $this->assertSame(100000.0, $s->currentInterest);
        $this->assertSame('2027-01-02', $s->nextDueDate->toDateString());
        $this->assertSame(100000.0, $s->amountToBeCurrent());
        $this->assertSame(200000.0, $s->amountDueAtNextCut());
    }

    public function test_paying_on_time_keeps_the_loan_current(): void
    {
        $loan = $this->makeLoan('2026-12-02');
        $this->pay($loan, 100000, '2027-01-02');

        $s = $this->statementOn($loan, '2027-01-10');

        $this->assertFalse($s->isOverdue());
        $this->assertSame(0.0, $s->overdueInterest);
        $this->assertSame(100000.0, $s->currentInterest);
        $this->assertSame('2027-02-02', $s->nextDueDate->toDateString());
        $this->assertSame(1000000.0, $s->outstandingPrincipal);
    }

    public function test_paying_the_running_month_early_moves_the_next_due_date(): void
    {
        $loan = $this->makeLoan('2026-12-02');
        $this->pay($loan, 100000, '2026-12-20');

        $s = $this->statementOn($loan, '2026-12-28');

        $this->assertSame(0.0, $s->currentInterest);
        $this->assertSame('2027-02-02', $s->nextDueDate->toDateString());
    }

    public function test_late_payment_settles_the_oldest_month_first(): void
    {
        $loan = $this->makeLoan('2026-12-02');
        $this->pay($loan, 100000, '2027-01-20');

        $s = $this->statementOn($loan, '2027-01-25');

        $this->assertFalse($s->isOverdue());
        $this->assertSame(100000.0, $s->currentInterest);
        $this->assertSame('2027-02-02', $s->nextDueDate->toDateString());
    }

    public function test_backdated_loan_counts_every_elapsed_month_immediately(): void
    {
        $loan = $this->makeLoan('2026-09-02');

        $s = $this->statementOn($loan, '2026-12-02');

        $this->assertSame(200000.0, $s->overdueInterest);
        $this->assertSame(2, $s->overdueMonths);
        $this->assertSame(61, $s->daysOverdue);
        $this->assertSame(100000.0, $s->currentInterest);
        $this->assertSame('2026-10-02', $s->nextDueDate->toDateString());
    }

    public function test_principal_payment_mid_month_lowers_next_month_interest_but_not_the_current_one(): void
    {
        $loan = $this->makeLoan('2026-12-02');
        $this->pay($loan, 600000, '2026-12-15');

        $s = $this->statementOn($loan, '2027-01-05');

        $this->assertSame(500000.0, $s->outstandingPrincipal);
        $this->assertSame(100000.0, $s->periods[0]['paid']);
        $this->assertSame(50000.0, $s->periods[1]['interest']);
        $this->assertSame(50000.0, $s->currentInterest);
        $this->assertFalse($s->isOverdue());
    }

    public function test_cut_dates_do_not_drift_at_month_end(): void
    {
        $loan = $this->makeLoan('2026-01-31');

        $s = $this->statementOn($loan, '2026-05-01');

        $ends = array_map(fn ($p) => $p['end']->toDateString(), $s->periods);

        $this->assertSame(['2026-02-28', '2026-03-31', '2026-04-30', '2026-05-31'], $ends);
    }

    public function test_paying_everything_closes_the_loan_and_caps_the_overpayment(): void
    {
        $loan = $this->makeLoan('2026-12-02');

        Carbon::setTestNow('2026-12-10');
        $payment = app(LoanPaymentService::class)->applyPayment($loan, 2000000, '2026-12-10');

        $loan->refresh();

        $this->assertSame('1100000.00', $payment->total_amount);
        $this->assertSame('100000.00', $payment->interest_amount);
        $this->assertSame('1000000.00', $payment->principal_amount);
        $this->assertSame(Loan::STATUS_PAID, $loan->status);
    }

    public function test_commitment_loan_not_paid_by_the_commitment_date_is_broken_and_switches_to_monthly_interest(): void
    {
        $loan = $this->makeLoan('2026-12-02', 100000, 20, [
            'commitment_date' => '2026-12-10',
            'agreed_interest_amount' => 15000,
        ]);

        Carbon::setTestNow('2026-12-11');
        $s = app(LoanLedger::class)->sync($loan);

        $this->assertSame(15000.0, $s->overdueInterest);
        $this->assertSame(20000.0, $s->currentInterest);
        $this->assertSame('2027-01-10', $s->currentPeriod['end']->toDateString());
        $this->assertTrue($loan->fresh()->hasBrokenCommitment());
        $this->assertSame('2026-12-11', $loan->fresh()->commitment_broken_at->toDateString());
    }

    public function test_commitment_loan_paid_in_full_on_time_is_not_broken(): void
    {
        $loan = $this->makeLoan('2026-12-02', 100000, 20, [
            'commitment_date' => '2026-12-10',
            'agreed_interest_amount' => 15000,
        ]);

        $this->pay($loan, 115000, '2026-12-10');

        Carbon::setTestNow('2026-12-20');
        app(LoanLedger::class)->sync($loan);
        $loan->refresh();

        $this->assertSame(Loan::STATUS_PAID, $loan->status);
        $this->assertFalse($loan->hasBrokenCommitment());
    }

    public function test_sync_persists_cached_fields_used_by_reports(): void
    {
        $loan = $this->makeLoan('2026-12-02');

        Carbon::setTestNow('2027-01-03');
        app(LoanLedger::class)->sync($loan);
        $loan->refresh();

        $this->assertSame('100000.00', $loan->overdue_interest);
        $this->assertSame('200000.00', $loan->outstanding_interest);
        $this->assertSame('2027-01-02', $loan->next_interest_due_date->toDateString());
        $this->assertTrue($loan->isOverdue());
        $this->assertSame(1, $loan->daysOverdue());
    }

    public function test_recalculate_command_refreshes_stale_active_loans(): void
    {
        $loan = $this->makeLoan('2026-12-02');

        Carbon::setTestNow('2027-02-05');
        $this->artisan('loans:recalculate')->assertSuccessful();

        $loan->refresh();

        $this->assertSame('200000.00', $loan->overdue_interest);
        $this->assertSame('300000.00', $loan->outstanding_interest);
        $this->assertSame('2027-01-02', $loan->next_interest_due_date->toDateString());
        $this->assertSame('2027-02-05', $loan->statement_synced_on->toDateString());
    }
}
