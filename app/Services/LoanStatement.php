<?php

namespace App\Services;

use Illuminate\Support\Carbon;

/**
 * Estado de cuenta de un préstamo a una fecha de corte, calculado por LoanLedger.
 * Todos los montos están en pesos (float con 2 decimales).
 */
class LoanStatement
{
    /**
     * @param  array<int, array{number:int, start:Carbon, end:Carbon, principal_base:float, interest:float, paid:float, pending:float, status:string}>  $periods
     * @param  array<int, array{interest:float, principal:float, unapplied:float, resulting_principal:float, resulting_interest:float}>  $allocations  indexado por id de pago
     */
    public function __construct(
        public readonly Carbon $asOf,
        public readonly array $periods,
        public readonly array $allocations,
        public readonly float $outstandingPrincipal,
        public readonly float $overdueInterest,
        public readonly int $overdueMonths,
        public readonly int $daysOverdue,
        public readonly float $currentInterest,
        public readonly ?array $currentPeriod,
        public readonly Carbon $nextDueDate,
        public readonly bool $isPaid,
        public readonly ?Carbon $commitmentBrokenAt,
    ) {}

    /** Interés total pendiente: lo que está en mora más el mes en curso. */
    public function outstandingInterest(): float
    {
        return round($this->overdueInterest + $this->currentInterest, 2);
    }

    public function isOverdue(): bool
    {
        return ! $this->isPaid && $this->overdueInterest > 0;
    }

    /** Lo que debe pagar hoy para quedar al día (solo lo vencido). */
    public function amountToBeCurrent(): float
    {
        return $this->overdueInterest;
    }

    /** Lo que debe pagar en el próximo corte si no abona antes (mora + mes en curso). */
    public function amountDueAtNextCut(): float
    {
        return $this->outstandingInterest();
    }

    /** Lo necesario para cancelar todo el préstamo hoy. */
    public function payoffAmount(): float
    {
        return round($this->outstandingPrincipal + $this->outstandingInterest(), 2);
    }
}
