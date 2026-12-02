<?php

namespace App\Console\Commands;

use App\Services\LoanLedger;
use Illuminate\Console\Command;

class RecalculateLoans extends Command
{
    protected $signature = 'loans:recalculate';

    protected $description = 'Recalcula interés, mora y próxima fecha de pago de los préstamos activos a la fecha de hoy';

    public function handle(LoanLedger $ledger): int
    {
        $count = $ledger->refreshStale();

        $this->info("Préstamos recalculados: {$count}.");

        return self::SUCCESS;
    }
}
