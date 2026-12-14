@php
    $before = is_array($financialBefore ?? null) ? $financialBefore : [];
    $after = is_array($financialAfter ?? null) ? $financialAfter : [];

    $beforeStatus = $before['status'] ?? 'No Record';
    $afterStatus = $after['status'] ?? 'No Record';

    $badgeFor = static function (string $status): string {
        return match ($status) {
            'Paid' => 'bg-success',
            'Partial' => 'bg-warning text-dark',
            'Unpaid' => 'bg-secondary',
            'Overdue' => 'bg-danger',
            default => 'bg-light text-muted',
        };
    };

    $beforeHasRecord = (bool) ($before['has_record'] ?? false);
    $financialResolved = $beforeHasRecord
        && in_array($beforeStatus, ['Overdue', 'Unpaid', 'Partial'], true)
        && $afterStatus === 'Paid';
    $stillOverdue = $afterStatus === 'Overdue';
@endphp

<div class="border rounded p-3 mb-3 bg-light text-dark">
    <div class="text-muted small text-uppercase fw-bold mb-2">
        <i class="fas fa-wallet me-1"></i>Financial Progress
    </div>

    @if(!$beforeHasRecord && $beforeStatus === 'No Record')
        <div class="small text-muted">
            No financial baseline was recorded for this case. Re-run scoring for the
            escalation period to capture it.
        </div>
    @else
        <div class="row g-2 text-center align-items-center">
            <div class="col-md-5">
                <div class="gc-financial-tile rounded p-2">
                    <div class="small text-muted">Before Intervention</div>
                    <span class="badge {{ $badgeFor($beforeStatus) }}">{{ $beforeStatus }}</span>
                    <div class="small">&#8369;{{ number_format((float) ($before['balance'] ?? 0), 2) }}</div>
                </div>
            </div>
            <div class="col-md-2">
                <i class="fas fa-arrow-right text-muted"></i>
            </div>
            <div class="col-md-5">
                <div class="gc-financial-tile rounded p-2">
                    <div class="small text-muted">Latest Snapshot</div>
                    <span class="badge {{ $badgeFor($afterStatus) }}">{{ $afterStatus }}</span>
                    <div class="small">&#8369;{{ number_format((float) ($after['balance'] ?? 0), 2) }}</div>
                </div>
            </div>
        </div>

        <div class="small mt-2">
            @if($financialResolved)
                <span class="text-success fw-bold">
                    <i class="fas fa-check-circle me-1"></i>Financial issue resolved.
                </span>
                @if(($improvement ?? 0) <= 0)
                    The risk score will update on the next scoring run.
                @endif
            @elseif($stillOverdue)
                <span class="text-danger fw-bold">
                    <i class="fas fa-exclamation-triangle me-1"></i>Still overdue.
                </span>
                Coordinate with the Finance Office before closing the case.
            @else
                <span class="text-muted">
                    <i class="fas fa-info-circle me-1"></i>No change in financial status since escalation.
                </span>
            @endif
        </div>
    @endif
</div>