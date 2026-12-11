<?php

namespace App\Services;

use App\Models\Project;
use App\Models\ProjectBlock;
use App\Models\ProjectCategory;
use App\Models\ProjectImage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Tạo một dự án hoàn chỉnh (thông tin, logo, ảnh slide, các section) từ một gói JSON.
 * Ảnh được tải từ link về server, nên dự án không phụ thuộc vào website nguồn.
 */
class ProjectImporter
{
    const PATH_PROJECT = 'uploads/projects/';
    const PATH_CONTENT = 'uploads/tinymce/';
    const MAX_IMAGE_BYTES = 10 * 1024 * 1024;

    const MIME_EXT = [
        'image/jpeg' => 'jpg',
        'image/jpg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'image/gif' => 'gif',
        'image/avif' => 'avif',
        // SVG không được nhận vì có thể chứa mã script.
    ];

    /** Các file đã tải trong lần nhập này, để xóa nếu nhập lỗi. */
    private $downloaded = [];

    /** Ảnh không tải được (bị bỏ qua, không làm hỏng cả lần nhập). */
    private $warnings = [];

    /**
     * Đọc và kiểm tra gói JSON. Trả về mảng dữ liệu đã chuẩn hóa.
     */
    public function parse(string $json): array
    {
        $json = trim(preg_replace('/^\xEF\xBB\xBF/', '', $json));
        $data = json_decode($json, true);

        if (!is_array($data)) {
            throw new RuntimeException('Nội dung không phải JSON hợp lệ: ' . json_last_error_msg());
        }

        if (empty($data['name']) || !is_string($data['name'])) {
            throw new RuntimeException('Thiếu tên dự án (trường "name").');
        }

        $data['images'] = array_values(array_filter((array) ($data['images'] ?? []), 'is_string'));
        $data['blocks'] = array_values(array_filter((array) ($data['blocks'] ?? []), function ($block) {
            return is_array($block) && (!empty($block['name']) || !empty($block['content']));
        }));

        return $data;
    }

    /**
     * Nhập dự án. $options: category_id (ưu tiên hơn "category" trong JSON), status.
     *
     * @return array{project: Project, warnings: string[]}
     */
    public function import(array $data, array $options = []): array
    {
        $this->downloaded = [];
        $this->warnings = [];

        $slug = Str::slug($data['slug'] ?? $data['name']);
        if (Project::where('slug', $slug)->exists()) {
            throw new RuntimeException("Đã có dự án với đường dẫn \"{$slug}\". Hãy xóa hoặc đổi tên dự án cũ trước khi nhập lại.");
        }

        try {
            // Tải toàn bộ ảnh trước, ngoài transaction, vì mỗi ảnh có thể mất vài giây.
            $logo = !empty($data['logo']) ? $this->download($data['logo'], self::PATH_PROJECT) : null;

            $images = [];
            foreach ($data['images'] as $url) {
                if ($path = $this->download($url, self::PATH_PROJECT)) {
                    $images[] = ['path' => $path, 'name' => $this->originalName($url)];
                }
            }

            $blocks = [];
            foreach ($data['blocks'] as $block) {
                $blocks[] = [
                    'name' => $block['name'] ?? null,
                    'image' => !empty($block['image']) ? $this->download($block['image'], self::PATH_PROJECT) : null,
                    'content' => $this->localizeContentImages((string) ($block['content'] ?? '')),
                ];
            }

            $project = DB::transaction(function () use ($data, $options, $slug, $logo, $images, $blocks) {
                $project = Project::create([
                    'category_id' => $options['category_id'] ?? $this->findCategoryId($data['category'] ?? null),
                    'name' => $data['name'],
                    'slug' => $slug,
                    'slogan' => $data['slogan'] ?? null,
                    'price' => $data['price'] ?? null,
                    'position' => $data['position'] ?? null,
                    'excerpt' => $data['excerpt'] ?? null,
                    'logo' => $logo,
                    'meta_keywords' => isset($data['meta_keywords']) ? Str::limit($data['meta_keywords'], 490, '') : null,
                    'meta_description' => isset($data['meta_description']) ? Str::limit($data['meta_description'], 490, '') : null,
                    'status' => (int) ($options['status'] ?? 0),
                    'style' => in_array($data['style'] ?? null, ['dark', 'light']) ? $data['style'] : 'dark',
                ]);

                foreach ($images as $index => $image) {
                    ProjectImage::create([
                        'project_id' => $project->id,
                        'image' => $image['path'],
                        'name' => $image['name'],
                        'is_avatar' => $index === 0 ? 1 : 0,
                    ]);
                }

                foreach ($blocks as $block) {
                    ProjectBlock::create([
                        'project_id' => $project->id,
                        'block_name' => $block['name'],
                        'block_image' => $block['image'],
                        'block_content' => $block['content'],
                    ]);
                }

                return $project;
            });
        } catch (\Throwable $e) {
            foreach ($this->downloaded as $path) {
                File::delete(public_path($path));
            }
            throw $e;
        }

        return ['project' => $project, 'warnings' => $this->warnings];
    }

    /**
     * Tìm danh mục theo tên hoặc slug; không tìm thấy thì để trống.
     */
    private function findCategoryId($category)
    {
        if (empty($category) || !is_string($category)) {
            return null;
        }

        return ProjectCategory::where('slug', Str::slug($category))
            ->orWhere('name', $category)
            ->value('id');
    }

    /**
     * Ảnh ngoài nằm trong nội dung section (gallery, tiện ích...) cũng được tải về,
     * để trang không bị mất ảnh khi website nguồn đổi hoặc chặn link.
     */
    private function localizeContentImages(string $html): string
    {
        return preg_replace_callback(
            '/(<img[^>]+src=["\']|url\(\s*[\'"]?)(https?:\/\/[^"\'\)\s]+)/i',
            function ($m) {
                $url = html_entity_decode($m[2], ENT_QUOTES | ENT_HTML5);
                $path = $this->download($url, self::PATH_CONTENT);
                return $m[1] . ($path ? '/' . $path : $m[2]);
            },
            $html
        );
    }

    /**
     * Tải một ảnh về thư mục public. Trả về đường dẫn tương đối, hoặc null nếu lỗi.
     */
    private function download(string $url, string $dir): ?string
    {
        $url = trim($url);

        try {
            $this->assertPublicUrl($url);

            $response = Http::withHeaders([
                'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0 Safari/537.36',
                'Accept' => 'image/avif,image/webp,image/*,*/*;q=0.8',
                'Referer' => $this->origin($url),
            ])->timeout(30)->withOptions(['allow_redirects' => ['max' => 5]])->get($url);

            if (!$response->successful()) {
                throw new RuntimeException('HTTP ' . $response->status());
            }

            $body = $response->body();
            if (strlen($body) === 0 || strlen($body) > self::MAX_IMAGE_BYTES) {
                throw new RuntimeException('dung lượng không hợp lệ');
            }

            $mime = strtolower(trim(explode(';', (string) $response->header('Content-Type'))[0]));
            if (!isset(self::MIME_EXT[$mime])) {
                $mime = (new \finfo(FILEINFO_MIME_TYPE))->buffer($body);
            }
            if (!isset(self::MIME_EXT[$mime])) {
                throw new RuntimeException("không phải ảnh ({$mime})");
            }

            File::ensureDirectoryExists(public_path($dir));
            $path = $dir . md5($url . microtime(true) . count($this->downloaded)) . '.' . self::MIME_EXT[$mime];
            File::put(public_path($path), $body);
            $this->downloaded[] = $path;

            return $path;
        } catch (\Throwable $e) {
            $this->warnings[] = "Bỏ qua ảnh {$url}: " . $e->getMessage();
            return null;
        }
    }

    /**
     * Chỉ cho tải từ địa chỉ http(s) công khai, không cho trỏ vào mạng nội bộ của server.
     */
    private function assertPublicUrl(string $url): void
    {
        $parts = parse_url($url);
        if (!in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https']) || empty($parts['host'])) {
            throw new RuntimeException('link không hợp lệ');
        }

        $ips = gethostbynamel($parts['host']) ?: [];
        if (empty($ips)) {
            throw new RuntimeException('không phân giải được tên miền');
        }
        foreach ($ips as $ip) {
            if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                throw new RuntimeException('địa chỉ nội bộ không được phép');
            }
        }
    }

    private function origin(string $url): string
    {
        $parts = parse_url($url);
        return ($parts['scheme'] ?? 'https') . '://' . ($parts['host'] ?? '') . '/';
    }

    private function originalName(string $url): string
    {
        $name = basename(parse_url($url, PHP_URL_PATH) ?: 'image');
        return Str::limit(urldecode($name), 200, '');
    }
}
