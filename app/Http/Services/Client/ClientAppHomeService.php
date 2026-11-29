<?php

namespace App\Http\Services\Client;

use App\Http\Traits\ResponsesTrait;
use App\Http\Traits\FileUploadTrait;
use App\Http\Services\PagesContent\HomePageContentService;
use App\Http\Services\StoresService;
use App\Http\Services\StoreOffersService;



class ClientAppHomeService {

    use ResponsesTrait;
    use FileUploadTrait;
    public $homePageService;
    public $sliderOffersService;
    public $storesService;
    public $storeOffersService;


    public function __construct() {

        $this->homePageService = new HomePageContentService();
        $this->storesService = new StoresService();
        $this->storeOffersService = new StoreOffersService();

     }
    public function get($latitude = null, $longitude = null){

        $home['home_page'] = $this->homePageService->get();
        $home['stores'] = $this->storesService->get($latitude, $longitude);
        $activeStoreOffers = $this->storeOffersService->listActive();
        $home['offers'] = $activeStoreOffers;
        $home['store_offers'] = $activeStoreOffers;

        return $home;
    }

}
