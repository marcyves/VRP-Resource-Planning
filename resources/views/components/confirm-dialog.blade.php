{{-- Generic confirmation dialog, same look as the planning delete dialog.
     Forms opt in with data-confirm-message="…"; see resources/js/confirm-dialog.js. --}}
<dialog id="confirm-dialog" class="confirm-dialog" aria-labelledby="confirm-dialog-title">
    <div class="profile-modal-form">
        <h2 class="modal-title" id="confirm-dialog-title">{{ __('messages.delete_confirm_title') }}</h2>
        <p class="form-hint" id="confirm-dialog-message"></p>
        <div class="form-actions">
            <button type="button" class="btn btn-secondary" data-confirm-cancel>
                {{ __('messages.cancel') }}
            </button>
            <button type="button" class="btn btn-danger" data-confirm-accept>
                {{ __('messages.confirm') }}
            </button>
        </div>
    </div>
</dialog>
