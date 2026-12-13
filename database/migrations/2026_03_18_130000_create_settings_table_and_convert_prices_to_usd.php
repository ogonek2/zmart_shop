<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Voyager already ships a `settings` table (key/value without timestamps).
        // Only create a minimal table if somehow missing.
        if (! Schema::hasTable('settings')) {
            Schema::create('settings', function (Blueprint $table) {
                $table->increments('id');
                $table->string('key')->unique();
                $table->string('display_name')->nullable();
                $table->text('value')->nullable();
                $table->text('details')->nullable();
                $table->string('type')->nullable();
                $table->integer('order')->default(0);
                $table->string('group')->nullable();
            });
        }

        $rate = (float) (env('USD_UAH_RATE', 41.5));
        if ($rate <= 0) {
            $rate = 41.5;
        }

        $payload = [
            'value' => (string) $rate,
            'display_name' => 'USD → UAH rate',
            'details' => 'Скільки гривень за 1 USD. Ціни товарів у БД — в USD.',
            'type' => 'text',
            'order' => 0,
            'group' => 'Site',
        ];

        $existing = DB::table('settings')->where('key', 'usd_uah_rate')->first();
        if ($existing) {
            DB::table('settings')->where('key', 'usd_uah_rate')->update($payload);
        } else {
            DB::table('settings')->insert(array_merge(['key' => 'usd_uah_rate'], $payload));
        }

        // Convert existing UAH prices → USD once.
        // Guard: skip if conversion marker already set (re-run safety).
        $converted = DB::table('settings')->where('key', 'prices_converted_to_usd')->value('value');
        if ($converted === '1') {
            return;
        }

        $products = DB::table('products')->select('id', 'price', 'wholesale_price')->get();
        foreach ($products as $product) {
            $price = $this->toFloat($product->price);
            $wholesale = $this->toFloat($product->wholesale_price);

            $updates = [];
            if ($price > 0) {
                $updates['price'] = round($price / $rate, 2);
            }
            if ($wholesale > 0) {
                $updates['wholesale_price'] = round($wholesale / $rate, 2);
            }

            if (! empty($updates)) {
                DB::table('products')->where('id', $product->id)->update($updates);
            }
        }

        $marker = [
            'value' => '1',
            'display_name' => 'Prices converted to USD',
            'details' => 'Internal migration guard',
            'type' => 'text',
            'order' => 99,
            'group' => 'Site',
        ];
        if (DB::table('settings')->where('key', 'prices_converted_to_usd')->exists()) {
            DB::table('settings')->where('key', 'prices_converted_to_usd')->update($marker);
        } else {
            DB::table('settings')->insert(array_merge(['key' => 'prices_converted_to_usd'], $marker));
        }
    }

    public function down(): void
    {
        $rateRow = DB::table('settings')->where('key', 'usd_uah_rate')->first();
        $rate = $rateRow ? (float) $rateRow->value : 41.5;
        if ($rate <= 0) {
            $rate = 41.5;
        }

        $converted = DB::table('settings')->where('key', 'prices_converted_to_usd')->value('value');
        if ($converted === '1') {
            $products = DB::table('products')->select('id', 'price', 'wholesale_price')->get();
            foreach ($products as $product) {
                $price = $this->toFloat($product->price);
                $wholesale = $this->toFloat($product->wholesale_price);

                $updates = [];
                if ($price > 0) {
                    $updates['price'] = round($price * $rate, 2);
                }
                if ($wholesale > 0) {
                    $updates['wholesale_price'] = round($wholesale * $rate, 2);
                }

                if (! empty($updates)) {
                    DB::table('products')->where('id', $product->id)->update($updates);
                }
            }
        }

        DB::table('settings')->whereIn('key', ['usd_uah_rate', 'prices_converted_to_usd'])->delete();
        // Do NOT drop Voyager settings table.
    }

    private function toFloat(mixed $value): float
    {
        if ($value === null || $value === '') {
            return 0.0;
        }

        if (is_string($value)) {
            $value = str_replace([' ', ','], ['', '.'], $value);
        }

        return (float) $value;
    }
};
