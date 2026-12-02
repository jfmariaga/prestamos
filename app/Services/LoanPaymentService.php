<?php

namespace App\Services;

use App\Models\Loan;
use App\Models\LoanPayment;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class LoanPaymentService
{
    public function __construct(private LoanLedger $ledger) {}

    /**
     * Registra un abono en la fecha indicada (hoy por defecto). El abono se aplica primero
     * a los meses en mora (del más antiguo al más reciente), luego al mes en curso y el
     * excedente a capital. Si supera lo adeudado, solo se registra lo necesario para cancelar.
     */
    public function applyPayment(Loan $loan, float $amount, Carbon|string|null $paidAt = null): LoanPayment
    {
        $paidAt = $paidAt ? Carbon::parse($paidAt)->startOfDay() : today();

        if (! $loan->isActive()) {
            throw ValidationException::withMessages([
                'amount' => 'No se pueden registrar abonos sobre un préstamo ya pagado.',
            ]);
        }

        if ($amount <= 0) {
            throw ValidationException::withMessages([
                'amount' => 'El monto del abono debe ser mayor a cero.',
            ]);
        }

        if ($paidAt->gt(today())) {
            throw ValidationException::withMessages([
                'paid_at' => 'La fecha del abono no puede ser futura.',
            ]);
        }

        if ($paidAt->lt($loan->loan_date->copy()->startOfDay())) {
            throw ValidationException::withMessages([
                'paid_at' => 'La fecha del abono no puede ser anterior a la fecha del préstamo.',
            ]);
        }

        return DB::transaction(function () use ($loan, $amount, $paidAt) {
            $payment = $loan->payments()->create([
                'paid_at' => $paidAt->toDateString(),
                'total_amount' => round($amount, 2),
                'interest_amount' => 0,
                'principal_amount' => 0,
                'resulting_outstanding_principal' => 0,
                'resulting_outstanding_interest' => 0,
            ]);

            $statement = $this->ledger->sync($loan);
            $unapplied = $statement->allocations[$payment->id]['unapplied'];

            if ($unapplied > 0) {
                $applied = round($amount - $unapplied, 2);

                if ($applied <= 0) {
                    throw ValidationException::withMessages([
                        'amount' => 'El préstamo no tiene saldo pendiente a esa fecha.',
                    ]);
                }

                $payment->update(['total_amount' => $applied]);
                $this->ledger->sync($loan);
            }

            return $payment->refresh();
        });
    }
}
