@if ($errors->any())
    <div role="alert" class="rounded-xl bg-red-50 p-4 text-red-800">
        @foreach ($errors->all() as $error)
            <p>{{ $error }}</p>
        @endforeach
    </div>
@endif
