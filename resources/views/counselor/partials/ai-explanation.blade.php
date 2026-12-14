@if(!empty($aiExplanation))
    <div class="mt-3 p-3 bg-light text-dark rounded border">
        <div class="text-muted small text-uppercase fw-bold mb-1">
            <i class="fas fa-robot me-1"></i>AI Explanation
        </div>
        <p class="mb-0">{{ $aiExplanation }}</p>
    </div>
@else
    <div class="mt-3 small text-muted">
        <i class="fas fa-robot me-1"></i>No AI explanation recorded for this grading period.
    </div>
@endif