@php
    $tuitionStatus = $payment['status'] ?? 'No Record';
    $tuitionAlert = $tuitionStatus === 'Overdue'
        ? 'danger'
        : ($tuitionStatus === 'Unpaid' ? 'warning' : null);
@endphp

@if ($tuitionAlert)
    <div class="alert alert-{{ $tuitionAlert }} ah-reveal d-flex align-items-start gap-2 mb-4"
         style="--ah-i: 1;" role="alert">
        <i class="fas fa-exclamation-triangle mt-1"></i>
        <div>
            <strong>{{ $tuitionStatus === 'Overdue' ? 'Overdue tuition balance' : 'Unpaid tuition balance' }}:</strong>
            &#8369;{{ number_format((float) ($payment['balance'] ?? 0), 2) }}
            @if (($payment['days_overdue'] ?? 0) > 0)
                ({{ $payment['days_overdue'] }} day(s) overdue)
            @endif
            &mdash; please contact the Finance Office or your guidance counselor.
            <a href="{{ route('student.counselor') }}" class="alert-link">Contact my counselor</a>.
        </div>
    </div>
@endif