@extends('layouts.app')

@section('title', 'Student Basis - {{ $student->first_name }} {{ $student->last_name }} - AcadAlert')

@section('page_title', 'Student Risk Basis')
@section('page_actions')
    <div class="d-flex align-items-center gap-2">
        <a href="{{ route('academic-head.block', $blockId) }}" class="btn btn-sm btn-outline-secondary">
            <i class="fas fa-arrow-left me-1"></i> Back to {{ $block->name }}
        </a>
        <form method="GET" action="{{ route('academic-head.block.student.basis', ['blockId' => $blockId, 'studentId' => $student->id]) }}" class="d-inline">
            <select name="period" class="form-select form-select-sm" onchange="this.form.submit()">
                @foreach ($periods as $period)
                    <option value="{{ $period }}" {{ $period === $currentPeriod ? 'selected' : '' }}>{{ $period }}</option>
                @endforeach
            </select>
            <input type="hidden" name="school_year" value="{{ $schoolYear }}">
        </form>
    </div>
@endsection

@section('content')
<div class="ah-page" style="--ah-photo: url('{{ asset('images/backgrounds/maincampus03.webp') }}')">

    <!-- Banded header: student identity & placement -->
    <div class="card ah-glow mb-4">
        <div class="card-header bg-primary text-white d-flex align-items-center gap-3">
            <img src="{{ asset('images/logo/acadalert_notxt.png') }}" alt="" aria-hidden="true" class="rounded-circle" width="36" height="36">
            <div>
                <span class="d-block small text-opacity-75">Basis Verification &middot; {{ $currentPeriod }} &middot; {{ $schoolYear }}</span>
                <h5 class="mb-0">{{ $student->first_name }} {{ $student->last_name }}</h5>
                <span class="small text-opacity-90">{{ $student->student_number }} &middot; {{ $placement['program_code'] ?? '-' }} &middot; Year {{ $placement['year_number'] }} &middot; Block {{ $block->name }}</span>
            </div>
        </div>
        <div class="card-body">
            <div class="row g-3 text-center">
                <div class="col-6 col-sm-3">
                    <div class="stat-card primary h-100">
                        <div class="stat-icon"><i class="fas fa-user-graduate"></i></div>
                        <div class="stat-number">{{ $student->student_number }}</div>
                        <div class="stat-label">Student Number</div>
                    </div>
                </div>
                <div class="col-6 col-sm-3">
                    <div class="stat-card success h-100">
                        <div class="stat-icon"><i class="fas fa-book"></i></div>
                        <div class="stat-number">{{ $placement['program_code'] ?? '-' }}</div>
                        <div class="stat-label">Program</div>
                    </div>
                </div>
                <div class="col-6 col-sm-3">
                    <div class="stat-card info h-100">
                        <div class="stat-icon"><i class="fas fa-layer-group"></i></div>
                        <div class="stat-number">Year {{ $placement['year_number'] }}</div>
                        <div class="stat-label">Year Level</div>
                    </div>
                </div>
                <div class="col-6 col-sm-3">
                    <div class="stat-card secondary h-100">
                        <div class="stat-icon"><i class="fas fa-hashtag"></i></div>
                        <div class="stat-number">{{ $block->name }}</div>
                        <div class="stat-label">Block</div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <!-- Current risk score -->
    <div class="card ah-glow mb-4 {{ $riskScore >= 75 ? 'border-danger' : ($riskScore >= 50 ? 'border-warning' : 'border-success') }}">
        <div class="card-header bg-primary text-white d-flex justify-content-between align-items-center">
            <span><i class="fas fa-shield-halved me-2"></i> Current Risk Score &mdash; {{ $currentPeriod }}</span>
            <span class="badge {{ $riskBadgeClass }}">{{ $riskLevel }}</span>
        </div>
        <div class="card-body">
            <div class="row align-items-center">
                <div class="col-md-6 text-center mb-3 mb-md-0">
                    <div class="display-4 fw-bold text-primary">{{ number_format($riskScore) }}</div>
                    <div class="text-muted small">Risk score</div>
                </div>
                <div class="col-md-6">
                    <p class="mb-3">The basis below shows the per-subject grades, attendance and payment status that feed the AI risk score for <strong>{{ $currentPeriod }}</strong>. Use it to verify why the student was scored {{ $riskLevel }}.</p>
                    @php
                        $riskBand = match (true) {
                            $riskScore >= 75 => ['High', 'border-danger', 'badge-risk-high'],
                            $riskScore >= 50 => ['Moderate', 'border-warning', 'badge-risk-moderate'],
                            default => ['Low', 'border-success', 'badge-risk-low'],
                        };
                    @endphp
                    <span class="badge {{ $riskBand[2] }} fw-bold">{{ $riskBand[0] }} risk &mdash; score {{ $riskScore }}</span>
                </div>
            </div>
        </div>
    </div>

    @php
        $paymentStatus = $payment['status'] ?? 'No Record';
        $paymentBadgeClass = match ($paymentStatus) {
            'Paid' => 'bg-success',
            'Partial' => 'bg-warning text-dark',
            'Unpaid' => 'bg-secondary',
            'Overdue' => 'bg-danger',
            default => 'bg-light text-muted',
        };

        $paymentCapturedLabel = $paymentCapturedAt
            ? \Carbon\Carbon::parse($paymentCapturedAt)->format('M d, Y h:i A')
            : null;
    @endphp

    <!-- Financial status: a contributing input to the AI risk score -->
    <div class="card ah-glow mb-4">
        <div class="card-header bg-primary text-white d-flex justify-content-between align-items-center">
            <span><i class="fas fa-wallet me-2"></i> Financial Status &mdash; {{ $schoolYear }} &middot; 1st Semester</span>
            <div class="d-flex align-items-center gap-2">
                @if ($paymentCapturedLabel)
                    <span class="badge bg-light text-dark">As scored {{ $paymentCapturedLabel }}</span>
                @endif
                <span class="badge {{ $paymentBadgeClass }}">{{ $paymentStatus }}</span>
            </div>
        </div>
        <div class="card-body">
            @if ($paymentSnapshotMissing ?? false)
                <div class="alert alert-warning mb-0">
                    <i class="fas fa-triangle-exclamation me-2"></i>
                    <strong>Financial snapshot not recorded.</strong>
                    This score predates financial snapshots. Re-run risk scoring to capture the payment
                    evidence that contributed to it.
                </div>
            @elseif (!($payment['has_record'] ?? false))
                <div class="text-center text-muted py-3">
                    <i class="fas fa-file-invoice-dollar fa-2x d-block mb-2"></i>
                    <div>No payment record found for this student and school year.</div>
                </div>
            @else
                <div class="row g-3 text-center">
                    <div class="col-6 col-md-3">
                        <div class="stat-card primary h-100">
                            <div class="stat-icon"><i class="fas fa-money-check-alt"></i></div>
                            <div class="stat-number">&#8369;{{ number_format((float) ($payment['amount'] ?? 0), 2) }}</div>
                            <div class="stat-label">Tuition Amount</div>
                        </div>
                    </div>
                    <div class="col-6 col-md-3">
                        <div class="stat-card success h-100">
                            <div class="stat-icon"><i class="fas fa-check-circle"></i></div>
                            <div class="stat-number">&#8369;{{ number_format((float) ($payment['paid_amount'] ?? 0), 2) }}</div>
                            <div class="stat-label">Amount Paid</div>
                        </div>
                    </div>
                    <div class="col-6 col-md-3">
                        <div class="stat-card {{ ($payment['balance'] ?? 0) > 0 ? 'danger' : 'success' }} h-100">
                            <div class="stat-icon"><i class="fas fa-balance-scale"></i></div>
                            <div class="stat-number">&#8369;{{ number_format((float) ($payment['balance'] ?? 0), 2) }}</div>
                            <div class="stat-label">Outstanding Balance</div>
                        </div>
                    </div>
                    <div class="col-6 col-md-3">
                        <div class="stat-card info h-100">
                            <div class="stat-icon"><i class="fas fa-calendar-day"></i></div>
                            <div class="stat-number">{{ $payment['due_date'] ?? 'N/A' }}</div>
                            <div class="stat-label">Due Date</div>
                        </div>
                    </div>
                </div>

                @if(!empty($payment['installments']))
                    <div class="table-responsive mt-3">
                        <table class="table table-sm align-middle mb-0">
                            <thead>
                                <tr>
                                    <th>Exam Period</th>
                                    <th class="text-end">Amount</th>
                                    <th class="text-end">Paid</th>
                                    <th class="text-end">Balance</th>
                                    <th>Due Date</th>
                                    <th>Status</th>
                                    <th>Permit</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($payment['installments'] as $installment)
                                    @php
                                        $permit = (string) ($installment['permit_status'] ?? '');
                                        $badge = match (true) {
                                            $permit === 'Blocked' => 'bg-danger',
                                            ($installment['status'] ?? '') === 'Paid' => 'bg-success',
                                            $permit === 'Partial' => 'bg-warning text-dark',
                                            default => 'bg-secondary',
                                        };
                                    @endphp
                                    <tr class="{{ $permit === 'Blocked' ? 'table-danger' : '' }}">
                                        <td class="fw-semibold">{{ $installment['period'] }}</td>
                                        <td class="text-end">&#8369;{{ number_format((float) ($installment['amount'] ?? 0), 2) }}</td>
                                        <td class="text-end">&#8369;{{ number_format((float) ($installment['paid_amount'] ?? 0), 2) }}</td>
                                        <td class="text-end">&#8369;{{ number_format((float) ($installment['balance'] ?? 0), 2) }}</td>
                                        <td>{{ $installment['due_date'] ?? '—' }}</td>
                                        <td><span class="badge {{ $badge }}">{{ $installment['status'] ?? 'Unpaid' }}</span></td>
                                        <td>
                                            <span class="badge {{ $permit === 'Blocked' ? 'bg-danger' : ($permit === 'Cleared' ? 'bg-success' : 'bg-secondary') }}">
                                                {{ $permit !== '' ? $permit : '—' }}
                                            </span>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif

                <p class="small text-muted mt-3 mb-0">
                    <i class="fas fa-info-circle me-1"></i>
                    This snapshot is the payment evidence the AI used when this score was produced.
                    @if (($payment['days_overdue'] ?? 0) > 0)
                        The balance is <strong class="text-danger">{{ $payment['days_overdue'] }} day(s) overdue</strong>.
                    @elseif (($payment['balance'] ?? 0) > 0)
                        The balance is due on {{ $payment['due_date'] ?? 'N/A' }}.
                    @else
                        The account is fully paid.
                    @endif
                </p>
            @endif
        </div>
    </div>

    <!-- The exact risk factors the AI returned for this score -->
    <div class="card ah-glow mb-4">
        <div class="card-header bg-primary text-white">
            <span><i class="fas fa-clipboard-list me-2"></i> AI Risk Factors &mdash; {{ $currentPeriod }}</span>
        </div>
        <div class="card-body">
            @if (!empty($aiExplanation))
                <p class="mb-3"><strong>AI explanation:</strong> {{ $aiExplanation }}</p>
            @endif
            @if (!empty($riskFactors))
                <div class="d-flex flex-wrap gap-2">
                    @foreach ($riskFactors as $factor)
                        <span class="badge bg-secondary">{{ $factor }}</span>
                    @endforeach
                </div>
            @else
                <div class="text-muted">No AI risk factors recorded for this period.</div>
            @endif
        </div>
    </div>

    <!-- Per-subject grades -->
    <div class="card ah-glow mb-4">
        <div class="card-header bg-primary text-white d-flex justify-content-between align-items-center">
            <span><i class="fas fa-list-ol me-2"></i> Grades by Subject &mdash; {{ $currentPeriod }}</span>
            <span class="badge {{ $grades->where('numerical_grade', '<', 75)->isNotEmpty() ? 'bg-danger' : 'bg-success' }}">{{ $grades->count() }} subject(s)</span>
        </div>
        <div class="card-body p-0">
            @if ($grades->isEmpty())
                <div class="text-center text-muted py-4">
                    <i class="fas fa-inbox fa-2x d-block mb-2"></i>
                    <div>No grades recorded for {{ $currentPeriod }} {{ $schoolYear }}.</div>
                </div>
            @else
                <div class="table-responsive">
                    <table class="table table-hover mb-0">
                        <thead class="table-light">
                            <tr>
                                <th class="border-bottom fw-semibold">Subject Code</th>
                                <th class="border-bottom fw-semibold">Subject Name</th>
                                <th class="border-bottom fw-semibold text-end">Grade</th>
                                <th class="border-bottom fw-semibold text-end">Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($grades as $grade)
                                @php
                                    $failing = (float) $grade->numerical_grade < 75;
                                    $gradeBadge = $failing ? 'bg-danger' : 'bg-success';
                                    $gradeLabel = $failing ? 'Failing' : 'Passing';
                                @endphp
                                <tr {{ $failing ? 'class="table-danger"' : '' }}>
                                    <td>{{ $grade->subject_code ?? '-' }}</td>
                                    <td>{{ $grade->subject_name ?? 'Subject' }}</td>
                                    <td class="text-end {{ $failing ? 'text-danger fw-bold' : '' }}">{{ number_format((float) $grade->numerical_grade, 2) }}</td>
                                    <td class="text-end"><span class="badge {{ $gradeBadge }}">{{ $gradeLabel }}</span></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="card-footer bg-transparent small text-muted">
                    Failing threshold: below 75. Highlighted rows are below threshold.
                </div>
            @endif
        </div>
    </div>

    <!-- Attendance -->
    <div class="card ah-glow mb-4">
        <div class="card-header bg-primary text-white d-flex justify-content-between align-items-center">
            <span><i class="fas fa-calendar-check me-2"></i> Attendance by Subject &mdash; {{ $currentPeriod }}</span>
            <span class="badge {{ (float) ($attendanceAggregate->overall_attendance ?? 0) < 80 ? 'bg-warning' : 'bg-success' }}">{{ (float) ($attendanceAggregate->overall_attendance ?? 0) }}% overall</span>
        </div>
        <div class="card-body p-0">
            @if ($attendanceSummaries->isEmpty())
                <div class="text-center text-muted py-4">
                    <i class="fas fa-calendar-times fa-2x d-block mb-2"></i>
                    <div>No attendance records for {{ $currentPeriod }} {{ $schoolYear }}.</div>
                </div>
            @else
                <div class="px-3 pt-3">
                    <p class="small text-muted mb-0">
                        <i class="fas fa-calculator me-1"></i>
                        <strong>Formula:</strong> Attendance % = (Total Weighted Hours &divide; Total Required Hours) &times; 100
                        <span class="d-block mt-1">Stored per-subject totals are rounded, so a tiny rounding difference (&le; 0.1%) is possible.</span>
                    </p>
                </div>
                <div class="table-responsive">
                    <table class="table table-hover mb-0">
                        <thead class="table-light">
                            <tr>
                                <th class="border-bottom fw-semibold">Subject Code</th>
                                <th class="border-bottom fw-semibold">Subject Name</th>
                                <th class="border-bottom fw-semibold text-end">Attendance</th>
                                <th class="border-bottom fw-semibold text-end">Req. Hours</th>
                                <th class="border-bottom fw-semibold text-end">Weighted Hrs</th>
                                <th class="border-bottom fw-semibold text-end">Absences</th>
                                <th class="border-bottom fw-semibold text-end">Lates</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($attendanceSummaries as $att)
                                @php
                                    $rate = (float) ($att->attendance_rate ?? 0);
                                    $poor = $rate < 80;
                                @endphp
                                <tr {{ $poor ? 'class="table-warning"' : '' }}>
                                    <td>{{ $att->subject_code ?? '-' }}</td>
                                    <td>{{ $att->subject_name ?? 'Subject' }}</td>
                                    <td class="text-end {{ $poor ? 'text-warning fw-bold' : '' }}">{{ number_format($rate, 2) }}%</td>
                                    <td class="text-end">{{ number_format((float) ($att->total_required_hours ?? 0), 2) }}</td>
                                    <td class="text-end">{{ number_format((float) ($att->total_weighted_hours ?? 0), 2) }}</td>
                                    <td class="text-end">{{ (int) ($att->total_absences ?? 0) }}</td>
                                    <td class="text-end">{{ (int) ($att->total_lates ?? 0) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="card-footer bg-transparent d-flex justify-content-between small">
                    <div>
                        <strong>Overall attendance:</strong> {{ (float) ($attendanceAggregate->overall_attendance ?? 0) }}% &middot;
                        <strong>Req. hours:</strong> {{ number_format((float) ($attendanceTotals['required_hours'] ?? 0), 2) }} &middot;
                        <strong>Weighted hrs:</strong> {{ number_format((float) ($attendanceTotals['weighted_hours'] ?? 0), 2) }} &middot;
                        <strong>Absences:</strong> {{ (int) ($attendanceAggregate->total_absences ?? 0) }} &middot;
                        <strong>Lates:</strong> {{ (int) ($attendanceAggregate->total_lates ?? 0) }}
                    </div>
                    <div class="text-end text-muted">
                        Low attendance (< 80%) rows are highlighted.
                    </div>
                </div>
            @endif
        </div>
    </div>

    <div class="text-end mt-3">
        <a href="{{ route('academic-head.block', $blockId) }}" class="btn btn-outline-secondary">
            <i class="fas fa-arrow-left me-1"></i> Return to Block Roster
        </a>
    </div>
</div>
@endsection

