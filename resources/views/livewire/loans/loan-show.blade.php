@php
    $money = fn ($v) => '$'.number_format((float) $v, 2);
    $statusLabels = [
        'paid' => ['Pagado', 'bg-green-100 text-green-800'],
        'overdue' => ['En mora', 'bg-red-100 text-red-800'],
        'current' => ['Mes en curso', 'bg-yellow-100 text-yellow-800'],
    ];
@endphp
<div class="space-y-6">
    <div class="bg-white shadow-sm sm:rounded-lg p-6">
        <div class="flex items-center justify-between mb-4 flex-wrap gap-2">
            <h3 class="text-lg font-medium text-gray-900">{{ $loan->borrower->name }}</h3>
            <div class="flex items-center gap-2">
                @if ($payments->isEmpty())
                    <a href="{{ route('loans.edit', $loan) }}" class="text-sm text-brand-600 hover:text-brand-800 hover:underline">Editar</a>
                @endif
                @if ($loan->hasBrokenCommitment())
                    <span class="inline-flex items-center rounded-full bg-red-100 px-2 py-1 text-xs font-medium text-red-800">Incumplió acuerdo</span>
                @endif
                @if ($statement->isOverdue())
                    <span class="inline-flex items-center rounded-full bg-red-100 px-2 py-1 text-xs font-medium text-red-800">En mora</span>
                @endif
                @if ($loan->status === 'paid')
                    <span class="inline-flex items-center rounded-full bg-green-100 px-2 py-1 text-xs font-medium text-green-800">Pagado</span>
                @else
                    <span class="inline-flex items-center rounded-full bg-yellow-100 px-2 py-1 text-xs font-medium text-yellow-800">Activo</span>
                @endif
            </div>
        </div>

        <div class="grid grid-cols-2 sm:grid-cols-4 gap-4 text-sm">
            <div>
                <div class="text-gray-500">Teléfono</div>
                <div class="font-medium">{{ $loan->borrower->phone }}</div>
            </div>
            <div>
                <div class="text-gray-500">Referencia</div>
                <div class="font-medium">{{ $loan->borrower->reference }}</div>
            </div>
            <div>
                <div class="text-gray-500">Responsable</div>
                <div class="font-medium">{{ $loan->user?->name ?? '—' }}</div>
            </div>
            <div>
                <div class="text-gray-500">Fecha del préstamo</div>
                <div class="font-medium">{{ $loan->loan_date->format('d/m/Y') }}</div>
            </div>
            <div>
                <div class="text-gray-500">Capital inicial</div>
                <div class="font-medium">{{ $money($loan->principal_amount) }}</div>
            </div>
            <div>
                <div class="text-gray-500">Tasa de interés mensual</div>
                <div class="font-medium">{{ rtrim(rtrim(number_format($loan->interest_rate, 2), '0'), '.') }}%</div>
            </div>
            <div>
                <div class="text-gray-500">Capital pendiente</div>
                <div class="font-medium">{{ $money($statement->outstandingPrincipal) }}</div>
            </div>
            @if ($loan->hasCommitmentDate())
                <div>
                    <div class="text-gray-500">Compromiso: {{ $loan->commitment_date->format('d/m/Y') }}</div>
                    <div class="font-medium">Interés pactado {{ $money($loan->agreed_interest_amount) }}</div>
                    @if ($loan->hasBrokenCommitment())
                        <div class="text-xs text-red-700">Incumplido desde {{ $loan->commitment_broken_at->format('d/m/Y') }}</div>
                    @endif
                </div>
            @endif
        </div>
    </div>

    @if (! $statement->isPaid)
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
            <div @class(['rounded-lg border px-4 py-3', 'border-red-200 bg-red-50' => $statement->isOverdue(), 'border-gray-200 bg-white' => ! $statement->isOverdue()])>
                <div @class(['text-sm', 'text-red-800' => $statement->isOverdue(), 'text-gray-500' => ! $statement->isOverdue()])>Interés en mora</div>
                <div @class(['text-xl font-semibold', 'text-red-700' => $statement->isOverdue(), 'text-gray-900' => ! $statement->isOverdue()])>{{ $money($statement->overdueInterest) }}</div>
                <div class="text-xs text-gray-600">
                    @if ($statement->isOverdue())
                        {{ $statement->overdueMonths }} {{ $statement->overdueMonths === 1 ? 'mes vencido' : 'meses vencidos' }} · {{ $statement->daysOverdue }} {{ $statement->daysOverdue === 1 ? 'día' : 'días' }} en mora (desde {{ $statement->nextDueDate->format('d/m/Y') }})
                    @else
                        Al día
                    @endif
                </div>
            </div>
            <div class="rounded-lg border border-gray-200 bg-white px-4 py-3">
                <div class="text-sm text-gray-500">Mes en curso</div>
                <div class="text-xl font-semibold text-gray-900">{{ $money($statement->currentInterest) }}</div>
                <div class="text-xs text-gray-600">
                    @if ($statement->currentPeriod)
                        {{ $statement->currentPeriod['start']->format('d/m/Y') }} – {{ $statement->currentPeriod['end']->format('d/m/Y') }} · vence el {{ $statement->currentPeriod['end']->format('d/m/Y') }}
                        @if ($statement->currentInterest <= 0)
                            (ya pagado)
                        @endif
                    @endif
                </div>
            </div>
            <div class="rounded-lg border border-gray-200 bg-white px-4 py-3">
                <div class="text-sm text-gray-500">Para quedar al día hoy</div>
                <div class="text-xl font-semibold text-gray-900">{{ $money($statement->amountToBeCurrent()) }}</div>
                <div class="text-xs text-gray-600">
                    @if ($statement->currentPeriod)
                        Al corte del {{ $statement->currentPeriod['end']->format('d/m/Y') }}: {{ $money($statement->amountDueAtNextCut()) }}<br>
                    @endif
                    Para cancelar todo hoy: {{ $money($statement->payoffAmount()) }}
                </div>
            </div>
        </div>
    @endif

    <div class="bg-white shadow-sm sm:rounded-lg p-6">
        <h3 class="text-lg font-medium text-gray-900 mb-4">Intereses por mes</h3>
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200 text-sm">
                <thead>
                    <tr class="text-left text-gray-500">
                        <th class="px-3 py-2">#</th>
                        <th class="px-3 py-2">Periodo</th>
                        <th class="px-3 py-2">Vence</th>
                        <th class="px-3 py-2">Capital base</th>
                        <th class="px-3 py-2">Interés</th>
                        <th class="px-3 py-2">Pagado</th>
                        <th class="px-3 py-2">Pendiente</th>
                        <th class="px-3 py-2">Estado</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @foreach (array_reverse($statement->periods) as $period)
                        <tr>
                            <td class="px-3 py-2">{{ $period['number'] }}</td>
                            <td class="px-3 py-2">{{ $period['start']->format('d/m/Y') }} – {{ $period['end']->format('d/m/Y') }}</td>
                            <td class="px-3 py-2">{{ $period['end']->format('d/m/Y') }}</td>
                            <td class="px-3 py-2">{{ $money($period['principal_base']) }}</td>
                            <td class="px-3 py-2">{{ $money($period['interest']) }}</td>
                            <td class="px-3 py-2">{{ $money($period['paid']) }}</td>
                            <td @class(['px-3 py-2', 'text-red-700 font-medium' => $period['status'] === 'overdue'])>{{ $money($period['pending']) }}</td>
                            <td class="px-3 py-2">
                                <span class="inline-flex items-center rounded-full px-2 py-1 text-xs font-medium {{ $statusLabels[$period['status']][1] }}">{{ $statusLabels[$period['status']][0] }}</span>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>

    @if ($loan->status !== 'paid')
        <div class="bg-white shadow-sm sm:rounded-lg p-6 max-w-lg">
            <h3 class="text-lg font-medium text-gray-900 mb-4">Registrar abono</h3>
            <form
                wire:submit="registerPayment"
                x-data="{ confirmed: false }"
                x-on:submit="
                    if (! confirmed) {
                        $event.preventDefault();
                        Swal.fire({
                            title: '¿Registrar este abono?',
                            text: 'Se aplicará primero a los meses en mora, luego al mes en curso y el excedente a capital.',
                            icon: 'question',
                            showCancelButton: true,
                            confirmButtonText: 'Sí, registrar',
                            cancelButtonText: 'Cancelar',
                        }).then((result) => {
                            if (result.isConfirmed) {
                                confirmed = true;
                                $el.requestSubmit();
                            }
                        });
                    } else {
                        confirmed = false;
                    }
                "
                class="space-y-4"
            >
                <div>
                    <x-input-label for="amount" value="Monto del abono" />
                    <x-money-input id="amount" class="mt-1" wire:model="amount" />
                    <x-input-error :messages="$errors->get('amount')" class="mt-1" />
                </div>
                <div>
                    <x-input-label for="paid_at" value="Fecha del abono" />
                    <x-date-input id="paid_at" class="mt-1" wire:model="paid_at" />
                    <x-input-error :messages="$errors->get('paid_at')" class="mt-1" />
                </div>
                <p class="text-xs text-gray-500">
                    El abono se aplica primero al interés en mora ({{ $money($statement->overdueInterest) }}), luego al mes en curso ({{ $money($statement->currentInterest) }}) y el excedente al capital.
                </p>
                <x-primary-button>Registrar abono</x-primary-button>
            </form>
        </div>
    @endif

    <div class="bg-white shadow-sm sm:rounded-lg p-6">
        <h3 class="text-lg font-medium text-gray-900 mb-4">Historial de abonos</h3>
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200 text-sm">
                <thead>
                    <tr class="text-left text-gray-500">
                        <th class="px-3 py-2">Fecha</th>
                        <th class="px-3 py-2">Monto total</th>
                        <th class="px-3 py-2">A interés</th>
                        <th class="px-3 py-2">A capital</th>
                        <th class="px-3 py-2">Capital restante</th>
                        <th class="px-3 py-2">Interés restante</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse ($payments as $payment)
                        <tr>
                            <td class="px-3 py-2">{{ $payment->paid_at->format('d/m/Y') }}</td>
                            <td class="px-3 py-2">${{ number_format($payment->total_amount, 2) }}</td>
                            <td class="px-3 py-2">${{ number_format($payment->interest_amount, 2) }}</td>
                            <td class="px-3 py-2">${{ number_format($payment->principal_amount, 2) }}</td>
                            <td class="px-3 py-2">${{ number_format($payment->resulting_outstanding_principal, 2) }}</td>
                            <td class="px-3 py-2">${{ number_format($payment->resulting_outstanding_interest, 2) }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-3 py-4 text-center text-gray-500">Aún no hay abonos registrados.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    @if ($otherLoans->isNotEmpty())
        <div class="bg-white shadow-sm sm:rounded-lg p-6">
            <h3 class="text-lg font-medium text-gray-900 mb-4">Historial de este cliente ({{ $otherLoans->count() }} préstamo(s) más)</h3>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200 text-sm">
                    <thead>
                        <tr class="text-left text-gray-500">
                            <th class="px-3 py-2">Fecha</th>
                            <th class="px-3 py-2">Capital inicial</th>
                            <th class="px-3 py-2">Estado</th>
                            <th class="px-3 py-2"></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @foreach ($otherLoans as $other)
                            <tr>
                                <td class="px-3 py-2">{{ $other->loan_date->format('d/m/Y') }}</td>
                                <td class="px-3 py-2">${{ number_format($other->principal_amount, 2) }}</td>
                                <td class="px-3 py-2">
                                    <div class="flex items-center gap-1 flex-wrap">
                                        @if ($other->status === 'paid')
                                            <span class="inline-flex items-center rounded-full bg-green-100 px-2 py-1 text-xs font-medium text-green-800">Pagado</span>
                                        @else
                                            <span class="inline-flex items-center rounded-full bg-yellow-100 px-2 py-1 text-xs font-medium text-yellow-800">Activo</span>
                                        @endif
                                        @if ($other->hasBrokenCommitment())
                                            <span class="inline-flex items-center rounded-full bg-red-100 px-2 py-1 text-xs font-medium text-red-800">Incumplió</span>
                                        @endif
                                    </div>
                                </td>
                                <td class="px-3 py-2">
                                    <a href="{{ route('loans.show', $other) }}" class="text-brand-600 hover:text-brand-800 hover:underline">Ver</a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif
</div>
