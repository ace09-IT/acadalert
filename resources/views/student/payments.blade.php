@extends('layouts.app')

@section('title', 'My Payments - AcadAlert')

@section('page_title', 'My Payments')

@section('page_actions')
    <div class="d-flex flex-wrap align-items-center gap-2 no-print">
        <span class="badge bg-secondary text-white p-2">
            <i class="fas fa-user me-1"></i> {{ auth()->user()->name }}
        </span>
        <button type="button" class="btn btn-sm btn-outline-secondary" onclick="window.print()">
            <i class="fas fa-print me-1"></i> Print Statement
        </button>
        <a href="{{ route('student.dashboard') }}" class="btn btn-sm btn-outline-secondary">
            <i class="fas fa-arrow-left me-1"></i> Back to Dashboard
        </a>
    </div>
@endsection

@section('content')
@php
    $status = $summary['status'] ?? 'No Record';
    $amount = (float) ($summary['amount'] ?? 0);
    $paid = (float) ($summary['paid_amount'] ?? 0);
    $balance = (float) ($summary['balance'] ?? 0);
    $daysOverdue = (int) ($summary['days_overdue'] ?? 0);

    $statusBadge = match ($status) {
        'Paid' => 'bg-success',
        'Partial' => 'bg-warning text-dark',
        'Overdue' => 'bg-danger',
        'Unpaid' => 'bg-secondary',
        default => 'bg-light text-dark border',
    };

    $statusTone = match ($status) {
        'Paid' => 'success',
        'Partial' => 'warning',
        'Overdue' => 'danger',
        'Unpaid' => 'info',
        default => 'secondary',
    };

    $headline = match ($status) {
        'Paid' => 'Your account is fully paid',
        'Overdue' => 'Your tuition is overdue',
        'Partial' => 'You have a partial payment on file',
        'Unpaid' => 'Your tuition is awaiting payment',
        default => 'Your financial standing',
    };

    $semesterLabel = match ($semester) {
        '1st' => '1st Semester',
        '2nd' => '2nd Semester',
        'Summer' => 'Summer Term',
        default => ucfirst($semester) . ' Semester',
    };

    $studentName = trim(
        ((string) ($studentInfo->first_name ?? $student->first_name ?? '')) . ' ' .
        ((string) ($studentInfo->last_name ?? $student->last_name ?? ''))
    );
@endphp

<div class="ah-page sp-page">

    <div class="sp-welcome ah-reveal" style="--ah-i: 0;">
        <span class="sp-welcome-icon"><i class="fas fa-wallet"></i></span>
        <div class="flex-grow-1">
            <h2 class="sp-welcome-title">{{ $headline }}</h2>
            <p class="sp-welcome-sub">
                {{ $studentName !== '' ? $studentName : 'Student' }}
                &middot; <strong>{{ $schoolYear }} &middot; {{ $semesterLabel }}</strong>
                @if($records->count() > 0)
                    &middot; {{ $records->count() }} fee record(s)
                @endif
                @if($overdueCount > 0)
                    &middot; <span class="text-warning fw-semibold">{{ $overdueCount }} overdue</span>
                @endif
            </p>
        </div>
        <span class="badge {{ $statusBadge }} p-2">{{ $status }}</span>
    </div>

    @include('student.partials.payment-summary', [
        'summary' => $summary,
        'statusBadge' => $statusBadge,
        'statusTone' => $statusTone,
    ])

    <div class="row ah-reveal" style="--ah-i: 2;">
        <div class="col-12 mb-4">
            <div class="card ah-glow">
                <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
                    <span>
                        <i class="fas fa-file-invoice-dollar text-primary"></i> Payment History
                        <span class="badge bg-light text-primary ms-2">{{ $records->count() }}</span>
                    </span>
                    <span class="badge bg-secondary">{{ $schoolYear }} &middot; {{ $semesterLabel }}</span>
                </div>
                <div class="card-body p-0">
                    @include('student.partials.payment-table', ['records' => $records])
                </div>
            </div>
        </div>
    </div>

    @include('student.partials.payment-history', ['history' => $history, 'index' => 3])

    <div class="row ah-reveal" style="--ah-i: 4;">
        <div class="col-12 mb-4">
            <div class="alert alert-info mb-0">
                <i class="fas fa-circle-info me-2"></i>
                Payments are posted by the Finance Office. If a payment is missing or the balance looks
                incorrect, please contact the Finance Office or
                <a href="{{ route('student.counselor') }}" class="alert-link">your guidance counselor</a>.
            </div>
        </div>
    </div>

</div>
@endsection

@push('styles')
<style>
@media print {
    @page { margin: 1cm; }

    #sidebar-wrapper,
    .navbar,
    .no-print {
        display: none !important;
    }

    #page-content-wrapper {
        margin-left: 0 !important;
        width: 100% !important;
        padding-top: 0 !important;
    }

    body {
        background: #fff !important;
        color: #111 !important;
    }

    .sp-page {
        background: none !important;
    }

    .ah-glow::before,
    .ah-glow::after {
        display: none !important;
    }

    .card {
        box-shadow: none !important;
        border: 1px solid #ddd !important;
    }

    .sp-welcome {
        background: #f5f5f5 !important;
        color: #111 !important;
        box-shadow: none !important;
    }

    .sp-welcome-sub,
    .sp-welcome-sub strong {
        color: #333 !important;
    }

    .stat-card {
        background: #f5f5f5 !important;
        color: #111 !important;
        box-shadow: none !important;
    }

    .stat-card .stat-label {
        opacity: 1 !important;
    }
}
</style>
@endpush