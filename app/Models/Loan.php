<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Loan extends Model
{
    use HasFactory;

    public const STATUS_ACTIVE = 'active';
    public const STATUS_PAID = 'paid';

    protected $fillable = [
        'user_id',
        'borrower_id',
        'principal_amount',
        'outstanding_principal',
        'interest_rate',
        'outstanding_interest',
        'overdue_interest',
        'loan_date',
        'commitment_date',
        'agreed_interest_amount',
        'commitment_broken_at',
        'next_interest_due_date',
        'statement_synced_on',
        'status',
    ];

    protected $casts = [
        'principal_amount' => 'decimal:2',
        'outstanding_principal' => 'decimal:2',
        'interest_rate' => 'decimal:2',
        'outstanding_interest' => 'decimal:2',
        'overdue_interest' => 'decimal:2',
        'agreed_interest_amount' => 'decimal:2',
        'loan_date' => 'date',
        'commitment_date' => 'date',
        'commitment_broken_at' => 'datetime',
        'next_interest_due_date' => 'date',
        'statement_synced_on' => 'date',
    ];

    public function payments(): HasMany
    {
        return $this->hasMany(LoanPayment::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function borrower(): BelongsTo
    {
        return $this->belongsTo(Borrower::class);
    }

    public function notificationLogs(): HasMany
    {
        return $this->hasMany(WhatsappNotificationLog::class);
    }

    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }

    public function hasCommitmentDate(): bool
    {
        return $this->commitment_date !== null;
    }

    public function hasBrokenCommitment(): bool
    {
        return $this->commitment_broken_at !== null;
    }

    /**
     * En mora cuando hay un corte vencido sin pagar. next_interest_due_date siempre apunta
     * al corte más antiguo pendiente (ver LoanLedger), así que basta con comparar la fecha.
     */
    public function isOverdue(): bool
    {
        return $this->isActive() && $this->next_interest_due_date->lt(today());
    }

    public function daysOverdue(): int
    {
        return $this->isOverdue()
            ? (int) $this->next_interest_due_date->copy()->startOfDay()->diffInDays(today(), true)
            : 0;
    }

    public function totalOutstanding(): float
    {
        return (float) $this->outstanding_principal + (float) $this->outstanding_interest;
    }
}
