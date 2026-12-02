<?php

namespace App\Livewire\Loans;

use App\Models\Loan;
use App\Services\LoanLedger;
use App\Services\LoanPaymentService;
use Livewire\Component;

class LoanShow extends Component
{
    public Loan $loan;

    public string $amount = '';

    public string $paid_at = '';

    public function mount(Loan $loan, LoanLedger $ledger): void
    {
        $this->loan = $loan;
        $this->paid_at = today()->toDateString();

        if ($loan->isActive()) {
            $ledger->sync($this->loan);
        }
    }

    protected function rules(): array
    {
        return [
            'amount' => ['required', 'numeric', 'min:0.01'],
            'paid_at' => ['required', 'date', 'before_or_equal:today', 'after_or_equal:'.$this->loan->loan_date->toDateString()],
        ];
    }

    protected function messages(): array
    {
        return [
            'paid_at.before_or_equal' => 'La fecha del abono no puede ser futura.',
            'paid_at.after_or_equal' => 'La fecha del abono no puede ser anterior a la fecha del préstamo.',
        ];
    }

    public function registerPayment(LoanPaymentService $service)
    {
        $this->validate();

        $service->applyPayment($this->loan, (float) $this->amount, $this->paid_at);

        $this->amount = '';
        $this->paid_at = today()->toDateString();
        $this->loan->refresh();

        $this->dispatch('notify', message: 'Pago registrado correctamente.');
    }

    public function render()
    {
        return view('livewire.loans.loan-show', [
            'statement' => app(LoanLedger::class)->statement($this->loan),
            'payments' => $this->loan->payments()->orderByDesc('paid_at')->orderByDesc('id')->get(),
            'otherLoans' => $this->loan->borrower
                ->loans()
                ->where('id', '!=', $this->loan->id)
                ->orderByDesc('loan_date')
                ->get(),
        ]);
    }
}
