@if ($errors->any())
    <div class="alert alert-error mb-6" role="alert" tabindex="-1" data-error-summary>
        <h2 class="font-semibold">Please correct the following errors:</h2>
        <ul class="mt-2 list-inside list-disc space-y-1 text-sm">
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
@endif
