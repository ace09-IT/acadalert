@php
    $rows = $records ?? collect();

    $statusBadge = static function (string $status): string {
        return match ($status) {
            'Paid' => 'bg-success',
            'Partial' => 'bg-warning text-dark',
            'Overdue' => 'bg-danger',
            default => 'bg-secondary',
        };
    };

    $totalAmount = $rows->sum(fn ($record) => (float) ($record->amount ?? 0));
    $totalPaid = $rows->sum(fn ($record) => (float) ($record->paid_amount ?? 0));
    $totalBalance = $rows->sum(fn ($record) => (float) ($record->effective_balance ?? $record->balance ?? 0));
@endphp

@if($rows->count() > 0)
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead>
                <tr>
                    <th>Exam Period</th>
                    <th class="text-end">Amount</th>
                    <th class="text-end">Paid</th>
                    <th class="text-end">Balance</th>
                    <th>Due Date</th>
                    <th>Status</th>
                    <th>Last Payment</th>
                </tr>
            </thead>
            <tbody>
                @foreach($rows as $record)
                    @php
                        $rowBalance = (float) ($record->effective_balance ?? $record->balance ?? 0);
                        $rowStatus = (string) ($record->effective_status ?? $record->status ?? 'Unpaid');
                    @endphp
                    <tr>
                        <td>
                            <span class="badge bg-secondary">{{ $record->installment_period ?? $record->fee_type ?? 'Fee' }}</span>
                        </td>
                        <td class="text-end">&#8369;{{ number_format((float) ($record->amount ?? 0), 2) }}</td>
                        <td class="text-end text-success">&#8369;{{ number_format((float) ($record->paid_amount ?? 0), 2) }}</td>
                        <td class="text-end {{ $rowBalance > 0.01 ? 'text-danger fw-bold' : 'text-success' }}">
                            &#8369;{{ number_format($rowBalance, 2) }}
                        </td>
                        <td class="text-nowrap {{ !empty($record->is_overdue) ? 'text-danger fw-semibold' : '' }}">
                            {{ !empty($record->due_date) ? \Carbon\Carbon::parse($record->due_date)->format('M d, Y') : '—' }}
                        </td>
                        <td>
                            <span class="badge {{ $statusBadge($rowStatus) }}">{{ $rowStatus }}</span>
                            @if(!empty($record->permit_status))
                                <br><small class="text-muted">Permit: {{ $record->permit_status }}</small>
                            @endif
                        </td>
                        <td class="text-nowrap text-muted">
                            {{ !empty($record->last_payment_date) ? \Carbon\Carbon::parse($record->last_payment_date)->format('M d, Y') : '—' }}
                        </td>
                    </tr>
                @endforeach
            </tbody>
            <tfoot>
                <tr>
                    <th>Total</th>
                    <th class="text-end">&#8369;{{ number_format($totalAmount, 2) }}</th>
                    <th class="text-end">&#8369;{{ number_format($totalPaid, 2) }}</th>
                    <th class="text-end">&#8369;{{ number_format($totalBalance, 2) }}</th>
                    <th colspan="3"></th>
                </tr>
            </tfoot>
        </table>
    </div>
@else
    <div class="text-center text-muted py-5 m-3">
        <i class="fas fa-file-invoice-dollar fa-3x d-block mb-3"></i>
        <p class="mb-1">No payment records found for this period.</p>
        <small>Please contact the Finance Office if you believe this is an error.</small>
    </div>
@endif