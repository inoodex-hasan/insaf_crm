@if ($errors->any())
    <div class="mb-4 p-4 border border-danger bg-danger/5 text-danger rounded">
        <ul class="list-disc list-inside">
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
@endif
