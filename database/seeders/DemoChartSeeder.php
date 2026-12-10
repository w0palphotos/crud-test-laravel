<?php

namespace Database\Seeders;

use App\Enums\SaleStatus;
use App\Models\City;
use App\Models\Customer;
use App\Models\Product;
use App\Models\Sale;
use App\Models\Salesperson;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Deterministic demo ledger for the twelve-month revenue chart.
 *
 * No Faker: the production image installs with --no-dev, so a seeder that needs
 * Faker cannot run where the demo actually lives. Rows are matched by their
 * natural keys, so re-running the seeder adds no second ledger.
 */
class DemoChartSeeder extends Seeder
{
    use WithoutModelEvents;

    private const MONTHS = 12;

    private const SALES_PER_MONTH = 3;

    private const UNIT_PRICE = 5_000_000;

    /** @var list<array{0: string, 1: string}> */
    private const CITIES = [
        ['Jakarta', 'DKI Jakarta'],
        ['Bandung', 'Jawa Barat'],
        ['Surabaya', 'Jawa Timur'],
    ];

    /** @var list<array{0: string, 1: string, 2: float}> */
    private const SALESPEOPLE = [
        ['Andi', 'andi@demo.test', 3.50],
        ['Budi', 'budi@demo.test', 3.00],
        ['Citra', 'citra@demo.test', 3.25],
    ];

    /** @var list<string> */
    private const CUSTOMERS = [
        'CV Motor Sejahtera',
        'UD Berkah Jaya',
        'PT Trans Logistik',
        'Bengkel Brothers',
        'Toko Spare Part 88',
        'CV Sumber Rejeki',
    ];

    /** @var list<array{0: string, 1: int, 2: int}> */
    private const PRODUCTS = [
        ['Honda Vario 160', 27_000_000, 40],
        ['Honda Brio Satrya', 245_000_000, 12],
        ['Yamaha Nmax 155', 33_000_000, 35],
        ['Yamaha Mio Sporty', 21_000_000, 28],
        ['Suzuki Address 120', 25_000_000, 24],
        ['Suzuki Shogun 125', 23_000_000, 18],
        ['Honda Kampas Rem Depan', 1_250_000, 90],
        ['Yamaha Baterai 12V', 900_000, 75],
    ];

    public function run(): void
    {
        DB::transaction(function (): void {
            $cities = collect(self::CITIES)->map(
                fn (array $row): City => City::firstOrCreate(
                    ['name' => $row[0]],
                    ['province' => $row[1]],
                ),
            );

            $salespeople = collect(self::SALESPEOPLE)->map(
                fn (array $row): Salesperson => Salesperson::firstOrCreate(
                    ['name' => $row[0]],
                    ['email' => $row[1], 'commission_rate' => $row[2]],
                ),
            );

            $customers = collect(self::CUSTOMERS)->map(
                fn (string $name): Customer => Customer::firstOrCreate(
                    ['email' => Str::slug($name, '.').'@demo.test'],
                    ['name' => $name],
                ),
            );

            $products = collect(self::PRODUCTS)->map(
                fn (array $row): Product => Product::firstOrCreate(
                    ['name' => $row[0]],
                    [
                        'description' => 'Data demo untuk grafik.',
                        'price' => $row[1],
                        'stock' => $row[2],
                    ],
                ),
            );

            for ($month = self::MONTHS - 1; $month >= 0; $month--) {
                $cursor = now()->subMonthsNoOverflow($month)->startOfMonth();

                for ($index = 1; $index <= self::SALES_PER_MONTH; $index++) {
                    $reference = sprintf('DEMO-%s-%02d', $cursor->format('Ym'), $index);
                    $amount = (15 + (self::MONTHS - 1 - $month) * 2 + $index * 5) * self::UNIT_PRICE;

                    $sale = Sale::firstOrCreate(
                        ['reference' => $reference],
                        [
                            'customer_id' => $customers->get(($month + $index) % $customers->count())->id,
                            'salesperson_id' => $salespeople->get($index % $salespeople->count())->id,
                            'city_id' => $cities->get($index % $cities->count())->id,
                            'status' => SaleStatus::Delivered,
                            'sold_at' => $cursor->copy()->addDays(4 + $index * 3),
                            'subtotal' => $amount,
                            'discount_total' => 0,
                            'tax_total' => 0,
                            'grand_total' => $amount,
                        ],
                    );

                    if ($sale->wasRecentlyCreated) {
                        $product = $products->get(($month + $index) % $products->count());

                        $sale->items()->create([
                            'product_id' => $product->id,
                            'quantity' => intdiv($amount, self::UNIT_PRICE),
                            'unit_price' => self::UNIT_PRICE,
                            'discount_total' => 0,
                            'line_total' => $amount,
                        ]);
                    }
                }
            }
        });
    }
}
