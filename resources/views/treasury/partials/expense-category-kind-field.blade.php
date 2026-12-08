@php
    $fieldId = $fieldId ?? 'category_is_credit';
    $checked = (string) old('is_credit', ($checked ?? false) ? '1' : '0') === '1';
@endphp
<div class="form-group">
    <label class="treasury-checkbox" for="{{ $fieldId }}">
        <input type="hidden" name="is_credit" value="0">
        <input
            id="{{ $fieldId }}"
            type="checkbox"
            name="is_credit"
            value="1"
            @checked($checked)
        >
        {{ __('messages.expense_category_is_credit') }}
    </label>
    <p class="form-hint">{{ __('messages.expense_category_is_credit_help') }}</p>
    <x-input-error :messages="$errors->get('is_credit')" />
</div>
