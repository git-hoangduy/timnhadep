@if (session('success'))
    <div class="alert alert-success px-3 py-2" role="alert">
        {{ session('success') }}
        @if (session('import_view_url'))
            <a href="{{ session('import_view_url') }}" target="_blank" class="alert-link ms-1">Xem trang dự án</a>
        @endif
    </div>
@endif

@if (session('import_warnings'))
    <div class="alert alert-warning px-3 py-2" role="alert">
        Một số ảnh không tải được và đã bị bỏ qua:
        <ul class="mb-0 small">
            @foreach (session('import_warnings') as $warning)
                <li class="text-break">{{ $warning }}</li>
            @endforeach
        </ul>
    </div>
@endif

@if (session('error'))
    <div class="alert alert-danger px-3 py-2" role="alert">
        {{ session('error') }}
    </div>
@endif

@if ($errors->any())
    <div class="alert alert-danger px-3 py-2">
        <ul class="mb-0">
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
@endif