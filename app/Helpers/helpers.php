<?php

use App\Models\Category;
use Illuminate\Support\Facades\Http;

function get_all_category() {
    return Category::where('is_active', true)
        ->orderBy('sort_order', 'asc')
        ->orderBy('name', 'asc')
        ->get();
}

if (!function_exists('get_category_total_products')) {
    /**
     * Подсчитывает количество товаров для категории с учетом всех дочерних категорий.
     *
     * Использует кеширование в рамках одного запроса, чтобы избежать лишних SQL-запросов.
     */
    function get_category_total_products(Category $category): int
    {
        static $categoryChildrenMap = null;
        static $categoryDirectCounts = null;
        static $calculatedTotals = [];

        if ($categoryChildrenMap === null || $categoryDirectCounts === null) {
            $categories = Category::where('is_active', true)
                ->select(['id', 'parent_id'])
                ->withCount('products')
                ->get();

            $categoryChildrenMap = $categories->groupBy('parent_id');
            $categoryDirectCounts = $categories->pluck('products_count', 'id')->toArray();
            $calculatedTotals = [];
        }

        return calculate_total_products_for_category($category->id, $categoryChildrenMap, $categoryDirectCounts, $calculatedTotals);
    }
}

if (!function_exists('calculate_total_products_for_category')) {
    /**
     * Рекурсивно подсчитывает количество товаров для категории и всех ее потомков.
     *
     * @param int $categoryId
     * @param \Illuminate\Support\Collection $childrenMap
     * @param array<int,int> $directCounts
     * @param array<int,int> $cache
     */
    function calculate_total_products_for_category(
        int $categoryId,
        $childrenMap,
        array $directCounts,
        array &$cache
    ): int {
        if (isset($cache[$categoryId])) {
            return $cache[$categoryId];
        }

        $total = $directCounts[$categoryId] ?? 0;

        if ($childrenMap->has($categoryId)) {
            foreach ($childrenMap->get($categoryId) as $childCategory) {
                $total += calculate_total_products_for_category(
                    $childCategory->id,
                    $childrenMap,
                    $directCounts,
                    $cache
                );
            }
        }

        return $cache[$categoryId] = $total;
    }
}

if (!function_exists('map_category_tree_node')) {
    function map_category_tree_node(Category $category): array
    {
        $children = $category->relationLoaded('childCategories')
            ? $category->childCategories
            : $category->childCategories()
                ->where('is_active', true)
                ->orderBy('sort_order')
                ->orderBy('name')
                ->get();

        return [
            'id' => $category->id,
            'name' => trim($category->name),
            'url' => $category->url,
            'count' => get_category_total_products($category),
            'children' => $children->map(fn (Category $child) => map_category_tree_node($child))->values()->all(),
        ];
    }
}

if (!function_exists('get_category_descendant_ids')) {
    function get_category_descendant_ids(Category $category): array
    {
        $ids = [(int) $category->id];
        $children = $category->relationLoaded('childCategories')
            ? $category->childCategories
            : $category->childCategories()->where('is_active', true)->get();

        foreach ($children as $child) {
            $ids = array_merge($ids, get_category_descendant_ids($child));
        }

        return array_values(array_unique($ids));
    }
}

if (!function_exists('build_catalog_facets')) {
    /**
     * @param  \Illuminate\Support\Collection<int, \App\Models\Product>  $products
     */
    function build_catalog_facets($products): array
    {
        $buckets = [];

        foreach ($products as $product) {
            foreach (['characteristics', 'modifications', 'additional_fields'] as $field) {
                $data = $product->{$field} ?? null;
                if (!is_array($data)) {
                    continue;
                }
                foreach ($data as $key => $value) {
                    $key = trim((string) $key);
                    $value = is_scalar($value) ? trim((string) $value) : '';
                    if ($key === '' || $value === '') {
                        continue;
                    }
                    if (!isset($buckets[$key])) {
                        $buckets[$key] = [];
                    }
                    if (!isset($buckets[$key][$value])) {
                        $buckets[$key][$value] = 0;
                    }
                    $buckets[$key][$value]++;
                }
            }
        }

        $facets = [];
        foreach ($buckets as $key => $values) {
            if (count($values) < 2) {
                continue;
            }
            arsort($values);
            $facets[] = [
                'key' => $key,
                'label' => $key,
                'options' => collect($values)->take(20)->map(fn ($count, $value) => [
                    'value' => (string) $value,
                    'count' => (int) $count,
                ])->values()->all(),
            ];
        }

        usort($facets, fn ($a, $b) => strcmp($a['label'], $b['label']));

        return array_slice($facets, 0, 12);
    }
}

function uploadToBunnyCDN($localFilePath, $destinationPath)
{
    $storageName = env('BUNNY_STORAGE_NAME');
    $password = env('BUNNY_STORAGE_PASSWORD');
    $cdnUrl = rtrim((string) env('BUNNY_CDN_URL'), '/');

    if (empty($storageName) || empty($password) || empty($cdnUrl)) {
        throw new \Exception('BunnyCDN is not configured (BUNNY_STORAGE_NAME / BUNNY_STORAGE_PASSWORD / BUNNY_CDN_URL).');
    }

    if (!file_exists($localFilePath)) {
        throw new \Exception('File not found: ' . $localFilePath);
    }

    $destinationPath = ltrim(str_replace('\\', '/', $destinationPath), '/');
    $url = "https://storage.bunnycdn.com/{$storageName}/{$destinationPath}";

    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_PUT, true);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 10);
    curl_setopt($ch, CURLOPT_TIMEOUT, 45);
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'AccessKey: ' . $password,
        'Content-Type: application/octet-stream',
    ]);

    if (env('APP_ENV') !== 'production') {
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);
    }

    $fileHandle = fopen($localFilePath, 'rb');
    if (!$fileHandle) {
        curl_close($ch);
        throw new \Exception('Cannot open file: ' . $localFilePath);
    }

    curl_setopt($ch, CURLOPT_INFILE, $fileHandle);
    curl_setopt($ch, CURLOPT_INFILESIZE, filesize($localFilePath));

    $response = curl_exec($ch);
    $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $error = curl_error($ch);

    fclose($fileHandle);
    curl_close($ch);

    if ($error) {
        throw new \Exception('cURL error: ' . $error);
    }

    if ($httpCode >= 200 && $httpCode < 300) {
        return $cdnUrl . '/' . $destinationPath;
    }

    throw new \Exception('Upload failed with HTTP code: ' . $httpCode . ' Response: ' . $response);
}

/**
 * Upload local public-disk relative path to BunnyCDN.
 * On failure returns /storage/... URL so admin save never hangs forever.
 */
function storeProductImagePath(?string $imagePath, bool &$usedLocalFallback = false): ?string
{
    if (empty($imagePath)) {
        return $imagePath;
    }

    $cdnBase = rtrim((string) env('BUNNY_CDN_URL'), '/');
    if ($cdnBase && str_contains($imagePath, $cdnBase)) {
        return $imagePath;
    }

    if (str_starts_with($imagePath, '/storage/')) {
        return $imagePath;
    }

    $relative = ltrim($imagePath, '/');
    $localPath = storage_path('app/public/' . $relative);

    if (!file_exists($localPath)) {
        \Log::warning('Product image missing before CDN upload', ['path' => $localPath]);
        return '/storage/' . $relative;
    }

    try {
        $cdnUrl = uploadToBunnyCDN($localPath, $relative);
        @unlink($localPath);
        return $cdnUrl;
    } catch (\Throwable $e) {
        $usedLocalFallback = true;
        \Log::error('Product CDN upload failed, keeping local file', [
            'path' => $localPath,
            'error' => $e->getMessage(),
        ]);
        return '/storage/' . $relative;
    }
}

/**
 * Генерирует уникальное название файла для изображения
 */
function generateUniqueImageName($originalName = null, $prefix = 'img') {
    $extension = 'jpg'; // по умолчанию
    
    if ($originalName) {
        $pathInfo = pathinfo($originalName);
        $extension = $pathInfo['extension'] ?? 'jpg';
    }
    
    // Генерируем уникальное название: префикс + uniqid + случайное число + расширение
    $fileName = $prefix . '_' . uniqid('', true) . '_' . random_int(10000, 99999) . '.' . $extension;
    
    return $fileName;
}