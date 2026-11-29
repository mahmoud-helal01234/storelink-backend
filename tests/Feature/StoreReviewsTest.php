<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class StoreReviewsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Isolated fixture: never connect to a developer or production database.
        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'database.connections.sqlite.url' => null,
            'jwt.secret' => bin2hex(random_bytes(32)),
            'auth.guards.authenticate.driver' => 'session',
            'auth.guards.authenticate-clients.driver' => 'session',
        ]);
        DB::purge('sqlite');
        Auth::forgetGuards();

        $db = DB::connection('sqlite');
        $db->statement('CREATE TABLE users (id INTEGER PRIMARY KEY, role TEXT, active INTEGER, is_profile_completed INTEGER)');
        $db->statement('CREATE TABLE clients (user_id INTEGER PRIMARY KEY, name TEXT, phone TEXT)');
        $db->statement('CREATE TABLE stores (user_id INTEGER PRIMARY KEY, name_ar TEXT, name_en TEXT, lat REAL, long REAL)');
        $db->statement('CREATE TABLE store_reviews (id INTEGER PRIMARY KEY AUTOINCREMENT, store_id INTEGER, client_id INTEGER, rating INTEGER, comment TEXT, created_at TEXT, updated_at TEXT, UNIQUE(store_id, client_id))');
        $db->statement('CREATE TABLE store_follows (id INTEGER PRIMARY KEY, store_id INTEGER, client_id INTEGER, created_at TEXT, updated_at TEXT)');
        $db->statement('CREATE TABLE store_branches (id INTEGER PRIMARY KEY, store_id INTEGER, lat REAL, long REAL)');
        $db->statement('CREATE TABLE store_interior_images (id INTEGER PRIMARY KEY, store_id INTEGER)');
        $db->statement('CREATE TABLE week_days (id INTEGER PRIMARY KEY, name_en TEXT, name_ar TEXT)');
        $db->statement('CREATE TABLE store_working_hours (id INTEGER PRIMARY KEY, store_id INTEGER, week_day_id INTEGER, "from" TEXT, "to" TEXT, full_day INTEGER)');

        foreach ([101 => 'store', 102 => 'store', 201 => 'client', 202 => 'client'] as $id => $role) {
            $db->table('users')->insert(['id' => $id, 'role' => $role, 'active' => 1, 'is_profile_completed' => 1]);
        }
        $db->table('clients')->insert([
            ['user_id' => 201, 'name' => 'First client', 'phone' => 'private'],
            ['user_id' => 202, 'name' => 'Second client', 'phone' => 'private'],
        ]);
        $db->table('stores')->insert([
            ['user_id' => 101, 'name_ar' => 'متجر النور', 'name_en' => 'Light Store', 'lat' => 30.0, 'long' => 31.0],
            ['user_id' => 102, 'name_ar' => 'متجر آخر', 'name_en' => 'Other Store', 'lat' => 31.0, 'long' => 32.0],
        ]);
        // Provide the distance functions used by the MySQL query on SQLite.
        foreach (['acos', 'cos', 'sin', 'radians'] as $fn) {
            $db->getPdo()->sqliteCreateFunction($fn, $fn === 'radians' ? 'deg2rad' : $fn, 1);
        }
        $db->getPdo()->sqliteCreateFunction('least', 'min', 2);
    }

    private function loginAs(int $id): void
    {
        $this->actingAs(User::findOrFail($id), 'authenticate');
    }

    private function seedReviews(): void
    {
        DB::table('store_reviews')->insert([
            ['store_id' => 101, 'client_id' => 201, 'rating' => 5, 'comment' => 'Great'],
            ['store_id' => 101, 'client_id' => 202, 'rating' => 3, 'comment' => 'Good'],
            ['store_id' => 102, 'client_id' => 201, 'rating' => 2, 'comment' => 'Other'],
        ]);
    }

    public function test_client_can_create_and_update_own_review_and_list_it(): void
    {
        $this->loginAs(201);
        $this->postJson('/api/client/store/101/review', ['rating' => 5, 'comment' => 'First'])
            ->assertOk()->assertJsonPath('data.client.user_id', 201)
            ->assertJsonPath('data.client.name', 'First client');
        $this->postJson('/api/client/store/101/review', ['rating' => 4, 'comment' => 'Updated'])
            ->assertOk()->assertJsonPath('data.rating', 4);
        $this->assertDatabaseCount('store_reviews', 1);
        $this->getJson('/api/client/my-reviews')->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.store.user_id', 101);
        $this->postJson('/api/client/store/101/review', ['rating' => 6])
            ->assertJsonPath('status', false);
        $this->postJson('/api/client/store/999/review', ['rating' => 4])->assertNotFound();
    }

    public function test_public_and_owner_reviews_are_scoped_to_the_store_and_hide_phone(): void
    {
        $this->seedReviews();
        $public = $this->getJson('/api/store/101/reviews')->assertOk()->assertJsonCount(2, 'data');
        foreach ($public->json('data') as $review) {
            $this->assertEquals(101, $review['store_id']);
            $this->assertArrayHasKey('name', $review['client']);
            $this->assertArrayNotHasKey('phone', $review['client']);
        }
        $this->getJson('/api/store/999/reviews')->assertNotFound();
        $this->loginAs(102);
        $this->getJson('/api/store/reviews')->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.store_id', 102);
        $this->postJson('/api/client/store/101/review', ['rating' => 5])->assertForbidden();
    }

    public function test_clients_cannot_read_owner_reviews_and_only_see_their_own_reviews(): void
    {
        $this->seedReviews();
        $this->loginAs(202);
        $this->getJson('/api/store/reviews')->assertForbidden();
        $this->getJson('/api/client/my-reviews')->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.client_id', 202);
    }

    public function test_store_list_preserves_ratings_with_location_and_search(): void
    {
        $this->seedReviews();
        foreach (['/api/store', '/api/store?lat=30&long=31', '/api/store?search=Light', '/api/store?lat=30&long=31&search=Light'] as $url) {
            $response = $this->getJson($url)->assertOk();
            $stores = collect($response->json('data'));
            $store = $stores->firstWhere('user_id', 101);
            $this->assertNotNull($store);
            $this->assertEquals(2, $store['reviews_count']);
            $this->assertEquals(4, $store['reviews_avg_rating']);
            $this->assertArrayHasKey('working_hours', $store);
            if (str_contains($url, 'search=')) {
                $this->assertCount(1, $stores);
            }
        }
    }

    public function test_following_list_contains_review_aggregates(): void
    {
        $this->seedReviews();
        DB::table('store_follows')->insert(['store_id' => 101, 'client_id' => 201]);
        $this->loginAs(201);
        $this->getJson('/api/client/following')->assertOk()
            ->assertJsonPath('data.0.store.reviews_count', 2)
            ->assertJsonPath('data.0.store.followers_count', 1);
    }
}
