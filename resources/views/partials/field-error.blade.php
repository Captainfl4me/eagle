@error($field, $bag ?? 'default')
    <p id="{{ $id ?? $field.'-error' }}" class="field-error">{{ $message }}</p>
@enderror
