@extends('layouts.app')

@section('content')
<div class="container">
    <div class="row justify-content-center">
        <div class="col-md-12">
            <div class="card">
                <div class="card-header d-flex justify-content-between">
                    Nhập dự án nhanh từ file JSON
                </div>
                <div class="card-body">
                    @include('admin.includes.notification')

                    <p class="text-muted small mb-3">
                        Dán gói nội dung dự án (JSON) hoặc chọn file <code>.json</code>. Hệ thống sẽ tự tải ảnh về server
                        và tạo đầy đủ thông tin, ảnh slide, logo và các section của dự án.
                    </p>

                    <form action="{{ route('project.import.store') }}" method="POST" enctype="multipart/form-data" id="importForm">
                        @csrf
                        <div class="row">
                            <div class="col-md-7">
                                <div class="mb-3">
                                    <label>Chọn file JSON</label>
                                    <input type="file" class="form-control" name="json_file" id="jsonFile" accept=".json,application/json">
                                </div>
                                <div class="mb-3">
                                    <label>Hoặc dán nội dung JSON</label>
                                    <textarea class="form-control font-monospace small" name="json" id="jsonText" rows="16" placeholder='{ "name": "Tên dự án", ... }'>{{ old('json') }}</textarea>
                                </div>
                                <div class="row">
                                    <div class="col-md-6 mb-3">
                                        <label>Danh mục</label>
                                        <select class="form-control select2" name="category_id">
                                            <option value="">- Theo file JSON / không có -</option>
                                            @foreach($categories as $item)
                                                @include('admin.project-category.includes.option', ['category' => $item, 'full' => 1])
                                            @endforeach
                                        </select>
                                    </div>
                                    <div class="col-md-6 mb-3">
                                        <label>Trạng thái sau khi nhập</label>
                                        <select class="form-control" name="status">
                                            <option value="0" {{ old('status', '0') == '0' ? 'selected' : '' }}>Ẩn, để kiểm tra trước</option>
                                            <option value="1" {{ old('status') == '1' ? 'selected' : '' }}>Hiển thị ngay</option>
                                        </select>
                                    </div>
                                </div>
                                <button type="submit" class="btn btn-success" id="btnImport">
                                    Nhập dự án
                                </button>
                                <span class="text-muted small ms-2 d-none" id="importing">Đang tải ảnh và tạo dự án, có thể mất 1–2 phút...</span>
                            </div>
                            <div class="col-md-5">
                                <label>Xem trước</label>
                                <div class="border rounded p-3 bg-light small" id="preview">
                                    <span class="text-muted">Chọn file hoặc dán JSON để xem trước.</span>
                                </div>
                            </div>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
(function () {
    var text = document.getElementById('jsonText');
    var file = document.getElementById('jsonFile');
    var preview = document.getElementById('preview');

    function esc(s) {
        var d = document.createElement('div');
        d.textContent = s == null ? '' : String(s);
        return d.innerHTML;
    }

    function render(raw) {
        if (!raw.trim()) {
            preview.innerHTML = '<span class="text-muted">Chọn file hoặc dán JSON để xem trước.</span>';
            return;
        }
        var data;
        try {
            data = JSON.parse(raw.replace(/^﻿/, ''));
        } catch (e) {
            preview.innerHTML = '<span class="text-danger">JSON không hợp lệ: ' + esc(e.message) + '</span>';
            return;
        }
        var images = Array.isArray(data.images) ? data.images : [];
        var blocks = Array.isArray(data.blocks) ? data.blocks : [];
        var html = '';
        if (data.logo) html += '<img src="' + esc(data.logo) + '" style="max-height:40px" class="mb-2 bg-secondary p-1 rounded" referrerpolicy="no-referrer"><br>';
        html += '<div class="fs-6 fw-bold">' + esc(data.name || '(thiếu tên dự án)') + '</div>';
        if (data.slogan) html += '<div class="fst-italic">' + esc(data.slogan) + '</div>';
        html += '<div class="mt-2"><b>Vị trí:</b> ' + esc(data.position || '-') + '<br><b>Giá:</b> ' + esc(data.price || '-') +
            '<br><b>Danh mục:</b> ' + esc(data.category || '-') + '<br><b>Giao diện:</b> ' + esc(data.style || 'dark') + '</div>';
        if (data.excerpt) html += '<p class="mt-2 mb-2">' + esc(data.excerpt) + '</p>';
        html += '<div class="mt-2"><b>Ảnh slide (' + images.length + '):</b></div><div class="d-flex flex-wrap gap-1 mt-1">';
        images.forEach(function (u, i) {
            html += '<img src="' + esc(u) + '" title="' + (i === 0 ? 'Ảnh đại diện' : '') + '" referrerpolicy="no-referrer" style="width:70px;height:50px;object-fit:cover" class="rounded' + (i === 0 ? ' border border-2 border-success' : '') + '">';
        });
        html += '</div><div class="mt-2"><b>Các section (' + blocks.length + '):</b><ol class="mb-0 ps-3">';
        blocks.forEach(function (b) {
            html += '<li>' + esc(b.name || '(không tên)') + (b.image ? ' <span class="text-muted">· có ảnh nền</span>' : '') + '</li>';
        });
        html += '</ol></div>';
        if (data.sources) html += '<div class="mt-2 text-muted text-break"><b>Nguồn:</b> ' + esc([].concat(data.sources).join(', ')) + '</div>';
        preview.innerHTML = html;
    }

    text.addEventListener('input', function () { render(text.value); });
    file.addEventListener('change', function () {
        if (!file.files.length) return;
        var reader = new FileReader();
        reader.onload = function () { text.value = ''; render(reader.result); };
        reader.readAsText(file.files[0]);
    });
    document.getElementById('importForm').addEventListener('submit', function () {
        document.getElementById('btnImport').disabled = true;
        document.getElementById('importing').classList.remove('d-none');
    });
    render(text.value);
})();
</script>
@endpush
