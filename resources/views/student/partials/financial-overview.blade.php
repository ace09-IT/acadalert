@php
    $status = $payment['status'] ?? 'No Record';
    $amount = (float) ($payment['amount'] ?? 0);
    $paid = (float) ($payment['paid_amount'] ?? 0);
    $balance = (float) ($payment['balance'] ?? 0);
    $daysOverdue = (int) ($payment['days_overdue'] ?? 0);
    $percent = $amount > 0 ? min(100, round($paid / $amount * 100, 1)) : 0;

    $badge = match ($status) {
        'Paid' => 'bg-success',
        'Partial' => 'bg-warning text-dark',
        'Overdue' => 'bg-danger',
        'Unpaid' => 'bg-secondary',
        default => 'bg-light text-dark border',
    };

    $tone = match ($status) {
        'Paid' => 'success',
        'Partial' => 'warning',
        'Overdue' => 'danger',
        'Unpaid' => 'info',
        default => 'secondary',
    };
@endphp

<div class="sp-finance-summary">
    <div class="d-flex justify-content-between align-items-center gap-2">
        <span class="sp-finance-summary-label">Financial Overview</span>
        <span class="badge {{ $badge }}">{{ $status }}</span>
    </div>

    @php
        $installments = collect($payment['installments'] ?? []);
    @endphp

    @if($installments->isNotEmpty())
        <div class="d-flex flex-wrap gap-1 mt-2 sp-finance-periods">
            @foreach($installments as $installment)
                @php
                    $permit = (string) ($installment['permit_status'] ?? '');
                    $periodTone = match (true) {
                        $permit === 'Blocked' => 'bg-danger',
                        ($installment['status'] ?? '') === 'Paid' => 'bg-success',
                        $permit === 'Partial' => 'bg-warning text-dark',
                        default => 'bg-secondary',
                    };
                    $periodLabel = $permit === 'Pending' ? 'Pending' : (string) ($installment['status'] ?? 'Unpaid');
                @endphp
                <span class="badge {{ $periodTone }}"
                      title="{{ $installment['period'] }}: {{ $installment['status'] ?? 'Unpaid' }} · Balance &#8369;{{ number_format((float) ($installment['balance'] ?? 0), 2) }}">
                    {{ $installment['period'] }}: {{ $periodLabel }}
                </span>
            @endforeach
        </div>
    @endif

    @if($status === 'No Record')
        <div class="sp-finance-summary-amount">—</div>
        <div class="sp-finance-summary-meta">No payment record on file.</div>
    @else
        <div class="sp-finance-summary-amount">&#8369;{{ number_format($balance, 2) }}</div>
        <div class="sp-finance-summary-meta">
            &#8369;{{ number_format($paid, 2) }} paid of &#8369;{{ number_format($amount, 2) }}
            @if($daysOverdue > 0)
                &middot; {{ $daysOverdue }} day(s) overdue
            @elseif($balance > 0.01 && !empty($payment['due_date']))
                &middot; due {{ \Carbon\Carbon::parse($payment['due_date'])->format('M d, Y') }}
            @elseif($balance <= 0.01)
                &middot; fully settled
            @endif
        </div>
    @endif

    <div class="d-flex align-items-center gap-2 mt-2">
        <div class="progress flex-grow-1" role="progressbar" aria-label="Payment progress"
             aria-valuenow="{{ $percent }}" aria-valuemin="0" aria-valuemax="100">
            <div class="progress-bar bg-{{ $tone }}" style="width: {{ $percent }}%;"></div>
        </div>
        <a href="{{ route('student.payments') }}" class="btn btn-sm btn-light">
            View My Payments
        </a>
    </div>
</div>