@php
    $installmentsByPeriod = collect($payment->installments ?? [])->keyBy('period');
    $effectiveStatus = (string) ($payment->effective_status ?? $payment->status);
    $effectiveBalance = (float) ($payment->effective_balance ?? $payment->balance);
    $effectiveBadge = match ($effectiveStatus) {
        'Paid' => 'bg-success',
        'Partial' => 'bg-warning text-dark',
        'Overdue' => 'bg-danger',
        'Unpaid' => 'bg-secondary',
        default => 'bg-light text-dark border',
    };
    $openInstallment = collect($payment->installments ?? [])
        ->first(fn ($installment) => ($installment['balance'] ?? 0) > 0.01);
@endphp

<tr>
    <td>
        <strong>{{ $payment->first_name }} {{ $payment->last_name }}</strong>
        <br>
        <small class="text-muted">{{ $payment->student_email }}</small>
    </td>
    <td><code>{{ $payment->student_number }}</code></td>
    <td>
        <span class="badge bg-secondary">{{ $payment->program_code }}</span>
        <br>
        <small class="text-muted">{{ $payment->department_code }}</small>
    </td>

    @foreach($periods as $period)
        @php $installment = $installmentsByPeriod->get($period); @endphp
        <td class="text-center align-top">
            @if($installment)
                @php
                    $permit = (string) ($installment['permit_status'] ?? '');
                    $periodLabel = $permit === 'Pending' ? 'Pending' : (string) ($installment['status'] ?? 'Unpaid');
                    $periodBadge = match (true) {
                        $permit === 'Blocked' => 'bg-danger',
                        ($installment['status'] ?? '') === 'Paid' => 'bg-success',
                        $permit === 'Partial' => 'bg-warning text-dark',
                        default => 'bg-secondary',
                    };
                    $periodTitle = $period . ': ' . ($installment['status'] ?? 'Unpaid')
                        . ' · Balance PHP ' . number_format((float) ($installment['balance'] ?? 0), 2)
                        . ' · Due ' . (($installment['due_date'] ?? null)
                            ? date('M d, Y', strtotime($installment['due_date']))
                            : 'N/A');
                @endphp
                <span class="badge {{ $periodBadge }}" title="{{ $periodTitle }}">{{ $periodLabel }}</span>
                <br>
                <small class="{{ ($installment['balance'] ?? 0) > 0.01 ? 'text-danger' : 'text-success' }}">
                    &#8369;{{ number_format((float) ($installment['balance'] ?? 0), 2) }}
                </small>
                <br>
                <small class="text-muted">
                    {{ ($installment['due_date'] ?? null) ? date('M d, Y', strtotime($installment['due_date'])) : '—' }}
                </small>
                @if(($installment['balance'] ?? 0) > 0.01)
                    <br>
                    <button class="btn btn-sm btn-outline-success mt-1"
                            onclick="recordPayment({{ $payment->id }}, '{{ $period }}')"
                            title="Record {{ $period }} payment">
                        <i class="fas fa-plus"></i>
                    </button>
                @endif
            @else
                <span class="text-muted">—</span>
            @endif
        </td>
    @endforeach

    <td class="text-end">&#8369;{{ number_format((float) $payment->amount, 2) }}</td>
    <td class="text-end text-success">&#8369;{{ number_format((float) $payment->paid_amount, 2) }}</td>
    <td class="text-end">
        <span class="{{ $effectiveBalance > 0.01 ? 'text-danger fw-bold' : 'text-success' }}">
            &#8369;{{ number_format($effectiveBalance, 2) }}
        </span>
    </td>
    <td>
        <span class="badge {{ $effectiveBadge }}">{{ $effectiveStatus }}</span>
        @if(!empty($payment->blocked_period))
            <br><small class="text-danger">Blocked: {{ $payment->blocked_period }}</small>
        @endif
    </td>
    <td class="text-nowrap">
        <button class="btn btn-sm btn-outline-primary" onclick="viewPayment({{ $payment->id }})" title="View installments">
            <i class="fas fa-eye"></i>
        </button>
        @if($openInstallment)
            <button class="btn btn-sm btn-outline-success"
                    onclick="recordPayment({{ $payment->id }}, '{{ $openInstallment['period'] }}')"
                    title="Record {{ $openInstallment['period'] }} payment">
                <i class="fas fa-plus"></i>
            </button>
        @endif
    </td>
</tr>