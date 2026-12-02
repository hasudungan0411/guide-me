<?php

namespace Tests\Unit;

use App\Http\Controllers\RekomendasiController;
use App\Http\Controllers\wisatawan\HomeController;
use App\Models\Destination;
use App\Services\ItemBasedCollaborativeFiltering;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use Mockery;
use Tests\TestCase;

class ItemBasedCollaborativeFilteringTest extends TestCase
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
            $table->string('gambar')->nullable();
            $table->text('desk')->nullable();
        });

        Schema::create('ulasan', function (Blueprint $table) {
            $table->increments('id');
            $table->integer('wisatawan_id');
            $table->integer('destinations_id');
            $table->integer('rating');
        });

        Schema::create('transaksi', function (Blueprint $table) {
            $table->increments('ID_Transaksi');
            $table->integer('ID_Wisata');
            $table->string('status');
        });

        Schema::create('blog', function (Blueprint $table) {
            $table->increments('id_blog');
        });

        Schema::create('galeri', function (Blueprint $table) {
            $table->increments('id');
        });
    }

    public function test_cosine_similarity_is_symmetric_and_uses_keys_from_both_vectors(): void
    {
        $service = new ItemBasedCollaborativeFiltering();
        $vectorA = ['user-a' => 1, 'user-b' => 1];
        $vectorB = ['user-a' => 1];

        $similarityAB = $service->cosineSimilarity($vectorA, $vectorB);
        $similarityBA = $service->cosineSimilarity($vectorB, $vectorA);

        $this->assertEquals(1 / sqrt(2), $similarityAB, '', 0.000001);
        $this->assertEquals($similarityAB, $similarityBA, '', 0.000001);
    }

    public function test_empty_or_zero_norm_vectors_have_zero_similarity(): void
    {
        $service = new ItemBasedCollaborativeFiltering();

        $this->assertSame(0.0, $service->cosineSimilarity([], ['user-a' => 2]));
        $this->assertSame(0.0, $service->cosineSimilarity(['user-a' => 0], ['user-a' => 2]));
    }

    public function test_recommendations_exclude_rated_destinations_are_limited_and_score_ordered(): void
    {
        foreach (range(1, 8) as $id) {
            Destination::create([
                'id' => $id,
                'tujuan' => 'Destination ' . $id,
            ]);
        }

        DB::table('ulasan')->insert([
            ['wisatawan_id' => 1, 'destinations_id' => 1, 'rating' => 5],
            ['wisatawan_id' => 1, 'destinations_id' => 2, 'rating' => 1],
            ['wisatawan_id' => 2, 'destinations_id' => 1, 'rating' => 5],
            ['wisatawan_id' => 2, 'destinations_id' => 2, 'rating' => 1],
            ['wisatawan_id' => 2, 'destinations_id' => 3, 'rating' => 5],
            ['wisatawan_id' => 2, 'destinations_id' => 4, 'rating' => 1],
            ['wisatawan_id' => 3, 'destinations_id' => 1, 'rating' => 1],
            ['wisatawan_id' => 3, 'destinations_id' => 2, 'rating' => 5],
            ['wisatawan_id' => 3, 'destinations_id' => 3, 'rating' => 1],
            ['wisatawan_id' => 3, 'destinations_id' => 4, 'rating' => 5],
            ['wisatawan_id' => 2, 'destinations_id' => 5, 'rating' => 4],
            ['wisatawan_id' => 3, 'destinations_id' => 5, 'rating' => 2],
            ['wisatawan_id' => 2, 'destinations_id' => 6, 'rating' => 3],
            ['wisatawan_id' => 3, 'destinations_id' => 6, 'rating' => 2],
            ['wisatawan_id' => 2, 'destinations_id' => 7, 'rating' => 2],
            ['wisatawan_id' => 3, 'destinations_id' => 7, 'rating' => 3],
            ['wisatawan_id' => 2, 'destinations_id' => 8, 'rating' => 1],
            ['wisatawan_id' => 3, 'destinations_id' => 8, 'rating' => 4],
        ]);

        $recommended = app(ItemBasedCollaborativeFiltering::class)->recommendForUser(1);
        $ids = $recommended->pluck('id')->all();

        $this->assertCount(6, $recommended);
        $this->assertNotContains(1, $ids);
        $this->assertNotContains(2, $ids);
        $this->assertSame([3, 5, 6, 7, 8, 4], $ids);
    }

    public function test_homepage_uses_popularity_when_user_has_no_ratings(): void
    {
        Destination::create(['id' => 1, 'tujuan' => 'Popular destination']);
        Auth::shouldReceive('check')->once()->andReturn(true);
        Auth::shouldReceive('id')->once()->andReturn(1);

        $service = Mockery::mock(ItemBasedCollaborativeFiltering::class);
        $service->shouldNotReceive('recommendForUser');
        $this->app->instance(ItemBasedCollaborativeFiltering::class, $service);

        $viewData = null;
        View::shouldReceive('make')
            ->once()
            ->withArgs(function ($view, $data) use (&$viewData) {
                $viewData = $data;
                return $view === 'wisatawan.home';
            })
            ->andReturn('home-view');

        $result = app(HomeController::class)->index();

        $this->assertSame('home-view', $result);
        $this->assertSame('Popular destination', $viewData['recommendedItems']->first()->tujuan);
    }

    public function test_guest_homepage_uses_popularity(): void
    {
        Destination::create(['id' => 1, 'tujuan' => 'Popular destination']);
        Auth::shouldReceive('check')->once()->andReturn(false);

        $service = Mockery::mock(ItemBasedCollaborativeFiltering::class);
        $service->shouldNotReceive('recommendForUser');
        $this->app->instance(ItemBasedCollaborativeFiltering::class, $service);

        $viewData = null;
        View::shouldReceive('make')
            ->once()
            ->withArgs(function ($view, $data) use (&$viewData) {
                $viewData = $data;
                return $view === 'wisatawan.home';
            })
            ->andReturn('home-view');

        app(HomeController::class)->index();

        $this->assertSame('Popular destination', $viewData['recommendedItems']->first()->tujuan);
    }

    public function test_homepage_uses_collaborative_filtering_when_user_has_a_rating(): void
    {
        DB::table('ulasan')->insert([
            'wisatawan_id' => 1,
            'destinations_id' => 1,
            'rating' => 5,
        ]);
        Auth::shouldReceive('check')->once()->andReturn(true);
        Auth::shouldReceive('id')->once()->andReturn(1);

        $expected = collect([new Destination(['id' => 2, 'tujuan' => 'Recommended'])]);
        $service = Mockery::mock(ItemBasedCollaborativeFiltering::class);
        $service->shouldReceive('recommendForUser')->once()->with(1)->andReturn($expected);
        $this->app->instance(ItemBasedCollaborativeFiltering::class, $service);

        $viewData = null;
        View::shouldReceive('make')
            ->once()
            ->withArgs(function ($view, $data) use (&$viewData) {
                $viewData = $data;
                return $view === 'wisatawan.home';
            })
            ->andReturn('home-view');

        app(HomeController::class)->index();

        $this->assertSame($expected, $viewData['recommendedItems']);
    }

    public function test_recommendation_page_uses_shared_collaborative_filtering_service(): void
    {
        Auth::shouldReceive('id')->once()->andReturn(7);

        $expected = collect([new Destination(['id' => 3, 'tujuan' => 'CF destination'])]);
        $service = Mockery::mock(ItemBasedCollaborativeFiltering::class);
        $service->shouldReceive('recommendForUser')->once()->with(7)->andReturn($expected);
        $this->app->instance(ItemBasedCollaborativeFiltering::class, $service);

        $viewData = null;
        View::shouldReceive('make')
            ->once()
            ->withArgs(function ($view, $data) use (&$viewData) {
                $viewData = $data;
                return $view === 'wisatawan.rekomen';
            })
            ->andReturn('recommendation-view');

        $result = app(RekomendasiController::class)->rekomendasiTopK();

        $this->assertSame('recommendation-view', $result);
        $this->assertSame($expected, $viewData['recommendedItems']);
    }
}