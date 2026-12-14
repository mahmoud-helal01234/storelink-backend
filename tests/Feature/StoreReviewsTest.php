<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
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
        $db->statement('CREATE TABLE users (id INTEGER PRIMARY KEY, role TEXT, active INTEGER, is_profile_completed INTEGER, one_signal_device_id TEXT)');
        $db->statement('CREATE TABLE clients (user_id INTEGER PRIMARY KEY, name TEXT, phone TEXT, lat REAL, long REAL, address TEXT)');
        $db->statement('CREATE TABLE stores (user_id INTEGER PRIMARY KEY, name_ar TEXT, name_en TEXT, lat REAL, long REAL, first_phone_number TEXT, whatsapp_number TEXT)');
        $db->statement('CREATE TABLE store_reviews (id INTEGER PRIMARY KEY AUTOINCREMENT, store_id INTEGER, client_id INTEGER, rating INTEGER, comment TEXT, created_at TEXT, updated_at TEXT)');
        $db->statement('CREATE TABLE store_follows (id INTEGER PRIMARY KEY, store_id INTEGER, client_id INTEGER, created_at TEXT, updated_at TEXT)');
        $db->statement('CREATE TABLE store_branches (id INTEGER PRIMARY KEY, store_id INTEGER, lat REAL, long REAL, name_ar TEXT, name_en TEXT, address_ar TEXT, address_en TEXT, phone TEXT, created_at TEXT, updated_at TEXT)');
        $db->statement('CREATE TABLE store_interior_images (id INTEGER PRIMARY KEY, store_id INTEGER, image_path TEXT, created_at TEXT, updated_at TEXT)');
        (require database_path('migrations/2026_11_30_000002_add_sort_order_to_store_interior_images.php'))->up();
        $db->statement('CREATE TABLE categories (id INTEGER PRIMARY KEY, name_ar TEXT, name_en TEXT)');
        $db->statement('CREATE TABLE store_category (store_id INTEGER, category_id INTEGER)');
        $db->statement('CREATE TABLE store_offers (id INTEGER PRIMARY KEY AUTOINCREMENT, store_id INTEGER, category_id INTEGER, name_ar TEXT, name_en TEXT, image TEXT, details_ar TEXT, details_en TEXT, starts_at TEXT, ends_at TEXT, offer_type TEXT, display_value NUMERIC, created_at TEXT, updated_at TEXT)');
        (require database_path('migrations/2026_11_30_000001_add_quantities_to_store_offers.php'))->up();
        $db->statement('CREATE TABLE store_offer_branches (store_offer_id INTEGER, store_branch_id INTEGER, PRIMARY KEY(store_offer_id, store_branch_id), FOREIGN KEY(store_offer_id) REFERENCES store_offers(id) ON DELETE CASCADE, FOREIGN KEY(store_branch_id) REFERENCES store_branches(id) ON DELETE CASCADE)');
        $db->statement('CREATE TABLE store_offer_interactions (id INTEGER PRIMARY KEY, store_offer_id INTEGER, client_id INTEGER, visitor_id TEXT, event TEXT, created_at TEXT, updated_at TEXT, UNIQUE(store_offer_id, visitor_id, event))');
        $db->statement('CREATE TABLE notifications (id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER, title_en TEXT, title_ar TEXT, body_en TEXT, body_ar TEXT, read_at TEXT, created_at TEXT, updated_at TEXT, deleted_at TEXT)');
        $db->statement('CREATE TABLE store_offer_notification_recipients (id INTEGER PRIMARY KEY, store_offer_id INTEGER, client_id INTEGER, sent_at TEXT, UNIQUE(store_offer_id, client_id))');
        $db->statement('CREATE TABLE store_activity_events (id INTEGER PRIMARY KEY, store_id INTEGER, client_id INTEGER, visitor_id TEXT, event TEXT, created_at TEXT, updated_at TEXT)');
        $db->statement('CREATE TABLE week_days (id INTEGER PRIMARY KEY, name_en TEXT, name_ar TEXT)');
        $db->statement('CREATE TABLE store_working_hours (id INTEGER PRIMARY KEY, store_id INTEGER, week_day_id INTEGER, "from" TEXT, "to" TEXT, full_day INTEGER, created_at TEXT, updated_at TEXT)');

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

    public function test_working_hours_accept_all_am_pm_combinations_including_overnight(): void
    {
        foreach (range(1, 7) as $id) {
            DB::table('week_days')->insert(['id' => $id, 'name_en' => 'Day '.$id, 'name_ar' => 'Day '.$id]);
        }
        DB::table('store_working_hours')->insert([
            'store_id' => 102, 'week_day_id' => 1, 'from' => '08:00', 'to' => '09:00', 'full_day' => 0,
        ]);
        DB::connection()->getPdo()->sqliteCreateFunction('FIELD', static function ($value, ...$order) {
            $index = array_search($value, $order);
            return $index === false ? 0 : $index + 1;
        }, -1);
        $this->loginAs(101);
        $hours = [
            ['week_day_id' => 1, 'from' => '06:00', 'to' => '11:00', 'full_day' => false], // AM-AM
            ['week_day_id' => 2, 'from' => '09:00', 'to' => '17:00', 'full_day' => false], // AM-PM
            ['week_day_id' => 3, 'from' => '20:00', 'to' => '02:00', 'full_day' => false], // PM-AM
            ['week_day_id' => 4, 'from' => '14:00', 'to' => '22:00', 'full_day' => false], // PM-PM
            ['week_day_id' => 5, 'from' => '10:00', 'to' => '02:00', 'full_day' => false], // next-day AM
            ['week_day_id' => 6, 'from' => '23:00', 'to' => '13:00', 'full_day' => false], // next-day PM
            ['week_day_id' => 7, 'from' => null, 'to' => null, 'full_day' => true],
        ];
        $this->postJson('/api/store/working_hours/update', $hours)->assertOk()->assertJsonPath('status', true);
        $saved = collect($this->getJson('/api/store/working_hours/0')->assertOk()->json('data'))->keyBy('id');
        foreach ($hours as $row) {
            $this->assertDatabaseHas('store_working_hours', array_merge($row, ['store_id' => 101, 'full_day' => (int) $row['full_day']]));
            $this->assertSame($row['from'], $saved[$row['week_day_id']]['from']);
            $this->assertSame($row['to'], $saved[$row['week_day_id']]['to']);
        }
        $this->assertDatabaseHas('store_working_hours', ['store_id' => 102, 'from' => '08:00', 'to' => '09:00']);
        foreach ([['from' => '25:00', 'to' => '02:00'], ['from' => '20:00', 'to' => '25:00']] as $invalid) {
            $this->postJson('/api/store/working_hours/update', [array_merge(['week_day_id' => 1, 'full_day' => false], $invalid)])
                ->assertJsonPath('status', false);
        }
        $this->assertSame(7, DB::table('store_working_hours')->where('store_id', 101)->count());
        $this->loginAs(201);
        $this->postJson('/api/store/working_hours/update', $hours)->assertForbidden();
    }

    public function test_equal_working_hours_are_accepted_as_24_hour_intervals_without_losing_start_time(): void
    {
        foreach (range(1, 7) as $id) {
            DB::table('week_days')->insert(['id' => $id, 'name_en' => 'Day '.$id, 'name_ar' => 'Day '.$id]);
        }
        DB::connection()->getPdo()->sqliteCreateFunction('FIELD', static function ($value, ...$order) {
            $index = array_search($value, $order);
            return $index === false ? 0 : $index + 1;
        }, -1);
        $this->loginAs(101);
        $hours = [
            ['week_day_id' => 6, 'full_day' => 0],
            ['week_day_id' => 7, 'full_day' => 0],
            ['week_day_id' => 1, 'from' => '08:00', 'to' => '00:00', 'full_day' => 0],
            ['week_day_id' => 2, 'from' => '08:00', 'to' => '08:00', 'full_day' => 0],
            ['week_day_id' => 3, 'from' => '08:00', 'to' => '00:00', 'full_day' => 0],
            ['week_day_id' => 4, 'from' => '20:00', 'to' => '20:00', 'full_day' => 0],
            ['week_day_id' => 5, 'from' => '00:00', 'to' => '00:00', 'full_day' => 0],
        ];
        $this->postJson('/api/store/working_hours/update', $hours)->assertOk()->assertJsonPath('status', true);
        $saved = collect($this->getJson('/api/store/working_hours/0')->assertOk()->json('data'))->keyBy('id');
        foreach ($hours as $row) {
            $expected = array_merge(['from' => null, 'to' => null], $row, ['store_id' => 101]);
            $this->assertDatabaseHas('store_working_hours', $expected);
            $this->assertSame($expected['from'], $saved[$row['week_day_id']]['from']);
            $this->assertSame($expected['to'], $saved[$row['week_day_id']]['to']);
            $this->assertEquals(0, $saved[$row['week_day_id']]['full_day']);
        }
        $this->assertDatabaseCount('store_working_hours', 7);
    }

    private function seedReviews(): void
    {
        DB::table('store_reviews')->insert([
            ['store_id' => 101, 'client_id' => 201, 'rating' => 5, 'comment' => 'Great'],
            ['store_id' => 101, 'client_id' => 202, 'rating' => 3, 'comment' => 'Good'],
            ['store_id' => 102, 'client_id' => 201, 'rating' => 2, 'comment' => 'Other'],
        ]);
    }

    public function test_client_can_create_multiple_reviews_for_the_same_store(): void
    {
        $this->loginAs(201);

        $first = $this->postJson('/api/client/store/101/review', ['rating' => 5, 'comment' => 'First'])
            ->assertOk()->assertJsonPath('data.client.user_id', 201)
            ->assertJsonPath('data.client.name', 'First client')->json('data');

        $second = $this->postJson('/api/client/store/101/review', ['rating' => 4, 'comment' => 'Second'])
            ->assertOk()->assertJsonPath('data.rating', 4)
            ->assertJsonPath('data.comment', 'Second')->json('data');

        $this->assertNotSame($first['id'], $second['id']);
        $this->assertDatabaseCount('store_reviews', 2);
        $this->assertDatabaseHas('store_reviews', ['id' => $first['id'], 'comment' => 'First']);
        $this->assertDatabaseHas('store_reviews', ['id' => $second['id'], 'comment' => 'Second']);

        $this->getJson('/api/client/my-reviews')->assertOk()
            ->assertJsonCount(2, 'data');
        $this->getJson('/api/store/101/reviews')->assertOk()
            ->assertJsonCount(2, 'data');

        $this->postJson('/api/client/store/101/review', ['rating' => 6])
            ->assertJsonPath('status', false);
        $this->postJson('/api/client/store/999/review', ['rating' => 4])->assertNotFound();
    }

    public function test_review_edit_window_restarts_on_each_successful_save_and_expires_at_five_minutes(): void
    {
        $this->loginAs(201);
        $start = now()->startOfSecond();
        $this->travelTo($start);
        try {
            $created = $this->postJson('/api/client/store/101/review', ['rating' => 4, 'comment' => 'First'])
                ->assertOk()->assertJsonPath('status', true)
                ->assertJsonPath('data.created_at', $start->copy()->utc()->toIso8601String())
                ->assertJsonPath('data.updated_at', $start->copy()->utc()->toIso8601String())->json('data');
            $this->travelTo($start->copy()->addMinutes(4)->addSeconds(59));
            $updated = $this->postJson('/api/client/store/101/review', ['review_id' => $created['id'], 'rating' => 5, 'comment' => 'Changed'])
                ->assertOk()->assertJsonPath('data.id', $created['id'])
                ->assertJsonPath('data.created_at', $created['created_at'])->json('data');
            $this->assertSame(now()->utc()->toIso8601String(), $updated['updated_at']);
            $this->getJson('/api/client/my-reviews')->assertOk()->assertJsonPath('data.0.updated_at', $updated['updated_at']);
            $this->getJson('/api/store/101/reviews')->assertOk()->assertJsonPath('data.0.updated_at', $updated['updated_at']);
            $this->travelTo($start->copy()->addMinutes(9)->addSeconds(58));
            $again = $this->postJson('/api/client/store/101/review', ['review_id' => $created['id'], 'rating' => 5, 'comment' => 'Changed'])
                ->assertOk()->assertJsonPath('status', true)->json('data');
            $this->assertSame(now()->utc()->toIso8601String(), $again['updated_at']);
            $this->travelTo($start->copy()->addMinutes(14)->addSeconds(58));
            $this->postJson('/api/client/store/101/review', ['review_id' => $created['id'], 'rating' => 1, 'comment' => 'Too late'])
                ->assertStatus(422)->assertJsonPath('status', false);
            $this->getJson('/api/client/my-reviews')->assertOk()->assertJsonPath('data.0.updated_at', $again['updated_at'])
                ->assertJsonPath('data.0.comment', 'Changed');
            $this->assertDatabaseCount('store_reviews', 1);
            $this->loginAs(202);
            $this->postJson('/api/client/store/101/review', ['rating' => 3])->assertOk();
            $this->assertDatabaseCount('store_reviews', 2);
        } finally {
            $this->travelBack();
        }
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

    private function offerFixture(): array
    {
        DB::table('categories')->insert(['id' => 1, 'name_en' => 'Food', 'name_ar' => 'طعام']);
        DB::table('store_category')->insert(['store_id' => 101, 'category_id' => 1]);
        DB::table('store_branches')->insert([['id' => 1, 'store_id' => 101], ['id' => 2, 'store_id' => 102]]);
        return [
            'name_ar' => 'عرض', 'name_en' => 'Offer', 'details_ar' => 'تفاصيل', 'details_en' => 'Details',
            'starts_at' => now()->subDay()->toDateTimeString(), 'ends_at' => now()->addDay()->toDateTimeString(),
            'offer_type' => 'percentage', 'display_value' => 20, 'category_id' => 1, 'branches' => [1],
        ];
    }

    public function test_offer_contract_and_validation_and_disabled_store_visibility(): void
    {
        $data = $this->offerFixture();
        $this->loginAs(101);
        $this->postJson('/api/store/offers', array_replace($data, ['display_value' => 101]))->assertStatus(422);
        $this->postJson('/api/store/offers', array_replace($data, ['offer_type' => 'pieces', 'display_value' => 1.5]))->assertStatus(422);
        $this->postJson('/api/store/offers', array_replace($data, ['branches' => [2]]))->assertForbidden();
        $created = $this->postJson('/api/store/offers', $data)->assertOk();
        $this->assertSame(['status', 'data', 'message'], array_keys($created->json()));
        $id = $created->json('data.id');
        $created->assertJsonPath('data.branches.0.id', 1);
        $this->postJson('/api/store/offers/'.$id, ['display_value' => 30])->assertOk();
        $this->postJson('/api/store/offers/'.$id, ['display_value' => 110])->assertStatus(422);
        $this->getJson('/api/client/offers')->assertOk()->assertJsonCount(1, 'data');
        $this->loginAs(201);
        $detail = $this->getJson('/api/client/offers/'.$id)->assertOk();
        $this->assertSame(['id', 'name_ar', 'name_en', 'image', 'details_ar', 'details_en', 'starts_at', 'ends_at', 'offer_type', 'display_value', 'category', 'store', 'participating_branches', 'status', 'buy_quantity', 'free_quantity'], array_keys($detail->json('data')));
        $this->assertSame(['id', 'name_en', 'name_ar', 'phone', 'whatsapp_number'], array_keys($detail->json('data.store')));
        $this->postJson('/api/client/offers/'.$id.'/click')->assertExactJson(['status' => true, 'data' => ['recorded' => true], 'message' => null]);
        DB::table('users')->where('id', 101)->update(['active' => 0]);
        $this->getJson('/api/client/offers')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/client/offers/'.$id)->assertNotFound();
        $this->postJson('/api/client/offers/'.$id.'/click')->assertNotFound();
    }

    public function test_branch_and_follow_contract_and_owner_scope(): void
    {
        $this->loginAs(101);
        $payload = ['name_ar' => 'فرع', 'name_en' => 'Branch', 'lat' => 30, 'long' => 31, 'address_ar' => 'عنوان', 'address_en' => 'Address', 'phone' => '01234567890'];
        $response = $this->postJson('/api/store/branches', $payload)->assertOk();
        $id = $response->json('data.id');
        $this->postJson('/api/store/branches/'.$id, ['name_en' => 'Updated'])->assertOk()->assertJsonPath('data.name_en', 'Updated');
        $this->loginAs(102);
        $this->deleteJson('/api/store/branches/'.$id)->assertNotFound();
        $this->loginAs(101);
        $this->deleteJson('/api/store/branches/'.$id)->assertOk();
        $this->loginAs(201);
        $this->postJson('/api/store/101/follow')->assertExactJson(['status' => true, 'data' => ['following' => true], 'message' => null]);
        $this->postJson('/api/store/101/follow')->assertOk();
        $this->assertDatabaseCount('store_follows', 1);
        $this->deleteJson('/api/store/101/follow')->assertExactJson(['status' => true, 'data' => ['following' => false], 'message' => null]);
        $this->assertDatabaseCount('store_follows', 0);
    }

    public function test_statistics_preserve_keys_counts_and_store_isolation(): void
    {
        $data = $this->offerFixture();
        $this->loginAs(101);
        $id = $this->postJson('/api/store/offers', $data)->assertOk()->json('data.id');
        $second = $this->postJson('/api/store/offers', $data)->assertOk()->json('data.id');
        DB::table('store_follows')->insert(['store_id' => 101, 'client_id' => 201]);
        DB::table('store_activity_events')->insert([['store_id' => 101, 'event' => 'view'], ['store_id' => 101, 'event' => 'phone_click'], ['store_id' => 102, 'event' => 'view']]);
        DB::table('store_offer_interactions')->insert([['store_offer_id' => $id, 'visitor_id' => 'a', 'event' => 'view'], ['store_offer_id' => $id, 'visitor_id' => 'a', 'event' => 'click']]);
        DB::table('store_offer_notification_recipients')->insert(['store_offer_id' => $id, 'client_id' => 201]);
        $result = $this->getJson('/api/store/statistics')->assertOk()->json('data');
        $this->assertSame(['store_view_count', 'contact_click_count', 'contact_clicks', 'location_click_count', 'follower_count', 'offers'], array_keys($result));
        $this->assertSame(1, $result['store_view_count']);
        $this->assertSame(1, $result['contact_click_count']);
        $this->assertSame(1, $result['follower_count']);
        $offers = collect($result['offers'])->keyBy('id');
        $this->assertSame(['id', 'name_ar', 'name_en', 'view_count', 'click_count', 'notification_recipient_count'], array_keys($offers[$id]));
        $this->assertSame(1, $offers[$id]['view_count']);
        $this->assertSame(1, $offers[$id]['click_count']);
        $this->assertSame(1, $offers[$id]['notification_recipient_count']);
        $this->assertSame(0, $offers[$second]['view_count']);
    }

    public function test_offer_creation_notifies_only_eligible_followers_and_edit_does_not_resend(): void
    {
        $data = $this->offerFixture();
        DB::table('store_follows')->insert([
            ['store_id' => 101, 'client_id' => 201],
            ['store_id' => 101, 'client_id' => 202],
            ['store_id' => 102, 'client_id' => 203],
        ]);
        DB::table('users')->insert(['id' => 203, 'role' => 'client', 'active' => 1, 'one_signal_device_id' => 'other-store-follower']);
        DB::table('users')->where('id', 201)->update(['one_signal_device_id' => 'test-device-1']);
        DB::table('users')->where('id', 202)->update(['one_signal_device_id' => 'test-device-2', 'active' => 0]);
        config(['notification_delivery.client' => ['app_id' => 'test-app', 'token' => 'test-key']]);
        $transactionLevelAtPush = null;
        Http::fake(['https://api.onesignal.com/notifications' => function () use (&$transactionLevelAtPush) {
            $transactionLevelAtPush = DB::transactionLevel();
            return Http::response(['id' => 'test-notification']);
        }]);

        $this->loginAs(101);
        $id = $this->postJson('/api/store/offers', $data)->assertOk()->assertJsonPath('status', true)->json('data.id');
        $this->postJson('/api/store/offers/'.$id, ['name_en' => 'Updated offer'])->assertOk()->assertJsonPath('status', true);
        $this->postJson('/api/store/offers/'.$id.'/notify-followers')->assertNotFound();

        $this->assertSame(0, $transactionLevelAtPush);
        Http::assertSentCount(1);
        Http::assertSent(fn ($request) => $request['include_subscription_ids'] === ['test-device-1']
            && $request['data']['store_offer_id'] === $id
            && $request['data']['notification_type'] === 'store_offer'
            && !isset($request['included_segments']));
        $this->assertDatabaseCount('store_offer_notification_recipients', 1);
        $this->assertDatabaseHas('store_offer_notification_recipients', ['store_offer_id' => $id, 'client_id' => 201]);
        $this->assertDatabaseCount('notifications', 1);
        $this->assertDatabaseHas('notifications', ['user_id' => 201, 'read_at' => null]);
    }

    public function test_offer_notifications_create_inbox_without_device_and_scope_unread_actions(): void
    {
        $this->loginAs(101);
        DB::table('store_follows')->insert([['store_id' => 101, 'client_id' => 201], ['store_id' => 101, 'client_id' => 202]]);
        Http::fake();
        $this->postJson('/api/store/offers', $this->offerFixture())->assertOk()->assertJsonPath('status', true);
        Http::assertNothingSent();
        $this->assertDatabaseCount('notifications', 2);
        $this->loginAs(201);
        $this->getJson('/api/notification/unread-count')->assertOk()->assertJsonPath('data.count', 1);
        $own = $this->getJson('/api/notification')->assertOk()->assertJsonCount(1, 'data')->json('data.0.id');
        $other = DB::table('notifications')->where('user_id', 202)->value('id');
        $this->postJson('/api/notification/'.$other.'/read')->assertForbidden();
        $this->postJson('/api/notification/'.$own.'/read')->assertOk();
        $this->getJson('/api/notification/unread-count')->assertOk()->assertJsonPath('data.count', 0);
        $this->deleteJson('/api/notification/'.$own)->assertOk();
        $this->loginAs(202);
        $this->getJson('/api/notification/unread-count')->assertOk()->assertJsonPath('data.count', 1);
        $this->assertDatabaseCount('notifications', 1);
        $this->loginAs(101);
        $this->getJson('/api/notification/unread-count')->assertOk()->assertJsonPath('data.count', 0);
    }

    public function test_push_provider_failure_keeps_offer_and_follower_inbox(): void
    {
        $this->loginAs(101);
        DB::table('store_follows')->insert(['store_id' => 101, 'client_id' => 201]);
        DB::table('users')->where('id', 201)->update(['one_signal_device_id' => 'synthetic-subscription']);
        config(['notification_delivery.client' => ['app_id' => 'test-app', 'token' => 'test-key']]);
        Http::fake(['https://api.onesignal.com/notifications' => Http::response([], 503)]);

        $id = $this->postJson('/api/store/offers', $this->offerFixture())->assertOk()->assertJsonPath('status', true)->json('data.id');

        Http::assertSentCount(1);
        $this->assertDatabaseHas('store_offers', ['id' => $id]);
        $this->assertDatabaseHas('notifications', ['user_id' => 201]);
        $this->assertDatabaseHas('store_offer_notification_recipients', ['store_offer_id' => $id, 'client_id' => 201]);
    }

    public function test_rejected_offer_does_not_create_follower_notifications(): void
    {
        $this->loginAs(101);
        DB::table('store_follows')->insert(['store_id' => 101, 'client_id' => 201]);
        DB::table('users')->where('id', 201)->update(['one_signal_device_id' => 'synthetic-subscription']);
        config(['notification_delivery.client' => ['app_id' => 'test-app', 'token' => 'test-key']]);
        Http::fake();

        $data = array_replace($this->offerFixture(), ['branches' => [2]]);
        $this->postJson('/api/store/offers', $data)->assertForbidden();

        Http::assertNothingSent();
        $this->assertDatabaseCount('store_offers', 0);
        $this->assertDatabaseCount('notifications', 0);
        $this->assertDatabaseCount('store_offer_notification_recipients', 0);
    }

    public function test_failed_interior_image_replacement_preserves_existing_images(): void
    {
        $directory = public_path('images/stores/interior');
        \Illuminate\Support\Facades\File::ensureDirectoryExists($directory);
        $oldPath = 'images/stores/interior/test-'.\Illuminate\Support\Str::uuid().'.png';
        file_put_contents(public_path($oldPath), 'existing image');
        DB::table('store_interior_images')->insert(['store_id' => 101, 'image_path' => $oldPath]);
        $before = glob($directory.'/*');

        $service = new \App\Http\Services\StoresService();
        $replace = new \ReflectionMethod($service, 'replaceInteriorImages');
        $replace->setAccessible(true);
        try {
            try {
                $replace->invoke($service, 101, [
                    \Illuminate\Http\UploadedFile::fake()->image('new.png'),
                    null,
                ]);
                $this->fail('Expected an invalid upload to fail');
            } catch (\Error $exception) {
                $this->assertFileExists(public_path($oldPath));
                $this->assertDatabaseHas('store_interior_images', ['store_id' => 101, 'image_path' => $oldPath]);
                $this->assertDatabaseCount('store_interior_images', 1);
                $this->assertSame($before, glob($directory.'/*'));
            }

            $replace->invoke($service, 101, [\Illuminate\Http\UploadedFile::fake()->image('replacement.png')]);
            $this->assertFileDoesNotExist(public_path($oldPath));
            $this->assertDatabaseCount('store_interior_images', 1);
            $this->assertFileExists(public_path(DB::table('store_interior_images')->value('image_path')));
        } finally {
            foreach (array_diff(glob($directory.'/*'), $before) as $file) {
                @unlink($file);
            }
            @unlink(public_path($oldPath));
        }
    }

    public function test_gallery_preserves_owned_images_order_and_rejects_stale_or_foreign_edits(): void
    {
        $dir = public_path('images/stores/interior');
        \Illuminate\Support\Facades\File::ensureDirectoryExists($dir);
        $oldPath = 'images/stores/interior/test-'.\Illuminate\Support\Str::uuid().'.png';
        file_put_contents(public_path($oldPath), 'original');
        for ($id = 1; $id <= 6; $id++) {
            DB::table('store_interior_images')->insert([
                'id' => $id, 'store_id' => 101,
                'image_path' => $id === 6 ? $oldPath : 'retained-'.$id.'.png',
            ]);
        }
        DB::table('store_interior_images')->insert(['id' => 50, 'store_id' => 102, 'image_path' => 'other.png']);
        $payload = ['base_image_ids' => '[1,2,3,4,5,6]', 'manifest' => '[{"id":1},{"id":2},{"id":3},{"id":4},{"id":50}]'];
        try {
            $this->postJson('/api/store/gallery', $payload)->assertUnauthorized();
            $this->loginAs(201);
            $this->postJson('/api/store/gallery', $payload)->assertForbidden();
            $this->loginAs(101);
            $this->postJson('/api/store/gallery', $payload)->assertStatus(422);
            $this->assertDatabaseCount('store_interior_images', 7);
            $response = $this->post('/api/store/gallery', [
                'base_image_ids' => '[1,2,3,4,5,6]',
                'manifest' => '[{"id":3},{"id":1},{"upload_index":0},{"id":2},{"id":4},{"id":5}]',
                'new_images' => [\Illuminate\Http\UploadedFile::fake()->image('new.png')],
            ], ['Accept' => 'application/json'])->assertOk()->assertJsonPath('status', true);
            $new = $response->json('data.2');
            $this->assertSame([3, 1, $new['id'], 2, 4, 5], array_column($response->json('data'), 'id'));
            $this->assertDatabaseHas('store_interior_images', ['id' => 3, 'image_path' => 'retained-3.png']);
            $this->assertDatabaseHas('store_interior_images', ['id' => 50, 'store_id' => 102]);
            $this->assertDatabaseMissing('store_interior_images', ['id' => 6]);
            $this->assertFileDoesNotExist(public_path($oldPath));
            $this->assertFileExists(public_path($new['image_path']));
            $this->postJson('/api/store/gallery', [
                'base_image_ids' => '[1,2,3,4,5,6]',
                'manifest' => '[{"id":1},{"id":2},{"id":3},{"id":4},{"id":5}]',
            ])->assertStatus(409);
            $this->postJson('/api/store/me')->assertOk()->assertJsonPath('data.store.interior_images.0.id', 3);
        } finally {
            @unlink(public_path($oldPath));
            if (isset($new['image_path'])) @unlink(public_path($new['image_path']));
        }
    }

    public function test_logout_clears_only_matching_push_subscription(): void
    {
        DB::statement('ALTER TABLE users ADD COLUMN updated_at TEXT');
        DB::statement('CREATE TABLE user_device_tokens (id INTEGER PRIMARY KEY, user_id INTEGER, device_token TEXT, created_at TEXT, updated_at TEXT)');
        DB::table('users')->where('id', 201)->update(['one_signal_device_id' => 'current-device']);
        $this->loginAs(201);
        $this->postJson('/api/logout', ['one_signal_device_id' => 'different-device'])
            ->assertOk()->assertJsonPath('status', 'success');
        $this->assertDatabaseHas('users', ['id' => 201, 'one_signal_device_id' => 'current-device']);
        $this->loginAs(201);
        $this->postJson('/api/logout', ['one_signal_device_id' => 'current-device'])
            ->assertOk()->assertJsonPath('status', 'success');
        $this->assertDatabaseHas('users', ['id' => 201, 'one_signal_device_id' => null]);
    }

    public function test_store_category_assignment_is_additive_and_visible_in_customer_surfaces(): void
    {
        DB::table('categories')->insert([
            ['id' => 12, 'name_en' => 'Groceries', 'name_ar' => 'بقالة'],
            ['id' => 15, 'name_en' => 'Clothing', 'name_ar' => 'ملابس'],
            ['id' => 16, 'name_en' => 'Bakery', 'name_ar' => 'مخبوزات'],
        ]);
        $this->loginAs(101);
        foreach ([12, 15, 12] as $id) {
            $this->postJson('/api/category/store/add', ['category_id' => $id])
                ->assertOk()->assertJsonPath('status', true);
        }
        $this->assertDatabaseCount('store_category', 2);
        $this->getJson('/api/category/store/notAssigned')->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', 16);
        $this->postJson('/api/category/store/add', ['category_id' => [12, 15]])
            ->assertJsonPath('status', false);
        $this->postJson('/api/store/updateProfile', ['category_id' => 16])
            ->assertOk()->assertJsonPath('status', true);
        $this->assertDatabaseCount('store_category', 3);
        $this->postJson('/api/store/me')->assertOk()->assertJsonCount(3, 'data.store.categories');
        DB::table('store_follows')->insert(['store_id' => 101, 'client_id' => 201]);
        $this->loginAs(201);
        $this->getJson('/api/client/following')->assertOk()
            ->assertJsonCount(3, 'data.0.store.categories');
        foreach ([12, 15, 16] as $id) {
            $this->getJson('/api/store?category_id='.$id)->assertOk()
                ->assertJsonCount(1, 'data')->assertJsonPath('data.0.user_id', 101)
                ->assertJsonCount(3, 'data.0.categories');
        }
        $this->postJson('/api/category/store/add', ['category_id' => 12])->assertForbidden();
        $this->loginAs(102);
        $this->getJson('/api/category/store/notAssigned')->assertOk()->assertJsonCount(3, 'data');
        $this->assertDatabaseCount('store_category', 3);
    }

    public function test_store_category_update_replaces_only_own_assignments_and_updates_customer_filters(): void
    {
        DB::table('categories')->insert([
            ['id' => 12, 'name_en' => 'Groceries', 'name_ar' => 'Groceries'],
            ['id' => 15, 'name_en' => 'Clothing', 'name_ar' => 'Clothing'],
            ['id' => 16, 'name_en' => 'Bakery', 'name_ar' => 'Bakery'],
        ]);
        DB::table('store_category')->insert([
            ['store_id' => 101, 'category_id' => 12],
            ['store_id' => 101, 'category_id' => 15],
            ['store_id' => 102, 'category_id' => 12],
        ]);
        $this->loginAs(101);
        foreach ([[], ['category_ids' => null], ['category_ids' => '12'],
            ['category_ids' => [12, 999]], ['category_ids' => [12, 12]],
            ['category_ids' => ['bad']], ['category_ids' => ['invalid' => 12]]] as $invalid) {
            $this->postJson('/api/category/store/update', $invalid)->assertStatus(422)->assertJsonPath('status', false);
            $this->assertSame([12, 15], DB::table('store_category')->where('store_id', 101)->orderBy('category_id')->pluck('category_id')->all());
        }
        // Add 16, remove 12, retain 15. A caller cannot target a different store.
        foreach (range(1, 2) as $attempt) {
            $this->postJson('/api/category/store/update', ['category_ids' => [15, 16], 'store_id' => 102])
                ->assertOk()->assertJsonPath('status', true)->assertJsonCount(2, 'data')
                ->assertJsonPath('data.0.id', 15)->assertJsonPath('data.1.id', 16);
        }
        $this->assertDatabaseCount('store_category', 3);
        $this->assertDatabaseHas('store_category', ['store_id' => 102, 'category_id' => 12]);
        $this->assertDatabaseMissing('store_category', ['store_id' => 101, 'category_id' => 12]);
        $this->postJson('/api/store/me')->assertOk()->assertJsonCount(2, 'data.store.categories');
        $this->getJson('/api/category/store/notAssigned')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', 12);
        DB::table('store_follows')->insert(['store_id' => 101, 'client_id' => 201]);
        $this->loginAs(201);
        $this->getJson('/api/store?category_id=12')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.user_id', 102);
        $this->getJson('/api/store?category_id=16')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.user_id', 101);
        $this->getJson('/api/client/following')->assertOk()->assertJsonCount(2, 'data.0.store.categories');
        $this->postJson('/api/category/store/update', ['category_ids' => []])->assertForbidden();
        $this->loginAs(101);
        $this->postJson('/api/category/store/update', ['category_ids' => []])->assertOk()->assertJsonPath('status', true)->assertJsonCount(0, 'data');
        $this->assertDatabaseCount('store_category', 1);
        $this->assertDatabaseCount('categories', 3);
        $this->assertDatabaseHas('store_category', ['store_id' => 102, 'category_id' => 12]);
        // Existing single-category endpoints still work.
        $this->postJson('/api/category/store/add', ['category_id' => 12])->assertOk()->assertJsonPath('status', true);
        $this->deleteJson('/api/category/12/store')->assertOk()->assertJsonPath('status', true);
        $this->assertDatabaseCount('store_category', 1);
    }

    public function test_customer_store_lists_include_categories_and_filter_by_membership(): void
    {
        DB::table('categories')->insert([
            ['id' => 12, 'name_en' => 'Groceries', 'name_ar' => 'بقالة'],
            ['id' => 15, 'name_en' => 'Clothing', 'name_ar' => 'ملابس'],
            ['id' => 16, 'name_en' => 'Bakery', 'name_ar' => 'مخبوزات'],
        ]);
        DB::table('store_category')->insert([
            ['store_id' => 101, 'category_id' => 12],
            ['store_id' => 101, 'category_id' => 16],
            ['store_id' => 102, 'category_id' => 15],
        ]);
        $this->loginAs(201);
        foreach (['/api/store', '/api/store?lat=30&long=31'] as $url) {
            $stores = collect($this->getJson($url)->assertOk()->json('data'))->keyBy('user_id');
            $categories = collect($stores[101]['categories'])->keyBy('id');
            $this->assertSame('Groceries', $categories[12]['name_en']);
            $this->assertSame('بقالة', $categories[12]['name_ar']);
            $this->assertSame('Bakery', $categories[16]['name_en']);
            $this->assertSame(15, $stores[102]['categories'][0]['id']);
        }
        foreach (['/api/store?category_id=12', '/api/store?category_id=12&lat=30&long=31', '/api/store?category_id=12&search=Light'] as $url) {
            $this->getJson($url)->assertOk()->assertJsonCount(1, 'data')
                ->assertJsonPath('data.0.user_id', 101)->assertJsonCount(2, 'data.0.categories');
        }
        $this->getJson('/api/store?category_id=15')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.user_id', 102);
        $this->getJson('/api/store?category_id=999')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/store?category_id=12&search=Other')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/store?category_id=0')->assertJsonPath('status', false);
        DB::table('users')->where('id', 101)->update(['active' => 0]);
        $this->getJson('/api/store?category_id=12')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_guest_store_engagement_has_boolean_false_and_null_rating(): void
    {
        $this->seedReviews();
        DB::table('store_follows')->insert(['store_id' => 101, 'client_id' => 201]);
        foreach (['/api/store', '/api/store?lat=30&long=31', '/api/store?search=Light'] as $url) {
            $stores = $this->getJson($url)->assertOk()->json('data');
            foreach ($stores as $store) {
                $this->assertSame(false, $store['is_following']);
                $this->assertArrayHasKey('my_rating', $store);
                $this->assertNull($store['my_rating']);
            }
        }
    }

    public function test_engagement_is_scoped_to_current_client_and_preserved_with_location(): void
    {
        $this->seedReviews();
        DB::table('store_follows')->insert(['store_id' => 101, 'client_id' => 201]);
        $this->loginAs(201);
        foreach (['/api/store', '/api/store?lat=30&long=31'] as $url) {
            $stores = collect($this->getJson($url)->assertOk()->json('data'))->keyBy('user_id');
            $this->assertSame(true, $stores[101]['is_following']);
            $this->assertSame(5, $stores[101]['my_rating']);
            $this->assertSame(false, $stores[102]['is_following']);
            $this->assertSame(2, $stores[102]['my_rating']);
            $this->assertEquals(2, $stores[101]['reviews_count']);
        }
        $this->getJson('/api/client/following')->assertOk()
            ->assertJsonPath('data.0.store.is_following', true)
            ->assertJsonPath('data.0.store.my_rating', 5);
        $this->loginAs(202);
        $stores = collect($this->getJson('/api/store')->assertOk()->json('data'))->keyBy('user_id');
        $this->assertSame(false, $stores[101]['is_following']);
        $this->assertSame(3, $stores[101]['my_rating']);
        $this->assertNull($stores[102]['my_rating']);
        $this->loginAs(101);
        $this->getJson('/api/store?search=Light')->assertOk()
            ->assertJsonPath('data.0.is_following', false)
            ->assertJsonPath('data.0.my_rating', null);
    }

    public function test_engagement_reflects_follow_unfollow_and_updated_rating(): void
    {
        $this->loginAs(201);
        $this->postJson('/api/store/101/follow')->assertOk();
        $this->postJson('/api/client/store/101/review', ['rating' => 4])->assertOk();
        $this->getJson('/api/store?search=Light')->assertOk()
            ->assertJsonPath('data.0.is_following', true)->assertJsonPath('data.0.my_rating', 4);
        $this->deleteJson('/api/store/101/follow')->assertOk();
        $this->postJson('/api/client/store/101/review', ['rating' => 2])->assertOk();
        $this->getJson('/api/store?search=Light')->assertOk()
            ->assertJsonPath('data.0.is_following', false)->assertJsonPath('data.0.my_rating', 2);
    }

    public function test_last_active_offer_branch_cannot_be_deleted_and_message_is_localized(): void
    {
        $payload = $this->offerFixture();
        $this->loginAs(101);
        $offerId = $this->postJson('/api/store/offers', $payload)->assertOk()->json('data.id');

        foreach (['en' => 'This branch cannot be deleted because it is the last participating branch in an active offer. Please add another branch to the offer or delete the offer first.', 'ar' => 'لا يمكن حذف هذا الفرع لأنه آخر فرع مشارك في عرض سارٍ. يرجى إضافة فرع آخر إلى العرض أو حذف العرض أولاً.'] as $language => $message) {
            $this->deleteJson('/api/store/branches/1', [], ['Accept-Language' => $language])
                ->assertOk()->assertExactJson(['status' => false, 'data' => null, 'message' => $message]);
            $this->assertDatabaseHas('store_branches', ['id' => 1]);
            $this->assertDatabaseHas('store_offer_branches', ['store_offer_id' => $offerId, 'store_branch_id' => 1]);
        }
        $this->getJson('/api/store/offers')->assertOk()->assertJsonPath('data.0.branches.0.id', 1);
    }

    public function test_deleting_one_of_multiple_participating_branches_preserves_active_offer(): void
    {
        $payload = $this->offerFixture();
        $this->loginAs(101);
        DB::table('store_branches')->insert(['id' => 3, 'store_id' => 101]);
        $offerId = $this->postJson('/api/store/offers', array_replace($payload, ['branches' => [1, 3]]))->assertOk()->json('data.id');

        $this->deleteJson('/api/store/branches/1')->assertOk()->assertJsonPath('status', true);
        $this->assertDatabaseMissing('store_branches', ['id' => 1]);
        $this->assertDatabaseMissing('store_offer_branches', ['store_offer_id' => $offerId, 'store_branch_id' => 1]);
        $this->assertDatabaseHas('store_offer_branches', ['store_offer_id' => $offerId, 'store_branch_id' => 3]);
        $this->getJson('/api/client/offers')->assertOk()->assertJsonCount(1, 'data');
        $this->deleteJson('/api/store/branches/3')->assertOk()->assertJsonPath('status', false);
    }

    public function test_expired_offer_does_not_block_branch_deletion(): void
    {
        $payload = $this->offerFixture();
        $this->loginAs(101);
        $offerId = $this->postJson('/api/store/offers', array_replace($payload, [
            'starts_at' => now()->subDays(3)->toDateTimeString(),
            'ends_at' => now()->subDay()->toDateTimeString(),
        ]))->assertOk()->json('data.id');
        $this->deleteJson('/api/store/branches/1')->assertOk()->assertJsonPath('status', true);
        $this->assertDatabaseMissing('store_branches', ['id' => 1]);
        $this->assertDatabaseHas('store_offers', ['id' => $offerId]);
    }

    public function test_any_active_offer_with_only_that_branch_blocks_deletion(): void
    {
        $payload = $this->offerFixture();
        $this->loginAs(101);
        DB::table('store_branches')->insert(['id' => 3, 'store_id' => 101]);
        $this->postJson('/api/store/offers', array_replace($payload, ['branches' => [1, 3]]))->assertOk();
        $this->postJson('/api/store/offers', $payload)->assertOk();
        $this->deleteJson('/api/store/branches/1')->assertOk()->assertJsonPath('status', false);
        $this->assertDatabaseHas('store_branches', ['id' => 1]);
    }

    public function test_last_scheduled_offer_branch_cannot_be_deleted_and_message_is_localized(): void
    {
        $payload = $this->offerFixture();
        $this->loginAs(101);
        $offerId = $this->postJson('/api/store/offers', array_replace($payload, [
            'starts_at' => now()->addDay()->toDateTimeString(),
            'ends_at' => now()->addDays(3)->toDateTimeString(),
        ]))->assertOk()->json('data.id');

        foreach (['en' => 'This branch cannot be deleted because it is the last participating branch in a scheduled offer. Please add another branch to the offer or delete the offer first.', 'ar' => 'لا يمكن حذف هذا الفرع لأنه آخر فرع مشارك في عرض مجدول. يرجى إضافة فرع آخر إلى العرض أو حذف العرض أولاً.'] as $language => $message) {
            $this->deleteJson('/api/store/branches/1', [], ['Accept-Language' => $language])
                ->assertOk()->assertExactJson(['status' => false, 'data' => null, 'message' => $message]);
            $this->assertDatabaseHas('store_branches', ['id' => 1]);
            $this->assertDatabaseHas('store_offer_branches', ['store_offer_id' => $offerId, 'store_branch_id' => 1]);
        }
        $this->getJson('/api/client/offers')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_deleting_one_of_multiple_branches_in_scheduled_offer_is_allowed(): void
    {
        $payload = $this->offerFixture();
        $this->loginAs(101);
        DB::table('store_branches')->insert(['id' => 3, 'store_id' => 101]);
        $offerId = $this->postJson('/api/store/offers', array_replace($payload, [
            'branches' => [1, 3],
            'starts_at' => now()->addDay()->toDateTimeString(),
            'ends_at' => now()->addDays(3)->toDateTimeString(),
        ]))->assertOk()->json('data.id');

        $this->deleteJson('/api/store/branches/1')->assertOk()->assertJsonPath('status', true);
        $this->assertDatabaseMissing('store_branches', ['id' => 1]);
        $this->assertDatabaseMissing('store_offer_branches', ['store_offer_id' => $offerId, 'store_branch_id' => 1]);
        $this->assertDatabaseHas('store_offer_branches', ['store_offer_id' => $offerId, 'store_branch_id' => 3]);
        $this->deleteJson('/api/store/branches/3')->assertOk()->assertJsonPath('status', false);
    }

    public function test_client_location_update_changes_only_own_location(): void
    {
        $this->loginAs(201);
        DB::table('clients')->where('user_id', 201)->update(['lat' => 30, 'long' => 31, 'address' => 'Old address']);
        $other = DB::table('clients')->where('user_id', 202)->first();
        $user = DB::table('users')->where('id', 201)->first();

        $this->postJson('/api/client/updateLocation', [
            'lat' => 30.0444, 'long' => 31.2357,
            'user_id' => 202, 'name' => 'Not allowed', 'phone' => 'Not allowed', 'password' => 'Not allowed',
        ])->assertOk()->assertExactJson(['status' => true, 'data' => null, 'message' => 'Updated successfully']);

        $this->assertDatabaseHas('clients', ['user_id' => 201, 'lat' => 30.0444, 'long' => 31.2357, 'name' => 'First client', 'phone' => 'private', 'address' => 'Old address']);
        $this->assertEquals($other, DB::table('clients')->where('user_id', 202)->first());
        $this->assertEquals($user, DB::table('users')->where('id', 201)->first());

        $this->postJson('/api/client/updateLocation', [
            'lat' => 0, 'long' => 0, 'address' => 'New address',
        ], ['Accept-Language' => 'ar'])->assertOk()->assertExactJson(['status' => true, 'data' => null, 'message' => 'تم التعديل بنجاح']);
        $this->assertDatabaseHas('clients', ['user_id' => 201, 'lat' => 0, 'long' => 0, 'address' => 'New address']);
    }

    public function test_client_location_requires_both_valid_coordinates(): void
    {
        $this->loginAs(201);
        $before = DB::table('clients')->where('user_id', 201)->first();
        foreach ([[], ['lat' => 30], ['long' => 31], ['lat' => 91, 'long' => 31], ['lat' => 30, 'long' => -181], ['lat' => 'invalid', 'long' => 31], ['lat' => 30, 'long' => 31, 'address' => str_repeat('a', 256)]] as $payload) {
            $this->postJson('/api/client/updateLocation', $payload)->assertOk()
                ->assertJsonPath('status', false)->assertJsonPath('data', null)->assertJsonStructure(['status', 'data', 'message']);
            $this->assertEquals($before, DB::table('clients')->where('user_id', 201)->first());
        }
    }

    public function test_only_authenticated_active_clients_can_update_location(): void
    {
        $before = DB::table('clients')->orderBy('user_id')->get();
        $this->postJson('/api/client/updateLocation', ['lat' => 30, 'long' => 31])->assertUnauthorized();
        $this->loginAs(101);
        $this->postJson('/api/client/updateLocation', ['lat' => 30, 'long' => 31])->assertForbidden();
        $this->assertEquals($before, DB::table('clients')->orderBy('user_id')->get());
    }

    public function test_legacy_flutter_location_route_preserves_client_scope_and_validation(): void
    {
        $payload = ['lat' => 30, 'long' => 31, 'user_id' => 202];
        $other = DB::table('clients')->where('user_id', 202)->first();
        $this->postJson('/api/store/updateLocation', $payload)->assertUnauthorized();
        $this->loginAs(101);
        $this->postJson('/api/store/updateLocation', $payload)->assertForbidden();
        $this->loginAs(201);
        $this->postJson('/api/store/updateLocation', ['lat' => 91, 'long' => 31])
            ->assertOk()->assertJsonPath('status', false);
        $this->postJson('/api/store/updateLocation', $payload)
            ->assertOk()->assertJsonPath('status', true)->assertJsonPath('data', null);
        $this->assertDatabaseHas('clients', ['user_id' => 201, 'lat' => 30, 'long' => 31]);
        $this->assertEquals($other, DB::table('clients')->where('user_id', 202)->first());
    }

    public function test_flutter_onesignal_alias_has_same_middleware_and_action_as_original(): void
    {
        $routes = app('router')->getRoutes();
        $original = $routes->match(\Illuminate\Http\Request::create('/api/oneSignalDeviceId', 'POST'));
        $alias = $routes->match(\Illuminate\Http\Request::create('/api/user/update-onesignal-device-id', 'POST'));
        $this->assertSame($original->getActionName(), $alias->getActionName());
        $this->assertSame($original->gatherMiddleware(), $alias->gatherMiddleware());
        $this->postJson('/api/user/update-onesignal-device-id', ['one_signal_device_id' => 'test-device'])
            ->assertUnauthorized();
        $this->loginAs(201);
        $this->postJson('/api/user/update-onesignal-device-id', [])
            ->assertOk()->assertJsonPath('status', false);
    }

    public function test_customer_stores_embed_only_their_active_offers_with_branches(): void
    {
        $data = $this->offerFixture();
        $this->loginAs(101);
        $active = $this->postJson('/api/store/offers', $data)->assertOk()->json('data.id');
        $this->postJson('/api/store/offers', array_replace($data, [
            'starts_at' => now()->addDays(2)->toDateTimeString(),
            'ends_at' => now()->addDays(3)->toDateTimeString(),
        ]))->assertOk();
        $this->postJson('/api/store/offers', array_replace($data, [
            'starts_at' => now()->subDays(3)->toDateTimeString(),
            'ends_at' => now()->subDays(2)->toDateTimeString(),
        ]))->assertOk();
        DB::table('store_follows')->insert(['store_id' => 101, 'client_id' => 201]);
        $this->loginAs(201);
        $stores = collect($this->getJson('/api/store')->assertOk()->json('data'))->keyBy('user_id');
        $this->assertCount(1, $stores[101]['offers']);
        $this->assertSame($active, $stores[101]['offers'][0]['id']);
        $this->assertSame([], $stores[102]['offers']);
        $this->getJson('/api/store?store_id=101')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.user_id', 101)
            ->assertJsonCount(1, 'data.0.offers')
            ->assertJsonPath('data.0.offers.0.status', 'active')
            ->assertJsonPath('data.0.offers.0.category.id', 1)
            ->assertJsonPath('data.0.offers.0.branches.0.id', 1)
            ->assertJsonPath('data.0.offers.0.store.user_id', 101);
        $this->getJson('/api/client/following')->assertOk()
            ->assertJsonPath('data.0.store.offers.0.id', $active);
        $this->getJson('/api/store?store_id=999999')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/store?store_id=0')->assertJsonPath('status', false);
        DB::table('users')->where('id', 101)->update(['active' => 0]);
        $this->getJson('/api/store?store_id=101')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/client/following')->assertOk()->assertJsonCount(0, 'data.0.store.offers');
    }

    public function test_offer_branches_are_optional_and_can_be_cleared_explicitly(): void
    {
        $data = $this->offerFixture();
        DB::table('store_branches')->where('store_id', 101)->delete();
        $this->loginAs(101);
        unset($data['branches']);
        $id = $this->postJson('/api/store/offers', $data)->assertOk()
            ->assertJsonPath('status', true)->assertJsonCount(0, 'data.branches')->json('data.id');
        foreach ([[], '[]'] as $empty) {
            $this->postJson('/api/store/offers', array_merge($data, ['branches' => $empty]))
                ->assertOk()->assertJsonPath('status', true)->assertJsonCount(0, 'data.branches');
        }
        $this->assertDatabaseCount('store_offer_branches', 0);
        $this->postJson('/api/store/offers', array_merge($data, ['branches' => [2]]))->assertForbidden();
        $this->postJson('/api/store/offers', array_merge($data, ['branches' => 'invalid']))
            ->assertJsonPath('status', false);
        DB::table('store_branches')->insert(['id' => 1, 'store_id' => 101]);
        $this->postJson('/api/store/offers/'.$id, ['branches' => [1]])->assertOk()
            ->assertJsonPath('data.branches.0.id', 1);
        $this->postJson('/api/store/offers/'.$id, ['name_en' => 'Updated'])->assertOk()
            ->assertJsonPath('data.branches.0.id', 1);
        $this->postJson('/api/store/offers/'.$id, ['branches' => [2]])->assertForbidden();
        $this->post('/api/store/offers/'.$id, ['branches' => '[]'])->assertOk()
            ->assertJsonPath('status', true)->assertJsonCount(0, 'data.branches');
        $this->postJson('/api/store/offers/'.$id, ['branches' => [1]])->assertOk();
        $this->postJson('/api/store/offers/'.$id, ['branches' => []])->assertOk()
            ->assertJsonPath('status', true)->assertJsonCount(0, 'data.branches');
        $this->assertDatabaseCount('store_offer_branches', 0);
        $this->loginAs(201);
        $this->getJson('/api/client/offers?store_id=101&lat=30&long=31')->assertOk()
            ->assertJsonCount(3, 'data')->assertJsonCount(0, 'data.0.branches')
            ->assertJsonPath('data.0.nearest_branch', null)->assertJsonPath('data.0.distance', null);
        $this->getJson('/api/client/offers/'.$id)->assertOk()->assertJsonCount(0, 'data.participating_branches');
        $this->getJson('/api/store?store_id=101')->assertOk()->assertJsonCount(3, 'data.0.offers');
        $this->getJson('/api/client/offers?store_id=101&branch_id=1')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_offer_filters_distance_and_status(): void
    {
        $data = $this->offerFixture();
        DB::table('store_branches')->where('id', 1)->update(['lat' => 30, 'long' => 31]);
        DB::table('store_branches')->insert(['id' => 3, 'store_id' => 101, 'lat' => 30.1, 'long' => 31]);
        $this->loginAs(101);
        $first = $this->postJson('/api/store/offers', $data)->assertOk()->assertJsonPath('data.status', 'active')->json('data.id');
        $second = $this->postJson('/api/store/offers', array_replace($data, ['name_en' => 'Coffee', 'branches' => [3]]))->assertOk()->json('data.id');
        $this->postJson('/api/store/offers', array_replace($data, [
            'starts_at' => now()->addDays(2)->toDateTimeString(), 'ends_at' => now()->addDays(3)->toDateTimeString(),
        ]))->assertOk()->assertJsonPath('data.status', 'scheduled');
        $this->postJson('/api/store/offers', array_replace($data, [
            'starts_at' => now()->subDays(3)->toDateTimeString(), 'ends_at' => now()->subDays(2)->toDateTimeString(),
        ]))->assertOk()->assertJsonPath('data.status', 'expired');
        $this->getJson('/api/store/offers')->assertOk()->assertJsonCount(4, 'data');
        $this->getJson('/api/client/offers?store_id=102')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/client/offers?store_id=101&branch_id=3&search=Coffee&category_id=1')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $second);
        $result = $this->getJson('/api/client/offers?lat=30&long=31')->assertOk()->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.id', $first)->assertJsonPath('data.0.nearest_branch.id', 1)
            ->assertJsonPath('data.0.status', 'active')->json('data');
        $this->assertEquals(0, $result[0]['distance']);
        $this->assertGreaterThan(11, $result[1]['distance']);
        $this->getJson('/api/client/offers?lat=30')->assertStatus(422);
        $this->getJson('/api/client/offers?lat=91&long=31')->assertStatus(422);
        $this->loginAs(201);
        $this->getJson('/api/client/offers/'.$first)->assertOk()->assertJsonPath('data.status', 'active');
    }

    public function test_following_includes_store_details_and_working_hours(): void
    {
        DB::table('store_follows')->insert(['store_id' => 101, 'client_id' => 201]);
        DB::table('store_branches')->insert(['id' => 1, 'store_id' => 101]);
        DB::table('store_interior_images')->insert(['id' => 1, 'store_id' => 101, 'image_path' => 'test.jpg']);
        DB::table('week_days')->insert(['id' => 1, 'name_en' => 'Sunday', 'name_ar' => 'Sunday']);
        $this->loginAs(201);
        $this->getJson('/api/client/following')->assertOk()
            ->assertJsonPath('data.0.store.branches.0.id', 1)
            ->assertJsonPath('data.0.store.interior_images.0.id', 1)
            ->assertJsonPath('data.0.store.working_hours.0.id', 1)
            ->assertJsonPath('data.0.store.is_following', true);
    }

    public function test_statistics_period_scopes_events_and_zero_fills_daily_views(): void
    {
        $this->loginAs(101);
        $recent = now()->subDay()->toDateTimeString();
        $old = now()->subDays(8)->toDateTimeString();
        DB::table('store_activity_events')->insert([
            ['store_id' => 101, 'event' => 'view', 'created_at' => $recent],
            ['store_id' => 101, 'event' => 'view', 'created_at' => $old],
            ['store_id' => 102, 'event' => 'view', 'created_at' => $recent],
        ]);
        DB::table('store_follows')->insert(['store_id' => 101, 'client_id' => 201, 'created_at' => $recent]);
        $this->getJson('/api/store/statistics?days=7')->assertOk()
            ->assertJsonPath('data.store_view_count', 1)
            ->assertJsonPath('data.new_follower_count', 1)
            ->assertJsonPath('data.previous_store_view_count', 1)
            ->assertJsonPath('data.period.days', 7)
            ->assertJsonCount(7, 'data.daily_views')
            ->assertJsonPath('data.daily_views.5.view_count', 1)
            ->assertJsonPath('data.daily_views.0.view_count', 0);
        $this->getJson('/api/store/statistics?days=30')->assertOk()->assertJsonPath('data.store_view_count', 2);
        $this->getJson('/api/store/statistics?days=90')->assertOk()->assertJsonCount(90, 'data.daily_views');
        $this->getJson('/api/store/statistics?days=8')->assertStatus(422);
    }

    public function test_completed_profiles_accept_partial_edits_and_incomplete_profiles_require_full_data(): void
    {
        DB::statement('ALTER TABLE users ADD COLUMN is_social INTEGER DEFAULT 0');
        DB::statement('ALTER TABLE users ADD COLUMN updated_at TEXT');
        DB::statement('ALTER TABLE stores ADD COLUMN updated_at TEXT');
        $this->loginAs(201);
        $this->postJson('/api/client/updateProfile', ['name' => 'Updated client'])
            ->assertOk()->assertJsonPath('status', true);
        $this->assertDatabaseHas('clients', ['user_id' => 201, 'name' => 'Updated client', 'phone' => 'private']);
        $this->postJson('/api/client/updateProfile', ['lat' => 91])
            ->assertOk()->assertJsonPath('status', false);
        $this->loginAs(101);
        $this->postJson('/api/store/updateProfile', ['name_en' => 'Updated store'])
            ->assertOk()->assertJsonPath('status', true);
        $this->assertDatabaseHas('stores', ['user_id' => 101, 'name_en' => 'Updated store', 'name_ar' => 'متجر النور']);
        DB::table('users')->where('id', 202)->update(['is_profile_completed' => 0]);
        $this->loginAs(202);
        $this->postJson('/api/client/updateProfile', ['name' => 'Incomplete'])
            ->assertOk()->assertJsonPath('status', false);
        $this->assertDatabaseHas('users', ['id' => 202, 'is_profile_completed' => 0]);
    }

    public function test_pieces_offers_support_buy_and_free_quantities_and_legacy_values(): void
    {
        $payload = $this->offerFixture();
        $this->loginAs(101);
        $pieces = array_replace($payload, ['offer_type' => 'items', 'buy_quantity' => 1, 'free_quantity' => 2]);
        unset($pieces['display_value']);
        $created = $this->postJson('/api/store/offers', $pieces)->assertOk()
            ->assertJsonPath('data.offer_type', 'pieces')
            ->assertJsonPath('data.buy_quantity', 1)->assertJsonPath('data.free_quantity', 2);
        $id = $created->json('data.id');
        $this->assertDatabaseHas('store_offers', ['id' => $id, 'buy_quantity' => 1, 'free_quantity' => 2, 'display_value' => 2]);
        $this->postJson('/api/store/offers/'.$id, ['buy_quantity' => 3])
            ->assertOk()->assertJsonPath('data.buy_quantity', 3)->assertJsonPath('data.free_quantity', 2);
        $this->postJson('/api/store/offers/'.$id, ['free_quantity' => 4])
            ->assertOk()->assertJsonPath('data.free_quantity', 4);
        $this->postJson('/api/store/offers/'.$id, ['display_value' => 5])
            ->assertOk()->assertJsonPath('data.free_quantity', 5);
        $this->postJson('/api/store/offers/'.$id, ['free_quantity' => 2, 'display_value' => 3])->assertStatus(422);
        $this->getJson('/api/store/offers')->assertOk()->assertJsonPath('data.0.buy_quantity', 3);
        $this->getJson('/api/client/offers')->assertOk()->assertJsonPath('data.0.free_quantity', 5);
        $legacy = $this->postJson('/api/store/offers', array_replace($payload, ['offer_type' => 'pieces', 'display_value' => 2]))
            ->assertOk()->assertJsonPath('data.buy_quantity', null)->assertJsonPath('data.free_quantity', null)->json('data.id');
        $this->postJson('/api/store/offers/'.$legacy, ['buy_quantity' => 1])->assertStatus(422);
        $this->postJson('/api/store/offers/'.$legacy, ['buy_quantity' => 1, 'free_quantity' => 3])->assertOk()
            ->assertJsonPath('data.free_quantity', 3);
        $this->loginAs(201);
        $this->getJson('/api/client/offers/'.$id)->assertOk()->assertJsonPath('data.buy_quantity', 3)->assertJsonPath('data.free_quantity', 5);
        $this->loginAs(101);
        $this->postJson('/api/store/offers/'.$id, ['offer_type' => 'percentage', 'display_value' => 20])
            ->assertOk()->assertJsonPath('data.buy_quantity', null)->assertJsonPath('data.free_quantity', null);
    }

    public function test_offer_quantities_reject_invalid_or_incompatible_values(): void
    {
        $payload = $this->offerFixture();
        $this->loginAs(101);
        $base = array_replace($payload, ['offer_type' => 'pieces', 'display_value' => 2]);
        $this->postJson('/api/store/offers', array_replace($base, ['buy_quantity' => 1]))->assertStatus(422);
        $this->postJson('/api/store/offers', array_replace($base, ['free_quantity' => 2]))->assertStatus(422);
        foreach ([0, -1, 1.5] as $bad) {
            $this->postJson('/api/store/offers', array_replace($base, ['buy_quantity' => $bad, 'free_quantity' => 2]))
                ->assertOk()->assertJsonPath('status', false);
        }
        $this->postJson('/api/store/offers', array_replace($payload, ['buy_quantity' => 1, 'free_quantity' => 2]))->assertStatus(422);
        $this->assertDatabaseCount('store_offers', 0);
    }

    public function test_profile_updates_ignore_email_and_keep_existing_login_identity(): void
    {
        DB::statement('ALTER TABLE users ADD COLUMN is_social INTEGER DEFAULT 0');
        DB::statement('ALTER TABLE users ADD COLUMN email TEXT');
        DB::statement('ALTER TABLE users ADD COLUMN updated_at TEXT');
        DB::statement('ALTER TABLE stores ADD COLUMN updated_at TEXT');
        DB::table('users')->where('id', 201)->update(['email' => 'client@example.test']);
        DB::table('users')->where('id', 101)->update(['email' => 'store@example.test']);

        $this->loginAs(201);
        $this->postJson('/api/client/updateProfile', [
            'name' => 'Updated client', 'email' => 'not-an-email',
        ])->assertOk()->assertJsonPath('status', true);
        $this->assertDatabaseHas('clients', ['user_id' => 201, 'name' => 'Updated client']);
        $this->assertDatabaseHas('users', ['id' => 201, 'email' => 'client@example.test']);
        $this->postJson('/api/client/me')->assertOk()
            ->assertJsonPath('data.email', 'client@example.test');

        $this->loginAs(101);
        $this->postJson('/api/store/updateProfile', [
            'name_en' => 'Updated store', 'email' => 'not-an-email',
        ])->assertOk()->assertJsonPath('status', true);
        $this->assertDatabaseHas('stores', ['user_id' => 101, 'name_en' => 'Updated store']);
        $this->assertDatabaseHas('users', ['id' => 101, 'email' => 'store@example.test']);
        $this->postJson('/api/store/me')->assertOk()
            ->assertJsonPath('data.email', 'store@example.test');
    }

    public function test_flutter_profile_read_after_update_returns_nested_models(): void
    {
        DB::statement('ALTER TABLE users ADD COLUMN is_social INTEGER DEFAULT 0');
        DB::statement('ALTER TABLE users ADD COLUMN email TEXT');
        DB::statement('ALTER TABLE users ADD COLUMN updated_at TEXT');
        DB::table('users')->where('id', 201)->update(['email' => 'client@example.test']);
        $this->loginAs(201);
        $this->postJson('/api/client/updateProfile', ['name' => 'Updated', 'phone' => '123'])
            ->assertOk()->assertExactJson(['status' => true, 'data' => null, 'message' => 'Updated successfully']);
        $this->postJson('/api/client/me')->assertOk()->assertJsonPath('status', true)
            ->assertJsonPath('data.id', 201)->assertJsonPath('data.email', 'client@example.test')
            ->assertJsonPath('data.role', 'client')->assertJsonPath('data.client.name', 'Updated')
            ->assertJsonPath('data.client.phone', '123');
        $this->loginAs(101);
        $this->postJson('/api/store/me')->assertOk()->assertJsonPath('data.id', 101)
            ->assertJsonPath('data.role', 'store')->assertJsonPath('data.store.user_id', 101)
            ->assertJsonStructure(['data' => ['store' => ['branches', 'interior_images']]]);
    }

    public function test_notification_operations_are_scoped_and_read_is_idempotent(): void
    {
        DB::table('notifications')->insert([
            ['id' => 1, 'user_id' => 201, 'title_en' => 'First'],
            ['id' => 2, 'user_id' => 202, 'title_en' => 'Private'],
        ]);
        $this->loginAs(201);
        $this->getJson('/api/notification')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', 1);
        $this->getJson('/api/notification/unread-count')->assertOk()->assertJsonPath('data.count', 1);
        $this->postJson('/api/notification/2/read')->assertForbidden();
        $this->deleteJson('/api/notification/2')->assertJsonPath('status', false);
        $this->postJson('/api/notification/1/read')->assertOk()->assertJsonPath('status', true);
        $readAt = DB::table('notifications')->where('id', 1)->value('read_at');
        $this->assertNotNull($readAt);
        $this->postJson('/api/notification/1/read')->assertOk();
        $this->assertSame($readAt, DB::table('notifications')->where('id', 1)->value('read_at'));
        $this->getJson('/api/notification/unread-count')->assertOk()->assertJsonPath('data.count', 0);
        $this->assertDatabaseHas('notifications', ['id' => 2, 'read_at' => null]);
    }

    public function test_new_store_ad_is_visible_to_customer_and_disabled_ads_remain_hidden(): void
    {
        DB::statement('CREATE TABLE stores_ads (id INTEGER PRIMARY KEY, store_id INTEGER, image TEXT, description_ar TEXT, description_en TEXT, active INTEGER DEFAULT 0, created_at TEXT, updated_at TEXT, deleted_at TEXT)');
        $original = public_path();
        $root = sys_get_temp_dir().'/store-ad-test-'.bin2hex(random_bytes(8));
        $this->app->instance('path.public', $root);
        try {
            $this->loginAs(101);
            $id = $this->post('/api/stores_ads', [
                'description_en' => 'New ad',
                'description_ar' => 'إعلان',
                'image' => \Illuminate\Http\UploadedFile::fake()->image('ad.png', 120, 60),
            ], ['Accept' => 'application/json'])->assertOk()->assertJsonPath('status', true)->json('data.id');
            $this->assertDatabaseHas('stores_ads', ['id' => $id, 'store_id' => 101, 'active' => 1]);
            $this->getJson('/api/stores_ads')->assertOk()->assertJsonCount(1, 'data');
            DB::table('stores_ads')->insert(['id' => 99, 'store_id' => 102, 'active' => 0]);
            $this->loginAs(201);
            $this->getJson('/api/stores_ads')->assertOk()->assertJsonCount(1, 'data')
                ->assertJsonPath('data.0.id', $id)->assertJsonPath('data.0.store.user_id', 101);
            DB::table('users')->where('id', 101)->update(['active' => 0]);
            $this->getJson('/api/stores_ads')->assertOk()->assertJsonCount(0, 'data');
            DB::table('users')->where('id', 101)->update(['active' => 1]);
            DB::table('stores_ads')->where('id', $id)->update(['active' => 0]);
            $this->getJson('/api/stores_ads')->assertOk()->assertJsonCount(0, 'data');
            DB::table('stores_ads')->where('id', $id)->update(['active' => 1, 'deleted_at' => now()]);
            $this->getJson('/api/stores_ads')->assertOk()->assertJsonCount(0, 'data');
        } finally {
            $this->app->instance('path.public', $original);
            \Illuminate\Support\Facades\File::deleteDirectory($root);
        }
    }

    public function test_store_ad_update_cannot_modify_another_stores_ad(): void
    {
        DB::statement('CREATE TABLE stores_ads (id INTEGER PRIMARY KEY, store_id INTEGER, image TEXT, description_ar TEXT, description_en TEXT, active INTEGER, created_at TEXT, updated_at TEXT, deleted_at TEXT)');
        DB::table('stores_ads')->insert(['id' => 1, 'store_id' => 102, 'description_en' => 'Original', 'active' => 1]);
        $this->loginAs(101);
        $this->postJson('/api/stores_ads/update', ['id' => 1, 'description_en' => 'Unauthorized'])->assertForbidden();
        $this->assertDatabaseHas('stores_ads', ['id' => 1, 'description_en' => 'Original']);
        $this->loginAs(102);
        $this->postJson('/api/stores_ads/update', ['id' => 1, 'description_en' => 'Updated'])
            ->assertOk()->assertJsonPath('status', true);
        $this->assertDatabaseHas('stores_ads', ['id' => 1, 'description_en' => 'Updated']);
    }

    public function test_guest_cannot_delete_account_without_authentication(): void
    {
        $this->deleteJson('/api/deleteMyAccount')->assertUnauthorized();
        $this->assertDatabaseCount('users', 4);
    }

    public function test_real_jwt_client_token_authenticates_and_cannot_access_owner_endpoints(): void
    {
        config(['auth.guards.authenticate.driver' => 'jwt', 'auth.guards.authenticate-clients.driver' => 'jwt']);
        Auth::forgetGuards();
        $token = Auth::guard('authenticate')->login(User::findOrFail(201));
        Auth::forgetGuards();
        $this->withToken($token)->postJson('/api/client/me')->assertOk()
            ->assertJsonPath('data.id', 201)->assertJsonPath('data.role', 'client');
        Auth::forgetGuards();
        $this->withToken($token)->getJson('/api/store/offers')->assertForbidden();
    }
}
