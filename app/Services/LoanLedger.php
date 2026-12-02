<?php

namespace App\Services;

use App\Models\Loan;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Calcula el estado de cuenta de un préstamo a partir de sus fechas y abonos.
 *
 * Reglas:
 *  - El interés corre desde la fecha del préstamo. Cada mes es un periodo que va de un
 *    corte al siguiente (fecha del préstamo + 1, 2, 3… meses, sin desbordar fin de mes).
 *  - El interés del periodo = tasa × capital pendiente al inicio del periodo, y se paga
 *    en el corte que cierra el periodo. Si al día siguiente del corte no está pagado, queda en mora.
 *  - Con fecha de compromiso, el primer periodo va hasta esa fecha con el interés pactado;
 *    después siguen periodos mensuales a la tasa normal contados desde la fecha de compromiso.
 *  - Cada abono paga primero el periodo vencido más antiguo, luego los siguientes,
 *    luego el mes en curso y el excedente va a capital.
 *  - Un abono hecho el mismo día de un corte se aplica antes de abrir el periodo siguiente,
 *    así que el siguiente mes ya se calcula sobre el capital reducido.
 *
 * Internamente todo se calcula en centavos (enteros) para evitar errores de redondeo.
 */
class LoanLedger
{
    public function statement(Loan $loan, ?Carbon $asOf = null, ?Collection $payments = null): LoanStatement
    {
        $asOf = ($asOf ?? today())->copy()->startOfDay();
        $payments ??= $loan->payments()->orderBy('paid_at')->orderBy('id')->get();
        $payments = $payments->sortBy([['paid_at', 'asc'], ['id', 'asc']])->values();

        $principal = $this->toCents($loan->principal_amount);
        $periods = [];
        $allocations = [];
        $paidOffAt = null;

        $openPeriod = function () use (&$periods, &$principal, $loan) {
            $number = count($periods) + 1;
            $periods[] = [
                'number' => $number,
                'start' => $this->periodStart($loan, $number),
                'end' => $this->periodEnd($loan, $number),
                'principal_base' => $principal,
                'interest' => $this->periodInterest($loan, $number, $principal),
                'paid' => 0,
            ];
        };

        $openUntil = function (Carbon $date) use (&$periods, &$principal, $openPeriod) {
            while ($principal > 0 && end($periods)['end']->lt($date)) {
                $openPeriod();
            }
        };

        $openPeriod();

        foreach ($payments as $payment) {
            $paidAt = Carbon::parse($payment->paid_at)->startOfDay();
            $openUntil($paidAt);

            $remaining = $this->toCents($payment->total_amount);
            $toInterest = 0;

            foreach ($periods as $i => $period) {
                if ($remaining <= 0) {
                    break;
                }

                $take = min($remaining, $period['interest'] - $period['paid']);

                if ($take > 0) {
                    $periods[$i]['paid'] += $take;
                    $remaining -= $take;
                    $toInterest += $take;
                }
            }

            $toPrincipal = min($remaining, $principal);
            $principal -= $toPrincipal;
            $remaining -= $toPrincipal;

            $interestPending = array_sum(array_map(fn ($p) => $p['interest'] - $p['paid'], $periods));

            if ($paidOffAt === null && $principal <= 0 && $interestPending <= 0) {
                $paidOffAt = $paidAt;
            }

            $allocations[$payment->id] = [
                'interest' => $this->toPesos($toInterest),
                'principal' => $this->toPesos($toPrincipal),
                'unapplied' => $this->toPesos($remaining),
                'resulting_principal' => $this->toPesos($principal),
                'resulting_interest' => $this->toPesos($interestPending),
            ];
        }

        $openUntil($asOf);

        $overdue = 0;
        $overdueMonths = 0;
        $oldestOverdueEnd = null;
        $current = 0;
        $currentPeriod = null;
        $nextDueDate = null;
        $resultPeriods = [];

        foreach ($periods as $period) {
            $pending = $period['interest'] - $period['paid'];
            $isPast = $period['end']->lt($asOf);

            if ($pending > 0 && $nextDueDate === null) {
                $nextDueDate = $period['end'];
            }

            if ($isPast && $pending > 0) {
                $overdue += $pending;
                $overdueMonths++;
                $oldestOverdueEnd ??= $period['end'];
                $status = 'overdue';
            } elseif (! $isPast) {
                $current += $pending;
                $status = $pending > 0 ? 'current' : 'paid';
            } else {
                $status = 'paid';
            }

            $row = [
                'number' => $period['number'],
                'start' => $period['start'],
                'end' => $period['end'],
                'principal_base' => $this->toPesos($period['principal_base']),
                'interest' => $this->toPesos($period['interest']),
                'paid' => $this->toPesos($period['paid']),
                'pending' => $this->toPesos($pending),
                'status' => $status,
            ];

            if (! $isPast) {
                $currentPeriod = $row;
            }

            $resultPeriods[] = $row;
        }

        $isPaid = $principal <= 0 && $overdue <= 0 && $current <= 0;

        if ($nextDueDate === null) {
            // Todo lo causado está pagado: el próximo pago es el corte del siguiente periodo.
            $nextDueDate = $isPaid
                ? end($periods)['end']
                : $this->periodEnd($loan, count($periods) + 1);
        }

        $commitmentBrokenAt = null;

        if ($loan->commitment_date) {
            $commitmentDate = Carbon::parse($loan->commitment_date)->startOfDay();
            $broken = $paidOffAt
                ? $paidOffAt->gt($commitmentDate)
                : $asOf->gt($commitmentDate);

            if ($broken) {
                $commitmentBrokenAt = $commitmentDate->copy()->addDay();
            }
        }

        return new LoanStatement(
            asOf: $asOf,
            periods: $resultPeriods,
            allocations: $allocations,
            outstandingPrincipal: $this->toPesos($principal),
            overdueInterest: $this->toPesos($overdue),
            overdueMonths: $overdueMonths,
            daysOverdue: $oldestOverdueEnd ? (int) $oldestOverdueEnd->diffInDays($asOf, true) : 0,
            currentInterest: $this->toPesos($current),
            currentPeriod: $currentPeriod,
            nextDueDate: $nextDueDate->copy(),
            isPaid: $isPaid,
            commitmentBrokenAt: $commitmentBrokenAt,
        );
    }

    /**
     * Recalcula el préstamo y guarda los saldos resultantes en el préstamo y en cada abono.
     */
    public function sync(Loan $loan): LoanStatement
    {
        return DB::transaction(function () use ($loan) {
            $payments = $loan->payments()->orderBy('paid_at')->orderBy('id')->get();
            $statement = $this->statement($loan, today(), $payments);

            foreach ($payments as $payment) {
                $allocation = $statement->allocations[$payment->id];

                $payment->fill([
                    'interest_amount' => $allocation['interest'],
                    'principal_amount' => $allocation['principal'],
                    'resulting_outstanding_principal' => $allocation['resulting_principal'],
                    'resulting_outstanding_interest' => $allocation['resulting_interest'],
                ]);

                if ($payment->isDirty()) {
                    $payment->save();
                }
            }

            $loan->forceFill([
                'outstanding_principal' => $statement->outstandingPrincipal,
                'outstanding_interest' => $statement->outstandingInterest(),
                'overdue_interest' => $statement->overdueInterest,
                'next_interest_due_date' => $statement->nextDueDate->toDateString(),
                'commitment_broken_at' => $statement->commitmentBrokenAt,
                'status' => $statement->isPaid ? Loan::STATUS_PAID : Loan::STATUS_ACTIVE,
                'statement_synced_on' => today()->toDateString(),
            ])->save();

            return $statement;
        });
    }

    /**
     * Recalcula los préstamos activos que no se han recalculado hoy, para que listados,
     * reportes y dashboard estén al día aunque la tarea programada no haya corrido.
     */
    public function refreshStale(): int
    {
        $loans = Loan::query()
            ->where('status', Loan::STATUS_ACTIVE)
            ->where(fn ($q) => $q->whereNull('statement_synced_on')
                ->orWhereDate('statement_synced_on', '<', today()->toDateString()))
            ->get();

        foreach ($loans as $loan) {
            $this->sync($loan);
        }

        return $loans->count();
    }

    public function periodStart(Loan $loan, int $number): Carbon
    {
        return $number === 1
            ? Carbon::parse($loan->loan_date)->startOfDay()
            : $this->periodEnd($loan, $number - 1);
    }

    public function periodEnd(Loan $loan, int $number): Carbon
    {
        if ($loan->commitment_date) {
            return Carbon::parse($loan->commitment_date)->startOfDay()->addMonthsNoOverflow($number - 1);
        }

        return Carbon::parse($loan->loan_date)->startOfDay()->addMonthsNoOverflow($number);
    }

    private function periodInterest(Loan $loan, int $number, int $principalCents): int
    {
        if ($number === 1 && $loan->commitment_date) {
            return $this->toCents($loan->agreed_interest_amount ?? 0);
        }

        return (int) round($principalCents * ((float) $loan->interest_rate) / 100);
    }

    private function toCents(mixed $amount): int
    {
        return (int) round(((float) $amount) * 100);
    }

    private function toPesos(int $cents): float
    {
        return round($cents / 100, 2);
    }
}
