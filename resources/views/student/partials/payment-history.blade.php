@php
    $events = $history ?? collect();

    $statusBadge = static function (string $status): string {
        return match ($status) {
            'Paid' => 'bg-success',
            'Partial' => 'bg-warning text-dark',
            'Overdue' => 'bg-danger',
            default => 'bg-secondary',
        };
    };
@endphp

@if($events->count() > 0)
    <div class="row ah-reveal" style="--ah-i: {{ $index ?? 3 }};">
        <div class="col-12 mb-4">
            <div class="card ah-glow">
                <div class="card-header">
                    <i class="fas fa-clock-rotate-left text-primary"></i> Recent Payment Activity
                    <span class="badge bg-light text-primary ms-2">{{ $events->count() }}</span>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-sm table-hover align-middle mb-0">
                            <thead>
                                <tr>
                                    <th>Date</th>
                                    <th>Action</th>
                                    <th>Status Change</th>
                                    <th class="text-end">Amount</th>
                                    <th>Notes</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($events as $event)
                                    <tr>
                                        <td class="text-nowrap">
                                            {{ !empty($event->created_at) ? \Carbon\Carbon::parse($event->created_at)->format('M d, Y h:i A') : '—' }}
                                        </td>
                                        <td>
                                            <span class="badge bg-secondary">{{ $event->action ?? 'Update' }}</span>
                                        </td>
                                        <td>
                                            @if(!empty($event->old_status))
                                                <span class="badge {{ $statusBadge((string) $event->old_status) }}">{{ $event->old_status }}</span>
                                                <i class="fas fa-arrow-right mx-1 text-muted"></i>
                                            @endif
                                            <span class="badge {{ $statusBadge((string) ($event->new_status ?? 'Unpaid')) }}">
                                                {{ $event->new_status ?? '—' }}
                                            </span>
                                        </td>
                                        <td class="text-end">&#8369;{{ number_format((float) ($event->amount_changed ?? 0), 2) }}</td>
                                        <td class="text-muted small">{{ $event->notes ?? '—' }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endif