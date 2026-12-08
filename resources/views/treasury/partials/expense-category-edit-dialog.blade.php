<dialog id="category-edit-dialog-{{ $category->id }}" class="category-dialog" @if($open) open @endif>
    <form action="{{ route('treasury.expenses.categories.update', $category) }}" method="post" class="profile-modal-form nice-form">
        @csrf
        @method('put')
        <input type="hidden" name="category_edit_id" value="{{ $category->id }}" />
        <h2 class="modal-title">{{ __('messages.expense_category_edit') }}</h2>
        <div class="form-group">
            <x-input-label :for="'category_edit_name_'.$category->id">{{ __('messages.category') }}</x-input-label>
            <x-text-input :id="'category_edit_name_'.$category->id" name="name" type="text" value="{{ old('name', $category->name) }}" required maxlength="255" />
            <x-input-error :messages="$errors->get('name')" />
        </div>
        @include('treasury.partials.expense-category-kind-field', [
            'fieldId' => 'category_edit_is_credit_'.$category->id,
            'checked' => $category->isCredit(),
        ])
        <div class="form-group">
            <x-input-label :for="'category_edit_folder_'.$category->id">{{ __('messages.expense_category_folder') }}</x-input-label>
            <select id="category_edit_folder_{{ $category->id }}" name="folder_id" class="form-input">
                <option value="">{{ __('messages.expense_category_folder_none') }}</option>
                @foreach($folders as $folderOption)
                    <option value="{{ $folderOption->id }}" @selected((string) old('folder_id', $category->folder_id) === (string) $folderOption->id)>{{ $folderOption->name }}</option>
                @endforeach
            </select>
            <x-input-error :messages="$errors->get('folder_id')" />
        </div>
        <div class="form-actions">
            <x-button-secondary type="button" class="category-dialog__close">{{ __('messages.cancel') }}</x-button-secondary>
            <x-button-primary>{{ __('messages.save') }}</x-button-primary>
        </div>
    </form>
</dialog>
