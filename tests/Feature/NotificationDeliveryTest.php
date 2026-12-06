<?php

namespace Tests\Feature;

use App\Http\Traits\NotificationTrait;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class NotificationDeliveryTest extends TestCase
{
    public function test_both_apps_use_cached_configuration_and_target_subscriptions(): void
    {
        config(['notification_delivery.client' => ['app_id' => 'client-app', 'token' => 'client-key'],
            'notification_delivery.store' => ['app_id' => 'store-app', 'token' => 'store-key']]);
        Http::fake(['https://api.onesignal.com/notifications' => Http::response(['id' => 'synthetic-message'])]);
        $sender = new class { use NotificationTrait; };
        $payload = ['title_ar' => 'عنوان', 'title_en' => 'Title', 'body_ar' => 'نص', 'body_en' => 'Body'];
        foreach (['client', 'store'] as $role) {
            $sender->sendNotification($payload, ['synthetic-subscription'], $role);
            Http::assertSent(fn ($request) => $request->hasHeader('Authorization', 'Key '.$role.'-key')
                && $request['app_id'] === $role.'-app'
                && $request['include_subscription_ids'] === ['synthetic-subscription']
                && !isset($request['included_segments']));
        }
        Http::assertSentCount(2);
    }

    public function test_missing_credentials_do_not_send(): void
    {
        config(['notification_delivery.client' => ['app_id' => null, 'token' => null]]);
        Http::fake();
        $sender = new class { use NotificationTrait; };
        try {
            $sender->sendNotification([], ['synthetic-subscription'], 'client');
            $this->fail('Expected missing credentials');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('credentials are missing', $e->getMessage());
        }
        Http::assertNothingSent();
    }
}
