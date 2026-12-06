<?php

namespace Tests\Feature;

use Illuminate\Http\Request;
use Tests\TestCase;

/**
 * Routes extracted from the supplied storelink-Phase_2 Flutter data sources,
 * plus agreed canonical endpoints for currently unintegrated features.
 * This checks Laravel dispatch contracts, not execution of the Dart client.
 */
class FlutterApiContractTest extends TestCase
{
    /** @dataProvider mobileContracts */
    public function test_mobile_endpoint_resolves_to_existing_public_controller_action(string $method, string $path, string $action): void
    {
        $route = app('router')->getRoutes()->match(Request::create('/api/'.$path, $method));
        $expected = 'App\\Http\\Controllers\\'.$action;
        $this->assertSame($expected, $route->getActionName());
        [$controller, $handler] = explode('@', $expected);
        $this->assertTrue(class_exists($controller));
        $this->assertTrue(method_exists($controller, $handler));
        $this->assertTrue((new \ReflectionMethod($controller, $handler))->isPublic());
    }

    public static function mobileContracts(): array
    {
        return [
            'POST client/login' => ['POST', 'client/login', 'ClientsController@login'],
            'POST client/register' => ['POST', 'client/register', 'ClientsController@register'],
            'POST client/social_login' => ['POST', 'client/social_login', 'ClientsController@socialLogin'],
            'POST store/login' => ['POST', 'store/login', 'StoresController@login'],
            'POST store/register' => ['POST', 'store/register', 'StoresController@register'],
            'POST store/social_login' => ['POST', 'store/social_login', 'StoresController@socialLogin'],
            'POST forgetPassword' => ['POST', 'forgetPassword', 'AuthController@forgetPassword'],
            'POST password/recovery/request' => ['POST', 'password/recovery/request', 'PasswordRecoveryController@requestCode'],
            'POST password/recovery/verify' => ['POST', 'password/recovery/verify', 'PasswordRecoveryController@verifyCode'],
            'POST password/recovery/reset' => ['POST', 'password/recovery/reset', 'PasswordRecoveryController@reset'],
            'POST verifyOTP' => ['POST', 'verifyOTP', 'AuthController@verifyOTP'],
            'POST resetPassword' => ['POST', 'resetPassword', 'AuthController@resetPassword'],
            'DELETE deleteMyAccount' => ['DELETE', 'deleteMyAccount', 'AuthController@deleteMyAccountAuthenticated'],
            'POST client/me' => ['POST', 'client/me', 'ClientsController@me'],
            'POST store/me' => ['POST', 'store/me', 'StoresController@me'],
            'POST client/updateProfile' => ['POST', 'client/updateProfile', 'ClientsController@updateProfile'],
            'POST store/updateProfile' => ['POST', 'store/updateProfile', 'StoresController@updateProfile'],
            'POST store/updateLocation' => ['POST', 'store/updateLocation', 'ClientsController@updateLocation'],
            'POST client/updateLocation' => ['POST', 'client/updateLocation', 'ClientsController@updateLocation'],
            'POST user/update-onesignal-device-id' => ['POST', 'user/update-onesignal-device-id', 'AuthController@oneSignalDeviceIdStore'],
            'POST oneSignalDeviceId' => ['POST', 'oneSignalDeviceId', 'AuthController@oneSignalDeviceIdStore'],
            'GET category' => ['GET', 'category', 'CategoriesController@get'],
            'POST category/store/update' => ['POST', 'category/store/update', 'CategoriesController@updateMyStoreCategories'],
            'GET store' => ['GET', 'store', 'StoresController@get'],
            'GET stores_ads' => ['GET', 'stores_ads', 'StoreAdsController@get'],
            'POST stores_ads' => ['POST', 'stores_ads', 'StoreAdsController@create'],
            'POST stores_ads/update' => ['POST', 'stores_ads/update', 'StoreAdsController@update'],
            'DELETE stores_ads/1' => ['DELETE', 'stores_ads/1', 'StoreAdsController@delete'],
            'POST store/101/activity' => ['POST', 'store/101/activity', 'StoreEngagementController@trackActivity'],
            'POST store/101/follow' => ['POST', 'store/101/follow', 'StoreEngagementController@follow'],
            'DELETE store/101/follow' => ['DELETE', 'store/101/follow', 'StoreEngagementController@unfollow'],
            'GET client/following' => ['GET', 'client/following', 'StoreEngagementController@getFollowing'],
            'GET client/my-reviews' => ['GET', 'client/my-reviews', 'StoreEngagementController@getMyReviews'],
            'POST client/store/101/review' => ['POST', 'client/store/101/review', 'StoreEngagementController@review'],
            'GET store/101/reviews' => ['GET', 'store/101/reviews', 'StoreEngagementController@getStoreReviews'],
            'GET store/reviews' => ['GET', 'store/reviews', 'StoreEngagementController@getStoreReviewsForOwner'],
            'GET store/branches' => ['GET', 'store/branches', 'StoreBranchesController@getMine'],
            'POST store/branches' => ['POST', 'store/branches', 'StoreBranchesController@create'],
            'POST store/branches/1' => ['POST', 'store/branches/1', 'StoreBranchesController@update'],
            'DELETE store/branches/1' => ['DELETE', 'store/branches/1', 'StoreBranchesController@delete'],
            'GET store/working_hours/101' => ['GET', 'store/working_hours/101', 'StoresWorkingHoursController@get'],
            'POST store/working_hours/update' => ['POST', 'store/working_hours/update', 'StoresWorkingHoursController@update'],
            'GET store/offers' => ['GET', 'store/offers', 'StoreOffersController@listMine'],
            'POST store/offers' => ['POST', 'store/offers', 'StoreOffersController@create'],
            'POST store/offers/1' => ['POST', 'store/offers/1', 'StoreOffersController@update'],
            'DELETE store/offers/1' => ['DELETE', 'store/offers/1', 'StoreOffersController@delete'],
            'POST store/offers/1/notify-followers' => ['POST', 'store/offers/1/notify-followers', 'StoreOffersController@notifyFollowers'],
            'GET client/offers' => ['GET', 'client/offers', 'StoreOffersController@listActive'],
            'GET client/offers/1' => ['GET', 'client/offers/1', 'StoreOffersController@getForClient'],
            'POST client/offers/1/click' => ['POST', 'client/offers/1/click', 'StoreOffersController@recordClick'],
            'GET store/statistics' => ['GET', 'store/statistics', 'StoreEngagementController@getStoreStatistics'],
            'GET notification' => ['GET', 'notification', 'NotificationsController@get'],
            'GET notification/unread-count' => ['GET', 'notification/unread-count', 'NotificationsController@getUnreadCount'],
            'POST notification/1/read' => ['POST', 'notification/1/read', 'NotificationsController@markAsRead'],
            'DELETE notification/1' => ['DELETE', 'notification/1', 'NotificationsController@delete'],
            'POST logout' => ['POST', 'logout', 'AuthController@logout'],
            'GET terms_and_conditions' => ['GET', 'terms_and_conditions', 'TermsAndConditionsController@get'],
            'GET privacy_policies' => ['GET', 'privacy_policies', 'PrivacyPoliciesController@get'],
        ];
    }

    public function test_no_unexpected_missing_controller_classes_are_registered(): void
    {
        // Known inherited route debt. Do not remove it without checking dashboard consumers.
        $legacy = [
            'App\\Http\\Controllers\\Countries\\CountriesController',
            'App\\Http\\Controllers\\Countries\\GovernoratesController',
            'App\\Http\\Controllers\\Countries\\CitiesController',
            'App\\Http\\Controllers\\Users\\AuthController',
            'App\\Http\\Controllers\\Users\\ClientsController',
            'App\\Http\\Controllers\\Rates\\DriversController',
            'App\\Http\\Controllers\\SettingsController',
            // The file exists, but the complete legacy controller is commented out.
            'App\\Http\\Controllers\\Wallets\\WalletHistoryController',
        ];
        $unexpected = [];
        foreach (app('router')->getRoutes() as $route) {
            if (!str_starts_with($route->uri(), 'api/')) {
                continue;
            }
            $action = $route->getActionName();
            if (!str_contains($action, '@')) {
                continue;
            }
            [$controller] = explode('@', $action);
            if (!class_exists($controller) && !in_array($controller, $legacy, true)) {
                $unexpected[] = $route->uri().' => '.$action;
            }
        }
        $this->assertSame([], $unexpected, implode(PHP_EOL, $unexpected));
    }
}
