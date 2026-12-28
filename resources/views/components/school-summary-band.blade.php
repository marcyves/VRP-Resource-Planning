@props(['school', 'summary'])

<section class="school-summary-band" aria-label="{{ __('messages.school_summary') }}">
    <a class="school-summary-band__item" href="{{ route('school.show', $school) }}?panel=billing">
        <span class="school-summary-band__label">{{ __('messages.unbilled') }}</span>
        <span class="school-summary-band__value">@money($summary['unbilled_ttc'])</span>
        <span class="school-summary-band__hint">
            {{ trans_choice('messages.school_summary_sessions', $summary['unbilled_sessions'], ['count' => $summary['unbilled_sessions']]) }}
            · {{ __('messages.amount_ht') }} @money($summary['unbilled_ht'])
        </span>
    </a>
    <a class="school-summary-band__item" href="{{ route('treasury.invoices.index', ['school_id' => $school->id, 'payment' => 'unpaid']) }}">
        <span class="school-summary-band__label">{{ __('messages.school_summary_outstanding') }}</span>
        <span class="school-summary-band__value">@money($summary['outstanding_ttc'])</span>
        <span class="school-summary-band__hint">
            {{ trans_choice('messages.school_summary_invoices', $summary['outstanding_count'], ['count' => $summary['outstanding_count']]) }}
            · {{ __('messages.amount_ht') }} @money($summary['outstanding_ht'])
        </span>
    </a>
    <div class="school-summary-band__item">
        <span class="school-summary-band__label">{{ __('messages.school_summary_next_session') }}</span>
        @if ($summary['next_session'])
            <span class="school-summary-band__value">{{ \Illuminate\Support\Carbon::parse($summary['next_session']->begin)->translatedFormat('D j M, H:i') }}</span>
            <span class="school-summary-band__hint">{{ $summary['next_session']->course_name }}</span>
        @else
            <span class="school-summary-band__value">—</span>
            <span class="school-summary-band__hint">{{ __('messages.school_summary_no_next_session') }}</span>
        @endif
    </div>
</section>
