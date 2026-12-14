@php
    $financeActionKeys = [
        'finance_referral',
        'finance_office',
        'payment_plan',
        'financial_aid',
        'financial_counseling',
    ];

    $isFinanceAction = static function (array $action) use ($financeActionKeys): bool {
        $key = strtolower((string) ($action['action'] ?? ''));
        $details = (string) ($action['details'] ?? '');

        return in_array($key, $financeActionKeys, true)
            || preg_match('/\b(finance|payment|tuition|balance)\b/i', $details) === 1;
    };

    $actions = is_array($actions ?? null) ? $actions : [];
    $hasFinanceAction = collect($actions)->contains(fn ($action) => $isFinanceAction((array) $action));
    $textMentionsFinance = preg_match(
        '/\b(finance|payment|tuition|balance)\b/i',
        (string) ($forwardedText ?? '')
    ) === 1;
@endphp

@if($hasFinanceAction || $textMentionsFinance)
    <div class="alert alert-warning small mt-3 mb-0">
        <i class="fas fa-hand-holding-usd me-1"></i>
        <strong>Finance referral included.</strong>
        Coordinate with the Finance Office on the tuition balance and payment options.
    </div>
@endif

@if(count($actions) > 0)
    <div class="mt-3">
        <button class="btn btn-sm btn-outline-secondary" type="button"
                data-bs-toggle="collapse" data-bs-target="#structuredRecommendation"
                aria-expanded="false" aria-controls="structuredRecommendation">
            <i class="fas fa-list me-1"></i> Structured view
        </button>
        <div class="collapse mt-2" id="structuredRecommendation">
            <ul class="mb-0 small">
                @foreach($actions as $action)
                    @php
                        $action = (array) $action;
                        $priority = $action['priority'] ?? 'medium';
                        $isFinance = $isFinanceAction($action);
                    @endphp
                    <li class="mb-1">
                        <span class="badge bg-{{ $priority === 'high' ? 'danger' : ($priority === 'medium' ? 'warning' : 'info') }} me-1">
                            {{ $priority }}
                        </span>
                        @if(!empty($action['action']) && $action['action'] !== 'custom')
                            <span class="badge {{ $isFinance ? 'bg-danger' : 'bg-secondary' }} me-1">
                                @if($isFinance)<i class="fas fa-wallet me-1"></i>@endif
                                {{ ucfirst(str_replace('_', ' ', (string) $action['action'])) }}
                            </span>
                        @endif
                        {{ $action['details'] ?? '' }}
                    </li>
                @endforeach
            </ul>
        </div>
    </div>
@endif