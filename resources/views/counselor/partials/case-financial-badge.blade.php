@php
    $financialStatus = $case->financial_status ?? null;
    $financialBalance = (float) ($case->financial_balance ?? 0);
    $hasFinancialRisk = (bool) ($case->has_financial_risk ?? false);
    $financialBadge = match ($financialStatus) {
        'Overdue' => 'bg-danger',
        'Partial' => 'bg-warning text-dark',
        'Unpaid' => 'bg-secondary',
        'Paid' => 'bg-success',
        default => 'bg-light text-muted',
    };
@endphp

@if($hasFinancialRisk)
    <span class="badge bg-danger ms-1">
        <i class="fas fa-wallet me-1"></i>{{ $financialStatus ?: 'Financial risk' }}
    </span>
@elseif($financialStatus !== null && $financialStatus !== 'Paid')
    <span class="badge {{ $financialBadge }} ms-1">{{ $financialStatus }}</span>
@endif

@if($financialBalance > 0)
    <div class="small text-danger mt-1">
        &#8369;{{ number_format($financialBalance, 2) }}
    </div>
@endif