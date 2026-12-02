<?php

namespace Tests\Unit;

use App\Http\Controllers\Wisatawan\ChatbotController;
use App\Http\Controllers\wisatawan\HomeController;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use ReflectionMethod;
use Tests\TestCase;

class PopularityAggregationTest extends TestCase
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
            $table->string('latitude')->nullable();
            $table->string('longitude')->nullable();
            $table->integer('kategori_id')->nullable();
        });

        Schema::create('kategori', function (Blueprint $table) {
            $table->increments('id_kategori');
            $table->string('nama_kategori');
            $table->string('gambar')->nullable();
        });

        Schema::create('ulasan', function (Blueprint $table) {
            $table->increments('id');
            $table->integer('destinations_id');
            $table->integer('wisatawan_id');
            $table->integer('rating');
        });

        Schema::create('transaksi', function (Blueprint $table) {
            $table->increments('ID_Transaksi');
            $table->integer('ID_Wisata');
            $table->string('status');
        });
    }

    public function test_homepage_aggregates_ratings_and_paid_transactions_independently(): void
    {
        $this->createDestinations(8);
        DB::table('ulasan')->insert([
            ['destinations_id' => 1, 'wisatawan_id' => 1, 'rating' => 4],
            ['destinations_id' => 1, 'wisatawan_id' => 2, 'rating' => 2],
            ['destinations_id' => 2, 'wisatawan_id' => 3, 'rating' => 5],
        ]);
        DB::table('transaksi')->insert([
            ['ID_Wisata' => 1, 'status' => 'paid'],
            ['ID_Wisata' => 1, 'status' => 'paid'],
            ['ID_Wisata' => 1, 'status' => 'unpaid'],
            ['ID_Wisata' => 3, 'status' => 'paid'],
        ]);

        $results = $this->invokeHelper(new HomeController(), 'getTop3Popular')->keyBy('id');

        $this->assertSame(2, $results[1]->total_pembelian);
        $this->assertEquals(3, $results[1]->avg_rating);
        $this->assertEquals(4, $results[1]->skor);
        $this->assertSame(0, $results[2]->total_pembelian);
        $this->assertEquals(5, $results[2]->skor);
        $this->assertEquals(0.5, $results[3]->skor);
        $this->assertEquals(0, $results[4]->avg_rating);
        $this->assertSame(0, $results[4]->total_pembelian);
        $this->assertEquals(0, $results[4]->skor);
        $this->assertCount(6, $results);
        $this->assertSame([2, 1, 3, 4], $results->keys()->take(4)->all());
    }

    public function test_chatbot_counts_all_transaction_statuses_and_keeps_ranking_and_limit(): void
    {
        $this->createDestinations(8);
        DB::table('kategori')->insert([
            'id_kategori' => 1,
            'nama_kategori' => 'Nature',
            'gambar' => null,
        ]);
        DB::table('destinations')->where('id', 1)->update(['kategori_id' => 1]);

        $reviews = [];
        foreach (range(1, 3) as $reviewer) {
            $reviews[] = ['destinations_id' => 1, 'wisatawan_id' => $reviewer, 'rating' => 5];
        }
        foreach (range(1, 2) as $reviewer) {
            $reviews[] = ['destinations_id' => 2, 'wisatawan_id' => $reviewer, 'rating' => 4];
        }
        foreach (range(1, 2) as $reviewer) {
            $reviews[] = ['destinations_id' => 3, 'wisatawan_id' => $reviewer, 'rating' => 3];
        }
        DB::table('ulasan')->insert($reviews);

        $transactions = [
            ['ID_Wisata' => 1, 'status' => 'paid'],
            ['ID_Wisata' => 2, 'status' => 'paid'],
            ['ID_Wisata' => 2, 'status' => 'unpaid'],
            ['ID_Wisata' => 2, 'status' => 'cancelled'],
            ['ID_Wisata' => 3, 'status' => 'paid'],
            ['ID_Wisata' => 3, 'status' => 'unpaid'],
        ];
        foreach (range(4, 8) as $destinationId) {
            $transactions[] = ['ID_Wisata' => $destinationId, 'status' => 'unpaid'];
        }
        DB::table('transaksi')->insert($transactions);

        $results = $this->invokeHelper(new ChatbotController(), 'getTopRecommendations');

        $this->assertCount(6, $results);
        $this->assertSame([1, 2, 3, 4, 5, 6], $results->pluck('id')->all());
        $this->assertSame(3, $results[0]->ulasan_count);
        $this->assertSame(1, $results[0]->tiket_count);
        $this->assertSame(2, $results[1]->ulasan_count);
        $this->assertSame(3, $results[1]->tiket_count);
        $this->assertTrue($results[0]->relationLoaded('kategori'));
        $this->assertSame('Nature', $results[0]->kategori->nama_kategori);
    }

    private function createDestinations(int $count): void
    {
        foreach (range(1, $count) as $id) {
            DB::table('destinations')->insert([
                'id' => $id,
                'tujuan' => 'Destination ' . $id,
                'desk' => 'Description ' . $id,
            ]);
        }
    }

    private function invokeHelper(object $controller, string $helper)
    {
        $method = new ReflectionMethod($controller, $helper);
        $method->setAccessible(true);

        return $method->invoke($controller);
    }
}