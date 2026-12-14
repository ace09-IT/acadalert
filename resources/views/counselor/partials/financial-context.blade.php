@php
    $financialStatus = $financial['status'] ?? 'No Record';
    $financialBadgeClass = match ($financialStatus) {
        'Paid' => 'bg-success',
        'Partial' => 'bg-warning text-dark',
        'Unpaid' => 'bg-secondary',
        'Overdue' => 'bg-danger',
        default => 'bg-light text-muted',
    };
    $financialCapturedLabel = !empty($financialCapturedAt)
        ? \Carbon\Carbon::parse($financialCapturedAt)->format('M d, Y h:i A')
        : null;
@endphp

<div class="mt-3 p-3 border rounded bg-light text-dark">
    <div class="d-flex justify-content-between align-items-start flex-wrap gap-2">
        <div class="fw-bold">
            <i class="fas fa-wallet me-1"></i> Financial Context
            <span class="badge {{ $financialBadgeClass }} ms-1">{{ $financialStatus }}</span>
            @if($hasFinancialRisk ?? false)
                <span class="badge bg-danger ms-1">
                    <i class="fas fa-triangle-exclamation me-1"></i>Financial risk flag
                </span>
            @endif
        </div>
        @if($financialCapturedLabel)
            <span class="badge bg-secondary">As scored {{ $financialCapturedLabel }}</span>
        @endif
    </div>

    @php
        $installments = collect($financial['installments'] ?? []);
        $blockedPeriod = $financial['blocked_period'] ?? null;
    @endphp

    @if($blockedPeriod)
        <div class="alert alert-danger py-2 px-3 mt-2 mb-0 small">
            <i class="fas fa-ban me-1"></i>
            <strong>Blocked exam permit: {{ $blockedPeriod }}</strong>
            @if(!empty($financial['days_overdue']))
                &middot; {{ (int) $financial['days_overdue'] }} day(s) overdue
            @endif
        </div>
    @endif

    @if($installments->isNotEmpty())
        <div class="d-flex flex-wrap gap-1 mt-2">
            @foreach($installments as $installment)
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
                <span class="badge {{ $tone }}">
                    {{ $installment['period'] }}: {{ $label }}
                </span>
            @endforeach
        </div>
    @endif

    @if($financialSnapshotMissing ?? false)
        <div class="small text-muted mt-2">
            <i class="fas fa-info-circle me-1"></i>
            Financial snapshot not recorded for this score. Re-run risk scoring to capture the payment evidence.
        </div>
    @elseif(!($financial['has_record'] ?? false))
        <div class="small text-muted mt-2">
            <i class="fas fa-file-invoice-dollar me-1"></i>
            No payment record found for this student and school year.
        </div>
    @else
        <div class="row g-2 text-center mt-2">
            <div class="col-4">
                <div class="text-muted small">Outstanding Balance</div>
                <div class="fw-bold {{ ($financial['balance'] ?? 0) > 0 ? 'text-danger' : 'text-success' }}">
                    &#8369;{{ number_format((float) ($financial['balance'] ?? 0), 2) }}
                </div>
            </div>
            <div class="col-4">
                <div class="text-muted small">Due Date</div>
                <div class="fw-bold">{{ $financial['due_date'] ?? 'N/A' }}</div>
            </div>
            <div class="col-4">
                <div class="text-muted small">Days Overdue</div>
                <div class="fw-bold {{ ($financial['days_overdue'] ?? 0) > 0 ? 'text-danger' : '' }}">
                    {{ (int) ($financial['days_overdue'] ?? 0) }}
                </div>
            </div>
        </div>
        <div class="small text-muted mt-2">
            <i class="fas fa-info-circle me-1"></i>
            This is the payment evidence the AI used when this score was produced.
            @if(($financial['days_overdue'] ?? 0) > 0)
                The balance is <strong class="text-danger">{{ $financial['days_overdue'] }} day(s) overdue</strong>.
            @elseif(($financial['balance'] ?? 0) > 0)
                The balance is due on {{ $financial['due_date'] ?? 'N/A' }}.
            @else
                The account is fully paid.
            @endif
        </div>
    @endif

    <div class="mt-2">
        <button type="button" class="btn btn-sm btn-outline-danger"
                data-bs-toggle="modal" data-bs-target="#sessionModal"
                data-financial-follow-up="1">
            <i class="fas fa-hand-holding-usd me-1"></i> Log finance follow-up
        </button>
    </div>
</div>