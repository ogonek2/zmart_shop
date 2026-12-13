<?php

namespace App\Exports;

use App\Models\Product;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;

class ProductsExport implements FromCollection, WithHeadings, WithMapping
{
    /** @var array<int, string> */
    protected array $columns;

    protected ?Builder $query;

    /**
     * @param  array<int, string>  $columns
     */
    public function __construct(array $columns, ?Builder $query = null)
    {
        $this->columns = $columns;
        $this->query = $query;
    }

    public static function availableColumns(): array
    {
        return [
            'id' => 'ID',
            'name' => 'Назва',
            'articule' => 'Артикул',
            'price' => 'Ціна USD',
            'discount' => 'Знижка %',
            'wholesale_price' => 'Опт USD',
            'wholesale_min_quantity' => 'Мін. опт шт',
            'availability' => 'Наявність',
            'brand' => 'Бренд',
            'url' => 'URL',
            'categories' => 'Категорії',
            'image_path' => 'Фото',
        ];
    }

    public function collection(): Collection
    {
        $query = $this->query
            ? (clone $this->query)->with('categories')
            : Product::query()->with('categories')->orderBy('id');

        return $query->get();
    }

    public function headings(): array
    {
        $labels = self::availableColumns();

        return array_map(fn ($key) => $labels[$key] ?? $key, $this->columns);
    }

    public function map($product): array
    {
        $row = [];

        foreach ($this->columns as $column) {
            $row[] = match ($column) {
                'id' => $product->id,
                'name' => $product->name,
                'articule' => $product->articule,
                'price' => $product->price,
                'discount' => $product->discount,
                'wholesale_price' => $product->wholesale_price,
                'wholesale_min_quantity' => $product->wholesale_min_quantity,
                'availability' => $product->availability,
                'brand' => $product->brand,
                'url' => $product->url,
                'categories' => $product->categories->pluck('name')->implode(', '),
                'image_path' => $product->image_path,
                default => '',
            };
        }

        return $row;
    }
}
