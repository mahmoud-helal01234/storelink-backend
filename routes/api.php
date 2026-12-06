<?php

use Illuminate\Support\Facades\Route;
/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| is assigned the "api" middleware group. Enjoy building your API!
|
*/

// Route::get('/apple-secret', function () {
//     $teamId = 'FG8275M38P';
//     $clientId = 'com.storelink.client';
//     $keyId = 'XSBFGG3FXW';

//     $privateKey = file_get_contents(
//         storage_path('app/apple/AuthKey_XSBFGG3FXW.p8')
//     );

//     $payload = [
//         'iss' => $teamId,
//         'iat' => time(),
//         'exp' => time() + (86400 * 180), // 6 months
//         'aud' => 'https://appleid.apple.com',
//         'sub' => $clientId,
//     ];

//     $clientSecret = JWT::encode(
//         $payload,
//         $privateKey,
//         'ES256',
//         $keyId
//     );

//     dd($clientSecret);
// });

Route::group(['middleware' => ['api'], 'namespace' => 'App\Http\Controllers'], function () {
    Route::post('login', 'AuthController@login'); // dashboard

    Route::post('client/login', 'ClientsController@login');
    Route::post('client/register', 'ClientsController@register');


    Route::post('store/register', 'StoresController@register');
    Route::post('store/login', 'StoresController@login');
    Route::post('store/social_login', 'StoresController@socialLogin');

    Route::post('forgetPassword', 'AuthController@forgetPassword');
    Route::post('password/recovery/request', 'PasswordRecoveryController@requestCode');
    Route::post('password/recovery/verify', 'PasswordRecoveryController@verifyCode');
    Route::post('password/recovery/reset', 'PasswordRecoveryController@reset');
    Route::post('sendOTP', 'AuthController@sendOTP');
    Route::post('verifyOTP', 'AuthController@verifyOTP');

    Route::post('deleteMyAccount', 'AuthController@deleteMyAccount');

    Route::delete('deleteMyAccount', 'AuthController@deleteMyAccountAuthenticated')
        ->middleware('authenticate-deactivated:client,store');


    Route::post('client/social_login', 'ClientsController@socialLogin');

    Route::get('news', 'NewsController@get');
    Route::get('faqs', 'FAQsController@get');
    Route::get('landing_page', 'LandingPageContentController@get');
    Route::get('terms_and_conditions', 'TermsAndConditionsController@get');
    Route::get('privacy_policies', 'PrivacyPoliciesController@get');
    Route::get('stores_ads', 'StoreAdsController@get');
    Route::get('category', 'CategoriesController@get');
    Route::get('store', 'StoresController@get');
    Route::post('store/{storeId}/activity', 'StoreEngagementController@trackActivity');
    Route::get('store/{storeId}/reviews', 'StoreEngagementController@getStoreReviews');

    Route::group(['middleware' => ['authenticate:client']], function () {
        Route::post('store/{storeId}/follow', 'StoreEngagementController@follow');
        Route::delete('store/{storeId}/follow', 'StoreEngagementController@unfollow');
        Route::get('client/following', 'StoreEngagementController@getFollowing');
        Route::post('client/store/{storeId}/review', 'StoreEngagementController@review');
        Route::get('client/my-reviews', 'StoreEngagementController@getMyReviews');
        Route::get('client/offers/{id}', 'StoreOffersController@getForClient');
        Route::post('client/offers/{id}/click', 'StoreOffersController@recordClick');
    });
    Route::get('client/offers', 'StoreOffersController@listActive');


    Route::group(['middleware' => ['authenticate:admin,store']], function () {

        Route::delete('stores_ads/{id}', 'StoreAdsController@delete');
    });
    Route::group(['middleware' => ['authenticate:admin']], function () {

        Route::get('client', 'ClientsController@get');
        Route::post('user/toggleActivation', 'UsersController@toggleActivation');
        Route::post('category', 'CategoriesController@create');
        Route::post('category/update', 'CategoriesController@update');
        Route::delete('category/{id}', 'CategoriesController@delete');
        Route::post('news', 'NewsController@create');
        Route::post('news/update', 'NewsController@update');
        Route::delete('news/{id}', 'NewsController@delete');

        Route::post('faqs', 'FAQsController@create');
        Route::post('faqs/update', 'FAQsController@update');
        Route::delete('faqs/{id}', 'FAQsController@delete');

        Route::post('landing_page/update', 'LandingPageContentController@update');

        Route::post('terms_and_conditions', 'TermsAndConditionsController@create');
        Route::post('terms_and_conditions/update', 'TermsAndConditionsController@update');
        Route::delete('terms_and_conditions/{id}', 'TermsAndConditionsController@delete');

        Route::post('privacy_policies', 'PrivacyPoliciesController@create');
        Route::post('privacy_policies/update', 'PrivacyPoliciesController@update');
        Route::delete('privacy_policies/{id}', 'PrivacyPoliciesController@delete');
        Route::get('stores_ads/{id}/activate/{activationStatus}', 'StoreAdsController@toggleActivation');
    });


    Route::group(['middleware' => ['authenticate-deactivated:store']], function () {

        Route::get('store/working_hours/{storeId}', 'StoresWorkingHoursController@get');
        Route::post('store/working_hours/update', 'StoresWorkingHoursController@update');
        Route::post('store/updateProfile', 'StoresController@updateProfile');
    

    });

    Route::group(['middleware' => ['authenticate-deactivated:client']], function () {

        Route::post('client/updateProfile', 'ClientsController@updateProfile');


    });

    // start store only routes
    Route::group(['middleware' => ['authenticate:store']], function () {


        Route::group(['middleware' => ['profile.completed']], function () {

            Route::post('store/me', 'StoresController@me');
            Route::get('category/store/notAssigned', 'CategoriesController@getCategoriesNotAssignedToStore');
            Route::post('category/store/add', 'CategoriesController@addCategoryToMyStore');
            Route::post('category/store/update', 'CategoriesController@updateMyStoreCategories');
            Route::delete('category/{categoryId}/store', 'CategoriesController@deleteCategoryFromMyStore');
            Route::post('store/gallery', 'StoreGalleryController@update');
            Route::get('store/branches', 'StoreBranchesController@getMine');
            Route::post('store/branches', 'StoreBranchesController@create');
            Route::post('store/branches/{id}', 'StoreBranchesController@update');
            Route::delete('store/branches/{id}', 'StoreBranchesController@delete');
            Route::get('store/reviews', 'StoreEngagementController@getStoreReviewsForOwner');
            Route::get('store/statistics', 'StoreEngagementController@getStoreStatistics');
            Route::get('store/offers', 'StoreOffersController@listMine');
            Route::post('store/offers', 'StoreOffersController@create');
            Route::post('store/offers/{id}', 'StoreOffersController@update');
            Route::delete('store/offers/{id}', 'StoreOffersController@delete');
            Route::post('store/offers/{id}/notify-followers', 'StoreOffersController@notifyFollowers');


            Route::post('stores_ads', 'StoreAdsController@create');
            Route::post('stores_ads/update', 'StoreAdsController@update');
        });
    });
    // end store only routes

    // start common routes for store & admin & user
    Route::group(['middleware' => ['authenticate', 'profile.completed']], function () {

        Route::post('oneSignalDeviceId', 'AuthController@oneSignalDeviceIdStore');
        // Backward-compatible endpoint used by both released Flutter apps.
        Route::post('user/update-onesignal-device-id', 'AuthController@oneSignalDeviceIdStore');

        Route::get('notification', 'NotificationsController@get');
        Route::get('notification/unread-count', 'NotificationsController@getUnreadCount');
        Route::post('notification/{id}/read', 'NotificationsController@markAsRead');
        Route::delete('notification/{id}', 'NotificationsController@delete');

        Route::post('resetPassword', 'AuthController@resetPassword');

        Route::post('logout', 'AuthController@logout');
    });

    // start client only routes 
    Route::group(['middleware' => ['authenticate:client']], function () {
        Route::group(['middleware' => ['profile.completed']], function () {
            Route::post('client/me', 'ClientsController@me');
            Route::post('client/updateLocation', 'ClientsController@updateLocation');
            // Legacy customer app path; keep the client-only middleware and validation.
            Route::post('store/updateLocation', 'ClientsController@updateLocation');

        });
    });


    Route::group(['namespace' => 'Countries'], function () {


        Route::get('country', 'CountriesController@get');

        Route::group(['middleware' => ['authenticate:admin']], function () {

            Route::post('country', 'CountriesController@create');
            Route::post('country/update', 'CountriesController@update');
            Route::delete('country/{id}', 'CountriesController@delete');
            Route::get('country/{id}/activate/{activationStatus}', 'CountriesController@toggleActivation');
        });
        /// I ADD COUNTRY MANAGER ROLE HERE THE AUTH IS HANDELED IN THE SERVICES & REQUESTS AUHTHORIZATION.
        Route::group(['middleware' => ['authenticate:admin,country_manager']], function () {

            Route::get('country/{countryId}/governorate', 'GovernoratesController@get');
            Route::post('governorate', 'GovernoratesController@create');
            Route::post('governorate/update', 'GovernoratesController@update');
            Route::delete('governorate/{id}', 'GovernoratesController@delete');
            Route::get('governorate/{id}/activate/{activationStatus}', 'GovernoratesController@toggleActivation');

            Route::get('governorate/{governorateId}/city', 'CitiesController@get');
            Route::post('city', 'CitiesController@create');
            Route::post('city/update', 'CitiesController@update');
            Route::delete('city/{id}', 'CitiesController@delete');
            Route::get('city/{id}/activate/{activationStatus}', 'CitiesController@toggleActivation');
        });
    });

    Route::group(['namespace' => 'Users'], function () {

        Route::get('/login/{provider}/callback', 'AuthController@handleProviderCallback');
        // Route::get('auth/{provider}', 'AuthController@redirectToProvider');
        // Route::get('auth/{provider}/callback', 'AuthController@handleProviderCallback');

        Route::group(['middleware' => ['authenticate']], function () {
            // Route::get('user', 'UsersController@get');
            Route::get('user/view_profile', 'UsersController@viewProfile');
            Route::post('user/update', 'UsersController@update');
            // Route::delete('user/{id}', 'UsersController@delete');
            Route::get('client/view_profile', 'ClientsController@viewProfile');
            Route::post('client/update_profile', 'ClientsController@updateProfile');
            Route::get('client/logout', 'ClientsController@logout');

            Route::post('device_token', 'UsersController@createDeviceToken');
        });


        Route::post('refresh', 'AuthController@refresh');
        // dashboard

        // done and tested



        Route::get('client/location/select/{clientId}', 'ClientLocationsController@selectClientLocations');
        Route::get('client/select/{companyId}', 'ClientsController@selectClientsByCompany');

        Route::get('client/send_password_reset_token/{email}', 'AuthController@sendPasswordResetTokenClients');
        Route::post('client/reset_password', 'AuthController@resetPasswordClients');

        Route::get('send_password_reset_token/{email}', 'AuthController@sendPasswordResetTokenUsers');
        Route::post('reset_password', 'AuthController@resetPasswordUsers');

        Route::group(['middleware' => ['authenticate:admin']], function () {

            Route::post('client', 'ClientsController@create');
            Route::post('client/update', 'ClientsController@update');
            Route::delete('client/{id}', 'ClientsController@delete');
            Route::get('client/{id}/activate/{activationStatus}', 'ClientsController@toggleActivation');


            Route::get('user/select', 'UsersController@getSelect');
            Route::get('admin', 'AdminsController@get');
            Route::post('admin', 'AdminsController@create');
            Route::post('admin/update', 'AdminsController@update');
            Route::delete('admin/{id}', 'AdminsController@delete');
            Route::get('admin/{id}/activate/{activationStatus}', 'AdminsController@toggleActivation');

            Route::get('country_manager', 'CountryManagersController@get');
            Route::post('country_manager', 'CountryManagersController@create');
            Route::post('country_manager/update', 'CountryManagersController@update');
            Route::delete('country_manager/{id}', 'CountryManagersController@delete');
            Route::get('country_manager/{id}/activate/{activationStatus}', 'CountryManagersController@toggleActivation');
        });

        Route::group(['middleware' => ['authenticate:client']], function () {



            Route::post('client_location', 'ClientLocationsController@create');
            Route::delete('client_location/{id}', 'ClientLocationsController@delete');
        });

        Route::group(['middleware' => ['authenticate:admin,customer_service,client']], function () {

            Route::get('client_location', 'ClientLocationsController@get');
        });
        Route::group(['middleware' => ['authenticate:admin,company,drivers_manager']], function () {

            Route::get('my_drivers', 'DriversController@myDrivers');
        });
        /// I ADD IT TO ENABLE ERVERY ROLE TO CAN EDIT IT SELF, SEE OTHER ROLE "GET METHOD" LIKE 'COUNTRY_MANAGER WANT TO SEE COMPANIES' , AUTH IS HANDELED IN THE SERVICES & REQUESTS AUHTHORIZATION.
        Route::group(['middleware' => ['authenticate:admin,country_manager,company,drivers_manager,driver']], function () {
            Route::get('company', 'CompaniesController@get');
            Route::post('company', 'CompaniesController@create');
            Route::post('company/update', 'CompaniesController@update');
            Route::delete('company/{id}', 'CompaniesController@delete');

            Route::get('drivers_manager', 'DriversManagersController@get');
            Route::post('drivers_manager', 'DriversManagersController@create');
            Route::post('drivers_manager/update', 'DriversManagersController@update');
            Route::delete('drivers_manager/{id}', 'DriversManagersController@delete');
            Route::get('drivers_manager/{id}/activate/{activationStatus}', 'DriversManagersController@toggleActivation');

            Route::get('driver', 'DriversController@get');
            Route::post('driver', 'DriversController@create');
            Route::post('driver/update', 'DriversController@update');
            Route::delete('driver/{id}', 'DriversController@delete');
            Route::get('driver/{id}/activate/{activationStatus}', 'DriversController@toggleActivation');
        });
    });

    Route::group(['namespace' => 'Offers'], function () {

        Route::get('offer', 'OffersController@get');
        Route::get('general_offer', 'GeneralOffersController@get');
        Route::get('slider_offer', 'SliderOffersController@get');
        Route::group(['middleware' => ['authenticate:admin']], function () {

            Route::post('slider_offer', 'SliderOffersController@create');
            Route::post('slider_offer/update', 'SliderOffersController@update');
            Route::delete('slider_offer/{id}', 'SliderOffersController@delete');
            Route::get('slider_offer/{id}/activate/{activationStatus}', 'SliderOffersController@toggleActivation');

            //Route::get('general_offer', 'GeneralOffersController@get');
            Route::post('general_offer', 'GeneralOffersController@create');
            Route::post('general_offer/update', 'GeneralOffersController@update');
            Route::delete('general_offer/{id}', 'GeneralOffersController@delete');
            Route::get('general_offer/{id}/activate/{activationStatus}', 'GeneralOffersController@toggleActivation');

            Route::post('offer', 'OffersController@create');
            Route::post('offer/update', 'OffersController@update');
            Route::delete('offer/{id}', 'OffersController@delete');
            Route::get('offer/{id}/activate/{activationStatus}', 'OffersController@toggleActivation');


        });

    });

    Route::group(['namespace' => 'Rates'], function () {

        Route::group(['middleware' => ['authenticate:admin']], function () {

            Route::post('base_companies_rate', 'BaseCompaniesRatesController@create');
            Route::post('base_companies_rate/update', 'BaseCompaniesRatesController@update');
            Route::delete('base_companies_rate/{id}', 'BaseCompaniesRatesController@delete');

            /////admin
            Route::post('base_drivers_rate', 'BaseDriversRatesController@create');
            Route::post('base_drivers_rate/update', 'BaseDriversRatesController@update');
            Route::delete('base_drivers_rate/{id}', 'BaseDriversRatesController@delete');

            /////admin
        });

        Route::group(['middleware' => ['authenticate:admin,client']], function () {

            Route::get('base_companies_rate', 'BaseCompaniesRatesController@get');

            Route::get('base_drivers_rate', 'BaseDriversRatesController@get');



            Route::post('client_driver_rate', 'DriversController@createClientRate');
        });
    });


    Route::group(['namespace' => 'DriversApp'], function () {

        Route::group(['middleware' => ['authenticate:admin,drivers_manager,company'], 'prefix' => 'drivers_app/'], function () {

            Route::post('client', 'ClientsController@create');
            Route::post('client/update', 'ClientsController@update');
            Route::delete('client/{id}', 'ClientsController@delete');
        });

        Route::group(['middleware' => ['authenticate:admin,client']], function () {});
    });

    Route::group(['namespace' => 'PagesContent'], function () {


        Route::group(['middleware' => ['authenticate:admin']], function () {



            Route::post('social_link', 'SocialLinksController@create');
            Route::post('social_link/update', 'SocialLinksController@update');
            Route::delete('social_link/{id}', 'SocialLinksController@delete');

            Route::post('floating_social_link', 'FloatingSocialLinksController@create');
            Route::post('floating_social_link/update', 'FloatingSocialLinksController@update');
            Route::delete('floating_social_link/{id}', 'FloatingSocialLinksController@delete');


            Route::post('rule', 'RulesController@create');
            Route::post('rule/update', 'RulesController@update');
            Route::delete('rule/{id}', 'RulesController@delete');
            Route::get('rule/{id}/activate/{activationStatus}', 'RulesController@toggleActivation');

            Route::post('payment_method', 'PaymentMethodsController@create');
            Route::post('payment_method/update', 'PaymentMethodsController@update');
            Route::delete('payment_method/{id}', 'PaymentMethodsController@delete');
            Route::get('payment_method/{id}/activate/{activationStatus}', 'PaymentMethodsController@toggleActivation');


            Route::post('cooperation_with_us_reason', 'CooperationWithUsReasonsController@create');
            Route::post('cooperation_with_us_reason/update', 'CooperationWithUsReasonsController@update');
            Route::delete('cooperation_with_us_reason/{id}', 'CooperationWithUsReasonsController@delete');

            Route::post('frequently_asked_question', 'FrequentlyAskedQuestionsController@create');
            Route::post('frequently_asked_question/update', 'FrequentlyAskedQuestionsController@update');
            Route::delete('frequently_asked_question/{id}', 'FrequentlyAskedQuestionsController@delete');

            Route::post('nav_bar_footer_content/update', 'NavbarFooterContentController@update');

            Route::post('home_slider_image', 'HomeSliderImageController@create');
            Route::post('home_slider_image/update', 'HomeSliderImageController@update');
            Route::delete('home_slider_image/{id}', 'HomeSliderImageController@delete');

            Route::post('statistics_tag', 'StatisticsTagsController@create');
            Route::post('statistics_tag/update', 'StatisticsTagsController@update');
            Route::delete('statistics_tag/{id}', 'StatisticsTagsController@delete');

            Route::post('client_feedback', 'ClientFeedbackController@create');
            Route::post('client_feedback/update', 'ClientFeedbackController@update');
            Route::delete('client_feedback/{id}', 'ClientFeedbackController@delete');

            Route::post('about_us/update', 'AboutUsContentController@update');

            Route::post('offers_page/update', 'OffersPageContentController@update');

            Route::post('home_page/update', 'HomePageContentController@update');
        });

        Route::group(['middleware' => ['authenticate:admin,client']], function () {});
        Route::get('rule', 'RulesController@get');
        Route::get('social_link', 'SocialLinksController@get');
        Route::get('floating_social_link', 'FloatingSocialLinksController@get');

        Route::get('payment_method', 'PaymentMethodsController@get');
        Route::get('cooperation_with_us_reason', 'CooperationWithUsReasonsController@get');
        Route::get('frequently_asked_question', 'FrequentlyAskedQuestionsController@get');
        Route::get('statistics_tag', 'StatisticsTagsController@get');
        Route::get('client_feedback', 'ClientFeedbackController@get');
        Route::get('home_slider_image', 'HomeSliderImageController@get');
        Route::get('offers_page', 'OffersPageContentController@get');
        Route::get('home_page', 'HomePageContentController@get');
        Route::get('nav_bar_footer_content', 'NavbarFooterContentController@get');
        Route::get('about_us_page', 'AboutUsContentController@get');
    });

    Route::group(['middleware' => ['authenticate:admin']], function () {

        Route::post('setting/update', 'SettingsController@update');
    });
    Route::group(['namespace' => 'Client'], function () {
        Route::get('client/home_page', 'HomePageController@get');
        Route::get('client_app/home', 'ClientAppHomeController@get');
    });

    Route::group(['namespace' => 'Wallets'], function () {

        Route::group(['middleware' => ['authenticate:admin']], function () {

            Route::post('wallet_credit_offer', 'WalletCreditOffersController@create');
            Route::post('wallet_credit_offer/update', 'WalletCreditOffersController@update');
            Route::delete('wallet_credit_offer/{id}', 'WalletCreditOffersController@delete');
        });

        Route::group(['middleware' => ['authenticate:admin,client']], function () {

            Route::get('wallet_credit_offer', 'WalletCreditOffersController@get');
            Route::get('wallet_history', 'WalletHistoryController@get');
        });
    });



    Route::get('setting', 'SettingsController@get');
});



// Route::middleware('auth:sanctum')->get('/user', function (Request $request) {

//     return $request->user();
// });
