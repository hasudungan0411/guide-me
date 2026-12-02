<?php

namespace Tests\Unit;

require_once dirname(__DIR__, 2) . '/scripts/monte_carlo_popularity.php';

use App\Http\Controllers\wisatawan\HomeController;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PopularityMonteCarlo;
use ReflectionMethod;
use Tests\TestCase;

class MonteCarloPopularityTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config(['database.default' => 'sqlite']);
        config(['database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        DB::setDefaultConnection('sqlite');

        Schema::create('destinations', function (Blueprint $table) {
            $table->increments('id');
            $table->string('tujuan');
            $table->text('gambar')->nullable();
            $table->text('desk')->nullable();
        });
        Schema::create('ulasan', function (Blueprint $table) {
            $table->increments('ID_Ulasan');
            $table->integer('destinations_id');
            $table->integer('rating');
        });
        Schema::create('transaksi', function (Blueprint $table) {
            $table->increments('ID_Transaksi');
            $table->integer('ID_Wisata');
            $table->string('Status');
            $table->integer('Jumlah_Tiket')->default(1);
        });
    }

    public function test_baseline_formula_and_ranking_match_homepage(): void
    {
        $this->seedDestinations();
        DB::table('ulasan')->insert([
            ['destinations_id' => 1, 'rating' => 4], ['destinations_id' => 1, 'rating' => 2],
            ['destinations_id' => 2, 'rating' => 5], ['destinations_id' => 3, 'rating' => 3],
        ]);
        DB::table('transaksi')->insert([
            ['ID_Wisata' => 1, 'Status' => 'paid', 'Jumlah_Tiket' => 10],
            ['ID_Wisata' => 1, 'Status' => 'paid', 'Jumlah_Tiket' => 2],
            ['ID_Wisata' => 1, 'Status' => 'unpaid', 'Jumlah_Tiket' => 100],
            ['ID_Wisata' => 3, 'Status' => 'paid', 'Jumlah_Tiket' => 1],
        ]);

        $aggregates = PopularityMonteCarlo::aggregateFromDatabase();
        $baseline = array_slice(PopularityMonteCarlo::rank($aggregates, 0.5), 0, 6);
        $homepageMethod = new ReflectionMethod(new HomeController(), 'getTop3Popular');
        $homepageMethod->setAccessible(true);
        $homepage = $homepageMethod->invoke(new HomeController());

        $this->assertSame([2, 1, 3, 4, 5, 6], array_map('intval', array_column($baseline, 'destination_id')));
        $this->assertSame($homepage->pluck('id')->all(), array_map('intval', array_column($baseline, 'destination_id')));
        $this->assertEquals(3.0, $aggregates[0]['avg_rating']);
        $this->assertSame(2, $aggregates[0]['paid_transactions']);
        $this->assertEquals(5.0, $baseline[0]['score']);
        $this->assertSame(0, $aggregates[3]['paid_transactions']);
    }

    public function test_aggregates_do_not_multiply_ratings_and_keep_empty_destinations(): void
    {
        $this->seedDestinations(2);
        DB::table('ulasan')->insert([
            ['destinations_id' => 1, 'rating' => 2], ['destinations_id' => 1, 'rating' => 4],
        ]);
        DB::table('transaksi')->insert([
            ['ID_Wisata' => 1, 'Status' => 'paid', 'Jumlah_Tiket' => 99],
            ['ID_Wisata' => 1, 'Status' => 'paid', 'Jumlah_Tiket' => 1],
            ['ID_Wisata' => 1, 'Status' => 'paid', 'Jumlah_Tiket' => 5],
            ['ID_Wisata' => 1, 'Status' => 'unpaid', 'Jumlah_Tiket' => 10],
        ]);

        $beforeRatings = DB::table('ulasan')->count();
        $beforeTransactions = DB::table('transaksi')->count();
        $aggregates = PopularityMonteCarlo::aggregateFromDatabase();

        $this->assertEquals(3.0, $aggregates[0]['avg_rating']);
        $this->assertSame(3, $aggregates[0]['paid_transactions']);
        $this->assertSame(0.0, $aggregates[1]['avg_rating']);
        $this->assertSame(0, $aggregates[1]['paid_transactions']);
        $this->assertSame($beforeRatings, DB::table('ulasan')->count());
        $this->assertSame($beforeTransactions, DB::table('transaksi')->count());
        $this->assertEquals(4.5, PopularityMonteCarlo::rank($aggregates, 0.5)[0]['score']);
    }

    public function test_runs_exactly_ten_thousand_iterations_with_valid_weights_and_frequencies(): void
    {
        $destinations = $this->sampleDestinations(7);
        $weightCount = 0;
        $rowCount = 0;
        $result = PopularityMonteCarlo::simulate($destinations, PopularityMonteCarlo::ITERATIONS, 918273, function ($iteration, $weight, $ranked) use (&$weightCount, &$rowCount): void {
            $this->assertGreaterThanOrEqual(0.25, $weight);
            $this->assertLessThanOrEqual(0.75, $weight);
            $weightCount++;
            $rowCount += count($ranked);
        });

        $this->assertSame(10000, $result['iterations']);
        $this->assertSame(10000, $weightCount);
        $this->assertSame(70000, $rowCount);
        $this->assertSame(7, count($result['summary']));
        foreach ($result['summary'] as $item) {
            $this->assertSame(10000, array_sum($item['rank_positions']));
            $this->assertSame(10000, $item['top6_count'] + $item['outside_top6_count']);
            $this->assertEquals($item['top6_count'] / 10000 * 100, $item['top6_percent']);
        }
    }

    public function test_same_seed_reproduces_weights_and_rankings(): void
    {
        $destinations = $this->sampleDestinations(9);
        $first = [];
        $second = [];
        $capture = static function (array &$rows): callable {
            return static function (int $iteration, float $weight, array $ranked) use (&$rows): void {
                $rows[] = [$iteration, $weight, array_column($ranked, 'destination_id')];
            };
        };

        PopularityMonteCarlo::simulate($destinations, 100, 20261106, $capture($first));
        PopularityMonteCarlo::simulate($destinations, 100, 20261106, $capture($second));

        $this->assertSame($first, $second);
        $this->assertSame(100, count($first));
    }

    public function test_csv_input_is_read_without_modifying_source(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'monte-carlo-');
        file_put_contents($path, "destination_id,destination_name,avg_rating,paid_transactions\n1,No activity,0,0\n");
        $hashBefore = hash_file('sha256', $path);

        $data = PopularityMonteCarlo::loadCsv($path);

        $this->assertSame($hashBefore, hash_file('sha256', $path));
        $this->assertSame(0.0, $data[0]['avg_rating']);
        $this->assertSame(0, $data[0]['paid_transactions']);
        unlink($path);
    }

    private function seedDestinations(int $count = 8): void
    {
        foreach (range(1, $count) as $id) {
            DB::table('destinations')->insert(['id' => $id, 'tujuan' => 'Destination ' . $id]);
        }
    }

    private function sampleDestinations(int $count): array
    {
        $destinations = [];
        foreach (range(1, $count) as $id) {
            $destinations[] = [
                'destination_id' => (string) $id,
                'destination_name' => 'Destination ' . $id,
                'avg_rating' => (float) ($id % 5),
                'paid_transactions' => $id % 4,
            ];
        }

        return $destinations;
    }
}