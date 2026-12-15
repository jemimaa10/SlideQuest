@if (session('status'))
    <p class="notice notice-ok">{{ session('status') }}</p>
@endif
@if ($errors->any())
    <div class="notice notice-bad">
        @foreach ($errors->all() as $error)
            <p>{{ $error }}</p>
        @endforeach
    </div>
@endif
