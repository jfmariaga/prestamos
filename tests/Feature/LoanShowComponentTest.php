<?php

namespace Tests\Feature;

use App\Livewire\Loans\LoanShow;
use App\Models\Borrower;
use App\Models\Loan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class LoanShowComponentTest extends TestCase
{
    use RefreshDatabase;

    private function makeLoan(string $loanDate): Loan
    {
        return Loan::create([
            'borrower_id' => Borrower::factory()->create()->id,
            'principal_amount' => 100,
            'outstanding_principal' => 100,
            'interest_rate' => 20,
            'outstanding_interest' => 0,
            'loan_date' => $loanDate,
            'next_interest_due_date' => $loanDate,
            'status' => Loan::STATUS_ACTIVE,
        ]);
    }

    public function test_registering_a_payment_updates_the_loan_via_livewire(): void
    {
        $this->actingAs(User::factory()->create());

        // Préstamo de hace un mes: el mes 1 vence hoy (20) y el mes 2 aún no empieza.
        $loan = $this->makeLoan(today()->subMonthNoOverflow()->toDateString());

        Livewire::test(LoanShow::class, ['loan' => $loan])
            ->set('amount', 50)
            ->call('registerPayment')
            ->assertHasNoErrors();

        $loan->refresh();

        $this->assertSame('70.00', $loan->outstanding_principal);
        $this->assertSame('0.00', $loan->outstanding_interest);
    }

    public function test_payment_can_be_registered_with_a_past_date(): void
    {
        $this->actingAs(User::factory()->create());

        $loan = $this->makeLoan(today()->subDays(10)->toDateString());

        Livewire::test(LoanShow::class, ['loan' => $loan])
            ->set('amount', 20)
            ->set('paid_at', today()->subDays(3)->toDateString())
            ->call('registerPayment')
            ->assertHasNoErrors();

        $this->assertSame(today()->subDays(3)->toDateString(), $loan->payments()->first()->paid_at->toDateString());
    }

    public function test_overdue_loan_shows_arrears_and_running_month_separately(): void
    {
        $this->actingAs(User::factory()->create());

        \Illuminate\Support\Carbon::setTestNow('2026-12-02');
        $loan = $this->makeLoan('2026-10-29');

        Livewire::test(LoanShow::class, ['loan' => $loan])
            ->assertSee('Interés en mora')
            ->assertSee('Mes en curso')
            ->assertSee('3 días en mora');
    }
}
