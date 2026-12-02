@props([
    'id' => 'admin-confirm-dialog',
    'formId' => 'admin-confirm-form',
    'titleId' => 'admin-confirm-title',
    'descId' => 'admin-confirm-desc',
    'defaultTitle' => 'Konfirmasi tindakan',
    'submitLabel' => 'Ya, lanjutkan',
    'danger' => true,
])

<dialog
    class="admin-confirm-dialog"
    id="{{ $id }}"
    aria-labelledby="{{ $titleId }}"
    aria-describedby="{{ $descId }}"
>
    <form method="POST" id="{{ $formId }}">
        @csrf
        <input type="hidden" name="_method" id="{{ $id }}-method" value="DELETE">
        {{ $hiddenFields ?? '' }}
        <h3 id="{{ $titleId }}">{{ $defaultTitle }}</h3>
        <p id="{{ $descId }}">{{ $slot }}</p>
        <div class="admin-dialog-actions">
            <button class="admin-btn-outline" type="button" data-dialog-close="{{ $id }}">Batal</button>
            <button
                class="{{ $danger ? 'admin-btn-danger' : 'admin-btn-primary' }}"
                type="submit"
                id="{{ $id }}-submit"
            >{{ $submitLabel }}</button>
        </div>
    </form>
</dialog>
