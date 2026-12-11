<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ProjectCategory;
use App\Services\ProjectImporter;
use Illuminate\Http\Request;
use RuntimeException;

class ProjectImportController extends Controller
{
    public function create()
    {
        $categories = ProjectCategory::where(['status' => 1, 'level' => 1])->get();
        return view('admin.project.import', compact('categories'));
    }

    public function store(Request $request, ProjectImporter $importer)
    {
        $request->validate([
            'json' => 'required_without:json_file|nullable|string',
            'json_file' => 'required_without:json|nullable|file|max:5120',
        ], [
            'json.required_without' => 'Hãy dán nội dung JSON hoặc chọn file .json.',
            'json_file.required_without' => 'Hãy dán nội dung JSON hoặc chọn file .json.',
        ]);

        $json = $request->hasFile('json_file')
            ? file_get_contents($request->file('json_file')->getRealPath())
            : $request->input('json');

        @set_time_limit(300);

        try {
            $data = $importer->parse($json);
            $result = $importer->import($data, [
                'category_id' => $request->filled('category_id') ? (int) $request->category_id : null,
                'status' => $request->status == 1 ? 1 : 0,
            ]);
        } catch (RuntimeException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        $project = $result['project'];

        return redirect()->route('project.edit', $project->id)
            ->with('success', 'Đã nhập dự án "' . $project->name . '". Kiểm tra lại rồi bật hiển thị nếu đang ẩn.')
            ->with('import_warnings', $result['warnings'])
            ->with('import_view_url', route('project.detail', ['slug' => $project->slug]));
    }
}
