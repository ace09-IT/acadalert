@php
    $status = $summary['status'] ?? 'No Record';
    $amount = (float) ($summary['amount'] ?? 0);
    $paid = (float) ($summary['paid_amount'] ?? 0);
    $balance = (float) ($summary['balance'] ?? 0);
    $daysOverdue = (int) ($summary['days_overdue'] ?? 0);
    $percent = $amount > 0 ? min(100, round($paid / $amount * 100, 1)) : 0;

    $statusTone = $statusTone ?? match ($status) {
        'Paid' => 'success',
        'Partial' => 'warning',
        'Overdue' => 'danger',
        'Unpaid' => 'info',
        default => 'secondary',
    };

    $statusBadge = $statusBadge ?? match ($status) {
        'Paid' => 'bg-success',
        'Partial' => 'bg-warning text-dark',
        'Overdue' => 'bg-danger',
        'Unpaid' => 'bg-secondary',
        default => 'bg-light text-dark border',
    };

    $statusCard = match ($status) {
        'Paid' => 'success',
        'Partial' => 'warning',
        'Overdue' => 'danger',
        'Unpaid' => 'info',
        default => 'secondary',
    };
@endphp

<div class="row ah-reveal" style="--ah-i: 1;">
    <div class="col-md-3 col-6 mb-4">
        <div class="stat-card primary">
            <div class="d-flex justify-content-between align-items-center">
                <div>
                    <div class="stat-label">Total Assessed</div>
                    <div class="stat-number">&#8369;{{ number_format($amount, 2) }}</div>
                </div>
                <div class="stat-icon"><i class="fas fa-file-invoice-dollar"></i></div>
            </div>
        </div>
    </div>

    <div class="col-md-3 col-6 mb-4">
        <div class="stat-card success">
            <div class="d-flex justify-content-between align-items-center">
                <div>
                    <div class="stat-label">Total Paid</div>
                    <div class="stat-number">&#8369;{{ number_format($paid, 2) }}</div>
                </div>
                <div class="stat-icon"><i class="fas fa-check-circle"></i></div>
            </div>
        </div>
    </div>

    <div class="col-md-3 col-6 mb-4">
        <div class="stat-card {{ $balance > 0.01 ? 'danger' : 'success' }}">
            <div class="d-flex justify-content-between align-items-center">
                <div>
                    <div class="stat-label">Outstanding Balance</div>
                    <div class="stat-number">&#8369;{{ number_format($balance, 2) }}</div>
                </div>
                <div class="stat-icon"><i class="fas fa-scale-balanced"></i></div>
            </div>
        </div>
    </div>

    <div class="col-md-3 col-6 mb-4">
        <div class="stat-card {{ $statusCard }}">
            <div class="d-flex justify-content-between align-items-center">
                <div>
                    <div class="stat-label">Payment Status</div>
                    <div class="stat-number">{{ $status }}</div>
                    <small class="d-block">
                        @if($daysOverdue > 0)
                            {{ $daysOverdue }} day(s) overdue
                        @elseif($balance > 0.01 && !empty($summary['due_date']))
                            Due {{ \Carbon\Carbon::parse($summary['due_date'])->format('M d, Y') }}
                        @elseif($status === 'Paid')
                            Fully settled
                        @else
                            No outstanding balance
                        @endif
                    </small>
                </div>
                <div class="stat-icon"><i class="fas fa-wallet"></i></div>
            </div>
        </div>
    </div>
</div>

<div class="row ah-reveal" style="--ah-i: 1.5;">
    <div class="col-12 mb-4">
        <div class="card ah-glow">
            <div class="card-header">
                <i class="fas fa-chart-simple text-primary"></i> Payment Progress
                <span class="badge {{ $statusBadge }} ms-2">{{ $status }}</span>
            </div>
            <div class="card-body">
                <div class="d-flex justify-content-between small text-muted mb-1">
                    <span>&#8369;{{ number_format($paid, 2) }} paid</span>
                    <span>&#8369;{{ number_format($amount, 2) }} total</span>
                </div>
                <div class="progress" style="height: 12px;" role="progressbar"
                     aria-label="Payment progress" aria-valuenow="{{ $percent }}"
                     aria-valuemin="0" aria-valuemax="100">
                    <div class="progress-bar bg-{{ $statusTone }}" style="width: {{ $percent }}%;"></div>
                </div>
                <div class="d-flex justify-content-between small mt-2">
                    <span class="text-muted">{{ $percent }}% settled</span>
                    <span class="{{ $balance > 0.01 ? 'text-danger fw-semibold' : 'text-success fw-semibold' }}">
                        &#8369;{{ number_format($balance, 2) }} outstanding
                    </span>
                </div>
                @if(!empty($summary['installments']))
                    <div class="d-flex flex-wrap gap-2 mt-3">
                        @foreach($summary['installments'] as $installment)
                            @php
                                $permit = (string) ($installment['permit_status'] ?? '');
                                $tone = match (true) {
                                    $permit === 'Blocked' => 'bg-danger',
                                    ($installment['status'] ?? '') === 'Paid' => 'bg-success',
                                    $permit === 'Partial' => 'bg-warning text-dark',
                                    default => 'bg-secondary',
                                };
                                $label = $permit === 'Pending' ? 'Pending' : (string) ($installment['status'] ?? 'Unpaid');
                            @endphp
                            <div class="border rounded px-3 py-2 small">
                                <div class="fw-semibold">{{ $installment['period'] }}</div>
                                <span class="badge {{ $tone }}">{{ $label }}</span>
                                <div class="text-muted mt-1">
                                    &#8369;{{ number_format((float) ($installment['balance'] ?? 0), 2) }} left
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif
                @if(($summary['has_record'] ?? false) === false)
                    <div class="small text-muted mt-2">
                        <i class="fas fa-circle-info me-1"></i>
                        No payment record is on file for this period.
                    </div>
                @endif
            </div>
        </div>
    </div>
</div>