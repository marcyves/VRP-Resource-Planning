{{-- Rendu décoratif de la fiche client (données génériques inventées, aucun client réel). --}}
<p class="sr-only">{{ __('messages.landing_demo_alt') }}</p>
<div class="landing-demo" aria-hidden="true">
    <div class="landing-demo__bar">
        <span class="landing-demo__dot"></span>
        <span class="landing-demo__dot"></span>
        <span class="landing-demo__dot"></span>
        <span class="landing-demo__bar-label">{{ __('messages.landing_demo_bar') }}</span>
    </div>
    <div class="landing-demo__body">
        <div class="landing-demo__tabs">
            <span>{{ __('messages.landing_demo_courses') }}</span>
            <span class="is-on">{{ __('messages.billing') }}</span>
            <span>{{ __('messages.groups') }}</span>
            <span>{{ __('messages.details') }}</span>
            <span>{{ __('messages.documents') }}</span>
        </div>
        <div class="landing-demo__band">
            <div class="landing-demo__card">
                <small>{{ __('messages.landing_demo_to_invoice') }}</small>
                <strong>1 890,00&nbsp;€</strong>
                <em>{{ __('messages.landing_demo_to_invoice_hint') }}</em>
            </div>
            <div class="landing-demo__card">
                <small>{{ __('messages.landing_demo_outstanding') }}</small>
                <strong>945,00&nbsp;€</strong>
                <em>{{ __('messages.landing_demo_outstanding_hint') }}</em>
            </div>
            <div class="landing-demo__card">
                <small>{{ __('messages.school_summary_next_session') }}</small>
                <strong>{{ __('messages.landing_demo_next_date') }}</strong>
                <em>{{ __('messages.landing_demo_next_hint') }}</em>
            </div>
        </div>
        <div class="landing-demo__row">
            <span>{{ __('messages.landing_demo_line_1') }}</span>
            <b>472,50&nbsp;€</b>
        </div>
        <div class="landing-demo__row">
            <span>{{ __('messages.landing_demo_line_2') }}</span>
            <b>945,00&nbsp;€</b>
        </div>
        <div class="landing-demo__row">
            <span>{{ __('messages.landing_demo_line_3') }}</span>
            <b>472,50&nbsp;€</b>
        </div>
    </div>
</div>
