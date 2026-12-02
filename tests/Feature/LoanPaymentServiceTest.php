<?php

namespace Tests\Feature;

use App\Models\Borrower;
use App\Models\Loan;
use App\Services\LoanPaymentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class LoanPaymentServiceTest extends TestCase
{
    use RefreshDatabase;

    /** Préstamo de 100 al 20% hecho hoy: interés del mes en curso = 20. */
    private function makeLoan(): Loan
    {
        return Loan::create([
            'borrower_id' => Borrower::factory()->create()->id,
            'principal_amount' => 100,
            'outstanding_principal' => 100,
            'interest_rate' => 20,
            'outstanding_interest' => 0,
            'loan_date' => today()->toDateString(),
            'next_interest_due_date' => today()->toDateString(),
            'status' => Loan::STATUS_ACTIVE,
        ]);
    }

    public function test_payment_settles_interest_before_principal(): void
    {
        $loan = $this->makeLoan();

        $payment = app(LoanPaymentService::class)->applyPayment($loan, 50);

        $this->assertSame('20.00', $payment->interest_amount);
        $this->assertSame('30.00', $payment->principal_amount);
        $this->assertSame('70.00', $loan->refresh()->outstanding_principal);
        $this->assertSame('0.00', $loan->outstanding_interest);
    }

    public function test_partial_payment_smaller_than_interest_only_reduces_interest(): void
    {
        $loan = $this->makeLoan();

        app(LoanPaymentService::class)->applyPayment($loan, 15);

        $loan->refresh();

        $this->assertSame('5.00', $loan->outstanding_interest);
        $this->assertSame('100.00', $loan->outstanding_principal);
    }

    public function test_full_payment_marks_loan_as_paid(): void
    {
        $loan = $this->makeLoan();

        app(LoanPaymentService::class)->applyPayment($loan, 120);

        $loan->refresh();

        $this->assertSame('0.00', $loan->outstanding_principal);
        $this->assertSame(Loan::STATUS_PAID, $loan->status);
    }

    public function test_cannot_pay_an_already_paid_loan(): void
    {
        $loan = $this->makeLoan();
        $loan->status = Loan::STATUS_PAID;
        $loan->save();

        $this->expectException(ValidationException::class);

        app(LoanPaymentService::class)->applyPayment($loan, 10);
    }

    public function test_payment_date_cannot_be_in_the_future(): void
    {
        $loan = $this->makeLoan();

        $this->expectException(ValidationException::class);

        app(LoanPaymentService::class)->applyPayment($loan, 10, today()->addDay());
    }

    public function test_payment_date_cannot_be_before_the_loan_date(): void
    {
        $loan = $this->makeLoan();

        $this->expectException(ValidationException::class);

        app(LoanPaymentService::class)->applyPayment($loan, 10, today()->subDay());
    }
}
