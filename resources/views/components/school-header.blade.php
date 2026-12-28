@props(['school_id', 'school_name', 'showName' => true, 'labelled' => false, 'showDelete' => true])
<div @class([
    'school-header',
    'card-content',
    'card-content--school',
    'school-header--tools-only' => ! $showName,
])>
    @if ($showName)
        <a href="{{ route('school.show', $school_id) }}" class="school-header__name">
            {{ html_entity_decode($school_name) }}
        </a>
    @endif
    @if (Auth::user()->getMode() == 'Edit')
        <div class="school-header__tools" role="toolbar" aria-label="{{ __('messages.actions') }}">
            @if ($labelled)
                <a class="btn btn-secondary school-header__action" href="{{ route('school.edit', $school_id) }}">
                    <x-rune-icon name="edit" :size="18" /> {{ __('messages.edit') }}
                </a>
                <a class="btn btn-secondary school-header__action" href="{{ route('course.create', $school_id) }}">
                    <x-rune-icon name="add" :size="18" /> {{ __('messages.add_course') }}
                </a>
                <form action="{{ route('invoice.create') }}" method="get">
                    <input type="hidden" name="school_id" value="{{ $school_id }}">
                    <button type="submit" class="btn btn-secondary school-header__action">
                        <x-rune-icon name="invoice-manual" :size="18" /> {{ __('messages.manual_invoice') }}
                    </button>
                </form>
            @else
                <form action="{{ route('school.edit', $school_id) }}" method="get">
                    <x-button-edit />
                </form>
                @if ($showDelete)
                    <form action="{{ route('school.destroy', $school_id) }}" method="post">
                        @csrf
                        @method('delete')
                        <x-button-delete />
                    </form>
                @endif
                <a href="{{ route('course.create', $school_id) }}"><x-button-add /></a>
                <x-button-invoice-manual :school_id="$school_id" />
            @endif
        </div>
    @endif
</div>
