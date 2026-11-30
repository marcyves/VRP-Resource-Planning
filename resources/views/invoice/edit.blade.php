<x-app-layout>
    <x-slot name="header">
        <h2>{{ __('messages.invoice_edit') }}</h2>
    </x-slot>

    @php
        $hasAgendaItems = $hasAgendaItems ?? $invoice->hasLinkedSessions();
        $vatMultiplier = \App\Http\Utility\Tools::VAT_MULTIPLIER;
        $defaultBonusLabel = __('messages.invoice_bonus_default_label');
        $prefillBonusLabel = old('bonus_label', $invoice->bonus_label ?: $defaultBonusLabel);
        $prefillBonusHt = old('bonus_amount_ht', $invoice->hasBonus() ? number_format($invoice->bonusAmountHt(), 2, '.', '') : '');
        $prefillBonusTtc = old('bonus_amount_ttc', $invoice->hasBonus() ? number_format($invoice->bonusAmountTtc(), 2, '.', '') : '');
    @endphp

    @if(Auth::user()->getMode() == "Edit")
    <section>
        <form
            action="{{ route('invoice.update', $invoice) }}"
            method="post"
            class="group-form nice-form invoice-edit-form"
            @if ($hasAgendaItems)
            x-data="{
                vat: {{ $vatMultiplier }},
                bonusLabel: @js((string) $prefillBonusLabel),
                bonusHt: @js((string) $prefillBonusHt),
                bonusTtc: @js((string) $prefillBonusTtc),
                showBonusError: @js($errors->has('bonus_amount_ht') || $errors->has('bonus_amount_ttc')),
                parse(value) {
                    const n = parseFloat(String(value).replace(',', '.').replace(/\s/g, ''));
                    return Number.isFinite(n) ? n : 0;
                },
                format(n) {
                    return (Math.round(n * 100) / 100).toFixed(2);
                },
                fromBonusHt() {
                    if (this.bonusHt === '' || this.bonusHt === null) {
                        this.bonusTtc = '';
                        return;
                    }
                    this.bonusTtc = this.format(this.parse(this.bonusHt) * this.vat);
                },
                fromBonusTtc() {
                    if (this.bonusTtc === '' || this.bonusTtc === null) {
                        this.bonusHt = '';
                        return;
                    }
                    this.bonusHt = this.format(this.parse(this.bonusTtc) / this.vat);
                },
                get bonusValid() {
                    const htEmpty = this.bonusHt === '' || this.bonusHt === null;
                    const ttcEmpty = this.bonusTtc === '' || this.bonusTtc === null;
                    if (htEmpty && ttcEmpty) {
                        return true;
                    }
                    return this.parse(this.bonusHt) >= 0 && this.parse(this.bonusTtc) >= 0;
                },
                validateSubmit(event) {
                    if (! this.bonusValid) {
                        event.preventDefault();
                        this.showBonusError = true;
                    }
                }
            }"
            x-on:submit="validateSubmit"
            @endif
        >
            @csrf
            @method('patch')

            <div class="form-group">
                <span class="form-label">{{ __('messages.invoice_id') }}: {{ $invoice->id }}</span>
                <input type="hidden" name="id" id="id" value="{{ $invoice->id }}">
            </div>

            <div class="form-group">
                <x-input-label for="description">{{ __('messages.description') }}</x-input-label>
                <x-text-input type="text" name="description" id="description" value="{{ $invoice->description }}" />
            </div>

            <div class="form-group">
                <x-input-label for="comment">{{ __('messages.invoice_comment') }}</x-input-label>
                <textarea id="comment" name="comment" rows="3" class="form-input" maxlength="2000">{{ old('comment', $invoice->comment) }}</textarea>
                <p class="form-hint">{{ __('messages.invoice_comment_help') }}</p>
                <x-input-error :messages="$errors->get('comment')" />
            </div>

            @if ($hasAgendaItems)
                <x-invoice-bonus-fields />
            @endif

            <div class="form-group">
                <x-input-label for="amount">{{ __('messages.amount') }} {{ __('messages.amount_ht') }}</x-input-label>
                <x-text-input type="text" name="amount" id="amount" value="{{ $invoice->sessionAmountHt() }}" />
            </div>

            <div class="form-group">
                <x-input-label for="created_at">{{ __('messages.created_at') }}</x-input-label>
                <x-text-input type="datetime-local" name="created_at" id="created_at" value="{{ $invoice->created_at }}" />
            </div>

            <div class="form-group">
                <x-input-label for="paid_at">{{ __('messages.paid_at') }}</x-input-label>
                <x-text-input type="datetime-local" name="paid_at" id="paid_at" value="{{ $invoice->paid_at }}" />
            </div>

            <div class="form-actions">
                <a class="btn btn-secondary" href="{{ route('treasury.invoices.index') }}">{{ __('messages.cancel') }}</a>
                <x-button-primary>{{ __('messages.update') }}</x-button-primary>
            </div>
        </form>
    </section>
    @endif
</x-app-layout>
