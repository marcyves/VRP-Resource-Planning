<div class="invoice-bonus invoice-create-fields__bonus">
    <div class="invoice-bonus__header">
        <span class="invoice-bonus__icon" aria-hidden="true">
            <x-rune-icon name="coins" :size="20" />
        </span>
        <h3 class="invoice-bonus__title">{{ __('messages.invoice_bonus') }}</h3>
    </div>
    <p class="form-hint invoice-bonus__help">{{ __('messages.invoice_bonus_help') }}</p>

    <div class="form-group invoice-bonus__label">
        <x-input-label for="bonus_label">{{ __('messages.invoice_bonus_label') }}</x-input-label>
        <x-text-input
            type="text"
            name="bonus_label"
            id="bonus_label"
            x-model="bonusLabel"
            maxlength="255"
            placeholder="{{ __('messages.invoice_bonus_default_label') }}"
        />
        <x-input-error :messages="$errors->get('bonus_label')" />
    </div>

    <div class="invoice-amount-pair invoice-bonus__amounts">
        <div class="form-group">
            <x-input-label for="bonus_amount_ht">{{ __('messages.invoice_amount_ht') }}</x-input-label>
            <input
                class="form-input"
                type="text"
                inputmode="decimal"
                name="bonus_amount_ht"
                id="bonus_amount_ht"
                x-bind:value="bonusHt"
                x-on:input="bonusHt = $event.target.value; fromBonusHt()"
                placeholder="{{ __('messages.amount_example') }}"
                autocomplete="off"
            >
        </div>
        <div class="form-group">
            <x-input-label for="bonus_amount_ttc">{{ __('messages.invoice_amount_ttc') }}</x-input-label>
            <input
                class="form-input"
                type="text"
                inputmode="decimal"
                name="bonus_amount_ttc"
                id="bonus_amount_ttc"
                x-bind:value="bonusTtc"
                x-on:input="bonusTtc = $event.target.value; fromBonusTtc()"
                placeholder="{{ __('messages.amount_example') }}"
                autocomplete="off"
            >
        </div>
        <p class="form-hint invoice-amount-pair__hint">
            {{ __('messages.invoice_amount_vat_hint', ['rate' => \App\Http\Utility\Tools::vatRateLabel()]) }}
        </p>
        <p class="form-error" x-show="showBonusError && !bonusValid" x-cloak>
            {{ __('messages.invoice_bonus_must_not_be_negative') }}
        </p>
        <x-input-error :messages="$errors->get('bonus_amount_ht')" />
        <x-input-error :messages="$errors->get('bonus_amount_ttc')" />
    </div>
</div>
