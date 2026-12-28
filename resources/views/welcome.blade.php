<x-marketing-layout>
    <div class="landing-v2">
    <section class="marketing-hero landing-hero" aria-labelledby="landing-title">
        <div class="marketing-hero__content landing-hero__content">
            <p class="landing-hero__kicker">{{ __('messages.landing_eyebrow') }}</p>
            <h1 id="landing-title" class="marketing-hero__title">{{ __('messages.landing_title') }}</h1>
            <p class="marketing-hero__lead">{{ __('messages.landing_lead') }}</p>

            <div class="marketing-hero__actions">
                <a href="{{ route('account-request.create') }}" class="btn btn-primary marketing-hero__cta" data-landing-cta="register">
                    {{ __('messages.landing_trial_cta') }}
                </a>
            </div>

            <p class="marketing-hero__trust">{{ __('messages.landing_trust_line') }}</p>
        </div>

        <div class="marketing-hero__visual landing-hero__visual">
            @include('marketing.partials.hero-product')
        </div>
    </section>

    <section class="marketing-compare" aria-labelledby="compare-title">
        <header class="marketing-section-header">
            <h2 id="compare-title">{{ __('messages.landing_compare_title') }}</h2>
            <p>{{ __('messages.landing_compare_lead') }}</p>
        </header>

        <div class="marketing-compare__grid">
            <article class="marketing-compare__card marketing-compare__card--before">
                <h3>{{ __('messages.landing_compare_before_title') }}</h3>
                <ul>
                    <li>{{ __('messages.landing_compare_before_1') }}</li>
                    <li>{{ __('messages.landing_compare_before_2') }}</li>
                    <li>{{ __('messages.landing_compare_before_3') }}</li>
                    <li>{{ __('messages.landing_compare_before_4') }}</li>
                </ul>
            </article>
            <article class="marketing-compare__card marketing-compare__card--after">
                <h3>{{ __('messages.landing_compare_after_title') }}</h3>
                <ul>
                    <li>{{ __('messages.landing_compare_after_1') }}</li>
                    <li>{{ __('messages.landing_compare_after_2') }}</li>
                    <li>{{ __('messages.landing_compare_after_3') }}</li>
                    <li>{{ __('messages.landing_compare_after_4') }}</li>
                </ul>
            </article>
        </div>
    </section>

    <section class="marketing-steps" aria-labelledby="steps-title">
        <header class="marketing-section-header">
            <h2 id="steps-title">{{ __('messages.landing_steps_title') }}</h2>
            <p>{{ __('messages.landing_steps_lead') }}</p>
        </header>

        <ol class="marketing-steps__grid">
            @foreach ([
                ['icon' => 'calendar-range', 'title' => 'landing_step_1_title', 'text' => 'landing_step_1_text'],
                ['icon' => 'wallet', 'title' => 'landing_step_2_title', 'text' => 'landing_step_2_text'],
                ['icon' => 'coins', 'title' => 'landing_step_3_title', 'text' => 'landing_step_3_text'],
            ] as $index => $step)
                <li class="marketing-step-card">
                    <span class="marketing-step-card__index" aria-hidden="true">{{ $index + 1 }}</span>
                    <span class="marketing-feature-card__icon" aria-hidden="true">
                        <x-module-tab-icon :name="$step['icon']" />
                    </span>
                    <h3>{{ __('messages.' . $step['title']) }}</h3>
                    <p>{{ __('messages.' . $step['text']) }}</p>
                </li>
            @endforeach
        </ol>
    </section>

    @include('marketing.partials.screens')

    <section id="fonctionnalites" class="marketing-features" aria-labelledby="features-title">
        <header class="marketing-section-header">
            <h2 id="features-title">{{ __('messages.landing_features_title') }}</h2>
            <p>{{ __('messages.landing_features_lead') }}</p>
        </header>

        @include('marketing.partials.feature-grid')

        <p class="marketing-section-follow">
            <a href="{{ route('marketing.product') }}" class="marketing-text-link">{{ __('messages.landing_features_more') }}</a>
            · <a href="{{ route('marketing.product') }}" class="marketing-text-link">{{ __('messages.landing_discover_features') }}</a>
        </p>
    </section>

    <section class="marketing-personas" aria-labelledby="personas-title">
        <header class="marketing-section-header">
            <h2 id="personas-title">{{ __('messages.landing_sectors_title') }}</h2>
            <p>{{ __('messages.landing_sectors_lead') }}</p>
        </header>

        <ul class="marketing-sectors__list">
            <li>{{ __('messages.landing_sector_education') }}</li>
            <li>{{ __('messages.landing_sector_consulting') }}</li>
            <li>{{ __('messages.landing_sector_medical') }}</li>
        </ul>

        <header class="marketing-section-header landing-personas__header">
            <h3>{{ __('messages.landing_personas_title') }}</h3>
            <p>{{ __('messages.landing_personas_lead') }}</p>
        </header>

        <ul class="marketing-personas__grid landing-personas__grid">
            @foreach ([
                ['icon' => 'school', 'title' => 'landing_persona_trainer_title', 'text' => 'landing_persona_trainer_text'],
                ['icon' => 'person', 'title' => 'landing_persona_consultant_title', 'text' => 'landing_persona_consultant_text'],
                ['icon' => 'users', 'title' => 'landing_persona_practice_title', 'text' => 'landing_persona_practice_text'],
            ] as $persona)
                <li class="marketing-feature-card">
                    <span class="marketing-feature-card__icon" aria-hidden="true">
                        <x-module-tab-icon :name="$persona['icon']" />
                    </span>
                    <h3>{{ __('messages.' . $persona['title']) }}</h3>
                    <p>{{ __('messages.' . $persona['text']) }}</p>
                </li>
            @endforeach
        </ul>
    </section>

    <section id="tarifs" class="marketing-pricing landing-pricing" aria-labelledby="pricing-title">
        <div class="landing-price">
            <h2 id="pricing-title">{{ __('messages.landing_pricing_title') }}</h2>
            <p class="landing-price__amount">
                {{ __('messages.landing_pricing_monthly_price') }}<span> {{ __('messages.landing_pricing_monthly_label') }}</span>
            </p>
            <p class="landing-price__lead">{{ __('messages.landing_pricing_lead') }}</p>
            <ul class="landing-price__included">
                @foreach ([
                    'landing_pricing_included_modules',
                    'landing_pricing_included_workspace',
                    'landing_pricing_included_support',
                    'landing_pricing_included_users',
                    'landing_pricing_included_locales',
                ] as $item)
                    <li>{{ __('messages.' . $item) }}</li>
                @endforeach
            </ul>
            <a href="{{ route('account-request.create') }}" class="btn btn-primary landing-price__cta" data-landing-cta="register">
                {{ __('messages.landing_pricing_cta') }}
            </a>
            <p class="landing-price__more">
                <a href="{{ route('marketing.pricing') }}" data-landing-cta="pricing">{{ __('messages.landing_pricing_more') }}</a>
            </p>
        </div>
    </section>

    <section class="marketing-faq" aria-labelledby="faq-title">
        <header class="marketing-section-header">
            <h2 id="faq-title">{{ __('messages.landing_faq_title') }}</h2>
            <p>{{ __('messages.landing_faq_lead') }}</p>
        </header>

        <div class="marketing-faq__list">
            @foreach ([
                ['q' => 'landing_faq_start_q', 'a' => 'landing_faq_start_a'],
                ['q' => 'landing_faq_trial_q', 'a' => 'landing_faq_trial_a'],
                ['q' => 'landing_faq_included_q', 'a' => 'landing_faq_included_a'],
                ['q' => 'landing_faq_users_q', 'a' => 'landing_faq_users_a'],
                ['q' => 'landing_faq_cancel_q', 'a' => 'landing_faq_cancel_a'],
                ['q' => 'landing_faq_data_q', 'a' => 'landing_faq_data_a'],
            ] as $item)
                <details class="marketing-faq__item">
                    <summary>{{ __('messages.' . $item['q']) }}</summary>
                    <p>{{ __('messages.' . $item['a']) }}</p>
                </details>
            @endforeach
        </div>
    </section>

    <section id="a-propos" class="marketing-about" aria-labelledby="about-title">
        <header class="marketing-section-header">
            <h2 id="about-title">{{ __('messages.landing_about_title') }}</h2>
            <p>{{ __('messages.landing_about_lead') }}</p>
        </header>
        <p class="marketing-section-follow">
            <a href="{{ route('marketing.about') }}" class="marketing-text-link">{{ __('messages.landing_about_more') }}</a>
        </p>
    </section>

    @include('marketing.partials.cta-band')
    </div>
</x-marketing-layout>
